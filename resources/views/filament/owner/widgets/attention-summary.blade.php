<x-filament-widgets::widget>
    <div class="owner-grid-2">
        <x-filament::section
            heading="Permintaan Stok Pending"
            description="Permintaan transfer nomor antar team yang masih menunggu persetujuan."
        >
            <p class="owner-table-hint">Jika ada kolom tersembunyi, geser tabel.</p>
            <div class="owner-table-wrap" tabindex="0" role="region" aria-label="Tabel permintaan stok; dapat digeser secara horizontal">
                <table class="owner-table">
                    <thead>
                        <tr>
                            <th>Pemohon</th>
                            <th>Dari &rarr; Tujuan</th>
                            <th class="owner-num">Jumlah</th>
                            <th>Waktu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pendingRequests as $req)
                            <tr>
                                <td class="owner-strong">{{ $req->requester?->name ?? '-' }}</td>
                                <td>{{ $req->requesterTeam?->name ?? '-' }} &larr; {{ $req->recipientTeam?->name ?? '-' }}</td>
                                <td class="owner-num owner-strong">{{ number_format($req->amount) }}</td>
                                <td class="owner-muted" style="white-space: nowrap;">{{ $req->created_at?->diffForHumans() }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="owner-empty"><span class="owner-empty-content"><x-filament::icon icon="heroicon-o-check-circle" aria-hidden="true" /> Tidak ada permintaan stok pending.</span></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section
            heading="Reservasi Pending / Perlu Pemeriksaan"
            description="Batch reservasi copy yang masih tertahan, tidak pasti, atau membutuhkan tinjauan."
        >
            <p class="owner-table-hint">Jika ada kolom tersembunyi, geser tabel.</p>
            <div class="owner-table-wrap" tabindex="0" role="region" aria-label="Tabel reservasi; dapat digeser secara horizontal">
                <table class="owner-table">
                    <thead>
                        <tr>
                            <th>Pelaku</th>
                            <th>Team / Channel</th>
                            <th>Status</th>
                            <th class="owner-num">Item</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($attentionBatches as $batch)
                            <tr>
                                <td class="owner-strong">{{ $batch->actor_name }} (#{{ $batch->actor_id }})</td>
                                <td class="owner-muted">{{ $batch->team?->name ?? ('#'.$batch->team_id) }} / {{ $batch->marketing_channel }}</td>
                                <td>
                                    <x-filament::badge :color="$batch->needs_review || $batch->clipboard_uncertain ? 'danger' : 'warning'">
                                        {{ $batch->status }}
                                    </x-filament::badge>
                                    @if ($batch->needs_review)
                                        <span class="owner-muted owner-pill-danger" style="display: block;">Perlu review</span>
                                    @endif
                                    @if ($batch->clipboard_uncertain)
                                        <span class="owner-muted owner-pill-warning" style="display: block;">Clipboard tidak pasti</span>
                                    @endif
                                </td>
                                <td class="owner-num owner-strong">{{ $batch->items_count }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="owner-empty"><span class="owner-empty-content"><x-filament::icon icon="heroicon-o-clipboard-document-check" aria-hidden="true" /> Tidak ada reservasi pending atau perlu pemeriksaan.</span></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-widgets::widget>
