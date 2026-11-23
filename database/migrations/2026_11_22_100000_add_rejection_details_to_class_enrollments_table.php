<?php

use App\Models\ClassEnrollment;
use App\Models\SchoolClass;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_enrollments', function (Blueprint $table) {
            $table->timestamp('rejected_at')
                ->nullable()
                ->after('status')
                ->comment('وقت تحويل الانضمام إلى مرفوض');
            $table->string('rejection_reason', 50)
                ->nullable()
                ->after('rejected_at')
                ->comment('class_subscription_expired | student_subscription_expired | admin_rejected | unknown');
            $table->timestamp('rejection_expired_on')
                ->nullable()
                ->after('rejection_reason')
                ->comment('التاريخ الذي انتهى (نهاية اشتراك الصف أو تاريخ الطالب الفردي)');
            $table->index(['status', 'rejection_reason']);
        });

        $this->backfill();
    }

    /**
     * تعبئة السجلات المرفوضة سابقاً بالاعتماد على الملاحظات التي كتبتها مهام الانتهاء التلقائي.
     */
    private function backfill(): void
    {
        $classMarker = 'انتهت مدة اشتراك الصف تلقائياً في';
        $studentMarker = 'انتهت صلاحية الاشتراك تلقائياً في';

        DB::table('class_enrollments')
            ->where('status', 'rejected')
            ->whereNull('rejection_reason')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($classMarker, $studentMarker) {
                foreach ($rows as $row) {
                    $notes = (string) $row->notes;
                    $classPos = mb_strrpos($notes, $classMarker);
                    $studentPos = mb_strrpos($notes, $studentMarker);

                    $reason = ClassEnrollment::REJECTION_UNKNOWN;
                    $expiredOn = null;
                    $markerDate = null;

                    // آخر ملاحظة كُتبت هي السبب الفعلي للرفض الأخير
                    if ($classPos !== false && ($studentPos === false || $classPos > $studentPos)) {
                        $reason = ClassEnrollment::REJECTION_CLASS_EXPIRED;
                        $markerDate = $this->dateAfter($notes, $classPos + mb_strlen($classMarker));
                        $expiredOn = DB::table('classes')->where('id', $row->class_id)->value('subscription_ends_at');
                    } elseif ($studentPos !== false) {
                        $reason = ClassEnrollment::REJECTION_STUDENT_EXPIRED;
                        $markerDate = $this->dateAfter($notes, $studentPos + mb_strlen($studentMarker));
                        $expiredOn = DB::table('purchases')
                            ->where('user_id', $row->user_id)
                            ->where('purchasable_type', SchoolClass::class)
                            ->where('purchasable_id', $row->class_id)
                            ->whereNotNull('access_revoked_at')
                            ->whereNotNull('expires_at')
                            ->orderByDesc('access_revoked_at')
                            ->value('expires_at');
                    } elseif ($row->enrolled_at === null && $row->enrolled_by !== null) {
                        $reason = ClassEnrollment::REJECTION_ADMIN;
                    }

                    // updated_at هو أدق وقت متاح للرفض؛ وإن اختلف يومه عن تاريخ الملاحظة نعتمد تاريخ الملاحظة
                    $rejectedAt = $row->updated_at;
                    if ($markerDate && (! $rejectedAt || Carbon::parse($rejectedAt)->toDateString() !== $markerDate)) {
                        $rejectedAt = $markerDate . ' 00:00:00';
                    }

                    DB::table('class_enrollments')->where('id', $row->id)->update([
                        'rejected_at' => $rejectedAt,
                        'rejection_reason' => $reason,
                        'rejection_expired_on' => $expiredOn,
                    ]);
                }
            });
    }

    private function dateAfter(string $notes, int $offset): ?string
    {
        return preg_match('/\d{4}-\d{2}-\d{2}/u', mb_substr($notes, $offset, 20), $m) ? $m[0] : null;
    }

    public function down(): void
    {
        Schema::table('class_enrollments', function (Blueprint $table) {
            $table->dropIndex(['status', 'rejection_reason']);
            $table->dropColumn(['rejected_at', 'rejection_reason', 'rejection_expired_on']);
        });
    }
};
