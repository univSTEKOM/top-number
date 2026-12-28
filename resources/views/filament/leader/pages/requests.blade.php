<x-filament-panels::page>
    <x-filament::section heading="Buat permintaan">
        <p class="leader-muted">Permintaan dapat dikirim saat stok siap copy habis. Nomor invalid, ditahan, dan direservasi tidak dihitung sebagai stok siap copy.</p>
        <dl class="leader-metrics">
            <div><dt>Siap copy</dt><dd>{{ $available }}</dd></div>
            <div><dt>Belum dihubungi, belum siap copy</dt><dd>{{ max(0, $uncontacted - $available) }}</dd></div>
            <div><dt>Menunggu tanggapan tim Anda</dt><dd>{{ $pendingCount }}</dd></div>
        </dl>
        @include('filament.leader.partials.messages')

        <form method="POST" action="{{ route('leader.requests.store') }}" class="leader-fields">
            @csrf
            <label>
                <span>Tim sumber</span>
                <x-filament::input.wrapper>
                    <x-filament::input.select name="recipient_team_id" required>
                        <option value="">Pilih tim</option>
                        @foreach ($teams as $team)
                            <option value="{{ $team->id }}" @selected(old('recipient_team_id') == $team->id)>{{ $team->name }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Jumlah nomor</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="number" name="amount" min="1" :max="\App\Models\User::TARGET_LEADER" :value="old('amount', 1)" required />
                </x-filament::input.wrapper>
            </label>
            <label>
                <span>Catatan (opsional)</span>
                <x-filament::input.wrapper>
                    <textarea class="leader-textarea" name="message" rows="2" maxlength="500">{{ old('message') }}</textarea>
                </x-filament::input.wrapper>
            </label>
            <div class="leader-actions">
                <x-filament::button type="submit" :disabled="$available > 0 || $teams->isEmpty()">Kirim permintaan</x-filament::button>
            </div>
        </form>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
