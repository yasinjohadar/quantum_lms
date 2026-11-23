{{--
    أجزاء عرض تفاصيل الرفض/الإيقاف.
    المتغيرات: $ce (ClassEnrollment مرفوض)، $part: reason | basis | when | by
--}}
@php
    $rjReasonKey = $ce->rejection_reason ?? 'none';
    $rjIcons = [
        'class_subscription_expired' => 'bi-calendar-x',
        'student_subscription_expired' => 'bi-person-x',
        'admin_rejected' => 'bi-shield-x',
        'unknown' => 'bi-question-circle',
        'none' => 'bi-question-circle',
    ];
@endphp

@switch($part)
    @case('reason')
        <span class="rj-reason rj-reason--{{ $rjReasonKey }}">
            <i class="bi {{ $rjIcons[$rjReasonKey] ?? 'bi-question-circle' }}"></i>
            {{ $ce->rejection_reason_label ?? 'بدون سبب مسجّل' }}
        </span>
        @break

    @case('basis')
        @if ($ce->rejection_expired_on)
            <span class="rj-basis" title="التاريخ الذي انتهى فتم الإيقاف بناءً عليه">
                <span class="rj-basis__date"><i class="bi bi-calendar2-x"></i>{{ $ce->rejection_expired_on->format('Y-m-d') }}</span>
                <span class="rj-basis__src">{{ $ce->rejection_basis_label }}</span>
                @if ($ce->rejection_reason === \App\Models\ClassEnrollment::REJECTION_STUDENT_EXPIRED)
                    {{-- مقارنة مع تاريخ الصف الحالي حتى يتضح أن تاريخ الطالب هو سبب الإيقاف وليس الصف --}}
                    <span class="rj-basis__src">
                        تاريخ الصف الحالي:
                        <strong dir="ltr">{{ $ce->schoolClass?->subscription_ends_at?->format('Y-m-d') ?? 'بدون تاريخ' }}</strong>
                    </span>
                @endif
            </span>
        @else
            <span class="rj-basis rj-basis--none">
                <span class="rj-basis__date">لا يوجد</span>
                <span class="rj-basis__src">
                    {{ $ce->rejection_reason === \App\Models\ClassEnrollment::REJECTION_ADMIN ? 'رفض يدوي — غير مرتبط بتاريخ' : 'التاريخ غير مسجّل' }}
                </span>
            </span>
        @endif
        @break

    @case('when')
        @if ($ce->rejected_at)
            <div class="rj-when">
                <div class="rj-when__date">{{ $ce->rejected_at->format('Y-m-d') }}</div>
                <div class="rj-when__time">{{ $ce->rejected_at->format('H:i') }}</div>
            </div>
        @else
            <span class="text-muted">—</span>
        @endif
        @break

    @case('by')
        @if ($ce->rejected_by)
            <span class="rj-strip__value"><i class="bi bi-person-badge text-primary me-1"></i>{{ $ce->rejected_by_label }}</span>
        @else
            <span class="text-muted"><i class="bi bi-cpu me-1"></i>{{ $ce->rejected_by_label }}</span>
        @endif
        @break
@endswitch
