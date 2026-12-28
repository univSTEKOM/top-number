<x-filament-widgets::widget class="owner-channel-widget">
    <x-filament::section
        heading="Performa Channel Hari Ini"
        description="Target tetap: Toploker 300/hari, Topmatch 200/hari, Kerja Malam 200/hari (berdasarkan nomor yang sudah dihubungi)."
    >
        <div class="owner-channel-list">
            @foreach ($channels as $row)
                @php
                    $channelStyle = match ($row['channel']) {
                        \App\Models\User::MARKETING_CHANNEL_TOPMATCH => 'violet',
                        \App\Models\User::MARKETING_CHANNEL_KERJA_MALAM => 'amber',
                        default => 'blue',
                    };
                    $pct = min(100, max(0, (float) $row['achievement_pct']));
                @endphp
                <details class="owner-channel-row">
                    <summary class="owner-channel-summary">
                        <span class="owner-channel-icon owner-channel-{{ $channelStyle }}" aria-hidden="true"><x-filament::icon icon="heroicon-o-signal" /></span>
                        <span class="owner-channel-copy">
                            <span class="owner-channel-line">
                                <strong>{{ $row['label'] }}</strong>
                                <span><strong>{{ number_format($row['copied_in_range']) }}</strong> / {{ number_format($row['combined_target']) }} <span class="owner-muted">target gabungan</span> <strong>{{ $row['achievement_pct'] }}%</strong></span>
                            </span>
                            <span class="owner-progress-track" role="progressbar" aria-label="Pencapaian target gabungan {{ $row['label'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $pct }}" aria-valuetext="{{ $row['achievement_pct'] }} persen">
                                <span class="owner-progress-bar owner-progress-{{ $channelStyle }}" style="display: block; width: {{ $pct }}%"></span>
                            </span>
                        </span>
                        <span class="owner-channel-chevron" aria-hidden="true">&#9662;</span>
                    </summary>
                    <div class="owner-channel-expanded owner-kpi-sub">
                        <div>Target per Marketing Utama: <strong>{{ number_format($row['daily_target']) }}/hari</strong></div>
                        <div>Akun Marketing Utama aktif: <strong>{{ number_format($row['active_leaders']) }}</strong></div>
                        <div>Bulan ini: <strong>{{ number_format($row['copied_this_month']) }}</strong> &bull; Total historis: <strong>{{ number_format($row['copied_all_time']) }}</strong></div>
                        <div>Status lama (dihubungi): <strong>{{ number_format($row['legacy_all_time']) }}</strong></div>
                    </div>
                </details>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
