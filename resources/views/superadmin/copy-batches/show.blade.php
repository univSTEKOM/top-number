<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">Tinjauan Batch {{ $batch->id }}</h2></x-slot>
    <div class="py-8"><div class="page-wrap space-y-6">
        <div class="panel">
            @if (session('success'))<p role="status">{{ session('success') }}</p>@endif
            @foreach ($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
            <p>Pelaku snapshot: {{ $batch->actor_name }} (#{{ $batch->actor_id }}); tim #{{ $batch->team_id }}; {{ $batch->marketing_channel }}.</p>
            <p>Dibuat {{ $batch->created_at->format('d M Y H:i:s') }} ({{ $batch->created_at->diffForHumans() }}). Status: {{ $batch->status }}.</p>
            <p>Clipboard: {{ $batch->clipboard_uncertain ? 'tidak pasti' : 'belum ada ketidakpastian tercatat' }}. {{ $batch->review_reason }}</p>
            <p>Retry terakhir: {{ $batch->last_retry_at?->format('d M Y H:i:s') ?? '-' }}. Percobaan terakhir: {{ $batch->last_attempt_at?->format('d M Y H:i:s') ?? '-' }}.</p>
            <h3 class="section-title mt-4">{{ $batch->items->count() }} nomor tertahan</h3>
            @foreach ($batch->items as $item)<p>#{{ $item->original_contact_id }} - {{ $item->contact_name }} - {{ $item->phone }} - {{ $item->city }}</p>@endforeach
            @if (in_array($batch->status, ['prepared', 'review'], true))
                <form method="POST" action="{{ route('superadmin.copy-batches.resolve', $batch) }}" class="mt-4 space-y-3">
                    @csrf
                    <p>Jika hasil clipboard tidak pasti, jangan lepaskan nomor. Penutupan konservatif mempertahankan penguncian dan tidak dihitung sebagai copy berhasil.</p>
                    <select name="action" required aria-label="Keputusan administratif">
                        <option value="hold">Tahan untuk tinjauan (review)</option>
                        <option value="resume">Izinkan pelaku melanjutkan batch yang sama</option>
                        <option value="consume">Tutup konservatif: nomor tetap terkunci, tanpa kredit target</option>
                        @if (!$batch->clipboard_uncertain && !$batch->attempts->contains(fn ($a) => $a->status !== 'failed'))<option value="cancel">Batalkan: sudah dipastikan aman untuk dilepas</option>@endif
                    </select>
                    <textarea name="reason" required minlength="10" maxlength="2000" placeholder="Alasan dan hasil pemeriksaan" class="block w-full"></textarea>
                    <label class="block"><input name="acknowledged" type="checkbox" value="1" required> Saya telah meninjau kemungkinan nomor sudah disalin dan memahami dampak keputusan ini.</label>
                    <button class="btn-main">Catat keputusan untuk batch ini</button>
                </form>
            @endif
        </div>
        <div class="panel"><h3 class="section-title">Percobaan clipboard</h3>
            @forelse ($batch->attempts as $attempt)<p>{{ $attempt->id }}: {{ $attempt->status }}, {{ $attempt->started_at->format('d M Y H:i:s') }}; {{ $attempt->failure_reason }}</p>@empty<p>Tidak ada catatan percobaan dari protokol baru.</p>@endforelse
        </div>
        <div class="panel"><h3 class="section-title">Audit trail</h3>
            @foreach ($events as $event)<p>{{ $event->occurred_at->format('d M Y H:i:s') }} - {{ $event->event }} - {{ $event->actor_name }} (#{{ $event->actor_id }}, {{ $event->actor_role }}) - {{ $event->from_status }} &rarr; {{ $event->to_status }} - {{ $event->reason }}</p>
                @if ($event->event === 'copy_confirmed')<p class="text-sm">Waktu laporan: {{ $event->metadata['reported_time'] ?? '-' }}; estimasi {{ $event->metadata['time_estimate']['method'] ?? 'legacy_client_estimate' }};
                    ketidakpastian jaringan ±{{ $event->metadata['time_estimate']['uncertainty_ms'] ?? '?' }} ms. {{ ($event->metadata['date_boundary_uncertain'] ?? false) ? 'PERLU TINJAUAN: rentang estimasi melintasi tanggal.' : '' }} Bukan attestation waktu clipboard OS.</p>@endif
            @endforeach
            {{ $events->links() }}
        </div>
    </div></div>
</x-app-layout>
