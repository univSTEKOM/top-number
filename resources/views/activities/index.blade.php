<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">Riwayat Aktivitas Marketing</h2></x-slot>
    <div class="py-8"><div class="page-wrap"><div class="panel">
        <p class="section-subtitle">Target harian dihitung dari jumlah nomor yang berhasil disalin. Waktu penyalinan merupakan perkiraan dari browser yang disesuaikan dengan waktu server (zona {{ config('app.timezone') }}). Riwayat kontak sebelumnya memuat status Sudah Dihubungi atau Belum Dihubungi yang tercatat saat itu.</p>
        <form method="GET" class="my-4 flex flex-wrap gap-3">
            <select name="channel"><option value="">Semua channel</option>@foreach (\App\Models\User::allMarketingChannels() as $channel)<option value="{{ $channel }}" @selected(request('channel') === $channel)>{{ $channel }}</option>@endforeach</select>
            <select name="source"><option value="">Semua sumber</option><option value="clipboard_copy" @selected(request('source') === 'clipboard_copy')>Nomor berhasil disalin</option><option value="legacy_status" @selected(request('source') === 'legacy_status')>Status kontak sebelumnya</option><option value="administrative_hold" @selected(request('source') === 'administrative_hold')>Penutupan administratif tanpa kredit target</option></select>
            <input type="date" name="start_date" value="{{ request('start_date') }}" aria-label="Tanggal aktivitas mulai">
            <input type="date" name="end_date" value="{{ request('end_date') }}" aria-label="Tanggal aktivitas akhir">
            <button class="btn-main">Terapkan</button>
            <a class="btn-subtle" href="{{ route($isAdmin ? 'superadmin.activities.export' : 'leader.activities.export', request()->query()) }}">Export aktivitas CSV</a>
        </form>
        <p class="section-subtitle">Agregasi copy sesuai filter, berdasarkan identitas, tim dan channel snapshot saat aktivitas; tidak mengikuti konfigurasi akun sekarang.</p>
        <div class="table-wrap"><table class="table-clean"><thead><tr><th>Identitas historis</th><th>Nama snapshot</th><th>Tim ID</th><th>Channel</th><th>Nomor berhasil disalin</th></tr></thead><tbody>
            @foreach ($summaries as $summary)<tr><td>{{ $summary->identity }}</td><td>{{ $summary->actor_name ?? 'Tidak diketahui' }}</td><td>{{ $summary->team_id ?? '?' }}</td><td>{{ $summary->marketing_channel }}</td><td>{{ $summary->total }}</td></tr>@endforeach
        </tbody></table></div>
        <div class="table-wrap"><table class="table-clean"><thead><tr><th>Tim ID</th><th>Marketing Utama</th><th>Channel</th><th>Nomor</th><th>Sumber</th><th>Status tercatat</th><th>Waktu</th></tr></thead><tbody>
            @forelse ($activities as $activity)
                <tr><td>{{ $activity->team_id ?? 'Belum terverifikasi' }}</td><td>{{ $activity->actorLabel() }}</td><td>{{ $activity->marketing_channel }}</td>
                    <td>{{ $isAdmin || ((int) $activity->user_id === (int) auth()->id() && $activity->source === 'clipboard_copy') ? $activity->phone : '••••'.substr($activity->phone, -4) }}</td>
                    <td>{{ match ($activity->source) { 'clipboard_copy' => 'Nomor berhasil disalin', 'administrative_hold' => 'Penutupan administratif (tanpa kredit target)', default => 'Status kontak sebelumnya' } }}{{ $activity->review_required ? ' (perlu tinjauan)' : '' }}</td><td>{{ $activity->is_contacted ? 'Sudah Dihubungi / terkunci' : 'Belum Dihubungi' }}</td><td>{{ $activity->occurred_at?->format('d M Y H:i') ?? 'Waktu tidak diketahui' }}</td></tr>
            @empty<tr><td colspan="7">Belum ada aktivitas untuk filter ini.</td></tr>@endforelse
        </tbody></table></div>
        {{ $activities->links() }}
    </div></div></div>
</x-app-layout>
