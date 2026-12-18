<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="text-2xl font-semibold leading-tight text-slate-900">
                Permintaan Nomor Antar Tim
            </h2>
            <p class="mt-1 text-sm text-slate-600">Minta nomor ke tim lain. Marketing Utama dari semua channel di tim tujuan dapat menyetujui atau menolak permintaan.</p>
        </div>
    </x-slot>

    <div class="py-8">
        <div class="page-wrap space-y-6">
            @if (session('success'))
                <div class="status-success fade-in-up">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="status-error fade-in-up">
                    <ul class="list-disc pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="panel fade-in-up">
                <h3 class="section-title">Buat Permintaan Baru</h3>
                <p class="section-subtitle">Permintaan tersedia jika tidak ada stok tim yang siap dicopy. Nomor invalid, ditahan, atau sedang direservasi tetap terkunci dan tidak menghalangi permintaan.</p>
                <p class="mt-2 text-sm">Siap dicopy: {{ $stockAvailability['available'] }}.
                    Belum dihubungi tetapi belum siap dicopy: {{ max(0, $stockAvailability['uncontacted'] - $stockAvailability['available']) }}.
                    Penugasan dan data bermasalah harus ditinjau Superadmin; tidak diperbaiki otomatis.</p>

                <form class="mt-4 grid gap-4" method="POST" action="{{ route('leader.requests.store') }}">
                    @csrf
                    <div>
                        <x-input-label for="recipient_team_id" value="Minta Nomor ke Tim" />
                        <select id="recipient_team_id" name="recipient_team_id" class="mt-1 block w-full" required>
                            <option value="">-- Pilih Tim --</option>
                            @foreach ($teams as $team)
                                <option value="{{ $team->id }}" @selected(old('recipient_team_id') == $team->id)>
                                    {{ $team->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="amount" value="Jumlah Nomor" />
                        <x-text-input id="amount" name="amount" type="number" min="1" :max="\App\Models\User::TARGET_LEADER" value="{{ old('amount', 1) }}" class="mt-1 block w-full" required />
                    </div>
                    <div class="md:col-span-2">
                        <x-input-label for="message" value="Catatan / Alasan (opsional)" />
                        <textarea id="message" name="message" rows="3" class="mt-1 block w-full">{{ old('message') }}</textarea>
                    </div>
                    <div class="md:col-span-2 flex items-end">
                        <x-primary-button>Kirim Permintaan</x-primary-button>
                    </div>
                </form>
            </div>

            <div class="panel fade-in-up">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="section-title">Riwayat Permintaan</h3>
                        <p class="section-subtitle">Lihat pemohon, tim asal, tim sumber nomor, dan Marketing Utama yang menanggapi.</p>
                    </div>
                    <div class="text-sm text-slate-500">Menunggu tanggapan timmu: {{ $pendingCount }} · Total: {{ $requests->total() }}</div>
                </div>

                <div class="table-wrap mt-4">
                    <table class="table-clean">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Pemohon / Tim Asal</th>
                                <th>Minta ke Tim</th>
                                <th>Jumlah</th>
                                <th>Status</th>
                                <th>Respon</th>
                                <th>Ditanggapi Oleh</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($requests as $requestItem)
                                <tr>
                                    <td>{{ $requestItem->created_at->format('d M Y H:i') }}</td>
                                    <td>
                                        <div>{{ $requestItem->requester?->name ?? 'Pengguna tidak tersedia' }}</div>
                                        <div class="text-xs text-slate-500">Tim {{ $requestItem->requesterTeam?->name ?? 'tidak tersedia' }}</div>
                                    </td>
                                    <td>{{ $requestItem->recipientTeam?->name ?? 'Tim tidak tercatat' }}</td>
                                    <td>{{ $requestItem->amount }}</td>
                                    <td>
                                        <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-semibold
                                            @if ($requestItem->status === 'pending') border-slate-300 bg-slate-100 text-slate-700
                                            @elseif ($requestItem->status === 'approved') border-emerald-200 bg-emerald-50 text-emerald-700
                                            @else border-rose-200 bg-rose-50 text-rose-700
                                            @endif">
                                            {{ ucfirst($requestItem->status) }}
                                        </span>
                                    </td>
                                    <td>
                                        <p>{{ $requestItem->response_message ?? '-' }}</p>
                                        @if ($requestItem->message)
                                            <p class="mt-1 text-xs text-slate-500">Catatan pemohon: {{ $requestItem->message }}</p>
                                        @endif
                                        @if ($requestItem->logs->isNotEmpty())
                                            <details class="mt-2 text-xs">
                                                <summary class="cursor-pointer text-slate-600">Riwayat aktivitas</summary>
                                                <ul class="mt-2 space-y-2">
                                                    @foreach ($requestItem->logs->sortBy('id') as $log)
                                                        <li>{{ $log->actor?->name ?? 'Pengguna tidak tersedia' }}: {{ $log->note }}</li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                    </td>
                                    <td>
                                        @php($responseLog = $requestItem->logs->last(fn ($log) => $log->status === $requestItem->status))
                                        @if (! $requestItem->isPending())
                                            <div>{{ $requestItem->isApproved() ? 'Disetujui oleh' : 'Ditolak oleh' }} {{ $requestItem->respondedBy?->name ?? $responseLog?->actor?->name ?? '-' }}</div>
                                            <div class="text-xs text-slate-500">{{ $requestItem->responded_at?->format('d M Y H:i') }}</div>
                                        @else
                                            Menunggu tanggapan
                                        @endif
                                    </td>
                                    <td>
                                        @if ($requestItem->canRespond(auth()->user()))
                                            <div class="flex flex-wrap gap-2">
                                                <form method="POST" action="{{ route('leader.requests.approve', $requestItem) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn-main px-3 py-2 text-xs">Setujui</button>
                                                </form>
                                                <form method="POST" action="{{ route('leader.requests.reject', $requestItem) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn-subtle px-3 py-2 text-xs">Tolak</button>
                                                </form>
                                            </div>
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-4 py-4 text-slate-500">Belum ada permintaan nomor.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    {{ $requests->links() }}
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
