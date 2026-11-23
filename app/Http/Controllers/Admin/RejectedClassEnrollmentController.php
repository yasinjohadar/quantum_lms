<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassEnrollment;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\AdminStudentEnrollmentService;
use App\Services\PurchaseService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * صفحة الطلاب المرفوضين من الصفوف: السبب، الوقت، من رفض، وإعادة الربط.
 */
class RejectedClassEnrollmentController extends Controller
{
    public function __construct(
        private AdminStudentEnrollmentService $adminStudentEnrollmentService,
        private PurchaseService $purchaseService,
    ) {
        $this->middleware('auth');
        $this->middleware(['permission:enrollment-class-pending-requests'])->only('index');
        $this->middleware(['permission:enrollment-create'])->only(['relink', 'relinkMultiple']);
    }

    public function index(Request $request)
    {
        $query = ClassEnrollment::query()
            ->with(['user', 'schoolClass.stage', 'rejectedBy'])
            ->withExistingRelations()
            ->rejected();

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }
        if ($request->filled('class_id')) {
            $query->where('class_id', $request->integer('class_id'));
        }
        if ($request->filled('reason')) {
            $request->input('reason') === 'none'
                ? $query->whereNull('rejection_reason')
                : $query->where('rejection_reason', $request->input('reason'));
        }
        if ($request->filled('rejected_by')) {
            $request->input('rejected_by') === 'system'
                ? $query->whereNull('rejected_by')
                : $query->where('rejected_by', $request->integer('rejected_by'));
        }
        if ($request->filled('from')) {
            $query->where('rejected_at', '>=', Carbon::parse($request->input('from'))->startOfDay());
        }
        if ($request->filled('to')) {
            $query->where('rejected_at', '<=', Carbon::parse($request->input('to'))->endOfDay());
        }

        $rejections = $query
            ->orderByRaw('rejected_at IS NULL')
            ->orderByDesc('rejected_at')
            ->orderByDesc('updated_at')
            ->paginate(25)
            ->withQueryString();

        // الصفوف المعتمدة حالياً لكل طالب في الصفحة (لعرضها وتعطيلها في نافذة إعادة الربط)
        $userIds = $rejections->getCollection()->pluck('user_id')->unique()->all();
        $approvedByUser = ClassEnrollment::query()
            ->approved()
            ->whereIn('user_id', $userIds)
            ->with('schoolClass:id,name')
            ->get()
            ->groupBy('user_id');

        $reasonCounts = ClassEnrollment::query()
            ->withExistingRelations()
            ->rejected()
            ->select('rejection_reason', DB::raw('COUNT(*) as total'))
            ->groupBy('rejection_reason')
            ->pluck('total', 'rejection_reason');

        $classes = SchoolClass::with('stage')->ordered()->get();

