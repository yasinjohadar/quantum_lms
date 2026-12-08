{{-- مربع تحديد الدرس للتفعيل/الإخفاء الجماعي --}}
@can('lesson-toggle-status')
    @if(!$lesson->isSyncMirror())
        <input type="checkbox"
               class="form-check-input lesson-bulk-check flex-shrink-0 me-2 mt-0"
               value="{{ $lesson->id }}"
               aria-label="تحديد الدرس {{ $lesson->title }}">
    @endif
@endcan
