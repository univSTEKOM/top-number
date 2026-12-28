<div>
    <p>Status saat diarsipkan: {{ $record->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi' }}</p>
    <ul class="leader-list">
        @forelse ($record->activities as $activity)
            <li class="leader-row">
                <div>
                    <strong>{{ $activity->actorLabel() }}</strong>
                    <p>{{ $activity->marketing_channel }} · {{ match ($activity->source) {
                        'clipboard_copy' => 'Copy', 'administrative_hold' => 'Penutupan administratif', default => 'Status lama',
                    } }} · {{ $activity->is_contacted ? 'Sudah dihubungi / terkunci' : 'Belum dihubungi' }}</p>
                </div>
                <time>{{ $activity->occurred_at?->format('d M Y H:i:s') ?? 'Waktu tidak diketahui' }}</time>
            </li>
        @empty
            <li class="leader-muted">Belum ada bukti aktivitas untuk kontak ini.</li>
        @endforelse
    </ul>
</div>
