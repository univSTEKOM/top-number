<style>
    /* Dashboard primitives: period context, channel identity and table hierarchy. */
    .owner-dashboard {
        --owner-channel-blue: #397bff;
        --owner-channel-violet: #a78bfa;
        --owner-channel-amber: #ffb52e;
        --owner-badge-surface: rgba(113, 98, 211, .16);
    }
    .owner-context {
        display: flex; flex-wrap: wrap; gap: 8px 24px; align-items: center;
        margin-top: 12px; padding: 10px 16px; border-radius: 12px;
        background: var(--owner-surface); border: 1px solid var(--owner-border);
        color: var(--owner-muted); font-size: .8125rem; line-height: 1.4;
    }
    .owner-context span, .owner-channel-name, .owner-empty-content { display: inline-flex; align-items: center; gap: 8px; }
    .owner-context svg { width: 18px; height: 18px; color: var(--owner-accent); flex: none; }
    .owner-context strong { color: var(--owner-text); font-variant-numeric: tabular-nums; }
    .owner-channel-icon {
        display: inline-flex; align-items: center; justify-content: center; flex: none;
        width: 32px; height: 32px; border-radius: 9px; color: #fff;
        background: #3158bd; box-shadow: inset 0 1px rgba(255,255,255,.2);
    }
    .owner-channel-icon svg { width: 18px; height: 18px; }
    .owner-channel-violet { background: #6947bb; }
    .owner-channel-amber { background: #a9560a; }
    .owner-dashboard .owner-progress-blue { background: var(--owner-channel-blue); }
    .owner-dashboard .owner-progress-violet { background: var(--owner-channel-violet); }
    .owner-dashboard .owner-progress-amber { background: var(--owner-channel-amber); }
    .owner-team-badge, .owner-rank {
        display: inline-flex; align-items: center; justify-content: center;
        min-height: 24px; padding: 2px 8px; border-radius: 7px;
        background: var(--owner-badge-surface); color: var(--owner-text);
        border: 1px solid var(--owner-border); font-size: .75rem; font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    .owner-rank { min-width: 32px; }
    .owner-rank-gold { color: #653b00; background: #f9d079; border-color: #c99830; }
    .owner-rank-silver { color: #29344b; background: #d5deec; border-color: #94a3b8; }
    .owner-rank-bronze { color: #51270f; background: #e8ad7b; border-color: #b66d35; }
    .owner-empty-content { justify-content: center; flex-wrap: wrap; }
    .owner-empty-content svg { width: 20px; height: 20px; color: var(--owner-accent); }
    .owner-dashboard .owner-stat-primary { box-shadow: inset 0 1px rgba(255,255,255,.09), var(--owner-shadow); }
    .dark .owner-dashboard .owner-stat-primary.owner-stat-violet { background: linear-gradient(135deg, #342674, var(--owner-surface)); }
    .dark .owner-dashboard .owner-stat-primary.owner-stat-teal { background: linear-gradient(135deg, #204d65, var(--owner-surface)); }
    .dark .owner-dashboard .owner-stat-primary.owner-stat-blue { background: linear-gradient(135deg, #243d80, var(--owner-surface)); }
    .dark .owner-dashboard .owner-stat-primary.owner-stat-amber { background: linear-gradient(135deg, #57405a, var(--owner-surface)); }
    @media (max-width: 640px) {
        .owner-context { gap: 6px 14px; padding: 10px 12px; }
        .owner-channel-name { min-width: 0; }
        .owner-dashboard .owner-channel-list .owner-kpi-header { flex-wrap: wrap; }
    }
</style>
