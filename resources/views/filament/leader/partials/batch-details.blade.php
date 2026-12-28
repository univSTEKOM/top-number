<dl class="leader-list">
    <div class="leader-row"><dt>ID batch</dt><dd>{{ $batch->id }}</dd></div>
    <div class="leader-row"><dt>Pelaku (snapshot)</dt><dd>{{ $batch->actor_name }}</dd></div>
    <div class="leader-row"><dt>Channel (snapshot)</dt><dd>{{ $batch->marketing_channel }}</dd></div>
    <div class="leader-row"><dt>Tim ID</dt><dd>{{ $batch->team_id }}</dd></div>
    <div class="leader-row"><dt>Jumlah nomor</dt><dd>{{ $batch->items_count }}</dd></div>
    <div class="leader-row"><dt>Status batch</dt><dd>{{ $batch->status }}</dd></div>
    <div class="leader-row"><dt>Waktu copy tercatat</dt><dd>{{ $batch->copied_at?->format('d M Y H:i:s') ?? '—' }}</dd></div>
</dl>
