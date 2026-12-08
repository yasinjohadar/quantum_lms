{{-- شارات حالة الدرس (مخفي / قيد المراجعة / مرفوض) — يُعاد رسمها بالـ JS بعد التفعيل السريع --}}
<span data-lesson-status-badges="{{ $lesson->id }}">
    @if(!$lesson->is_active)
        <span class="badge bg-secondary-transparent text-secondary ms-1">مخفي</span>
    @endif
    @if($lesson->review_status === 'pending_review')
        <span class="badge bg-warning text-dark ms-1"><i class="bi bi-clock-history me-1"></i> قيد المراجعة</span>
    @elseif($lesson->review_status === 'rejected')
        <span class="badge bg-danger ms-1"><i class="bi bi-x-circle me-1"></i> مرفوض</span>
    @endif
</span>
