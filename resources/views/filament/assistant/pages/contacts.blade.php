<x-filament-panels::page>
    @if (session('success'))
        <p role="status">{{ session('success') }}</p>
    @endif

    <x-filament::section heading="Import file">
        <x-slot name="description">
            Kolom wajib: nama_perusahaan, phone{{ $topmatch ? '.' : ', dan kota.' }}
            Gunakan CSV, TXT, XLSX, atau XLS hingga 20 MB.
        </x-slot>

        <form method="POST" action="{{ route('subleader.contacts.import') }}" enctype="multipart/form-data"
            x-data="{ submitting: false }" x-on:submit="submitting = true" x-on:pageshow.window="submitting = false"
            style="display: grid; gap: 0.75rem;">
            @csrf
            <label for="assistant-import-file">Pilih file kontak</label>
            <x-filament::input.wrapper :valid="! $errors->has('file')">
                <x-filament::input type="file" id="assistant-import-file" name="file" accept=".csv,.txt,.xlsx,.xls" required />
            </x-filament::input.wrapper>
            @error('file')
                <p role="alert">{{ $message }}</p>
            @enderror
            <div>
                <x-filament::button type="submit" icon="heroicon-o-arrow-up-tray" x-bind:disabled="submitting">
                    <span x-text="submitting ? 'Mengimpor…' : 'Import file'"></span>
                </x-filament::button>
            </div>
        </form>
    </x-filament::section>

    {{ $this->table }}
</x-filament-panels::page>
