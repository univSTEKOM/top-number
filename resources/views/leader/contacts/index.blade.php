<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">Stok Tim - {{ $channelLabel }}</h2></x-slot>
    <div role="status" aria-atomic="true" class="pointer-events-none fixed inset-x-4 top-4 z-[110] flex justify-end">
        <p id="copy-success-toast" class="status-success shadow-lg empty:hidden"></p>
    </div>
    <div class="py-8"><div class="page-wrap space-y-6">
        <div class="panel">
            <h3 class="section-title">Stok bersama tim</h3>
            <p class="section-subtitle">Semua channel menggunakan stok tim yang sama. Pilih nomor lalu copy; target bertambah setelah clipboard berhasil dan aktivitas tercatat.</p>
            <p class="section-subtitle">Nomor lengkap diberikan saat copy direservasi. Status kontak sebelumnya dapat dilihat di riwayat aktivitas.</p>
            <form method="GET" class="mt-4 grid gap-3 md:grid-cols-4">
                <input name="q" value="{{ $uiFilters['q'] ?? '' }}" placeholder="Cari perusahaan, nomor, kota">
                <select name="sub_leader_id"><option value="">Semua asisten</option>
                    @foreach ($subLeaders as $assistant)<option value="{{ $assistant->id }}" @selected($selectedSubLeaderId === $assistant->id)>{{ $assistant->name }} ({{ $assistant->contacts_entered_count }})</option>@endforeach
                </select>
                <select name="city"><option value="">Semua kota</option>@foreach ($cityOptions as $city)<option @selected(($uiFilters['city'] ?? '') === $city)>{{ $city }}</option>@endforeach</select>
                <select name="status">@foreach (['uncontacted' => 'Belum dihubungi', 'contacted' => 'Sudah dihubungi / bukti lama', 'all' => 'Semua status'] as $value => $label)<option value="{{ $value }}" @selected($uiFilters['status'] === $value)>{{ $label }}</option>@endforeach</select>
                <select name="period">@foreach (['all' => 'Bulan aktif', '7d' => '7 hari', '30d' => '30 hari', 'custom' => 'Tanggal input'] as $value => $label)<option value="{{ $value }}" @selected($filters['period'] === $value)>{{ $label }}</option>@endforeach</select>
                <input type="date" name="start_date" value="{{ $filters['start_date'] }}" aria-label="Tanggal mulai">
                <input type="date" name="end_date" value="{{ $filters['end_date'] }}" aria-label="Tanggal akhir">
                <select name="per_page">@foreach ([10,20,50,100] as $size)<option @selected($uiFilters['per_page'] === $size)>{{ $size }}</option>@endforeach</select>
                <button class="btn-main">Terapkan</button>
                <a class="btn-subtle" href="{{ route('leader.contacts.index') }}">Reset</a>
                <a class="btn-subtle" href="{{ route('leader.contacts.export', request()->query()) }}">Export CSV</a>
            </form>
        </div>
        <div class="panel">
            <h3 class="section-title">Daftar Nomor</h3>
            <p>Total ditemukan: {{ number_format($contacts->total()) }}. Export mengikuti filter dan menyamarkan nomor agar tidak melewati proses copy.</p>
            <div id="copy-feedback" role="status" aria-live="polite" class="my-3"></div>
            <div id="copy-recovery" class="space-y-2"></div>
            <button type="button" id="bulk-copy-btn" class="btn-main my-3">Copy nomor terpilih</button>
            <div class="table-wrap"><table class="table-clean"><thead><tr>
                <th><input type="checkbox" id="select-copy-page" aria-label="Pilih semua nomor tersedia di halaman ini"></th>
                <th>Nama Perusahaan</th><th>Nomor</th><th>Kota</th><th>Input Oleh</th><th>Status Bersama</th><th>Tanggal Input</th><th>Aksi</th>
            </tr></thead><tbody>
            @forelse ($contacts as $contact)
                @php
                    $contacted = $contact->isContacted();
                    $reserved = $contact->isReservedForCopy();
                    $conflict = $contact->requiresLegacyReview();
                    $invalid = ! $contact->isCanonicalPhone();
                    $statusLabel = $contact->stockStatusLabel();
                @endphp
                <tr data-contact-id="{{ $contact->id }}">
                    <td><input type="checkbox" class="copy-selection" value="{{ $contact->id }}" @disabled($contacted || $reserved || $conflict || $invalid || $contact->phone_claimed) aria-label="Pilih {{ $contact->contact_name }}"></td>
                    <td>{{ $contact->contact_name ?? '-' }}</td><td>{{ '****'.substr($contact->phone, -4) }}</td><td>{{ $contact->city ?? '-' }}</td>
                    <td>{{ $contact->inputBy?->name ?? $contact->subLeader?->name ?? '-' }}</td>
                    <td><span @class(['shared-status', 'contacted-badge' => $statusLabel === 'Sudah Dihubungi'])>{{ $statusLabel }}</span></td>
                    <td>{{ $contact->created_at->format('d M Y H:i') }}</td>
                    <td><button type="button" class="btn-subtle copy-one" data-id="{{ $contact->id }}" @disabled($contacted || $reserved || $conflict || $invalid || $contact->phone_claimed)>Copy nomor</button></td>
                </tr>
            @empty
                <tr><td colspan="8">Tidak ada stok untuk filter ini. Akun harus ditugaskan ke tim.</td></tr>
            @endforelse
            </tbody></table></div>
            <div class="mt-4">{{ $contacts->links() }}</div>
        </div>
        <div class="panel"><h3 class="section-title">Rekap aktivitas tim per bulan</h3>
            <p class="section-subtitle">Setiap nomor yang berhasil disalin menambah target harian. Kolom data lama menghitung catatan yang sebelumnya berstatus Sudah Dihubungi.</p>
            <table class="table-clean"><thead><tr><th>Bulan</th><th>Nomor berhasil disalin</th><th>Tercatat sudah dihubungi (data lama)</th></tr></thead><tbody>
                @forelse ($monthlyContactedData as $month)<tr><td>{{ $month['label'] }}</td><td>{{ $month['count'] }}</td><td>{{ $month['legacy'] }}</td></tr>@empty<tr><td colspan="3">Belum ada aktivitas tercatat.</td></tr>@endforelse
            </tbody></table>
            <a class="btn-subtle" href="{{ route('leader.activities.index') }}">Riwayat aktivitas dan export</a>
        </div>
    </div></div>
    <script type="application/json" id="contact-copy-config">{!! json_encode([
        'prepareUrl' => route('leader.contacts.copy.prepare'),
        'baseUrl' => url('/leader/contacts/copy'),
        'storageKey' => 'rekap-copy-' . auth()->id(),
        'pending' => $pendingBatches->map(fn ($batch) => ['id' => $batch->id, 'status' => $batch->status, 'ids' => $batch->items->pluck('original_contact_id')->map(fn ($id) => (int) $id)->all()])->all(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @vite('resources/js/contact-copy.js')
</x-app-layout>
