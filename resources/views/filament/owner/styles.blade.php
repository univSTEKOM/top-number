<style>
    .owner-stack {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
    }

    .owner-grid-2 {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1.25rem;
    }

    .owner-grid-3 {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
    }

    .owner-grid-4 {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
    }

    .owner-filter-grid {
        display: grid;
        grid-template-columns: 1fr;
        gap: 1rem;
    }

    @media (min-width: 640px) {
        .owner-grid-2 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .owner-grid-4 {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
        .owner-filter-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (min-width: 1024px) {
        .owner-grid-3 {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .owner-grid-4 {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
        .owner-filter-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (min-width: 1280px) {
        .owner-filter-grid {
            grid-template-columns: repeat(6, minmax(0, 1fr));
        }
    }

    .owner-field-label {
        display: block;
        margin-bottom: 0.375rem;
        font-size: 0.8125rem;
        font-weight: 500;
        color: var(--gray-700);
    }

    .dark .owner-field-label {
        color: var(--gray-200);
    }

    .owner-preset-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin-top: 1rem;
        padding-top: 1rem;
        border-top: 1px solid var(--gray-200);
    }

    .dark .owner-preset-row {
        border-top-color: rgba(255, 255, 255, 0.1);
    }

    .owner-preset-label {
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--gray-500);
        margin-right: 0.25rem;
    }

    .dark .owner-preset-label {
        color: var(--gray-400);
    }

    .owner-kpi-card {
        background: #ffffff;
        border-radius: 0.75rem;
        padding: 1.25rem;
        box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
        border: 1px solid var(--gray-200);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .dark .owner-kpi-card {
        background: var(--gray-900);
        border-color: rgba(255, 255, 255, 0.1);
    }

    .owner-kpi-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .owner-kpi-title {
        font-size: 0.875rem;
        font-weight: 600;
        color: var(--gray-700);
    }

    .dark .owner-kpi-title {
        color: var(--gray-200);
    }

    .owner-kpi-value {
        font-size: 1.75rem;
        line-height: 2rem;
        font-weight: 700;
        color: var(--gray-950);
        font-variant-numeric: tabular-nums;
    }

    .dark .owner-kpi-value {
        color: #ffffff;
    }

    .owner-kpi-sub {
        font-size: 0.8125rem;
        color: var(--gray-500);
        line-height: 1.35;
    }

    .dark .owner-kpi-sub {
        color: var(--gray-400);
    }

    .owner-progress-track {
        width: 100%;
        height: 0.5rem;
        border-radius: 9999px;
        background: var(--gray-100);
        overflow: hidden;
    }

    .dark .owner-progress-track {
        background: rgba(255, 255, 255, 0.1);
    }

    .owner-progress-bar {
        height: 100%;
        border-radius: 9999px;
        transition: width 250ms ease;
    }

    .owner-progress-bar.is-success {
        background: var(--success-500);
    }

    .owner-progress-bar.is-warning {
        background: var(--warning-500);
    }

    .owner-progress-bar.is-info {
        background: var(--primary-500);
    }

    .owner-table-wrap {
        width: 100%;
        overflow-x: auto;
        border-radius: 0.75rem;
        border: 1px solid var(--gray-200);
    }

    .dark .owner-table-wrap {
        border-color: rgba(255, 255, 255, 0.1);
    }

    .owner-table {
        width: 100%;
        border-collapse: collapse;
        text-align: left;
        font-size: 0.875rem;
    }

    .owner-table thead tr {
        background: var(--gray-50);
        border-bottom: 1px solid var(--gray-200);
    }

    .dark .owner-table thead tr {
        background: rgba(255, 255, 255, 0.04);
        border-bottom-color: rgba(255, 255, 255, 0.1);
    }

    .owner-table th {
        padding: 0.75rem 1rem;
        font-size: 0.75rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--gray-600);
        white-space: nowrap;
    }

    .dark .owner-table th {
        color: var(--gray-300);
    }

    .owner-table td {
        padding: 0.75rem 1rem;
        color: var(--gray-800);
        vertical-align: middle;
        border-bottom: 1px solid var(--gray-100);
    }

    .dark .owner-table td {
        color: var(--gray-200);
        border-bottom-color: rgba(255, 255, 255, 0.06);
    }

    .owner-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .owner-table tbody tr:hover td {
        background: var(--gray-50);
    }

    .dark .owner-table tbody tr:hover td {
        background: rgba(255, 255, 255, 0.03);
    }

    .owner-num {
        text-align: right !important;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .owner-strong {
        font-weight: 600;
        color: var(--gray-950);
    }

    .dark .owner-strong {
        color: #ffffff;
    }

    .owner-muted {
        font-size: 0.75rem;
        color: var(--gray-500);
    }

    .dark .owner-muted {
        color: var(--gray-400);
    }

    .owner-mono {
        font-family: var(--default-mono-font-family), ui-monospace, monospace;
        font-size: 0.75rem;
    }

    .owner-empty {
        padding: 2rem 1rem !important;
        text-align: center;
        color: var(--gray-500);
    }

    .dark .owner-empty {
        color: var(--gray-400);
    }

    .owner-inline-progress {
        display: inline-flex;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
        min-width: 7.5rem;
    }

    .owner-inline-track {
        width: 3.5rem;
        height: 0.375rem;
        border-radius: 9999px;
        background: var(--gray-200);
        overflow: hidden;
    }

    .dark .owner-inline-track {
        background: rgba(255, 255, 255, 0.12);
    }

    .owner-pill-success {
        color: var(--success-600);
        font-weight: 600;
    }

    .dark .owner-pill-success {
        color: var(--success-400);
    }

    .owner-pill-danger {
        color: var(--danger-600);
        font-weight: 600;
    }

    .dark .owner-pill-danger {
        color: var(--danger-400);
    }

    .owner-pill-warning {
        color: var(--warning-600);
        font-weight: 600;
    }

    .dark .owner-pill-warning {
        color: var(--warning-400);
    }

    /* Owner panel foundation. Dashboard surfaces are scoped to its body class. */
    .fi-panel-owner {
        --owner-bg: #f1f1fb;
        --owner-surface: #fff;
        --owner-surface-alt: #f6f5ff;
        --owner-text: #191641;
        --owner-muted: #555977;
        --owner-border: #d9d8ef;
        --owner-accent: #6246f5;
        --owner-shadow: 0 12px 32px rgba(35, 28, 96, .08);
    }
    .dark .fi-panel-owner {
        --owner-bg: #101033;
        --owner-surface: #201d52;
        --owner-surface-alt: #292565;
        --owner-text: #f8fafc;
        --owner-muted: #c5c7e2;
        --owner-border: rgba(166, 158, 239, .3);
        --owner-accent: #a99aff;
        --owner-shadow: 0 16px 35px rgba(4, 4, 35, .24);
    }
    .fi-panel-owner .fi-sidebar {
        border-inline-end: 1px solid var(--owner-border);
        background: linear-gradient(165deg, var(--owner-surface), var(--owner-bg));
    }
    .fi-panel-owner .fi-sidebar-header,
    .fi-panel-owner .fi-topbar nav { background: var(--owner-surface); }
    .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: linear-gradient(135deg, #397bff, #6246f5);
        box-shadow: 0 5px 18px rgba(98, 70, 245, .3);
    }
    .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-label,
    .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn .fi-sidebar-item-icon { color: #fff; }
    .fi-panel-owner .fi-sidebar-item-btn { border-radius: 10px; transition: background 160ms ease, transform 160ms ease; }
    .fi-panel-owner .fi-sidebar-item-btn:hover { transform: translateX(2px); }
    .fi-panel-owner :focus-visible { outline: 3px solid #ffb52e; outline-offset: 3px; }
    .fi-panel-owner { background: var(--owner-bg); }
    .fi-panel-owner .fi-main-ctn {
        background: radial-gradient(ellipse at 90% 8%, rgba(98, 70, 245, .16), transparent 42%), var(--owner-bg);
    }
    .owner-dashboard .fi-main { max-width: 100%; }
    .owner-dashboard .fi-page { min-width: 0; }
    .owner-dashboard .fi-wi-stats-overview-stat,
    .owner-dashboard .fi-section {
        background: var(--owner-surface);
        border: 1px solid var(--owner-border);
        border-radius: 16px;
        box-shadow: var(--owner-shadow);
    }
    .owner-dashboard .fi-wi-stats-overview-stat {
        background: linear-gradient(145deg, var(--owner-surface-alt), var(--owner-surface));
        position: relative;
        overflow: hidden;
        transition: border-color 160ms ease, transform 160ms ease;
    }
    .owner-dashboard .fi-wi-stats-overview-stat:hover { border-color: var(--owner-accent); transform: translateY(-2px); }
    .owner-dashboard .fi-wi-stats-overview-stat-label,
    .owner-dashboard .fi-section-header-heading { color: var(--owner-text); }
    .owner-dashboard .fi-wi-stats-overview-stat-value { color: var(--owner-text); font-size: 1.9rem; font-variant-numeric: tabular-nums; }
    .owner-dashboard .fi-wi-stats-overview-stat-description,
    .owner-dashboard .fi-section-header-description { color: var(--owner-muted); }
    .owner-dashboard .fi-wi-stats-overview-stat-label-ctn svg {
        width: 2.3rem; height: 2.3rem; padding: .48rem; border-radius: 10px;
        background: linear-gradient(135deg, #397bff, #6246f5); color: white; flex: none;
    }
    .owner-dashboard .fi-wi-stats-overview-stat:nth-child(4n + 2) .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #087d72, #17a78e); }
    .owner-dashboard .fi-wi-stats-overview-stat:nth-child(4n) .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #a84a11, #d97016); }
    .owner-dashboard .owner-kpi-card { background: var(--owner-surface-alt); border-color: var(--owner-border); box-shadow: none; border-radius: 12px; padding: 1rem; }
    .owner-dashboard .owner-kpi-title, .owner-dashboard .owner-kpi-value, .owner-dashboard .owner-strong { color: var(--owner-text); }
    .owner-dashboard .owner-kpi-sub, .owner-dashboard .owner-muted { color: var(--owner-muted); }
    .owner-dashboard .owner-channel-list { display: grid; gap: .75rem; }
    .owner-dashboard .owner-table-wrap { border-color: var(--owner-border); }
    .owner-dashboard .owner-table thead tr { background: var(--owner-surface-alt); border-color: var(--owner-border); }
    .owner-dashboard .owner-table th { color: var(--owner-muted); }
    .owner-dashboard .owner-table td { color: var(--owner-text); border-color: var(--owner-border); }
    .owner-dashboard .owner-table tbody tr:hover td { background: var(--owner-surface-alt); }
    .owner-dashboard .owner-table .owner-muted { color: var(--owner-muted); }
    .owner-dashboard .owner-progress-track, .owner-dashboard .owner-inline-track { background: rgba(119, 112, 194, .3); }
    .owner-dashboard .owner-progress-bar.is-info { background: #397bff; }
    .owner-dashboard .owner-progress-bar.is-warning { background: #e99a16; }
    .owner-dashboard .owner-progress-bar.is-success { background: #20b58b; }
    .owner-dashboard .fi-wi-chart-text-color { color: var(--owner-muted); }
    .owner-dashboard .fi-wi-chart-grid-color { color: var(--owner-border); }
    .owner-dashboard .fi-wi-chart-tooltip-bg-color { color: var(--owner-surface-alt); }
    .owner-dashboard .fi-wi-chart-tooltip-text-color { color: var(--owner-text); }
    .owner-dashboard .fi-wi-chart-tooltip-border-color { color: var(--owner-border); }
    .owner-hero {
        min-height: 160px; position: relative; overflow: hidden; display: flex; align-items: center;
        padding: 24px 32px; border: 1px solid rgba(166, 158, 239, .45); border-radius: 18px;
        color: #fff; background: radial-gradient(ellipse at 75% 110%, rgba(255, 138, 25, .4), transparent 27%),
            radial-gradient(ellipse at 85% 0%, rgba(94, 130, 255, .45), transparent 37%),
            linear-gradient(115deg, #171544, #292080 55%, #5035d9);
        box-shadow: var(--owner-shadow);
    }
    .owner-hero::after { content: ''; position: absolute; width: 55%; height: 170px; right: -5%; bottom: -130px; border-radius: 50%; border-top: 3px solid rgba(255, 181, 46, .7); box-shadow: 0 -18px 40px rgba(98, 70, 245, .65); transform: rotate(-10deg); pointer-events: none; }
    .owner-hero-copy { position: relative; z-index: 1; max-width: 650px; }
    .owner-hero-eyebrow { font-size: .75rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: #d4d3ff; }
    .owner-hero h2 { margin: .25rem 0 .35rem; font-size: clamp(1.5rem, 3vw, 2.15rem); line-height: 1.15; font-weight: 800; color: white; }
    .owner-hero-copy > p:last-child { font-size: .875rem; line-height: 1.5; color: #eeedff; max-width: 43rem; }
    .owner-hero-art { position: absolute; right: 10%; bottom: 22px; width: 130px; height: 92px; border: 2px solid #a9bbff; border-radius: 14px; background: linear-gradient(145deg, rgba(115, 91, 255, .8), rgba(42, 43, 133, .8)); transform: skewY(-7deg); box-shadow: 0 0 32px rgba(84, 126, 255, .45); }
    .owner-hero-chart { position: absolute; inset: 25px 20px 14px; display: flex; align-items: end; gap: 8px; border-bottom: 1px solid #c5c7e2; }
    .owner-hero-chart i { flex: 1; border-radius: 3px 3px 0 0; background: linear-gradient(#ffcc68, #ff8a19); }
    .owner-hero-chart i:nth-child(1) { height: 25%; }.owner-hero-chart i:nth-child(2) { height: 45%; }.owner-hero-chart i:nth-child(3) { height: 72%; }.owner-hero-chart i:nth-child(4) { height: 100%; }
    @media (max-width: 900px) { .owner-hero-art { opacity: .25; right: 4%; } }
    @media (max-width: 640px) { .owner-hero { padding: 20px; min-height: 150px; } .owner-hero-art { display: none; } }
    @media (prefers-reduced-motion: reduce) { .fi-panel-owner .fi-sidebar-item-btn, .owner-dashboard .fi-wi-stats-overview-stat, .owner-dashboard .owner-progress-bar { transition: none; } .owner-dashboard .fi-wi-stats-overview-stat:hover, .fi-panel-owner .fi-sidebar-item-btn:hover { transform: none; } }


    /* Refinement based on the authenticated 1366px and mobile baseline. */
    .fi-panel-owner .fi-topbar { background: var(--owner-surface); border-bottom: 1px solid var(--owner-border); }
    .fi-panel-owner .fi-sidebar-nav { gap: 1.15rem; padding: 1.25rem 1rem; }
    .fi-panel-owner .fi-sidebar-nav-groups { gap: 1.15rem; }
    .fi-panel-owner .fi-sidebar-group-label { color: var(--owner-muted); }
    .fi-panel-owner .fi-sidebar-item-icon { color: var(--owner-muted); }
    .owner-dashboard .fi-main { padding-top: 1.2rem; padding-bottom: 2rem; }
    .owner-dashboard .fi-page-header { margin-bottom: 0; }
    .owner-dashboard .fi-page-header-main-ctn { padding-block: 0; gap: 1rem; }
    .owner-dashboard .fi-wi-stats-overview .fi-section { background: transparent; border: 0; box-shadow: none; }
    .owner-dashboard .fi-wi-stats-overview-stat { padding: 14px 16px; }
    .owner-dashboard .fi-wi-stats-overview-stat-content { gap: 5px; }
    .owner-dashboard .fi-wi-stats-overview-stat-label-ctn { min-height: 32px; }
    .owner-dashboard .fi-wi-stats-overview-stat-label-ctn svg { width: 2rem; height: 2rem; padding: .4rem; }
    .owner-dashboard .fi-wi-stats-overview-stat-value { font-size: 1.75rem; line-height: 1.1; overflow-wrap: anywhere; }
    .owner-dashboard .fi-wi-stats-overview-stat-description { font-size: .78rem; line-height: 1.35; }
    .owner-dashboard .owner-stat-primary { border-color: rgba(121, 111, 223, .5); }
    .owner-dashboard .owner-stat-secondary { box-shadow: none; }
    .owner-dashboard .owner-stat-secondary .fi-wi-stats-overview-stat-value { font-size: 1.45rem; }
    .owner-dashboard .owner-stat-teal .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #087d72, #17a78e); }
    .owner-dashboard .owner-stat-blue .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #2868d9, #4d75f5); }
    .owner-dashboard .owner-stat-amber .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #b85516, #df811d); }
    .owner-dashboard .owner-stat-danger .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #a93255, #d95372); }
    .owner-dashboard .owner-stat-violet .fi-wi-stats-overview-stat-label-ctn svg { background: linear-gradient(135deg, #6947da, #8a59ee); }
    .owner-dashboard .owner-hero { min-height: 140px; padding: 20px 28px; }
    .owner-dashboard .owner-channel-list { gap: .5rem; }
    .owner-dashboard .owner-channel-list .owner-kpi-card { gap: .4rem; padding: .75rem; }
    .owner-dashboard .owner-channel-list .owner-kpi-value { font-size: 1.35rem; line-height: 1.3; }
    .owner-dashboard .owner-channel-details { margin-top: .25rem; }
    .owner-dashboard .owner-channel-details summary { color: var(--owner-accent); cursor: pointer; font-weight: 600; padding: .25rem 0; }
    .owner-dashboard .owner-table td, .owner-dashboard .owner-table th { padding: .65rem .8rem; }
    .owner-dashboard .owner-table .fi-badge, .owner-dashboard .owner-channel-list .fi-badge { max-width: none; }
    .owner-dashboard .owner-table .fi-badge-label, .owner-dashboard .owner-channel-list .fi-badge-label { overflow: visible; text-overflow: clip; white-space: nowrap; }
    .owner-dashboard .owner-table-wrap:focus-visible { outline: 3px solid #ffb52e; outline-offset: 2px; }
    .dark .owner-dashboard .fi-wi-chart-text-color { color: #e1e2f8; }
    .dark .owner-dashboard .fi-wi-chart-grid-color { color: rgba(197, 199, 226, .26); }
    @media (max-width: 640px) {
        .owner-dashboard .fi-main { padding-top: 1rem; }
        .owner-dashboard .owner-hero { padding: 18px 20px; min-height: 135px; }
    }

</style>

@include('filament.owner.dashboard-polish')
@include('filament.owner.fidelity')
