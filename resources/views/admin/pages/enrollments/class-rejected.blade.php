@extends('admin.layouts.master')

@section('page-title')
    الطلاب المرفوضون من الصفوف
@stop

@push('styles')
    @include('admin.pages.enrollments.partials.enrollments-index-styles')
    <style>
        .rejected-reason { display: inline-flex; align-items: center; gap: .35rem; font-size: .78rem; font-weight: 600; padding: .2rem .6rem; border-radius: 999px; white-space: nowrap; }
        .rejected-reason--class_subscription_expired { background: rgba(245, 158, 11, .14); color: #b45309; }
        .rejected-reason--student_subscription_expired { background: rgba(59, 130, 246, .14); color: #1d4ed8; }
        .rejected-reason--admin_rejected { background: rgba(220, 53, 69, .12); color: #dc3545; }
        .rejected-reason--unknown, .rejected-reason--none { background: rgba(100, 116, 139, .15); color: #64748b; }
        [data-theme-mode="dark"] .rejected-reason--class_subscription_expired, [data-bs-theme="dark"] .rejected-reason--class_subscription_expired { color: #fcd34d; }
        [data-theme-mode="dark"] .rejected-reason--student_subscription_expired, [data-bs-theme="dark"] .rejected-reason--student_subscription_expired { color: #93c5fd; }
        [data-theme-mode="dark"] .rejected-reason--admin_rejected, [data-bs-theme="dark"] .rejected-reason--admin_rejected { color: #fca5a5; }
        .rejected-stat-link { text-decoration: none; color: inherit; display: block; }
        .rejected-stat-link.is-active .enrollments-stat-card { outline: 2px solid var(--primary-color, #3b82f6); }
        .rejected-current-classes .badge { font-weight: 500; }
    </style>
@endpush

@section('content')
@php
    $reasonIcons = [
        'class_subscription_expired' => 'bi-calendar-x',
        'student_subscription_expired' => 'bi-person-x',
        'admin_rejected' => 'bi-shield-x',
        'unknown' => 'bi-question-circle',
    ];
    $canRelink = auth()->user()?->can('enrollment-create');
@endphp
<div class="main-content app-content enrollments-index-page">
    <div class="container-fluid">

        <div class="enrollments-index-hero my-4">
            <div class="enrollments-index-hero__icon" style="color: #dc3545; background: rgba(220, 53, 69, 0.12);">
                <i class="bi bi-person-x"></i>
            </div>
            <div class="enrollments-index-hero__content">
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-2 small">
                        <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">الرئيسية</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('admin.enrollments.index') }}">الانضمامات</a></li>
                        <li class="breadcrumb-item active" aria-current="page">الطلاب المرفوضون</li>
                    </ol>
                </nav>
                <h4 class="enrollments-index-hero__title">الطلاب المرفوضون من الصفوف</h4>
                <p class="enrollments-index-hero__subtitle">سبب الرفض ووقته ومن قام به، مع إعادة الربط بنفس الصف أو صفوف أخرى</p>
            </div>
            <div class="enrollments-index-stat-mini">
                <span class="enrollments-index-stat-mini__value" style="color: #dc3545;">{{ number_format($totalRejected) }}</span>
                <span class="enrollments-index-stat-mini__label">انضمام مرفوض</span>
            </div>
            <div class="enrollments-index-hero__actions">
                <a href="{{ route('admin.enrollments.class-pending') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-hourglass-split me-1"></i> طلبات الصف المعلقة
                </a>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="bi bi-check-circle me-2"></i>{{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle me-2"></i>{{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="bi bi-exclamation-triangle me-2"></i>{{ $errors->first() }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
            </div>
        @endif

        {{-- عدد المرفوضين حسب السبب (اضغط للتصفية) --}}
        <div class="enrollments-stats-row">
            @foreach ($reasons as $key => $label)
                <a href="{{ request()->fullUrlWithQuery(['reason' => request('reason') === $key ? null : $key, 'page' => null]) }}"
                   class="rejected-stat-link {{ request('reason') === $key ? 'is-active' : '' }}">
                    <div class="enrollments-stat-card">
                        <div class="enrollments-stat-card__label">
                            <i class="bi {{ $reasonIcons[$key] }} me-1"></i>{{ $label }}
                        </div>
                        <div class="enrollments-stat-card__value">{{ number_format($reasonCounts[$key] ?? 0) }}</div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="enrollments-index-card">
            <div class="enrollments-index-card__header">
                <div class="d-flex align-items-center gap-2">
                    <span class="enrollments-index-card__header-icon"><i class="bi bi-funnel"></i></span>
                    تصفية وبحث
                </div>
            </div>
            <div class="enrollments-index-card__body">
                <form method="GET" action="{{ route('admin.enrollments.class-rejected') }}" class="enrollments-index-filters">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-6 col-lg-3">
                            <label class="form-label">بحث</label>
                            <input type="text" name="search" class="form-control" placeholder="الاسم أو البريد أو الهاتف" value="{{ request('search') }}">
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <label class="form-label">الصف</label>
                            <select name="class_id" class="form-select">
                                <option value="">كل الصفوف</option>
                                @foreach ($classes as $class)
                                    <option value="{{ $class->id }}" @selected(request('class_id') == $class->id)>{{ $class->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-lg-2">
                            <label class="form-label">السبب</label>
                            <select name="reason" class="form-select">
                                <option value="">كل الأسباب</option>
                                @foreach ($reasons as $key => $label)
                                    <option value="{{ $key }}" @selected(request('reason') === $key)>{{ $label }}</option>
                                @endforeach
                                <option value="none" @selected(request('reason') === 'none')>بدون سبب مسجّل</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <label class="form-label">تم الرفض بواسطة</label>
                            <select name="rejected_by" class="form-select">
                                <option value="">الكل</option>
                                <option value="system" @selected(request('rejected_by') === 'system')>النظام (تلقائي)</option>
                                @foreach ($rejectors as $rejector)
                                    <option value="{{ $rejector->id }}" @selected(request('rejected_by') == $rejector->id)>{{ $rejector->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-4 col-lg-1">
                            <label class="form-label">من</label>
                            <input type="date" name="from" class="form-control" value="{{ request('from') }}">
                        </div>
                        <div class="col-6 col-md-4 col-lg-1">
                            <label class="form-label">إلى</label>
                            <input type="date" name="to" class="form-control" value="{{ request('to') }}">
                        </div>
                        <div class="col-6 col-lg-1 d-flex flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button>
                            <a href="{{ route('admin.enrollments.class-rejected') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg"></i></a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="enrollments-index-card">
            <div class="enrollments-index-card__header">
                <div class="d-flex align-items-center gap-2">
                    <span class="enrollments-index-card__header-icon"><i class="bi bi-table"></i></span>
                    الانضمامات المرفوضة
                    <span class="badge bg-danger-transparent text-danger">{{ number_format($rejections->total()) }}</span>
                </div>
                @if ($canRelink && $rejections->count() > 0)
                    <button type="button" class="btn btn-success btn-sm" id="bulk-relink-btn" disabled
                            data-bs-toggle="modal" data-bs-target="#bulkRelinkModal">
                        <i class="bi bi-arrow-repeat me-1"></i> إعادة ربط المحدد بنفس الصف
                        (<span id="bulk-relink-count">0</span>)
                    </button>
                @endif
            </div>
            <div class="enrollments-index-card__body p-0">
                @if ($rejections->count() > 0)
                    <div class="enrollments-index-table-wrap mx-3 my-3">
                        <div class="table-responsive">
                            <table class="table enrollments-index-table align-middle mb-0">
                                <thead>
                                <tr>
                                    @if ($canRelink)
                                        <th style="width: 40px;" class="text-center">
                                            <input type="checkbox" id="select-all" class="form-check-input" aria-label="تحديد الكل">
                                        </th>
                                    @endif
                                    <th>الطالب</th>
                                    <th>الصف</th>
                                    <th>سبب الرفض</th>
                                    <th>وقت الرفض</th>
                                    <th>التاريخ المنتهي</th>
                                    <th>تم الرفض بواسطة</th>
                                    <th class="d-none d-xl-table-cell">صفوفه المعتمدة حالياً</th>
                                    @if ($canRelink)
                                        <th style="min-width: 120px;">إجراءات</th>
                                    @endif
                                </tr>
                                </thead>
                                <tbody>
                                @foreach ($rejections as $row)
                                    @php
                                        $reasonKey = $row->rejection_reason ?? 'none';
                                        $currentClasses = ($approvedByUser[$row->user_id] ?? collect());
                                        $initial = mb_strtoupper(mb_substr(trim($row->user->name), 0, 1));
                                    @endphp
                                    <tr>
                                        @if ($canRelink)
                                            <td class="text-center">
                                                <input type="checkbox" class="form-check-input rejected-checkbox" value="{{ $row->id }}" aria-label="تحديد">
                                            </td>
                                        @endif
                                        <td>
                                            <a href="{{ route('users.show', $row->user_id) }}" class="ui-user-cell text-decoration-none">
                                                <span class="ui-user-avatar">{{ $initial }}</span>
                                                <div class="min-width-0">
                                                    <div class="ui-user-name text-truncate">{{ $row->user->name }}</div>
                                                    <small class="text-muted d-block" dir="ltr" style="text-align: start">{{ $row->user->phone ?? $row->user->email }}</small>
                                                </div>
                                            </a>
                                        </td>
                                        <td>
                                            <span class="ui-class-pill"><i class="bi bi-building"></i> {{ $row->schoolClass->name }}</span>
                                            @if ($row->schoolClass->stage)
                                                <div class="ui-enrollment-subject-meta mt-1">{{ $row->schoolClass->stage->name }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="rejected-reason rejected-reason--{{ $reasonKey }}">
                                                <i class="bi {{ $reasonIcons[$reasonKey] ?? 'bi-question-circle' }}"></i>
                                                {{ $row->rejection_reason_label ?? 'بدون سبب مسجّل' }}
                                            </span>
                                            @if ($row->notes)
                                                <i class="bi bi-chat-left-text text-muted ms-1" data-bs-toggle="tooltip" title="{{ \Illuminate\Support\Str::limit($row->notes, 300) }}"></i>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($row->rejected_at)
                                                <div class="ui-date-cell">
                                                    {{ $row->rejected_at->format('Y-m-d') }}
                                                    <small>{{ $row->rejected_at->format('H:i') }}</small>
                                                </div>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($row->rejection_expired_on)
                                                <div class="small">
                                                    <span dir="ltr">{{ $row->rejection_expired_on->format('Y-m-d') }}</span>
                                                    <div class="text-muted">
                                                        {{ $row->rejection_reason === \App\Models\ClassEnrollment::REJECTION_CLASS_EXPIRED ? 'تاريخ الصف' : 'تاريخ الطالب' }}
                                                    </div>
                                                </div>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($row->rejected_by)
                                                <i class="bi bi-person-badge text-primary me-1"></i>{{ $row->rejected_by_label }}
                                            @else
                                                <span class="text-muted"><i class="bi bi-cpu me-1"></i>{{ $row->rejected_by_label }}</span>
                                            @endif
                                        </td>
                                        <td class="d-none d-xl-table-cell rejected-current-classes">
                                            @forelse ($currentClasses as $ce)
                                                <span class="badge bg-success-transparent text-success">{{ $ce->schoolClass?->name }}</span>
                                            @empty
                                                <span class="text-muted small">لا يوجد</span>
                                            @endforelse
                                        </td>
                                        @if ($canRelink)
                                            <td>
                                                <button type="button" class="btn btn-sm btn-outline-success relink-btn"
                                                        data-bs-toggle="modal" data-bs-target="#relinkModal"
                                                        data-action="{{ route('admin.enrollments.class-rejected.relink', $row) }}"
                                                        data-student="{{ $row->user->name }}"
                                                        data-class-id="{{ $row->class_id }}"
                                                        data-reason="{{ $row->rejection_reason_label ?? 'بدون سبب مسجّل' }}"
                                                        data-approved="{{ $currentClasses->pluck('class_id')->implode(',') }}">
                                                    <i class="bi bi-link-45deg"></i> إعادة ربط
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if ($rejections->hasPages())
                        <div class="enrollments-index-pagination">{{ $rejections->links() }}</div>
                    @endif
                @else
                    <div class="enrollments-index-empty py-5">
                        <i class="bi bi-emoji-smile"></i>
                        <p class="mb-0 fw-semibold">لا يوجد طلاب مرفوضون ضمن هذه التصفية</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@if ($canRelink)
    {{-- إعادة ربط طالب واحد: نفس الصف و/أو صفوف أخرى --}}
    <div class="modal fade" id="relinkModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content" id="relinkForm">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title"><i class="bi bi-link-45deg me-1"></i> إعادة ربط <span id="relinkStudent"></span></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-light small py-2">سبب الرفض: <strong id="relinkReason"></strong></div>

                    <label class="form-label">الصفوف <small class="text-muted">(الصف الأصلي محدد تلقائياً، ويمكن إضافة صفوف أخرى)</small></label>
                    <div class="border rounded p-2 mb-3" style="max-height: 240px; overflow-y: auto;">
                        @foreach ($classes as $class)
                            @php $ended = $class->subscription_ends_at && $class->subscription_ends_at->isPast(); @endphp
                            <div class="form-check">
                                <input class="form-check-input relink-class" type="checkbox" name="class_ids[]"
                                       value="{{ $class->id }}" id="relink-class-{{ $class->id }}">
                                <label class="form-check-label" for="relink-class-{{ $class->id }}">
                                    {{ $class->name }}
                                    <small class="text-muted">{{ $class->stage?->name }}</small>
                                    @if ($ended)
                                        <span class="badge bg-warning-transparent text-warning">انتهى اشتراك الصف {{ $class->subscription_ends_at->format('Y-m-d') }}</span>
                                    @elseif ($class->subscription_ends_at)
                                        <small class="text-muted">حتى {{ $class->subscription_ends_at->format('Y-m-d') }}</small>
                                    @endif
                                    @unless ($class->is_active)
                                        <span class="badge bg-secondary-transparent text-secondary">غير نشط</span>
                                    @endunless
                                    <span class="badge bg-success-transparent text-success d-none relink-approved-badge">معتمد حالياً</span>
                                </label>
                            </div>
                        @endforeach
                    </div>

                    <label class="form-label">تاريخ نهاية اشتراك الطالب <small class="text-muted">(اختياري — مطلوب إذا انتهى اشتراك الصف)</small></label>
                    <input type="date" name="expires_at" class="form-control mb-1" min="{{ now()->format('Y-m-d') }}">
                    <small class="text-muted d-block mb-3">إذا تُرك فارغاً يُطبَّق تاريخ نهاية الصف.</small>

                    <label class="form-label">ملاحظات (اختياري)</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="1000"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check2 me-1"></i> إعادة الربط</button>
                </div>
            </form>
        </div>
    </div>

    {{-- إعادة ربط جماعية بنفس الصف --}}
    <div class="modal fade" id="bulkRelinkModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('admin.enrollments.class-rejected.relink-multiple') }}" class="modal-content" id="bulkRelinkForm">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title"><i class="bi bi-arrow-repeat me-1"></i> إعادة ربط <span id="bulkRelinkCountLabel"></span> طالب بصفوفهم</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="إغلاق"></button>
                </div>
                <div class="modal-body">
                    <div id="bulkRelinkIds"></div>
                    <label class="form-label">تاريخ نهاية اشتراك الطلاب <small class="text-muted">(اختياري — مطلوب إذا انتهى اشتراك أحد الصفوف)</small></label>
                    <input type="date" name="expires_at" class="form-control mb-3" min="{{ now()->format('Y-m-d') }}">
                    <label class="form-label">ملاحظات (اختياري)</label>
                    <textarea name="notes" class="form-control" rows="2" maxlength="1000"></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">إلغاء</button>
                    <button type="submit" class="btn btn-success"><i class="bi bi-check2 me-1"></i> تأكيد</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        if (window.bootstrap?.Tooltip) new bootstrap.Tooltip(el);
    });

    // نافذة إعادة الربط الفردية
    document.querySelectorAll('.relink-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const form = document.getElementById('relinkForm');
            form.action = this.dataset.action;
            form.reset();
            document.getElementById('relinkStudent').textContent = this.dataset.student;
            document.getElementById('relinkReason').textContent = this.dataset.reason;

            const approved = (this.dataset.approved || '').split(',').filter(Boolean);
            const originalId = this.dataset.classId;
            form.querySelectorAll('.relink-class').forEach(function (cb) {
                const isApproved = approved.includes(cb.value);
                cb.checked = cb.value === originalId;
                cb.disabled = isApproved;
                cb.closest('.form-check').querySelector('.relink-approved-badge').classList.toggle('d-none', !isApproved);
            });
        });
    });

    // التحديد الجماعي
    const bulkBtn = document.getElementById('bulk-relink-btn');
    const checkboxes = () => Array.from(document.querySelectorAll('.rejected-checkbox'));
    const selected = () => checkboxes().filter(cb => cb.checked).map(cb => cb.value);
    const refreshBulk = () => {
        if (!bulkBtn) return;
        const count = selected().length;
        bulkBtn.disabled = count === 0;
        document.getElementById('bulk-relink-count').textContent = count;
    };
    document.getElementById('select-all')?.addEventListener('change', function () {
        checkboxes().forEach(cb => cb.checked = this.checked);
        refreshBulk();
    });
    checkboxes().forEach(cb => cb.addEventListener('change', refreshBulk));

    bulkBtn?.addEventListener('click', function () {
        const ids = selected();
        const holder = document.getElementById('bulkRelinkIds');
        holder.innerHTML = '';
        ids.forEach(function (id) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'class_enrollment_ids[]';
            input.value = id;
            holder.appendChild(input);
        });
        document.getElementById('bulkRelinkCountLabel').textContent = ids.length;
    });
});
</script>
@endpush
