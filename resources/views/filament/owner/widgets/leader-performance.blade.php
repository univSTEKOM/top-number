<x-filament-widgets::widget>
    <x-filament::section
        heading="Performa Marketing Utama Hari Ini"
        description="Berdasarkan bukti nomor yang sudah dihubungi dan snapshot penugasan saat aktivitas terjadi."
    >
        <p class="owner-table-hint">Jika ada kolom tersembunyi, geser tabel.</p>
        <div class="owner-table-wrap" tabindex="0" role="region" aria-label="Tabel performa marketing; dapat digeser secara horizontal">
            <table class="owner-table">
                <thead>
                    <tr>
                        <th>Rank</th>
                        <th>Marketing Utama</th>
                        <th>Team</th>
                        <th>Channel</th>
                        <th class="owner-num">Dihubungi Hari Ini</th>
                        <th class="owner-num">Target Harian</th>
                        <th class="owner-num">Pencapaian</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($leaders as $row)
                        @php
                            $pctWidth = min(100, max(0, (float) $row['achievement_pct']));
                            $pctBarClass = $row['achievement_pct'] >= 100 ? 'is-success' : ($row['achievement_pct'] >= 50 ? 'is-info' : 'is-warning');
                        @endphp
                        <tr>
                            <td>
                                <span @class(['owner-rank', 'owner-rank-gold' => $row['rank'] === 1, 'owner-rank-silver' => $row['rank'] === 2, 'owner-rank-bronze' => $row['rank'] === 3])>#{{ $row['rank'] }}</span>
                            </td>
                            <td class="owner-strong">{{ $row['actor_name'] }}</td>
                            <td>{{ $row['team_name'] }}</td>
                            <td>
                                <x-filament::badge color="info">{{ $row['channel_label'] }}</x-filament::badge>
                            </td>
                            <td class="owner-num owner-strong">{{ number_format($row['copied']) }}</td>
                            <td class="owner-num owner-muted">{{ number_format($row['daily_target']) }}</td>
                            <td class="owner-num">
                                <div class="owner-inline-progress">
                                    <div class="owner-inline-track">
                                        <div class="owner-progress-bar {{ $pctBarClass }}" style="width: {{ $pctWidth }}%"></div>
                                    </div>
                                    <span class="{{ $row['achievement_pct'] >= 100 ? 'owner-pill-success' : 'owner-pill-warning' }}">
                                        {{ $row['achievement_pct'] }}%
                                    </span>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="owner-empty">Belum ada data Marketing Utama.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
