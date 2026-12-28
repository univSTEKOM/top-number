@use('App\Filament\Leader\Pages\LeaderStock')

<x-filament-panels::page>
    <x-filament::section :heading="$leader->team->name.' · '.$leader->marketingChannelLabel()" collapsible>
        <form method="GET" action="{{ LeaderStock::getUrl(panel: 'leader') }}" class="leader-fields">
            <label>
                <span>Cari perusahaan, nomor, kota</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="search" name="q" maxlength="100" :value="$filters['q']" />
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Asisten Marketing</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="sub_leader_id">
                        <option value="">Semua asisten</option>
                        @foreach ($assistants as $assistant)
                            <option value="{{ $assistant->id }}" @selected($filters['sub_leader_id'] === $assistant->id)>{{ $assistant->name }} ({{ $assistant->contacts_entered_count }})</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Kota</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="city">
                        <option value="">Semua kota</option>
                        @foreach ($cities as $city)
                            <option value="{{ $city }}" @selected($filters['city'] === $city)>{{ $city }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Status kontak</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="status">
                        @foreach (['all' => 'Semua status', 'uncontacted' => 'Belum dihubungi', 'contacted' => 'Sudah dihubungi / bukti lama'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Periode input</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="period">
                        @foreach (['all' => 'Bulan aktif', '7d' => '7 hari', '30d' => '30 hari', 'custom' => 'Rentang tanggal'] as $value => $label)
                            <option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            @include('filament.leader.partials.date-fields')
            <div class="leader-actions">
                <x-filament::button type="submit">Terapkan</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="LeaderStock::getUrl(panel: 'leader')">Reset</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="route('leader.contacts.export', $filters)">Ekspor CSV</x-filament::button>
            </div>
        </form>
        @include('filament.leader.partials.messages')
    </x-filament::section>

    <div data-contact-copy-panel x-data x-on:contact-copy-settled="
        $wire.$el.dispatchEvent(new CustomEvent('deselectAllTableRecords'));
        $wire.$refresh();
    ">
        <div wire:ignore class="leader-copy-feedback">
            <p id="copy-feedback" role="status" aria-live="polite"></p>
            <p id="copy-success-toast" role="status" aria-live="polite"></p>
            <div id="copy-recovery" class="leader-actions"></div>
            @include('leader.contacts.copy-config')
        </div>
        {{ $this->table }}
    </div>
    @vite('resources/js/contact-copy.js')

    <x-filament::section heading="Rekap aktivitas tim per bulan" collapsible collapsed>
        <div class="leader-scroll">
            <table class="leader-summary">
                <thead><tr><th>Bulan</th><th>Copy terkonfirmasi</th><th>Sudah dihubungi (data lama)</th></tr></thead>
                <tbody>
                    @forelse ($months as $month)
                        <tr><td>{{ $month['label'] }}</td><td>{{ $month['count'] }}</td><td>{{ $month['legacy'] }}</td></tr>
                    @empty
                        <tr><td colspan="3">Belum ada aktivitas tercatat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
