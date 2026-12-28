<style>
/* High-fidelity Owner dashboard layer; existing Filament controls remain interactive. */
.fi-panel-owner { --topbar-height: 3rem; }
.fi-panel-owner .fi-topbar { min-height: var(--topbar-height); }
.dark .fi-panel-owner .fi-topbar {
    background: linear-gradient(100deg, #151344 0%, #211b72 52%, #3024a7 100%);
    border-bottom-color: rgba(167, 157, 248, .4);
}
.dark .fi-panel-owner .fi-sidebar {
    background: radial-gradient(ellipse at 10% 100%, rgba(80, 49, 238, .48), transparent 45%), linear-gradient(165deg, #11103f, #17135d 75%, #22158b);
    border-color: rgba(167,157,248,.25);
}
.fi-panel-owner .fi-sidebar-nav { padding: 1rem 1.2rem; }
.fi-panel-owner .fi-sidebar-header-logo-ctn { order: 0; min-width: 0; }
.fi-panel-owner .fi-sidebar-close-collapse-sidebar-btn { order: 1; }
.fi-panel-owner .fi-sidebar-item-label { white-space: normal; overflow: visible; text-overflow: clip; line-height: 1.3; }
.fi-panel-owner .fi-sidebar-nav-groups { gap: 1rem; }
.fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
    background: #e5eaff;
    border: 0;
    box-shadow: none;
}
.dark .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
    background: #373078;
}
.fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label,
.fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-icon,
.dark .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label,
.dark .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-icon {
    color: #263e9e;
}
.dark .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-label,
.dark .fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-icon {
    color: #fff;
}
.fi-panel-owner .fi-sidebar-item.fi-active > .fi-sidebar-item-btn > .fi-sidebar-item-icon {
    flex: 0 0 1.5rem;
    width: 1.5rem;
    height: 1.5rem;
    max-width: none;
    background: transparent;
    border: 0;
    box-shadow: none;
}
.dark .fi-panel-owner .fi-main-ctn {
    background: url('{{ asset('images/owner-flow.svg') }}') bottom right / 100% 380px no-repeat,
      radial-gradient(ellipse at 90% 0%, rgba(63,54,218,.35), transparent 39%),
      radial-gradient(ellipse at 70% 100%, rgba(80,49,240,.28), transparent 45%),
      linear-gradient(150deg, #101044, #17135d 60%, #1c176c);
}
.fi-panel-owner .fi-ta-ctn,
.fi-panel-owner .fi-ta-filters-before-content-ctn,
.fi-panel-owner .fi-ta-filters-after-content-ctn {
    background: var(--owner-surface);
    box-shadow: var(--owner-shadow);
}
.fi-panel-owner .fi-ta-table thead,
.fi-panel-owner .fi-ta-content-header,
.fi-panel-owner .fi-ta-row.fi-ta-group-header-row > td {
    background: var(--owner-surface-alt);
}
.fi-panel-owner .fi-ta-row.fi-striped,
.fi-panel-owner .fi-ta-row.fi-selected,
.fi-panel-owner .fi-ta-row.fi-clickable:hover {
    background: var(--owner-surface-alt);
}
.owner-dashboard .fi-main { padding: 14px 24px 32px; }
.owner-dashboard .fi-page-header-main-ctn > .fi-header {
    position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden;
    clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0;
}
.owner-dashboard .fi-page-header-main-ctn, .owner-dashboard .fi-page-content { gap: 14px; }
.owner-dashboard .fi-grid-col, .owner-dashboard .fi-sc-component, .owner-dashboard .fi-wi,
.owner-dashboard .fi-section, .owner-dashboard .owner-grid-2 { min-width: 0; }
.owner-dashboard .fi-sc-has-gap { gap: 14px; }
.owner-dashboard .owner-hero { min-height: 120px; padding: 12px 24px 12px 34px; }
.dark .owner-dashboard .owner-hero {
    border: 0; border-radius: 0; box-shadow: none;
    background: radial-gradient(ellipse at 72% 55%, rgba(76,58,231,.36), transparent 42%);
}
.owner-dashboard .owner-hero-copy::before {
    content: ''; position: absolute; left: -24px; top: 27px; height: 46px; width: 5px;
    border-radius: 5px; transform: skew(-13deg); background: linear-gradient(#ffc45c, #ff7917);
}
.owner-dashboard .owner-hero h2 { font-size: clamp(1.65rem, 2.5vw, 2.1rem); }
.owner-dashboard .owner-hero::after { right: 4%; bottom: -130px; }
.owner-dashboard .owner-hero-art {
    right: 15%; bottom: 18px; width: 145px; height: 84px; border: 0; background: none; box-shadow: none; transform: none;
}
.owner-hero-back {
    position: absolute; left: 0; top: 0; width: 94px; height: 72px; padding: 14px 12px;
    border: 2px solid #9cb8ff; border-radius: 12px; transform: skewY(-12deg);
    background: linear-gradient(145deg, rgba(111,149,255,.8), rgba(68,48,205,.65)); box-shadow: 0 0 25px rgba(66,114,255,.38);
}
.owner-hero-back i { display: block; height: 4px; margin-bottom: 6px; border-radius: 3px; background: rgba(214,226,255,.72); }
.owner-hero-back i:nth-child(2) { width: 68%; }.owner-hero-back i:nth-child(3) { width: 43%; }
.owner-dashboard .owner-hero-chart {
    inset: auto 0 0 auto; width: 110px; height: 63px; padding: 13px 14px 9px; border: 2px solid #bdc4ff;
    border-radius: 11px; background: linear-gradient(150deg, #625df3, #3c299e); transform: skewY(-7deg); box-shadow: 0 6px 18px rgba(10,9,61,.25);
}
.owner-hero-chart span { position: absolute; inset: 14px 9px 12px auto; width: 25px; border-top: 2px solid #dce8ff; transform: rotate(-35deg); }
.owner-dashboard .owner-context { min-height: 46px; margin-top: 4px; padding: 8px 16px; }
.dark .owner-dashboard .owner-context { background: rgba(40,31,132,.75); border-color: rgba(171,159,245,.38); }
.owner-dashboard .fi-wi-stats-overview .fi-section-header {
    position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden;
    clip:rect(0,0,0,0); white-space:nowrap; border:0;
}
.owner-dashboard .fi-wi-stats-overview-stat { padding: 13px 16px; }
.dark .owner-dashboard .owner-stat-primary.owner-stat-violet { background: linear-gradient(135deg,#5530c6,#3c2399 50%,#292073); }
.dark .owner-dashboard .owner-stat-primary.owner-stat-teal { background: linear-gradient(135deg,#285c86,#243d79 50%,#24266d); }
.dark .owner-dashboard .owner-stat-primary.owner-stat-blue { background: linear-gradient(135deg,#3d43b6,#2d3294 50%,#25216e); }
.dark .owner-dashboard .owner-stat-primary.owner-stat-amber { background: linear-gradient(135deg,#75425d,#50317b 50%,#35236d); }
.owner-dashboard .owner-stat-primary { border-color: rgba(191,180,255,.55); }
.owner-dashboard .owner-stat-primary::after {
    content:''; position:absolute; right:-18px; bottom:-28px; width:100px; height:100px; opacity:.18; pointer-events:none;
    background: radial-gradient(circle at 35% 35%, #aabfff 0 14%, transparent 15%), radial-gradient(circle at 67% 57%, #8f82ff 0 30%, transparent 31%);
}
.owner-dashboard .owner-stat-secondary .fi-wi-stats-overview-stat-content { grid-template-columns: minmax(0,1fr) auto; column-gap: 8px; align-items:center; }
.owner-dashboard .owner-stat-secondary .fi-wi-stats-overview-stat-label-ctn { grid-column:1; }
.owner-dashboard .owner-stat-secondary .fi-wi-stats-overview-stat-value { grid-column:2; grid-row:1; }
.owner-dashboard .owner-stat-secondary .fi-wi-stats-overview-stat-description { grid-column:1 / -1; }
.owner-dashboard .fi-wi-chart .fi-section-header, .owner-dashboard .owner-channel-widget .fi-section-header { padding: 12px 16px; }
.owner-dashboard .fi-wi-chart .fi-section-content, .owner-dashboard .owner-channel-widget .fi-section-content { padding: 12px 16px; }
.owner-dashboard .fi-wi-chart .fi-section-header-description, .owner-dashboard .owner-channel-widget .fi-section-header-description { font-size: .75rem; line-height: 1.35; }
.owner-channel-row { border: 1px solid var(--owner-border); border-radius: 10px; background: var(--owner-surface-alt); }
.owner-channel-summary { display:flex; align-items:center; gap:8px; padding:8px 10px; cursor:pointer; list-style:none; }
.owner-channel-summary::-webkit-details-marker { display:none; }
.owner-channel-copy { display:grid; gap:5px; flex:1; min-width:0; }
.owner-channel-copy .owner-progress-track { display:block; }
.owner-channel-line { display:flex; flex-wrap:wrap; justify-content:space-between; gap:4px 8px; color:var(--owner-text); font-size:.75rem; font-variant-numeric:tabular-nums; }
.owner-channel-expanded { padding:0 12px 10px 46px; }
.owner-channel-chevron { color:var(--owner-muted); font-size:.75rem; }
.owner-dashboard .owner-channel-result { display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:.75rem; color:var(--owner-muted); font-variant-numeric:tabular-nums; }
.owner-dashboard .owner-channel-result strong { color:var(--owner-text); }
.owner-dashboard .owner-channel-list .owner-kpi-card { gap:.25rem; padding:.55rem .7rem; }
.owner-dashboard .owner-channel-details summary { padding: 0; font-size:.75rem; }
.owner-dashboard .owner-channel-icon { width:28px; height:28px; }
.owner-dashboard .owner-progress-track { height:.35rem; }
.dark .owner-dashboard .fi-wi-chart > .fi-section, .dark .owner-dashboard .owner-channel-list .owner-kpi-card { box-shadow: inset 0 1px rgba(255,255,255,.06); }
.owner-dashboard .fi-wi-chart > .fi-section, .owner-dashboard .owner-channel-widget > .fi-section { height: 100%; }
.owner-dashboard .owner-table th, .owner-dashboard .owner-table td { padding: .5rem .65rem; }
.owner-dashboard .owner-table-hint { margin: 0 0 8px; color: var(--owner-muted); font-size: .75rem; line-height: 1.3; }
@media (min-width: 1536px) {
    .owner-dashboard .owner-grid-2 { grid-template-columns: 1fr; gap: 14px; }
}
@media (max-width: 767px) {
    .owner-dashboard .fi-main { padding: 12px 16px 24px; }
    .owner-dashboard .owner-hero { padding: 16px 18px 16px 30px; }
    .owner-dashboard .owner-hero-copy::before { left:-17px; top:24px; }
    .owner-dashboard .owner-hero-art, .owner-dashboard .owner-hero::after { display:none; }
    .owner-dashboard .fi-sc-has-gap { gap: 12px; }
}
</style>
