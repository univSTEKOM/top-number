<form method="POST" action="{{ $endpoint }}" class="leader-fields">
    @csrf
    @method('PATCH')

    <p class="leader-field-full">{{ $label }} permintaan {{ $record->amount }} nomor dari {{ $record->requesterTeam?->name ?? 'tim pemohon' }}?</p>
    <label class="leader-field-full">
        <span>Catatan tanggapan (opsional)</span>
        <x-filament::input.wrapper>
            <textarea class="leader-textarea" name="response_message" rows="3" maxlength="500"></textarea>
        </x-filament::input.wrapper>
    </label>
    <div class="leader-actions leader-field-full">
        <x-filament::button type="submit" :color="$color">{{ $label }} permintaan</x-filament::button>
    </div>
</form>
