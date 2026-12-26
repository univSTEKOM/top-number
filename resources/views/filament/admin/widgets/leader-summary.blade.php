<x-filament-widgets::widget>
    <x-filament::section
        heading="Ringkasan Penugasan Akun Saat Ini"
        description="Jumlah nomor sudah dihubungi sesuai channel & tim akun saat ini (snapshot historis terpisah di Riwayat & Bukti Aktivitas)."
        collapsible
        collapsed
    >
        <div class="owner-table-wrap">
            <table class="owner-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Marketing Utama</th>
                        <th>Team</th>
                        <th class="owner-num">Dihubungi Hari Ini</th>
                        <th class="owner-num">Dihubungi Bulan Ini</th>
                        <th>Input Terakhir</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($leaders as $leader)
                        <tr>
                            <td class="owner-muted">{{ $loop->iteration }}</td>
                            <td class="owner-strong">{{ $leader->name }}</td>
                            <td>{{ $leader->team?->name ?? '-' }}</td>
                            <td class="owner-num owner-pill-success">{{ number_format($leader->contacted_contacts_count) }}</td>
                            <td class="owner-num owner-strong">{{ number_format($leader->contacted_contacts_monthly_count) }}</td>
                            <td class="owner-muted">
                                {{ $leader->contacts_as_leader_max_created_at ? \Carbon\Carbon::parse($leader->contacts_as_leader_max_created_at)->format('d M Y H:i') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="owner-empty">Belum ada akun Marketing Utama.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
