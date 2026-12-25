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
</style>
