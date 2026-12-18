<x-app-layout>
    <x-slot name="header"><h2 class="font-semibold text-xl">Reservasi Copy dan Tinjauan</h2></x-slot>
    <div class="py-8"><div class="page-wrap space-y-6">
        <div class="panel"><p>Tidak ada expiry atau pelepasan massal. Nomor yang mungkin sudah disalin harus tetap terkunci.</p>
            <form method="GET" class="my-4 flex flex-wrap gap-3">
                <select name="status">@foreach (['attention','unresolved','prepared','review','completed','cancelled','consumed','all'] as $status)<option @selected(request('status', 'attention') === $status)>{{ $status }}</option>@endforeach</select>
                <input name="actor_id" type="number" min="1" value="{{ request('actor_id') }}" placeholder="ID snapshot pelaku">
                <input name="team_id" type="number" min="1" value="{{ request('team_id') }}" placeholder="ID tim">
                <label><input name="flagged" type="checkbox" value="1" @checked(request('flagged'))> Perlu tinjauan</label>
                <button class="btn-main">Terapkan</button>
            </form>
            <div class="table-wrap"><table class="table-clean"><thead><tr><th>Batch / pelaku</th><th>Tim / channel</th><th>Dibuat / umur</th><th>Status</th><th>Item / retry</th><th>Tindakan</th></tr></thead><tbody>
                @forelse ($batches as $batch)<tr>
                    <td>{{ $batch->id }}<br>{{ $batch->actor_name }} (#{{ $batch->actor_id }})</td>
                    <td>#{{ $batch->team_id }} / {{ $batch->marketing_channel }}</td>
                    <td>{{ $batch->created_at->format('d M Y H:i:s') }}<br>{{ $batch->created_at->diffForHumans() }}</td>
                    <td>{{ $batch->status }}{{ $batch->needs_review ? ' - perlu tinjauan' : '' }}<br>{{ $batch->clipboard_uncertain ? 'Clipboard tidak pasti' : 'Belum ada ketidakpastian tercatat' }}</td>
                    <td>{{ $batch->items->count() }} nomor; {{ $batch->attempt_count }} percobaan<br>Retry: {{ $batch->last_retry_at?->format('d M Y H:i:s') ?? '-' }}</td>
                    <td><a class="btn-subtle" href="{{ route('superadmin.copy-batches.show', $batch) }}">Periksa item dan audit</a></td>
                </tr>@empty<tr><td colspan="6">Tidak ada batch untuk filter ini.</td></tr>@endforelse
            </tbody></table></div>{{ $batches->links() }}
        </div>
        <div class="panel"><h3 class="section-title">Sinyal aktivitas dalam {{ config('contact_copy.monitor_window_minutes') }} menit terakhir</h3>
            <p>Sinyal merupakan petunjuk untuk ditinjau, bukan bukti penyalahgunaan atau bukti clipboard OS.</p>
            @forelse ($signals as $signal)<p>{{ $signal->actor_name }} (#{{ $signal->actor_id }}): {{ $signal->event }} = {{ $signal->total }}</p>@empty<p>Tidak ada sinyal.</p>@endforelse
        </div>
    </div></div>
</x-app-layout>
