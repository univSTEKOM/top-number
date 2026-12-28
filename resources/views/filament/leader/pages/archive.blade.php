@use('App\Filament\Leader\Pages\LeaderArchive')

<x-filament-panels::page>
    <x-filament::section heading="Filter arsip" collapsible>
        <form method="GET" action="{{ LeaderArchive::getUrl(panel: 'leader') }}" class="leader-fields">
            <label>
                <span>Cari perusahaan atau nomor</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="search" name="q" maxlength="100" :value="$filters['q']" />
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Periode arsip</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="archive_period">
                        <option value="">Semua periode</option>
                        @foreach ($periods as $period)
                            <option value="{{ $period }}" @selected($filters['archive_period'] === $period)>{{ $period }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Asisten Marketing</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="sub_leader_id">
                        <option value="">Semua asisten</option>
                        @foreach ($assistants as $assistant)
                            <option value="{{ $assistant->id }}" @selected($filters['sub_leader_id'] === $assistant->id)>{{ $assistant->name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <div class="leader-actions">
                <x-filament::button type="submit">Terapkan</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="LeaderArchive::getUrl(panel: 'leader')">Reset</x-filament::button>
            </div>
        </form>
        @include('filament.leader.partials.messages')
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
