<div style="display: grid; gap: 0.75rem;">
    <p>Status saat diarsipkan: {{ $record->is_contacted ? 'Sudah Dihubungi' : 'Belum Dihubungi' }}</p>
    <ul style="display: grid; gap: 0.75rem;">
        @forelse ($activities as $activity)
            <li>
                <strong>{{ $activity->actor_name ?: 'Tidak diketahui' }}</strong>
                <p>{{ $activity->marketing_channel }} · {{ match ($activity->source) {
                    'clipboard_copy' => 'Copy', 'administrative_hold' => 'Penutupan administratif', default => 'Status lama',
                } }} · {{ $activity->is_contacted ? 'Sudah dihubungi' : 'Belum dihubungi' }}</p>
                <time>{{ $activity->occurred_at?->format('d M Y H:i') ?? 'Waktu tidak diketahui' }}</time>
            </li>
        @empty
            <li>Belum ada bukti aktivitas untuk kontak ini.</li>
        @endforelse
    </ul>
</div>
