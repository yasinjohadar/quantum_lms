{{-- سويتش تفعيل/إخفاء الدرس مباشرة — لمن يملك lesson-toggle-status، وليس للنسخ المرتبطة --}}
@can('lesson-toggle-status')
    @if(!$lesson->isSyncMirror())
        <div class="form-check form-switch mb-0 me-1 lesson-status-switch"
             title="{{ $lesson->is_active ? 'الدرس ظاهر للطلاب — اضغط للإخفاء' : 'الدرس مخفي — اضغط للتفعيل' }}">
            <input type="checkbox"
                   class="form-check-input lesson-toggle-status-switch"
                   role="switch"
                   id="lessonStatusSwitch{{ $lesson->id }}_{{ $lesson->unit_id ?? 's'.$lesson->section_id }}"
                   data-lesson-id="{{ $lesson->id }}"
                   data-url="{{ route('admin.lessons.toggle-status', $lesson) }}"
                   aria-label="تفعيل الدرس {{ $lesson->title }}"
                   @checked($lesson->is_active)>
        </div>
    @endif
@endcan
