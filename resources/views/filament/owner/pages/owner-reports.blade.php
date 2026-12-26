<x-filament-panels::page>
    @php
        $data = $this->reportData;
        $daysCount = max(1, (int) $data['start']->copy()->startOfDay()->diffInDays($data['end']->copy()->startOfDay()) + 1);
    @endphp

    <div class="owner-stack">
        <x-filament::section
            heading="Filter Laporan & Performa"
            description="Target harian tetap: Toploker 300/hari, Topmatch 200/hari, Kerja Malam 200/hari. Laporan aktivitas lama memakai snapshot historis."
        >
            <div class="owner-filter-grid">
                <div>
                    <label class="owner-field-label" for="report-start-date">Tanggal Mulai</label>
                    <x-filament::input.wrapper>
                        <x-filament::input
                            id="report-start-date"
                            type="date"
                            wire:model.live="startDate"
                        />
                    </x-filament::input.wrapper>
                </div>

                <div>
                    <label class="owner-field-label" for="report-end-date">Tanggal Akhir</label>
                    <x-filament::input.wrapper>
                        <x-filament::input
                            id="report-end-date"
                            type="date"
                            wire:model.live="endDate"
                        />
                    </x-filament::input.wrapper>
                </div>

                <div>
                    <label class="owner-field-label" for="report-team">Team</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="report-team" wire:model.live="teamId">
                            <option value="">Semua Team</option>
                            @foreach ($this->teams as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                <div>
                    <label class="owner-field-label" for="report-channel">Channel</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="report-channel" wire:model.live="channel">
                            <option value="">Semua Channel</option>
                            @foreach (\App\Models\User::allMarketingChannels() as $ch)
                                <option value="{{ $ch }}">{{ \App\Services\OwnerAnalyticsService::channelLabel($ch) }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                <div>
                    <label class="owner-field-label" for="report-leader">Marketing Utama</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="report-leader" wire:model.live="leaderId">
                            <option value="">Semua Marketing Utama</option>
                            @foreach ($this->leaders as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>

                <div>
                    <label class="owner-field-label" for="report-assistant">Asisten Marketing</label>
                    <x-filament::input.wrapper>
                        <x-filament::input.select id="report-assistant" wire:model.live="assistantId">
                            <option value="">Semua Asisten</option>
                            @foreach ($this->assistants as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </div>
            </div>

            <div class="owner-preset-row">
                <span class="owner-preset-label">Rentang Cepat:</span>
                <x-filament::button
                    size="xs"
                    :color="$activePreset === 'today' ? 'primary' : 'gray'"
                    wire:click="applyDatePreset('today')"
                >
                    Hari Ini
                </x-filament::button>
                <x-filament::button
                    size="xs"
                    :color="$activePreset === '7d' ? 'primary' : 'gray'"
                    wire:click="applyDatePreset('7d')"
                >
                    7 Hari Terakhir
                </x-filament::button>
                <x-filament::button
                    size="xs"
                    :color="$activePreset === '30d' ? 'primary' : 'gray'"
                    wire:click="applyDatePreset('30d')"
                >
                    30 Hari Terakhir
                </x-filament::button>
                <x-filament::button
                    size="xs"
                    :color="$activePreset === 'month' ? 'primary' : 'gray'"
                    wire:click="applyDatePreset('month')"
                >
                    Bulan Ini
                </x-filament::button>
                <x-filament::button
                    size="xs"
                    color="warning"
                    outlined
                    wire:click="resetFilters"
                >
                    Reset Filter
                </x-filament::button>

                <span class="owner-muted" style="margin-left: auto;">
                    Periode aktif: <strong>{{ $data['start']->format('d M Y') }}</strong> s/d <strong>{{ $data['end']->format('d M Y') }}</strong> ({{ $daysCount }} hari)
                </span>
            </div>
        </x-filament::section>

        @php
            $isLegacyOnlyPeriod = $data['totalConfirmedCopies'] === 0 && $data['totalLegacyContacted'] > 0;
        @endphp

        @if ($isLegacyOnlyPeriod)
            <div class="owner-kpi-card" style="border-left: 4px solid #f59e0b;">
                <div class="owner-kpi-sub">
                    <strong>Mode Rekap Historis (Status Lama):</strong>
                    Pada rentang tanggal ini belum terdapat aktivitas <em>copy clipboard</em> terkonfirmasi (<strong>0</strong>) karena mekanisme copy batch baru aktif pada tahap pembaruan Marketing Channel.
                    Kartu di bawah menampilkan <strong>{{ number_format($data['totalLegacyContacted']) }}</strong> catatan <strong>Status Lama (Sudah Dihubungi)</strong> sebagai metrik utama periode lama tanpa mengubah data bukti copy baru.
                </div>
            </div>
        @endif

        {{-- Ringkasan Total Periode & Performa Channel --}}
        <div class="owner-grid-4">
            <div class="owner-kpi-card">
                <div class="owner-kpi-header">
                    <span class="owner-kpi-title">{{ $isLegacyOnlyPeriod ? 'Aktivitas Historis (Status Lama)' : 'Total Nomor Dihubungi' }}</span>
                    <x-filament::badge :color="$isLegacyOnlyPeriod ? 'warning' : 'primary'">{{ $daysCount }} Hari</x-filament::badge>
                </div>
                <div class="owner-kpi-value">
                    {{ number_format($isLegacyOnlyPeriod ? $data['totalLegacyContacted'] : $data['totalConfirmedCopies']) }}
                </div>
                <div class="owner-kpi-sub">
                    @if ($isLegacyOnlyPeriod)
                        <div>Copy terkonfirmasi: <strong>0</strong> (fitur belum aktif)</div>
                    @else
                        <div>Status Lama (Dihubungi): <strong>{{ number_format($data['totalLegacyContacted']) }}</strong></div>
                    @endif
                    <div>Input Asisten (kohort periode): <strong>{{ number_format($data['totalAssistantInputs']) }}</strong></div>
                </div>
            </div>

            @foreach ($data['channelPerformance'] as $ch)
                @php
                    $channelBadgeColor = match ($ch['channel']) {
                        \App\Models\User::MARKETING_CHANNEL_TOPMATCH => 'primary',
                        \App\Models\User::MARKETING_CHANNEL_KERJA_MALAM => 'warning',
                        default => 'info',
                    };
                    $channelLegacyMode = $ch['copied_in_range'] === 0 && $ch['legacy_in_range'] > 0;
                    $displayCount = $channelLegacyMode ? $ch['legacy_in_range'] : $ch['copied_in_range'];
                    $displayPct = $channelLegacyMode && $ch['combined_target'] > 0
                        ? round(($ch['legacy_in_range'] / $ch['combined_target']) * 100, 1)
                        : (float) $ch['achievement_pct'];
                    $pct = min(100, max(0, $displayPct));
                    $barClass = $displayPct >= 100 ? 'is-success' : ($displayPct >= 50 ? 'is-info' : 'is-warning');
                @endphp
                <div class="owner-kpi-card">
                    <div class="owner-kpi-header">
                        <span class="owner-kpi-title">{{ $ch['label'] }}</span>
                        <x-filament::badge :color="$channelBadgeColor">
                            Target {{ number_format($ch['daily_target']) }}/hari
                        </x-filament::badge>
                    </div>
                    <div>
                        <span class="owner-kpi-value">{{ number_format($displayCount) }}</span>
                        @if ($channelLegacyMode)
                            <span class="owner-muted" style="margin-left: 0.25rem;">status lama</span>
                        @endif
                    </div>
                    <div class="owner-progress-track">
                        <div class="owner-progress-bar {{ $barClass }}" style="width: {{ $pct }}%"></div>
                    </div>
                    <div class="owner-kpi-sub">
                        @if ($channelLegacyMode)
                            <div>
                                Target periode: <strong>{{ number_format($ch['combined_target']) }}</strong> &bull;
                                Ref. historis: <strong>{{ $displayPct }}%</strong>
                                ({{ $ch['active_leaders'] }} MU aktif)
                            </div>
                            <div>Copy terkonfirmasi: <strong>0</strong> &bull; Status lama: <strong>{{ number_format($ch['legacy_in_range']) }}</strong></div>
                        @else
                            <div>
                                Target periode: <strong>{{ number_format($ch['combined_target']) }}</strong> &bull;
                                Pencapaian: <strong>{{ $ch['achievement_pct'] }}%</strong>
                                ({{ $ch['active_leaders'] }} MU aktif)
                            </div>
                            <div>Status lama (dihubungi): <strong>{{ number_format($ch['legacy_in_range']) }}</strong></div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Ranking Marketing Utama --}}
        <x-filament::section
            heading="Ranking & Pencapaian Marketing Utama (Snapshot Historis)"
            description="Atribusi berdasarkan snapshot pelaku, team, dan channel. Bukti copy terkonfirmasi dihitung terpisah dari status lama (sudah dihubungi)."
        >
            <div class="owner-table-wrap">
                <table class="owner-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Identitas</th>
                            <th>Marketing Utama</th>
                            <th>Team Snapshot</th>
                            <th>Channel</th>
                            <th class="owner-num">Sudah Dihubungi</th>
                            <th class="owner-num">Status Lama</th>
                            <th class="owner-num">Target Periode</th>
                            <th class="owner-num">Pencapaian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['leaderRanking'] as $row)
                            @php
                                $rankColor = match ($row['rank']) {
                                    1 => 'warning',
                                    2, 3 => 'info',
                                    default => 'gray',
                                };
                                $chColor = match ($row['channel']) {
                                    \App\Models\User::MARKETING_CHANNEL_TOPMATCH => 'primary',
                                    \App\Models\User::MARKETING_CHANNEL_KERJA_MALAM => 'warning',
                                    default => 'info',
                                };
                                $legacyCount = (int) ($row['legacy_contacted'] ?? 0);
                                $rowLegacyMode = $row['copied'] === 0 && $legacyCount > 0;
                                $displayRowPct = $rowLegacyMode && $row['period_target'] > 0
                                    ? round(($legacyCount / $row['period_target']) * 100, 1)
                                    : (float) $row['achievement_pct'];
                                $pctWidth = min(100, max(0, $displayRowPct));
                                $pctBarClass = $displayRowPct >= 100 ? 'is-success' : ($displayRowPct >= 50 ? 'is-info' : 'is-warning');
                            @endphp
                            <tr>
                                <td>
                                    <x-filament::badge :color="$rankColor">#{{ $row['rank'] }}</x-filament::badge>
                                </td>
                                <td class="owner-mono owner-muted">{{ $row['identity'] }}</td>
                                <td class="owner-strong">{{ $row['actor_name'] }}</td>
                                <td>{{ $row['team_name'] }}</td>
                                <td>
                                    <x-filament::badge :color="$chColor">{{ $row['channel_label'] }}</x-filament::badge>
                                </td>
                                <td class="owner-num owner-strong">{{ number_format($row['copied']) }}</td>
                                <td class="owner-num owner-strong">{{ number_format($legacyCount) }}</td>
                                <td class="owner-num owner-muted">{{ number_format($row['period_target']) }}</td>
                                <td class="owner-num">
                                    <div class="owner-inline-progress">
                                        <div class="owner-inline-track">
                                            <div class="owner-progress-bar {{ $pctBarClass }}" style="width: {{ $pctWidth }}%"></div>
                                        </div>
                                        <span class="{{ $displayRowPct >= 100 ? 'owner-pill-success' : 'owner-pill-warning' }}">
                                            {{ $displayRowPct }}%
                                        </span>
                                    </div>
                                    @if ($rowLegacyMode)
                                        <div class="owner-muted" style="font-size: 0.7rem;">Ref. status lama (copy: 0%)</div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="owner-empty">Tidak ada data Marketing Utama pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Ranking Asisten Marketing --}}
        <x-filament::section
            heading="Performa & Ranking Asisten Marketing"
            description="Menghitung kohort input (kontak aktif + arsip) pada rentang tanggal terpilih. Target standar asisten: {{ \App\Models\User::TARGET_SUB_LEADER }}/hari."
        >
            <div class="owner-table-wrap">
                <table class="owner-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Asisten Marketing</th>
                            <th>Team Penugasan</th>
                            <th>Channel</th>
                            <th class="owner-num">Total Input</th>
                            <th class="owner-num">Sudah Dihubungi</th>
                            <th class="owner-num">Target Periode</th>
                            <th class="owner-num">Pencapaian</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['assistantRanking'] as $row)
                            @php
                                $pctWidth = min(100, max(0, (float) $row['achievement_pct']));
                                $pctBarClass = $row['achievement_pct'] >= 100 ? 'is-success' : ($row['achievement_pct'] >= 50 ? 'is-info' : 'is-warning');
                            @endphp
                            <tr>
                                <td>
                                    <x-filament::badge :color="$row['rank'] <= 3 ? 'info' : 'gray'">#{{ $row['rank'] }}</x-filament::badge>
                                </td>
                                <td class="owner-strong">{{ $row['name'] }}</td>
                                <td>{{ $row['team_names'] }}</td>
                                <td>
                                    <x-filament::badge :color="$row['channel'] === \App\Models\User::MARKETING_CHANNEL_TOPMATCH ? 'primary' : 'info'">
                                        {{ $row['channel_label'] }}
                                    </x-filament::badge>
                                </td>
                                <td class="owner-num owner-strong">{{ number_format($row['total_inputs']) }}</td>
                                <td class="owner-num">{{ number_format($row['contacted_inputs']) }}</td>
                                <td class="owner-num owner-muted">{{ number_format($row['period_target']) }}</td>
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
                                <td colspan="8" class="owner-empty">Tidak ada data Asisten Marketing pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Perbandingan Performa Team --}}
        <x-filament::section
            heading="Perbandingan Performa Team"
            description="Perbandingan total kontak, stok siap copy periode berjalan, dan copy terkonfirmasi antar team."
        >
            <div class="owner-table-wrap">
                <table class="owner-table">
                    <thead>
                        <tr>
                            <th>Team</th>
                            <th class="owner-num">MU / AM</th>
                            <th class="owner-num">Total Kontak</th>
                            <th class="owner-num">Stok Tersedia</th>
                            <th class="owner-num">Invalid / Review</th>
                            <th class="owner-num">Dihubungi Rentang Ini</th>
                            <th class="owner-num">Status Lama</th>
                            <th class="owner-num">Dihubungi Bulan Ini</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['teamComparison'] as $team)
                            <tr>
                                <td class="owner-strong">{{ $team['team_name'] }}</td>
                                <td class="owner-num owner-muted">{{ $team['leaders_count'] }} / {{ $team['assistants_count'] }}</td>
                                <td class="owner-num">
                                    <span class="owner-strong">{{ number_format($team['total_contacts']) }}</span>
                                    <span class="owner-muted" style="display: block;">
                                        Aktif: {{ number_format($team['active_contacts']) }} | Arsip: {{ number_format($team['archived_contacts']) }}
                                    </span>
                                </td>
                                <td class="owner-num owner-pill-success">{{ number_format($team['available_stock']) }}</td>
                                <td class="owner-num {{ $team['invalid_or_review'] > 0 ? 'owner-pill-danger' : 'owner-muted' }}">
                                    {{ number_format($team['invalid_or_review']) }}
                                </td>
                                <td class="owner-num owner-strong">{{ number_format($team['copied_in_range']) }}</td>
                                <td class="owner-num">{{ number_format($team['legacy_in_range']) }}</td>
                                <td class="owner-num">{{ number_format($team['copied_this_month']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="owner-empty">Belum ada data team.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        {{-- Riwayat Aktivitas Terbaru --}}
        <x-filament::section
            heading="Riwayat Aktivitas dalam Rentang Filter"
            description="Menampilkan hingga 100 bukti aktivitas terbaru (nomor disamarkan sesuai kebijakan keamanan)."
        >
            <div class="owner-table-wrap">
                <table class="owner-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pelaku Snapshot</th>
                            <th>Team</th>
                            <th>Channel</th>
                            <th>Nomor</th>
                            <th>Sumber</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data['recentActivities'] as $activity)
                            @php
                                $sourceLabel = match ($activity->source) {
                                    'clipboard_copy' => 'Copy Terkonfirmasi',
                                    'administrative_hold' => 'Hold Administratif',
                                    default => 'Status Lama',
                                };
                                $sourceColor = match ($activity->source) {
                                    'clipboard_copy' => 'success',
                                    'administrative_hold' => 'warning',
                                    default => 'gray',
                                };
                            @endphp
                            <tr>
                                <td class="owner-muted" style="white-space: nowrap;">
                                    {{ $activity->occurred_at?->format('d M Y H:i') ?? '-' }}
                                </td>
                                <td class="owner-strong">{{ $activity->actorLabel() }}</td>
                                <td>{{ $activity->team?->name ?? ($activity->team_id ? 'Tim #'.$activity->team_id : '-') }}</td>
                                <td>
                                    <x-filament::badge color="info">
                                        {{ \App\Services\OwnerAnalyticsService::channelLabel($activity->marketing_channel) }}
                                    </x-filament::badge>
                                </td>
                                <td class="owner-mono">••••{{ substr((string) $activity->phone, -4) }}</td>
                                <td>
                                    <x-filament::badge :color="$sourceColor">{{ $sourceLabel }}</x-filament::badge>
                                </td>
                                <td>
                                    <x-filament::badge :color="$activity->is_contacted ? 'success' : 'gray'">
                                        {{ $activity->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi' }}
                                    </x-filament::badge>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="owner-empty">Belum ada aktivitas pada rentang tanggal ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
