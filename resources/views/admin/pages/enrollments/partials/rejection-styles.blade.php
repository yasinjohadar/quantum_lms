<style>
    /* تفاصيل الرفض/الإيقاف — مشتركة بين صفحة الطالب وصفحة المرفوضين */
    .rj-reason { display: inline-flex; align-items: center; gap: .35rem; font-size: .78rem; font-weight: 600; padding: .22rem .65rem; border-radius: 999px; white-space: nowrap; }
    .rj-reason--class_subscription_expired { background: rgba(245, 158, 11, .14); color: #b45309; }
    .rj-reason--student_subscription_expired { background: rgba(59, 130, 246, .14); color: #1d4ed8; }
    .rj-reason--admin_rejected { background: rgba(220, 53, 69, .12); color: #dc3545; }
    .rj-reason--unknown, .rj-reason--none { background: rgba(100, 116, 139, .15); color: #64748b; }

    /* التاريخ الذي بُني عليه الإيقاف */
    .rj-basis { display: inline-flex; flex-direction: column; gap: 2px; padding: .4rem .7rem; border-radius: 10px; border: 1px dashed rgba(220, 53, 69, .45); background: rgba(220, 53, 69, .06); line-height: 1.25; }
    .rj-basis__date { font-weight: 700; font-size: .95rem; color: #dc3545; direction: ltr; text-align: right; }
    .rj-basis__date i { margin-inline-end: .3rem; }
    .rj-basis__src { font-size: .72rem; color: var(--up-muted, #64748b); }
    .rj-basis--none { border-color: rgba(100, 116, 139, .35); background: transparent; }
    .rj-basis--none .rj-basis__date { color: var(--up-muted, #64748b); font-weight: 500; font-size: .82rem; }

    .rj-when { font-size: .82rem; line-height: 1.3; }
    .rj-when__date { direction: ltr; text-align: right; font-weight: 600; }
    .rj-when__time { direction: ltr; text-align: right; color: var(--up-muted, #64748b); font-size: .75rem; }

    /* شريط التفاصيل أسفل صف الطالب المرفوض في صفحة الطالب */
    .rj-strip-row td { padding-top: 0 !important; }
    tr.rj-main-row td { border-bottom: none !important; }
    tr.rj-strip-row:hover { background: transparent !important; }
    .rj-strip { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .75rem; padding: .85rem 1rem; border-radius: 12px; background: rgba(220, 53, 69, .05); border: 1px solid rgba(220, 53, 69, .18); }
    .rj-strip__item { min-width: 0; }
    .rj-strip__label { display: block; font-size: .72rem; color: var(--up-muted, #64748b); margin-bottom: .3rem; }
    .rj-strip__value { font-size: .85rem; font-weight: 600; }
    .rj-strip__explain { grid-column: 1 / -1; font-size: .8rem; color: var(--up-muted, #64748b); border-top: 1px dashed rgba(220, 53, 69, .2); padding-top: .55rem; }
    .rj-strip__explain i { color: #dc3545; margin-inline-end: .3rem; }
    .rj-ended { display: inline-flex; align-items: center; gap: .3rem; font-size: .8rem; font-weight: 600; color: #dc3545; }
    .rj-ended span { direction: ltr; }
    @media (max-width: 767.98px) { .rj-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); } }

    [data-theme-mode="dark"] .rj-reason--class_subscription_expired, [data-bs-theme="dark"] .rj-reason--class_subscription_expired { color: #fcd34d; }
    [data-theme-mode="dark"] .rj-reason--student_subscription_expired, [data-bs-theme="dark"] .rj-reason--student_subscription_expired { color: #93c5fd; }
    [data-theme-mode="dark"] .rj-reason--admin_rejected, [data-bs-theme="dark"] .rj-reason--admin_rejected,
    [data-theme-mode="dark"] .rj-basis__date, [data-bs-theme="dark"] .rj-basis__date,
    [data-theme-mode="dark"] .rj-ended, [data-bs-theme="dark"] .rj-ended { color: #fca5a5; }
    [data-theme-mode="dark"] .rj-basis--none .rj-basis__date, [data-bs-theme="dark"] .rj-basis--none .rj-basis__date { color: #94a3b8; }

    /* تاريخ الطالب / تاريخ الصف في جدول صفوف الطالب */
    .cls-date { display: inline-flex; align-items: center; gap: .35rem; font-weight: 600; font-size: .85rem; }
    .cls-date i { opacity: .6; }
    .cls-date--ended { color: #dc3545; }
    .cls-date-pill { display: inline-block; font-size: .68rem; font-weight: 600; padding: .1rem .45rem; border-radius: 999px; margin-inline-start: .3rem; vertical-align: middle; }
    .cls-date-pill--ended { background: rgba(220, 53, 69, .12); color: #dc3545; }
    .cls-date-pill--applied { background: rgba(16, 185, 129, .14); color: #047857; }
    [data-theme-mode="dark"] .cls-date--ended, [data-bs-theme="dark"] .cls-date--ended,
    [data-theme-mode="dark"] .cls-date-pill--ended, [data-bs-theme="dark"] .cls-date-pill--ended { color: #fca5a5; }
    [data-theme-mode="dark"] .cls-date-pill--applied, [data-bs-theme="dark"] .cls-date-pill--applied { color: #6ee7b7; }

    /* الإيقاف القادم */
    .next-stop { display: flex; flex-direction: column; gap: .3rem; }
    .next-stop__date { font-weight: 700; font-size: .88rem; }
    .next-stop__date small { font-weight: 500; font-size: .72rem; color: var(--up-muted, #64748b); margin-inline-start: .35rem; }
    .next-stop--soon .next-stop__date { color: #d97706; }
    .next-stop__scope { display: inline-flex; align-items: center; gap: .3rem; font-size: .72rem; font-weight: 600; padding: .15rem .5rem; border-radius: 999px; width: fit-content; }
    .next-stop__scope--student { background: rgba(59, 130, 246, .13); color: #1d4ed8; }
    .next-stop__scope--class { background: rgba(245, 158, 11, .14); color: #b45309; }
    [data-theme-mode="dark"] .next-stop__scope--student, [data-bs-theme="dark"] .next-stop__scope--student { color: #93c5fd; }
    [data-theme-mode="dark"] .next-stop__scope--class, [data-bs-theme="dark"] .next-stop__scope--class,
    [data-theme-mode="dark"] .next-stop--soon .next-stop__date, [data-bs-theme="dark"] .next-stop--soon .next-stop__date { color: #fcd34d; }
</style>
