<x-filament-widgets::widget>
    <div class="owner-stack">
        @if ($invalidChannelLeadersCount > 0 || ($meta['sub_leaders_without_leader'] ?? 0) > 0)
            <div class="owner-kpi-card" style="border-left: 4px solid #f59e0b;">
                <div class="owner-kpi-sub">
                    <strong>Perhatian Penugasan Akun:</strong>
                    @if ($invalidChannelLeadersCount > 0)
                        Terdapat <strong>{{ $invalidChannelLeadersCount }}</strong> akun Marketing Utama dengan channel tidak valid.
                    @endif
                    @if (($meta['sub_leaders_without_leader'] ?? 0) > 0)
                        Terdapat <strong>{{ $meta['sub_leaders_without_leader'] }}</strong> Asisten Marketing tanpa leader penanggung jawab.
                    @endif
                    Silakan periksa di menu <em>Manajemen Pengguna</em>.
                </div>
            </div>
        @endif

        <div class="owner-grid-4">
            <div class="owner-kpi-card">
                <div class="owner-kpi-title">MU Teraktif — Toploker</div>
                <div class="owner-strong" style="font-size: 1rem;">{{ $meta['top_leader']?->name ?? '-' }}</div>
                <div class="owner-muted">{{ number_format($meta['top_leader']?->contacts_handled_count ?? 0) }} sudah dihubungi</div>
            </div>
            <div class="owner-kpi-card">
                <div class="owner-kpi-title">MU Teraktif — Topmatch</div>
                <div class="owner-strong" style="font-size: 1rem;">{{ $meta['top_topmatch']?->name ?? '-' }}</div>
                <div class="owner-muted">{{ number_format($meta['top_topmatch']?->contacts_handled_count ?? 0) }} sudah dihubungi</div>
            </div>
            <div class="owner-kpi-card">
                <div class="owner-kpi-title">MU Teraktif — Kerja Malam</div>
                <div class="owner-strong" style="font-size: 1rem;">{{ $meta['top_kerja_malam']?->name ?? '-' }}</div>
                <div class="owner-muted">{{ number_format($meta['top_kerja_malam']?->contacts_handled_count ?? 0) }} sudah dihubungi</div>
            </div>
            <div class="owner-kpi-card">
                <div class="owner-kpi-title">Asisten Teraktif (Input)</div>
                <div class="owner-strong" style="font-size: 1rem;">{{ $meta['top_sub_leader']?->name ?? '-' }}</div>
                <div class="owner-muted">{{ number_format($meta['top_sub_leader']?->contacts_entered_count ?? 0) }} nomor diinput</div>
            </div>
        </div>

        <x-filament::section
            heading="Perbandingan Performa Operasional (Sumber Data Dashboard)"
            description="Filter tanggal dan bulan menggunakan perhitungan backend DashboardRecapService."
        >
            <div class="owner-filter-grid" style="margin-bottom: 1rem;">
                <div>
                    <label class="owner-field-label" for="admin-leader-date">Tanggal Performa Marketing Utama</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="admin-leader-date" type="date" wire:model.live="leaderChartDate" />
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label class="owner-field-label" for="admin-team-month">Bulan Perbandingan Team</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="admin-team-month" type="month" wire:model.live="selectedMonth" />
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <label class="owner-field-label" for="admin-subleader-date">Tanggal Input Asisten Marketing</label>
                    <x-filament::input.wrapper>
                        <x-filament::input id="admin-subleader-date" type="date" wire:model.live="subLeaderChartDate" />
                    </x-filament::input.wrapper>
                </div>
            </div>

            <div class="owner-grid-3">
                @foreach ([
                    ['title' => 'Toploker', 'rows' => $leaderComparisonData, 'color' => 'info'],
                    ['title' => 'Topmatch', 'rows' => $topmatchComparisonData, 'color' => 'primary'],
                    ['title' => 'Kerja Malam', 'rows' => $kerjaMalamComparisonData, 'color' => 'warning'],
                ] as $group)
                    <div class="owner-kpi-card">
                        <div class="owner-kpi-header">
                            <span class="owner-kpi-title">Performa {{ $group['title'] }}</span>
                            <x-filament::badge :color="$group['color']">{{ $leaderChartDate }}</x-filament::badge>
                        </div>
                        <div class="owner-table-wrap">
                            <table class="owner-table">
                                <thead>
                                    <tr>
                                        <th>Marketing Utama</th>
                                        <th class="owner-num">Dihubungi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($group['rows'] as $row)
                                        <tr>
                                            <td class="owner-strong">{{ $row['label'] }}</td>
                                            <td class="owner-num owner-strong">{{ number_format($row['total']) }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="2" class="owner-empty">Belum ada aktivitas pada tanggal ini.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <div class="owner-grid-2">
            <x-filament::section
                heading="Perbandingan Antar Team ({{ $selectedMonth }})"
                description="Kohort input bulan {{ $selectedMonth }} (aktif + arsip) dan jumlah copy pada bulan tersebut."
            >
                <div class="owner-table-wrap">
                    <table class="owner-table">
                        <thead>
                            <tr>
                                <th>Team</th>
                                <th class="owner-num">Total</th>
                                <th class="owner-num">Dihubungi</th>
                                <th class="owner-num">Belum</th>
                                <th class="owner-num">Dihubungi (Bulan)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($teamComparisonData as $row)
                                <tr>
                                    <td class="owner-strong">{{ $row['label'] }}</td>
                                    <td class="owner-num">{{ number_format($row['total']) }}</td>
                                    <td class="owner-num owner-pill-success">{{ number_format($row['contacted']) }}</td>
                                    <td class="owner-num owner-pill-warning">{{ number_format($row['uncontacted']) }}</td>
                                    <td class="owner-num owner-strong">{{ number_format($row['copies']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="owner-empty">Belum ada data team pada bulan ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <x-filament::section
                heading="Input Harian Asisten Marketing ({{ $subLeaderChartDate }})"
                description="Jumlah kontak yang diinput pada tanggal terpilih per asisten (bukan kredit copy asisten)."
            >
                <div class="owner-table-wrap">
                    <table class="owner-table">
                        <thead>
                            <tr>
                                <th>Asisten</th>
                                <th>Leader</th>
                                <th class="owner-num">Input</th>
                                <th class="owner-num">Dihubungi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($subLeaderComparisonData as $row)
                                <tr>
                                    <td class="owner-strong">{{ $row['label'] }}</td>
                                    <td class="owner-muted">{{ $row['group'] }}</td>
                                    <td class="owner-num owner-strong">{{ number_format($row['total']) }}</td>
                                    <td class="owner-num">{{ number_format($row['contacted']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="owner-empty">Belum ada data asisten.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-widgets::widget>
