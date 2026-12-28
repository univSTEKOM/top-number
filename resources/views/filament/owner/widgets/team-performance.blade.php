<x-filament-widgets::widget>
    <x-filament::section
        heading="Stok & Performa Setiap Team"
        description="Total kontak (aktif & arsip), ketersediaan stok periode berjalan, dan jumlah sudah dihubungi lintas team."
    >
        <p class="owner-table-hint">Jika ada kolom tersembunyi, geser tabel.</p>
        <div class="owner-table-wrap" tabindex="0" role="region" aria-label="Tabel stok dan performa team; dapat digeser secara horizontal">
            <table class="owner-table">
                <thead>
                    <tr>
                        <th>Team</th>
                        <th class="owner-num">MU / AM</th>
                        <th class="owner-num">Total Kontak</th>
                        <th class="owner-num">Stok Tersedia</th>
                        <th class="owner-num">Belum Dihubungi</th>
                        <th class="owner-num">Sudah Dihubungi</th>
                        <th class="owner-num">Invalid / Review</th>
                        <th class="owner-num">Dihubungi Hari Ini</th>
                        <th class="owner-num">Dihubungi Bulan Ini</th>
                        <th class="owner-num">Req Pending</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($teams as $team)
                        <tr>
                            <td><span class="owner-team-badge">{{ $team['team_name'] }}</span></td>
                            <td class="owner-num owner-muted">{{ $team['leaders_count'] }} / {{ $team['assistants_count'] }}</td>
                            <td class="owner-num">
                                <span class="owner-strong">{{ number_format($team['total_contacts']) }}</span>
                                <span class="owner-muted" style="display: block;">
                                    Aktif: {{ number_format($team['active_contacts']) }} | Arsip: {{ number_format($team['archived_contacts']) }}
                                </span>
                            </td>
                            <td class="owner-num owner-pill-success">{{ number_format($team['available_stock']) }}</td>
                            <td class="owner-num">{{ number_format($team['uncontacted']) }}</td>
                            <td class="owner-num">{{ number_format($team['contacted']) }}</td>
                            <td class="owner-num {{ $team['invalid_or_review'] > 0 ? 'owner-pill-danger' : 'owner-muted' }}">
                                {{ number_format($team['invalid_or_review']) }}
                            </td>
                            <td class="owner-num owner-strong">{{ number_format($team['copied_in_range']) }}</td>
                            <td class="owner-num">{{ number_format($team['copied_this_month']) }}</td>
                            <td class="owner-num owner-muted">
                                Masuk: {{ $team['pending_incoming'] }} | Keluar: {{ $team['pending_outgoing'] }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="owner-empty">Belum ada data team.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
