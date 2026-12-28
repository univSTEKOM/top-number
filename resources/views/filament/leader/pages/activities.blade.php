@use('App\Filament\Leader\Pages\LeaderActivities')
@use('App\Models\User')

<x-filament-panels::page>
    @include('filament.leader.partials.activity-tabs', ['showInputs' => false])

    <x-filament::section heading="Filter aktivitas" collapsible>
        <form method="GET" action="{{ LeaderActivities::getUrl(panel: 'leader') }}" class="leader-fields">
            <label>
                <span>Channel aktivitas</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="channel">
                        <option value="">Semua channel</option>
                        @foreach (User::allMarketingChannels() as $channel)
                            <option value="{{ $channel }}" @selected(($filters['channel'] ?? null) === $channel)>{{ $channel }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Sumber aktivitas tim</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="source">
                        <option value="">Semua sumber</option>
                        @foreach ($sources as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['source'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @if (! empty($filters['user_id']))
                <input type="hidden" name="user_id" value="{{ $filters['user_id'] }}">
            @endif
            @include('filament.leader.partials.date-fields')
            <div class="leader-actions">
                <x-filament::button type="submit">Terapkan</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="LeaderActivities::getUrl(panel: 'leader')">Reset</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="route('leader.activities.export', $filters)">Ekspor aktivitas CSV</x-filament::button>
            </div>
        </form>
        @include('filament.leader.partials.messages')
    </x-filament::section>

    <x-filament::section :heading="'Performa pribadi · '.$channelLabel" collapsible>
        <p class="leader-muted">Hanya copy terkonfirmasi milik Anda di tim ini. Pilih channel untuk melihat pencapaian historis. Rentang awal 7 hari. Waktu aktivitas memakai zona {{ config('app.timezone') }}.</p>
        <div class="leader-scroll">
            <table class="leader-summary">
                <thead><tr><th>Tanggal</th><th>Target</th><th>Copy terkonfirmasi</th><th>Pencapaian</th><th>Sisa</th></tr></thead>
                <tbody>
                    @forelse ($daily as $date => $day)
                        <tr><td>{{ $date }}</td><td>{{ $day['target'] }}</td><td>{{ $day['contacted'] }}</td><td>{{ $day['progress'] }}%</td><td>{{ $day['remaining'] }}</td></tr>
                    @empty
                        <tr><td colspan="5">Belum ada copy terkonfirmasi pada rentang ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    {{ $this->table }}

    <x-filament::section heading="Ringkasan copy menurut penugasan historis" collapsible collapsed>
        <div class="leader-scroll">
            <table class="leader-summary">
                <thead><tr><th>Identitas historis</th><th>Nama snapshot</th><th>Tim ID</th><th>Channel</th><th>Copy terkonfirmasi</th></tr></thead>
                <tbody>
                    @forelse ($summaries as $summary)
                        <tr><td>{{ $summary->identity }}</td><td>{{ $summary->actor_name ?? 'Tidak diketahui' }}</td><td>{{ $summary->team_id }}</td><td>{{ $summary->marketing_channel }}</td><td>{{ $summary->total }}</td></tr>
                    @empty
                        <tr><td colspan="5">Belum ada copy terkonfirmasi untuk filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
