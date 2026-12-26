<x-filament-widgets::widget>
    <x-filament::section
        heading="Performa Channel Hari Ini"
        description="Target tetap: Toploker 300/hari, Topmatch 200/hari, Kerja Malam 200/hari (berdasarkan nomor yang sudah dihubungi)."
    >
        <div class="owner-grid-3">
            @foreach ($channels as $row)
                @php
                    $channelBadgeColor = match ($row['channel']) {
                        \App\Models\User::MARKETING_CHANNEL_TOPMATCH => 'primary',
                        \App\Models\User::MARKETING_CHANNEL_KERJA_MALAM => 'warning',
                        default => 'info',
                    };
                    $pct = min(100, max(0, (float) $row['achievement_pct']));
                    $barClass = $row['achievement_pct'] >= 100 ? 'is-success' : ($row['achievement_pct'] >= 50 ? 'is-info' : 'is-warning');
                @endphp
                <div class="owner-kpi-card">
                    <div class="owner-kpi-header">
                        <span class="owner-kpi-title">{{ $row['label'] }}</span>
                        <x-filament::badge :color="$channelBadgeColor">
                            Target {{ number_format($row['daily_target']) }}/hari
                        </x-filament::badge>
                    </div>
                    <div>
                        <span class="owner-kpi-value">{{ number_format($row['copied_in_range']) }}</span>
                        <span class="owner-muted" style="margin-left: 0.25rem;">dihubungi hari ini</span>
                    </div>
                    <div class="owner-progress-track">
                        <div class="owner-progress-bar {{ $barClass }}" style="width: {{ $pct }}%"></div>
                    </div>
                    <div class="owner-kpi-sub">
                        <div>Akun Marketing Utama aktif: <strong>{{ number_format($row['active_leaders']) }}</strong></div>
                        <div>Target gabungan hari ini: <strong>{{ number_format($row['combined_target']) }}</strong> ({{ $row['achievement_pct'] }}%)</div>
                        <div>Bulan ini: <strong>{{ number_format($row['copied_this_month']) }}</strong> &bull; Total historis: <strong>{{ number_format($row['copied_all_time']) }}</strong></div>
                        <div>Status lama (dihubungi): <strong>{{ number_format($row['legacy_all_time']) }}</strong></div>
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
