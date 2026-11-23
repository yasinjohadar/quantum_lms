<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClassEnrollment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'class_id',
        'enrolled_by',
        'enrolled_at',
        'status',
        'notes',
        'rejected_at',
        'rejection_reason',
        'rejection_expired_on',
        'rejected_by',
    ];

    protected $casts = [
        'enrolled_at' => 'datetime',
        'rejected_at' => 'datetime',
        'rejection_expired_on' => 'datetime',
    ];

    /** انتهى تاريخ نهاية اشتراك الصف (classes.subscription_ends_at) — مهمة classes:expire-subscriptions */
    public const REJECTION_CLASS_EXPIRED = 'class_subscription_expired';

    /** انتهى تاريخ الطالب الفردي (purchases.expires_at) — مهمة purchases:expire-access */
    public const REJECTION_STUDENT_EXPIRED = 'student_subscription_expired';

    /** رفض يدوي لطلب معلّق من الأدمن */
    public const REJECTION_ADMIN = 'admin_rejected';

    /** سجلات قديمة لا يمكن تحديد سببها */
    public const REJECTION_UNKNOWN = 'unknown';

    protected static function booted(): void
    {
        // مكان واحد يضمن تسجيل وقت الرفض ومسح بياناته عند إعادة القبول، أياً كان مسار التحديث
        static::saving(function (ClassEnrollment $enrollment) {
            if (! $enrollment->isDirty('status')) {
                return;
            }

            if ($enrollment->status === 'rejected') {
                if (! $enrollment->isDirty('rejected_at') || $enrollment->rejected_at === null) {
                    $enrollment->rejected_at = now();
                }
                if (! $enrollment->isDirty('rejection_reason') || $enrollment->rejection_reason === null) {
                    $enrollment->rejection_reason = self::REJECTION_ADMIN;
                }
                // الرفض اليدوي: نسجّل المسؤول الحالي. الرفض التلقائي (مهام الجدولة) يبقى NULL = النظام
                if ($enrollment->rejection_reason === self::REJECTION_ADMIN && ! $enrollment->isDirty('rejected_by')) {
                    $enrollment->rejected_by = auth()->id();
                } elseif ($enrollment->rejection_reason !== self::REJECTION_ADMIN && ! $enrollment->isDirty('rejected_by')) {
                    $enrollment->rejected_by = null;
                }

                return;
            }

            $enrollment->rejected_at = null;
            $enrollment->rejection_reason = null;
            $enrollment->rejection_expired_on = null;
            $enrollment->rejected_by = null;
        });
    }

    /**
     * المسؤول الذي رفض الانضمام (NULL = النظام تلقائياً)
     */
    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /**
     * مصدر التاريخ الذي بُني عليه الإيقاف
     */
    public function getRejectionBasisLabelAttribute(): ?string
    {
        return match ($this->rejection_reason) {
            self::REJECTION_CLASS_EXPIRED => 'نهاية اشتراك الصف',
            self::REJECTION_STUDENT_EXPIRED => 'نهاية اشتراك الطالب (تاريخ فردي)',
            default => null,
        };
    }

    /**
     * جملة واحدة تشرح ما حدث: أي تاريخ انتهى، ومتى نُفّذ الإيقاف، ومن نفّذه.
     */
    public function getRejectionExplanationAttribute(): string
    {
        $expired = $this->rejection_expired_on?->format('Y-m-d') ?? '(غير مسجّل)';
        $at = $this->rejected_at?->format('Y-m-d H:i') ?? '(وقت غير مسجّل)';
        $className = $this->schoolClass?->name ?? 'الصف';

        $classEnd = $this->schoolClass?->subscription_ends_at;
        $classNote = '';
        if ($this->rejection_reason === self::REJECTION_STUDENT_EXPIRED) {
            $classNote = $classEnd
                ? " (تاريخ الصف نفسه {$classEnd->format('Y-m-d')}، لكن الطالب كان له تاريخ فردي أقصر منه وهو الذي يُطبَّق عليه)"
                : ' (الصف نفسه بدون تاريخ نهاية، لكن الطالب كان له تاريخ فردي)';
        }

        return match ($this->rejection_reason) {
            self::REJECTION_CLASS_EXPIRED => "انتهى اشتراك «{$className}» بتاريخ {$expired}، فأوقف النظام انضمام الطالب تلقائياً في {$at}.",
            self::REJECTION_STUDENT_EXPIRED => "انتهى تاريخ اشتراك الطالب الفردي في «{$className}» بتاريخ {$expired}{$classNote}، فأوقف النظام انضمامه تلقائياً في {$at}.",
            self::REJECTION_ADMIN => "رفض {$this->rejected_by_label} الانضمام يدوياً في {$at}.",
            default => 'لا تتوفر معلومات كافية عن سبب هذا الرفض (سجل قديم قبل تفعيل التتبع).',
        };
    }

    public function getRejectedByLabelAttribute(): string
    {
        if ($this->rejected_by) {
            return $this->rejectedBy?->name ?? 'مسؤول محذوف';
        }

        return in_array($this->rejection_reason, [self::REJECTION_CLASS_EXPIRED, self::REJECTION_STUDENT_EXPIRED], true)
            ? 'النظام (تلقائي)'
            : 'غير معروف';
    }

    public function getRejectionReasonLabelAttribute(): ?string
    {
        return match ($this->rejection_reason) {
            self::REJECTION_CLASS_EXPIRED => 'انتهاء اشتراك الصف',
            self::REJECTION_STUDENT_EXPIRED => 'انتهاء تاريخ الطالب',
            self::REJECTION_ADMIN => 'رفض يدوي من الإدارة',
            self::REJECTION_UNKNOWN => 'سبب غير محدد (سجل قديم)',
            null => null,
            default => $this->rejection_reason,
        };
    }

    /**
     * العلاقة مع الطالب
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * العلاقة مع الصف
     */
    public function schoolClass()
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    /**
     * العلاقة مع المسؤول الذي قبل/رفض الطلب
     */
    public function enrolledBy()
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }

    /**
     * Scopes
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * يستبعد السجلات اليتيمة (طالب أو صف محذوف).
     */
    public function scopeWithExistingRelations($query)
    {
        return $query->whereHas('user')->whereHas('schoolClass');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }

    public function scopeForUser($query, $userId)
    {
        return $query->where('user_id', $userId);
    }

    public function scopeForClass($query, $classId)
    {
        return $query->where('class_id', $classId);
    }

    public function scopeSearch($query, $search)
    {
        if (!$search) {
            return $query;
        }

        return $query->whereHas('user', function ($q) use ($search) {
            $q->where('name', 'like', '%' . $search . '%')
              ->orWhere('email', 'like', '%' . $search . '%')
              ->orWhere('phone', 'like', '%' . $search . '%');
        })->orWhereHas('schoolClass', function ($q) use ($search) {
            $q->where('name', 'like', '%' . $search . '%');
        });
    }
}
