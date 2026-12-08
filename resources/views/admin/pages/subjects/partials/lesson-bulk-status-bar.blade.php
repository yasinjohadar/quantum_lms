{{-- شريط التفعيل/الإخفاء الجماعي للدروس + منطق التفعيل السريع — لمن يملك lesson-toggle-status --}}
@can('lesson-toggle-status')
<div id="lessonBulkStatusBar" class="lesson-bulk-bar shadow-lg" role="region" aria-label="إجراءات جماعية على الدروس" hidden>
    <span class="fw-semibold">
        <i class="bi bi-check2-square me-1"></i>
        تم تحديد <span id="lessonBulkCount">0</span> درس
    </span>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-success" data-bulk-action="1">
            <i class="bi bi-eye me-1"></i> تفعيل المحدد
        </button>
        <button type="button" class="btn btn-sm btn-secondary" data-bulk-action="0">
            <i class="bi bi-eye-slash me-1"></i> إخفاء المحدد
        </button>
        <button type="button" class="btn btn-sm btn-outline-light" data-bulk-action="clear">إلغاء التحديد</button>
    </div>
</div>
<div id="lessonStatusToast" class="lesson-status-toast" role="status" aria-live="polite" hidden></div>

<script>
(function () {
    var bar = document.getElementById('lessonBulkStatusBar');
    var countEl = document.getElementById('lessonBulkCount');
    var toastEl = document.getElementById('lessonStatusToast');
    var bulkUrl = @json(route('admin.lessons.bulk-toggle-status'));
    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var toastTimer = null;

    function toast(message, isError) {
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', !!isError);
        toastEl.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toastEl.hidden = true; }, 3500);
    }

    function badgesHtml(lesson) {
        var html = '';
        if (!lesson.is_active) {
            html += '<span class="badge bg-secondary-transparent text-secondary ms-1">مخفي</span>';
        }
        if (lesson.review_status === 'pending_review') {
            html += '<span class="badge bg-warning text-dark ms-1"><i class="bi bi-clock-history me-1"></i> قيد المراجعة</span>';
        } else if (lesson.review_status === 'rejected') {
            html += '<span class="badge bg-danger ms-1"><i class="bi bi-x-circle me-1"></i> مرفوض</span>';
        }
        return html;
    }

    // الدرس نفسه قد يظهر أكثر من مرة في الصفحة، فنحدّث كل نسخه
    function applyLessonState(lesson) {
        document.querySelectorAll('[data-lesson-status-badges="' + lesson.id + '"]').forEach(function (el) {
            el.innerHTML = badgesHtml(lesson);
        });
        document.querySelectorAll('.lesson-toggle-status-switch[data-lesson-id="' + lesson.id + '"]').forEach(function (sw) {
            sw.checked = !!lesson.is_active;
            var wrap = sw.closest('.lesson-status-switch');
            if (wrap) {
                wrap.title = lesson.is_active ? 'الدرس ظاهر للطلاب — اضغط للإخفاء' : 'الدرس مخفي — اضغط للتفعيل';
            }
        });
    }

    async function postJson(url, payload) {
        var response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': csrf
            },
            body: JSON.stringify(payload)
        });
        var data = {};
        try { data = await response.json(); } catch (e) {}
        if (!response.ok || data.success === false) {
            throw new Error(data.message || (response.status === 403 ? 'غير مصرح لك بتغيير حالة هذا الدرس' : 'تعذّر تحديث حالة الدرس'));
        }
        return data;
    }

    function checkedBoxes() {
        return Array.prototype.slice.call(document.querySelectorAll('.lesson-bulk-check:checked'));
    }

    function selectedIds() {
        var ids = {};
        checkedBoxes().forEach(function (cb) { ids[cb.value] = true; });
        return Object.keys(ids).map(Number);
    }

    function bulkContainer(el) {
        return el.closest('.section-direct-lessons, .unit-content');
    }

    function syncSelectAll(container) {
        if (!container) return;
        var all = container.querySelector('.lesson-bulk-check-all');
        if (!all) return;
        var boxes = container.querySelectorAll('.lesson-bulk-check');
        var checked = container.querySelectorAll('.lesson-bulk-check:checked');
        all.checked = boxes.length > 0 && checked.length === boxes.length;
        all.indeterminate = checked.length > 0 && checked.length < boxes.length;
    }

    function refreshBar() {
        var count = selectedIds().length;
        countEl.textContent = count;
        bar.hidden = count === 0;
    }

    function clearSelection() {
        document.querySelectorAll('.lesson-bulk-check, .lesson-bulk-check-all').forEach(function (cb) {
            cb.checked = false;
            cb.indeterminate = false;
        });
        refreshBar();
    }

    // تفويض الأحداث على document: يعمل أيضاً بعد استبدال محتوى الوحدات جزئياً بالـ AJAX
    document.addEventListener('change', function (e) {
        var target = e.target;
        if (target.classList.contains('lesson-toggle-status-switch')) {
            toggleLesson(target);
            return;
        }
        if (target.classList.contains('lesson-bulk-check-all')) {
            var container = bulkContainer(target);
            if (container) {
                container.querySelectorAll('.lesson-bulk-check').forEach(function (cb) { cb.checked = target.checked; });
            }
            refreshBar();
        } else if (target.classList.contains('lesson-bulk-check')) {
            syncSelectAll(bulkContainer(target));
            refreshBar();
        }
    });

    // السويتش يتغيّر فوراً في الواجهة؛ إن فشل الطلب نعيده لحالته السابقة
    async function toggleLesson(sw) {
        var activate = sw.checked;
        sw.disabled = true;
        try {
            var data = await postJson(sw.dataset.url, { is_active: activate });
            applyLessonState(data.lesson);
            toast(data.message);
        } catch (err) {
            sw.checked = !activate;
            toast(err.message, true);
        } finally {
            sw.disabled = false;
        }
    }

    bar.addEventListener('click', async function (e) {
        var btn = e.target.closest('[data-bulk-action]');
        if (!btn) return;

        var action = btn.dataset.bulkAction;
        if (action === 'clear') {
            clearSelection();
            return;
        }

        var ids = selectedIds();
        if (!ids.length) return;

        var activate = action === '1';
        var question = activate
            ? 'تفعيل ' + ids.length + ' درس وإظهارها للطلاب مباشرة؟'
            : 'إخفاء ' + ids.length + ' درس عن الطلاب؟';
        if (!confirm(question)) return;

        var buttons = bar.querySelectorAll('button');
        buttons.forEach(function (b) { b.disabled = true; });
        try {
            var data = await postJson(bulkUrl, { ids: ids, is_active: activate });
            (data.lessons || []).forEach(applyLessonState);
            clearSelection();
            toast(data.message);
        } catch (err) {
            toast(err.message, true);
        } finally {
            buttons.forEach(function (b) { b.disabled = false; });
        }
    });
})();
</script>
@endcan
