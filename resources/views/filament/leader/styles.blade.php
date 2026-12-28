<style>
    .leader-grid, .leader-fields, .leader-metrics {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
        gap: 1rem;
    }
    .leader-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); }
    .leader-fields { align-items: end; }
    .leader-fields label { display: grid; gap: .375rem; font-size: .875rem; }
    .leader-fields label > span { font-weight: 600; }
    .leader-fields .leader-field-full { grid-column: 1 / -1; }
    .leader-actions { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
    .leader-list { margin-block: .5rem 1rem; }
    .leader-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: baseline;
        gap: .5rem 1rem;
        padding-block: .6rem;
        border-bottom: 1px solid color-mix(in srgb, currentColor 12%, transparent);
        overflow-wrap: anywhere;
    }
    .leader-row time, .leader-muted {
        color: var(--gray-600);
        font-size: .875rem;
    }
    .dark .leader-row time, .dark .leader-muted { color: var(--gray-300); }
    .leader-scroll { overflow-x: auto; margin-block: .5rem 0; }
    .leader-summary { width: 100%; text-align: start; font-size: .875rem; }
    .leader-summary :is(th, td) { text-align: start; padding: .55rem .65rem; white-space: nowrap; }
    .leader-summary th { border-bottom: 1px solid color-mix(in srgb, currentColor 16%, transparent); }
    .leader-metrics { margin-block: .75rem 1rem; }
    .leader-metrics dt { font-size: .875rem; }
    .leader-metrics dd { font-size: 1.35rem; font-weight: 650; }
    .leader-dashboard-overview-layout { container-type: inline-size; }
    .leader-dashboard-overview { display: grid; gap: 1rem; }
    .leader-dashboard-metric { min-width: 0; }
    .leader-dashboard-metric + .leader-dashboard-metric {
        border-block-start: 1px solid color-mix(in srgb, currentColor 12%, transparent);
        padding-block-start: 1rem;
    }
    .leader-dashboard-heading, .leader-dashboard-value, .leader-dashboard-stock, .leader-dashboard-stock > div {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: .35rem .6rem;
    }
    .leader-dashboard-heading { justify-content: space-between; }
    .leader-dashboard-metric h2 { font-size: .95rem; font-weight: 600; }
    .leader-dashboard-value { margin-block: .25rem .5rem; }
    .leader-dashboard-value strong { font-size: 2rem; font-weight: 650; line-height: 1.2; font-variant-numeric: tabular-nums; }
    .leader-dashboard-progress { display: block; width: 100%; height: .55rem; margin-block-end: .5rem; accent-color: var(--primary-600); }
    .leader-dashboard-stock { column-gap: 1rem; font-size: .875rem; }
    .leader-dashboard-stock dt { color: var(--gray-600); }
    .dark .leader-dashboard-stock dt { color: var(--gray-300); }
    .leader-dashboard-stock dd { font-weight: 600; font-variant-numeric: tabular-nums; }
    .leader-recent-list { margin-top: .4rem; }
    .leader-recent-list li {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: .65rem;
        padding-block: .25rem;
        font-size: .8125rem;
    }
    .leader-recent-name { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .leader-recent-time { flex: none; font-size: .75rem; color: var(--gray-600); white-space: nowrap; }
    .dark .leader-recent-time { color: var(--gray-300); }
    @container (min-width: 36rem) {
        .leader-dashboard-overview { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .leader-dashboard-metric:nth-child(2) {
            border-block-start: 0;
            border-inline-start: 1px solid color-mix(in srgb, currentColor 12%, transparent);
            padding-block-start: 0;
            padding-inline-start: 1rem;
        }
        .leader-dashboard-recent { grid-column: 1 / -1; }
    }
    @container (min-width: 49rem) {
        .leader-dashboard-overview { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(0, 1.25fr); }
        .leader-dashboard-overview .leader-dashboard-recent {
            grid-column: auto;
            border-block-start: 0;
            border-inline-start: 1px solid color-mix(in srgb, currentColor 12%, transparent);
            padding-block-start: 0;
            padding-inline-start: 1rem;
        }
    }
    .leader-chart-layout { container-type: inline-size; }
    .leader-chart-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: .875rem; }
    .leader-chart-comparison { grid-column: 1 / -1; }
    @container (min-width: 37rem) {
        .leader-chart-grid:not(.leader-chart-grid-single) { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .leader-chart-card {
        --chart-tone: #2563eb;
        --chart-guide: color-mix(in srgb, currentColor 43%, transparent);
        --chart-surface: var(--gray-50, #fafafa);
        --trend-height: 7.25rem;
        min-width: 0;
        padding: 1rem;
        border: 1px solid color-mix(in srgb, currentColor 12%, transparent);
        border-radius: .875rem;
        background: var(--chart-surface);
    }
    .leader-chart-card[data-tone="input"] { --chart-tone: #0f766e; }
    .dark .leader-chart-card {
        --chart-tone: #60a5fa;
        --chart-surface: color-mix(in srgb, var(--gray-900) 88%, var(--gray-800));
    }
    .dark .leader-chart-card[data-tone="input"] { --chart-tone: #2dd4bf; }
    .leader-chart-heading {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: baseline;
        gap: .35rem .75rem;
    }
    .leader-chart-heading h3 { font-size: .9375rem; font-weight: 650; }
    .leader-chart-key {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        font-size: .75rem;
        white-space: nowrap;
        color: var(--gray-600);
    }
    .dark .leader-chart-key { color: var(--gray-300); }
    .leader-chart-key::before { content: ""; width: .9rem; border-top: 1px dashed var(--chart-guide); }
    .leader-trend-plot { position: relative; margin-top: 1.65rem; }
    .leader-trend-guide {
        position: absolute;
        inset: 0 0 auto;
        height: var(--trend-height);
        border-bottom: 1px solid color-mix(in srgb, currentColor 16%, transparent);
        pointer-events: none;
    }
    .leader-trend-guide::after {
        content: "";
        position: absolute;
        inset-inline: 0;
        bottom: var(--target-height);
        border-top: 1px dashed var(--chart-guide);
    }
    .leader-trend-days {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        list-style: none;
        font-size: .6875rem;
        font-variant-numeric: tabular-nums;
        text-align: center;
    }
    .leader-trend-days li { display: grid; grid-template-rows: var(--trend-height) auto; }
    .leader-trend-date { grid-area: 2 / 1; margin-top: .4rem; color: var(--gray-600); white-space: nowrap; }
    .dark .leader-trend-date { color: var(--gray-300); }
    .leader-trend-days [aria-current] .leader-trend-date { color: inherit; font-weight: 650; }
    .leader-trend-column { grid-area: 1 / 1; position: relative; }
    .leader-trend-count, .leader-trend-bar { position: absolute; left: 50%; transform: translateX(-50%); }
    .leader-trend-count {
        bottom: calc(var(--bar-height) + .2rem);
        padding-inline: .15rem;
        background: var(--chart-surface);
        font-weight: 650;
        white-space: nowrap;
    }
    .leader-trend-bar {
        bottom: 0;
        width: min(56%, 1.75rem);
        height: var(--bar-height);
        border-radius: .25rem .25rem 0 0;
        background: color-mix(in srgb, var(--chart-tone) 55%, transparent);
    }
    .leader-trend-days [aria-current] .leader-trend-bar { background: var(--chart-tone); }
    .leader-comparison-rows { display: grid; gap: .85rem; margin-top: .85rem; list-style: none; }
    .leader-comparison-label {
        display: flex;
        justify-content: space-between;
        gap: .75rem;
        margin-bottom: .3rem;
        font-size: .875rem;
        overflow-wrap: anywhere;
    }
    .leader-comparison-label strong { flex: none; font-variant-numeric: tabular-nums; }
    .leader-comparison-track {
        position: relative;
        height: .5rem;
        border-radius: .25rem;
        overflow: hidden;
        background: color-mix(in srgb, currentColor 9%, transparent);
    }
    .leader-comparison-track::after {
        content: "";
        position: absolute;
        inset-block: 0;
        left: var(--target-position);
        transform: translateX(-1px);
        border-left: 1px dashed var(--chart-guide);
    }
    .leader-comparison-fill { width: var(--bar-width); height: 100%; border-radius: inherit; background: var(--chart-tone); }
    .leader-textarea { width: 100%; padding: .5rem .75rem; color: inherit; }
    .leader-errors, .leader-success, .leader-copy-feedback > :not(:empty) { margin-block: .5rem; }
    .leader-errors { color: var(--red-700); }
    .leader-success, #copy-success-toast { color: var(--green-700); }
    .dark .leader-errors { color: var(--red-300); }
    .dark :is(.leader-success, #copy-success-toast) { color: var(--green-300); }
    .leader-copy-feedback :is(p, div):empty { display: none; }
    .leader-copy-feedback:has(> :is(p, div):not(:empty)) {
        position: sticky;
        top: 4rem;
        z-index: 4;
        padding: .35rem .75rem;
        margin-block-end: .75rem;
        border-radius: .75rem;
        background: var(--gray-50);
        border: 1px solid color-mix(in srgb, currentColor 12%, transparent);
    }
    .dark .leader-copy-feedback:has(> :is(p, div):not(:empty)) { background: var(--gray-900); }
    .leader-copy-feedback :is(.btn-main, .btn-subtle) {
        border-radius: .5rem;
        background: color-mix(in srgb, currentColor 8%, transparent);
        border: 1px solid color-mix(in srgb, currentColor 18%, transparent);
        padding: .4rem .75rem;
        margin: .2rem .4rem .2rem 0;
        font-weight: 600;
    }
    .leader-copy-feedback button:disabled { opacity: .55; }
    [data-contact-copy-panel][aria-busy="true"] .fi-ta { opacity: .65; }
</style>
