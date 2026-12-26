<x-filament-panels::page>
    <div class="owner-stack">
        <x-filament::section
            heading="Upload File Import Kontak"
            description="Upload data nomor ke tim tujuan dengan validasi duplikat global 7 hari, normalisasi nomor Indonesia (62...), dan validasi kota/perusahaan."
        >
            <form wire:submit="submitImport" class="owner-stack">
                <div class="owner-muted">
                    Kolom wajib: <strong>nama_perusahaan</strong> (atau <code>nama</code>/<code>name</code>),
                    <strong>phone</strong> (atau <code>nomor</code>/<code>no hp</code>), dan
                    <strong>kota</strong> (atau <code>city</code>/<code>wilayah</code>).
                    Baris tanpa nama perusahaan/kota atau berisi nama provinsi dilewati otomatis.
                </div>

                <div class="owner-grid-3">
                    <div>
                        <label class="owner-field-label" for="import-team-id">Tim Tujuan *</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="import-team-id" wire:model.live="teamId" required>
                                <option value="">-- Pilih Tim --</option>
                                @foreach ($this->teams as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('teamId')
                            <p class="owner-pill-danger" style="margin-top: 0.25rem; font-size: 0.75rem;">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="owner-field-label" for="import-leader-id">Marketing Utama (Opsional)</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="import-leader-id" wire:model="leaderId" :disabled="! $teamId">
                                <option value="">-- Opsional --</option>
                                @foreach ($this->teamLeaders as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('leaderId')
                            <p class="owner-pill-danger" style="margin-top: 0.25rem; font-size: 0.75rem;">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label class="owner-field-label" for="import-subleader-id">Asisten Marketing (Opsional)</label>
                        <x-filament::input.wrapper>
                            <x-filament::input.select id="import-subleader-id" wire:model="subLeaderId" :disabled="! $teamId">
                                <option value="">-- Opsional --</option>
                                @foreach ($this->teamAssistants as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </x-filament::input.select>
                        </x-filament::input.wrapper>
                        @error('subLeaderId')
                            <p class="owner-pill-danger" style="margin-top: 0.25rem; font-size: 0.75rem;">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div>
                    <label class="owner-field-label" for="import-file">Pilih File (.csv, .txt, .xlsx, .xls maks 20MB) *</label>
                    <input
                        id="import-file"
                        type="file"
                        wire:model="file"
                        accept=".csv,.txt,.xlsx,.xls"
                        style="display: block; width: 100%; padding: 0.5rem; border: 1px dashed var(--gray-300); border-radius: 0.5rem; font-size: 0.875rem;"
                    />
                    <div wire:loading wire:target="file" class="owner-muted" style="margin-top: 0.25rem;">
                        Mengunggah file...
                    </div>
                    @error('file')
                        <p class="owner-pill-danger" style="margin-top: 0.25rem; font-size: 0.75rem;">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <x-filament::button type="submit" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="submitImport">Import File</span>
                        <span wire:loading wire:target="submitImport">Memproses Import...</span>
                    </x-filament::button>
                </div>
            </form>
        </x-filament::section>

        @if ($summary)
            <x-filament::section heading="Ringkasan Import Terakhir">
                <div class="owner-grid-3">
                    <div class="owner-kpi-card">
                        <div class="owner-kpi-title">Berhasil Disimpan</div>
                        <div class="owner-kpi-value owner-pill-success">{{ number_format($summary['created'] ?? 0) }}</div>
                    </div>
                    <div class="owner-kpi-card">
                        <div class="owner-kpi-title">Duplikat (Dilewati)</div>
                        <div class="owner-kpi-value owner-pill-warning">{{ number_format($summary['skipped_duplicate'] ?? 0) }}</div>
                    </div>
                    <div class="owner-kpi-card">
                        <div class="owner-kpi-title">Tidak Valid / Tidak Lengkap</div>
                        <div class="owner-kpi-value owner-pill-danger">{{ number_format($summary['skipped_invalid'] ?? 0) }}</div>
                    </div>
                </div>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
