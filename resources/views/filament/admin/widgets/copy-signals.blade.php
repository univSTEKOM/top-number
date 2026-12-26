<x-filament-widgets::widget>
    <x-filament::section
        heading="Sinyal Aktivitas dalam {{ $minutes }} Menit Terakhir"
        description="Sinyal merupakan petunjuk untuk ditinjau, bukan bukti penyalahgunaan atau bukti clipboard OS."
        collapsible
        :collapsed="$signals->isEmpty()"
    >
        <div class="owner-table-wrap">
            <table class="owner-table">
                <thead>
                    <tr>
                        <th>Pelaku</th>
                        <th>Event</th>
                        <th class="owner-num">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($signals as $signal)
                        <tr>
                            <td class="owner-strong">{{ $signal->actor_name ?? '-' }} (#{{ $signal->actor_id ?? '?' }})</td>
                            <td>
                                <x-filament::badge color="info">{{ $signal->event }}</x-filament::badge>
                            </td>
                            <td class="owner-num owner-strong">{{ number_format($signal->total) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="owner-empty">Tidak ada sinyal aktivitas pada jendela pemantauan ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
