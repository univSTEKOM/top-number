<div>
    <dl class="leader-list">
        <div class="leader-row"><dt>Catatan pemohon</dt><dd>{{ $record->message ?? '—' }}</dd></div>
        <div class="leader-row"><dt>Tanggapan</dt><dd>{{ $record->response_message ?? '—' }}</dd></div>
    </dl>
    <h3>Log permintaan</h3>
    <ul class="leader-list">
        @forelse ($record->logs->sortBy('id') as $log)
            <li class="leader-row">
                <div><strong>{{ $log->actor?->name ?? 'Pengguna tidak tersedia' }}</strong><p>{{ $log->note }}</p></div>
                <time>{{ $log->created_at?->format('d M Y H:i') }}</time>
            </li>
        @empty
            <li class="leader-muted">Belum ada log.</li>
        @endforelse
    </ul>
</div>