        $rejectors = User::query()
            ->whereIn('id', ClassEnrollment::query()->rejected()->whereNotNull('rejected_by')->distinct()->select('rejected_by'))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.pages.enrollments.class-rejected', [
            'rejections' => $rejections,
            'approvedByUser' => $approvedByUser,
            'reasonCounts' => $reasonCounts,
            'totalRejected' => $reasonCounts->sum(),
            'classes' => $classes,
            'rejectors' => $rejectors,
            'reasons' => self::reasonOptions(),
        ]);
    }

    /**
     * إعادة ربط طالب مرفوض بنفس الصف و/أو صفوف أخرى.
     */
    public function relink(Request $request, ClassEnrollment $classEnrollment): RedirectResponse
    {
        if ($classEnrollment->status !== 'rejected') {
            return back()->with('error', 'هذا الانضمام لم يعد مرفوضاً.');
        }

        $validated = $request->validate([
            'class_ids' => 'required|array|min:1',
            'class_ids.*' => 'required|integer|exists:classes,id',
            'expires_at' => 'nullable|date|after_or_equal:today',
            'notes' => 'nullable|string|max:1000',
        ], [
            'class_ids.required' => 'اختر صفاً واحداً على الأقل.',
            'expires_at.after_or_equal' => 'تاريخ نهاية الاشتراك يجب أن يكون اليوم أو بعده.',
        ]);

        $user = $classEnrollment->user;
        if (! $user || ! $user->hasRole('student')) {
            return back()->with('error', 'الطالب غير موجود أو ليس ضمن دور الطالب.');
        }

        $classIds = array_values(array_unique(array_map('intval', $validated['class_ids'])));
        $expiresAt = ! empty($validated['expires_at']) ? Carbon::parse($validated['expires_at'])->endOfDay() : null;

        if ($error = $this->expiredClassesError($classIds, $expiresAt)) {
            return back()->withInput()->with('error', $error);
        }

        try {
            $summary = DB::transaction(fn () => $this->relinkUser(
                $user,
                $classIds,
                $expiresAt,
                $classEnrollment,
                $validated['notes'] ?? null
            ));
        } catch (\Throwable $e) {
            Log::error('Rejected class enrollment relink failed', [
                'class_enrollment_id' => $classEnrollment->id,
                'error' => $e->getMessage(),
            ]);

            return back()->withInput()->with('error', 'تعذر إعادة الربط: ' . $e->getMessage());
        }

        return back()->with('success', "تمت إعادة ربط {$user->name} بـ {$summary['linked']} صف"
            . ($summary['subjects'] ? " وتفعيل {$summary['subjects']} مادة" : '')
            . ($summary['skipped'] ? " (تم تخطي {$summary['skipped']} صف معتمد مسبقاً)" : ''));
    }

    /**
     * إعادة ربط عدة طلاب مرفوضين بنفس الصف الذي رُفضوا منه.
     */
    public function relinkMultiple(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'class_enrollment_ids' => 'required|array|min:1',
            'class_enrollment_ids.*' => 'required|integer|exists:class_enrollments,id',
            'expires_at' => 'nullable|date|after_or_equal:today',
            'notes' => 'nullable|string|max:1000',
        ], [
            'class_enrollment_ids.required' => 'حدد طالباً واحداً على الأقل.',
            'expires_at.after_or_equal' => 'تاريخ نهاية الاشتراك يجب أن يكون اليوم أو بعده.',
        ]);

        $expiresAt = ! empty($validated['expires_at']) ? Carbon::parse($validated['expires_at'])->endOfDay() : null;

        $enrollments = ClassEnrollment::query()
            ->with('user')
            ->withExistingRelations()
            ->rejected()
            ->whereIn('id', $validated['class_enrollment_ids'])
            ->get();

        if ($enrollments->isEmpty()) {
            return back()->with('error', 'لا توجد انضمامات مرفوضة ضمن التحديد.');
        }

        if ($error = $this->expiredClassesError($enrollments->pluck('class_id')->unique()->all(), $expiresAt)) {
            return back()->withInput()->with('error', $error);
        }

        $linked = 0;
        try {
            DB::transaction(function () use ($enrollments, $expiresAt, $validated, &$linked) {
                foreach ($enrollments as $enrollment) {
                    $result = $this->relinkUser(
                        $enrollment->user,
                        [(int) $enrollment->class_id],
                        $expiresAt,
                        $enrollment,
                        $validated['notes'] ?? null
                    );
                    $linked += $result['linked'];
                }
            });
        } catch (\Throwable $e) {
            Log::error('Bulk relink of rejected class enrollments failed', ['error' => $e->getMessage()]);

            return back()->with('error', 'تعذر إعادة الربط الجماعي: ' . $e->getMessage());
        }

        return back()->with('success', "تمت إعادة ربط {$linked} طالب بصفوفهم.");
    }

    /**
     * @return array{linked: int, skipped: int, subjects: int}
     */
    private function relinkUser(User $user, array $classIds, ?Carbon $expiresAt, ClassEnrollment $source, ?string $adminNotes): array
    {
        $summary = ['linked' => 0, 'skipped' => 0, 'subjects' => 0];

        foreach ($classIds as $classId) {
            $alreadyApproved = ClassEnrollment::query()
                ->where('user_id', $user->id)
                ->where('class_id', $classId)
                ->approved()
                ->exists();

            if ($alreadyApproved && ! $expiresAt) {
                $summary['skipped']++;
                continue;
            }

            if (! $alreadyApproved) {
                // يحوّل الانضمام إلى approved (يمسح بيانات الرفض عبر الـ model hook) ويفعّل مواد الصف
                $result = $this->adminStudentEnrollmentService->assignApprovedClassWithProvisioning(
                    $user->id,
                    $classId,
                    // الصف الأصلي يحتفظ بسجل ملاحظاته؛ الصفوف الأخرى تأخذ ملاحظة جديدة فقط
                    $this->relinkNote($source, $adminNotes, (int) $source->class_id === (int) $classId),
                    (int) auth()->id()
                );
                $summary['subjects'] += $result['created'];
                $summary['linked']++;
            }

            if ($expiresAt) {
                $this->purchaseService->assignClassSubscriptionExpiry($user, SchoolClass::findOrFail($classId), $expiresAt);
            }
        }

        return $summary;
    }

    /**
     * صف انتهى اشتراكه لا يُعاد إليه طالب بدون تاريخ فردي، وإلا يبقى معتمداً بلا نهاية
     * (مهمة انتهاء الصف لا تعمل مرة ثانية على صف أُلغي مسبقاً).
     */
    private function expiredClassesError(array $classIds, ?Carbon $expiresAt): ?string
    {
        if ($expiresAt) {
            return null;
        }

        $expired = SchoolClass::query()
            ->whereIn('id', $classIds)
            ->whereNotNull('subscription_ends_at')
            ->where('subscription_ends_at', '<=', now())
            ->pluck('name');

        if ($expired->isEmpty()) {
            return null;
        }

        return 'انتهى اشتراك الصف (' . $expired->implode('، ') . '). حدّد تاريخ نهاية اشتراك للطالب، أو مدّد تاريخ الصف من صفحة تعديل الصف.';
    }

    private function relinkNote(ClassEnrollment $enrollment, ?string $adminNotes, bool $keepHistory = true): string
    {
        $note = 'إعادة ربط بعد رفض (' . ($enrollment->rejection_reason_label ?? 'سبب غير محدد')
            . ($enrollment->rejected_at ? ' في ' . $enrollment->rejected_at->format('Y-m-d') : '')
            . ') بواسطة ' . (auth()->user()?->name ?? 'الإدارة') . ' في ' . now()->format('Y-m-d');

        if ($adminNotes = trim((string) $adminNotes)) {
            $note .= ': ' . $adminNotes;
        }

        return $keepHistory && $enrollment->notes ? trim($enrollment->notes . ' | ' . $note) : $note;
    }

    public static function reasonOptions(): array
    {
        return [
            ClassEnrollment::REJECTION_CLASS_EXPIRED => 'انتهاء اشتراك الصف',
            ClassEnrollment::REJECTION_STUDENT_EXPIRED => 'انتهاء تاريخ الطالب',
            ClassEnrollment::REJECTION_ADMIN => 'رفض يدوي من الإدارة',
            ClassEnrollment::REJECTION_UNKNOWN => 'سبب غير محدد (سجل قديم)',
        ];
    }
}
