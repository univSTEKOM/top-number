<label>
    <span>Tanggal mulai</span>
    <x-filament::input.wrapper>
        <x-filament::input type="date" name="start_date" :value="$filters['start_date'] ?? null" />
    </x-filament::input.wrapper>
</label>
<label>
    <span>Tanggal akhir</span>
    <x-filament::input.wrapper>
        <x-filament::input type="date" name="end_date" :value="$filters['end_date'] ?? null" />
    </x-filament::input.wrapper>
</label>
