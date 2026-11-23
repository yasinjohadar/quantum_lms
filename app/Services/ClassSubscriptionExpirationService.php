<?php

namespace App\Services;

use App\Models\ClassEnrollment;
use App\Models\Enrollment;
use App\Models\Purchase;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Services\Pricing\SubjectPricingResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ClassSubscriptionExpirationService
{
    public function __construct(
        protected SubjectPricingResolver $subjectPricingResolver,
    ) {
    }

    public function processExpiredClasses(): int
    {
        $processed = 0;

        SchoolClass::query()
            ->subscriptionExpiredDue()
            ->orderBy('id')
            ->chunkById(50, function ($classes) use (&$processed) {
                foreach ($classes as $class) {
                    $this->revokeClassSubscription($class);
                    $processed++;
                }
            });

        return $processed;
    }

    /**
     * إعادة تفعيل الطلاب الذين رفضتهم مهمة انتهاء الصف، بعد أن مدّد الأدمن تاريخ الصف (أو أزاله).
     * لا يمس من رُفض لسبب آخر (رفض يدوي أو انتهاء تاريخه الفردي).
     *
     * @return int عدد الطلاب الذين أعيد تفعيلهم
     */
    public function restoreAfterExtension(SchoolClass $class): int
    {
        return DB::transaction(function () use ($class) {
            $class->refresh();

            if ($class->subscription_ends_at && ! $class->subscription_ends_at->isFuture()) {
                return 0;
            }

            $newEnd = $class->subscription_ends_at;
            $restoreNote = 'أعيد التفعيل تلقائياً بعد تمديد اشتراك الصف'
                . ($newEnd ? ' حتى ' . $newEnd->format('Y-m-d') : ' (بدون تاريخ نهاية)')
                . ' في ' . now()->format('Y-m-d');
            $revocationMarker = 'انتهت مدة اشتراك الصف تلقائياً';

            $rejected = ClassEnrollment::query()
                ->where('class_id', $class->id)
                ->where('status', 'rejected')
                ->where('rejection_reason', ClassEnrollment::REJECTION_CLASS_EXPIRED)
                ->get();

            if ($rejected->isEmpty()) {
                return 0;
            }

            $userIds = $rejected->pluck('user_id')->unique()->values()->all();

            foreach ($rejected as $classEnrollment) {
                // الـ model hook يمسح rejected_at / rejection_reason عند العودة إلى approved
                $classEnrollment->update([
                    'status' => 'approved',
                    'notes' => trim(($classEnrollment->notes ? $classEnrollment->notes . ' | ' : '') . $restoreNote),
                ]);
            }

            $class->load(['subjects' => fn ($query) => $query->where('is_active', true)]);
            $bundleSubjectIds = $class->subjects
                ->filter(fn (Subject $subject) => $this->subjectPricingResolver->isIncludedInClassBundle($subject))
                ->pluck('id')
                ->all();

            // المواد التي عُلّقت بسبب انتهاء الصف فقط (نتعرف عليها من ملاحظة الإلغاء)
            if ($bundleSubjectIds !== []) {
                Enrollment::query()
                    ->whereIn('user_id', $userIds)
                    ->whereIn('subject_id', $bundleSubjectIds)
                    ->where('status', 'suspended')
                    ->where('notes', 'like', '%' . $revocationMarker . '%')
                    ->get()
                    ->each(function (Enrollment $enrollment) use ($restoreNote) {
                        $enrollment->update([
                            'status' => 'active',
                            'notes' => trim($enrollment->notes . ' | ' . $restoreNote),
                        ]);
                    });
            }

            // المشتريات التي أُلغي وصولها بسبب انتهاء الصف
            Purchase::query()
                ->completed()
                ->whereNotNull('access_revoked_at')
                ->whereIn('user_id', $userIds)
                ->where('notes', 'like', '%' . $revocationMarker . '%')
                ->where(function ($query) use ($class, $bundleSubjectIds) {
                    $query->where(function ($q) use ($class) {
                        $q->where('purchasable_type', SchoolClass::class)
                            ->where('purchasable_id', $class->id);
                    });
                    if ($bundleSubjectIds !== []) {
                        $query->orWhere(function ($q) use ($bundleSubjectIds) {
                            $q->where('purchasable_type', Subject::class)
                                ->whereIn('purchasable_id', $bundleSubjectIds);
                        });
                    }
                })
                ->get()
                ->each(function (Purchase $purchase) use ($newEnd, $restoreNote) {
                    $payload = [
                        'access_revoked_at' => null,
                        'notes' => trim($purchase->notes . ' | ' . $restoreNote),
                    ];
                    // لو بقي تاريخ الطالب في الماضي ستعيد مهمة purchases:expire-access رفضه فوراً
                    if ($purchase->expires_at && ! $purchase->expires_at->isFuture()) {
                        $payload['expires_at'] = $newEnd;
                    }
                    $purchase->update($payload);
                });

            try {
                app(\App\Services\Pricing\PricingCacheManager::class)->invalidateClass($class);
            } catch (\Throwable $e) {
                Log::warning('Failed to invalidate pricing cache after class subscription restore: ' . $e->getMessage());
            }

            return count($userIds);
        });
    }

    public function revokeClassSubscription(SchoolClass $class): void
    {
        DB::transaction(function () use ($class) {
            $class->refresh();

            if ($class->subscription_revoked_at !== null) {
                return;
            }

            if (! $class->subscription_ends_at || $class->subscription_ends_at->isFuture()) {
                return;
            }

            $revocationNote = 'انتهت مدة اشتراك الصف تلقائياً في ' . now()->format('Y-m-d');

            // طلاب لديهم تاريخ فردي يتجاوز نهاية الصف (تمديد استثنائي من الأدمن):
            // لا يُلغى وصولهم هنا، بل عند انتهاء تاريخهم الفردي عبر purchases:expire-access
            $extendedUserIds = Purchase::query()
                ->completed()
                ->whereNull('access_revoked_at')
                ->where('purchasable_type', SchoolClass::class)
                ->where('purchasable_id', $class->id)
                ->whereNotNull('expires_at')
                ->where('expires_at', '>', now())
                ->pluck('user_id')
                ->unique()
                ->all();

            $approvedClassEnrollments = ClassEnrollment::query()
                ->where('class_id', $class->id)
                ->where('status', 'approved')
                ->when($extendedUserIds !== [], fn ($query) => $query->whereNotIn('user_id', $extendedUserIds))
                ->get();

            $userIds = $approvedClassEnrollments->pluck('user_id')->unique()->values()->all();

            foreach ($approvedClassEnrollments as $classEnrollment) {
                $classEnrollment->update([
                    'status' => 'rejected',
                    'rejected_at' => now(),
                    'rejection_reason' => ClassEnrollment::REJECTION_CLASS_EXPIRED,
                    'rejection_expired_on' => $class->subscription_ends_at,
                    'notes' => trim(($classEnrollment->notes ? $classEnrollment->notes . ' | ' : '') . $revocationNote),
                ]);
            }

            $class->load(['subjects' => function ($query) {
                $query->where('is_active', true);
            }]);

            $bundleSubjectIds = $class->subjects
                ->filter(fn (Subject $subject) => $this->subjectPricingResolver->isIncludedInClassBundle($subject))
                ->pluck('id')
                ->all();

            if ($bundleSubjectIds !== [] && $userIds !== []) {
                $activeEnrollments = Enrollment::query()
                    ->whereIn('user_id', $userIds)
                    ->whereIn('subject_id', $bundleSubjectIds)
                    ->where('status', 'active')
                    ->get();

                foreach ($activeEnrollments as $enrollment) {
                    $enrollment->update([
                        'status' => 'suspended',
                        'notes' => trim(($enrollment->notes ? $enrollment->notes . ' | ' : '') . $revocationNote),
                    ]);
                }

                Purchase::query()
                    ->completed()
                    ->whereNull('access_revoked_at')
                    ->whereIn('user_id', $userIds)
                    ->where(function ($query) use ($class, $bundleSubjectIds) {
                        $query->where(function ($classPurchaseQuery) use ($class) {
                            $classPurchaseQuery
                                ->where('purchasable_type', SchoolClass::class)
                                ->where('purchasable_id', $class->id);
                        })->orWhere(function ($subjectPurchaseQuery) use ($bundleSubjectIds) {
                            $subjectPurchaseQuery
                                ->where('purchasable_type', Subject::class)
                                ->whereIn('purchasable_id', $bundleSubjectIds);
                        });
                    })
                    ->chunkById(100, function ($purchases) use ($revocationNote) {
                        foreach ($purchases as $purchase) {
                            $purchase->update([
                                'access_revoked_at' => now(),
                                'notes' => trim(($purchase->notes ? $purchase->notes . ' | ' : '') . $revocationNote),
                            ]);
                        }
                    });
            } elseif ($userIds !== []) {
                Purchase::query()
                    ->completed()
                    ->whereNull('access_revoked_at')
                    ->whereIn('user_id', $userIds)
                    ->where('purchasable_type', SchoolClass::class)
                    ->where('purchasable_id', $class->id)
                    ->chunkById(100, function ($purchases) use ($revocationNote) {
                        foreach ($purchases as $purchase) {
                            $purchase->update([
                                'access_revoked_at' => now(),
                                'notes' => trim(($purchase->notes ? $purchase->notes . ' | ' : '') . $revocationNote),
                            ]);
                        }
                    });
            }

            $class->update([
                'subscription_revoked_at' => now(),
            ]);

            try {
                app(\App\Services\Pricing\PricingCacheManager::class)->invalidateClass($class);
            } catch (\Throwable $e) {
                Log::warning('Failed to invalidate pricing cache after class subscription expiry: ' . $e->getMessage());
            }
        });
    }
}
