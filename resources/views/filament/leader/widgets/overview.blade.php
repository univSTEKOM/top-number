<x-filament-widgets::widget>
    <x-filament::section class="leader-dashboard-overview-layout">
        <div class="leader-dashboard-overview">
            <div class="leader-dashboard-metric">
                <div class="leader-dashboard-heading">
                    <h2>Copy hari ini</h2>
                    <x-filament::badge :color="$target['remaining'] === 0 ? 'success' : 'primary'">{{ $target['progress'] }}%</x-filament::badge>
                </div>
                <p class="leader-dashboard-value">
                    <strong>{{ number_format($target['contacted']) }}</strong>
                    <span class="leader-muted">/ {{ number_format($target['target']) }} target</span>
                </p>
                <progress class="leader-dashboard-progress" value="{{ $target['progress'] }}" max="100" aria-label="Pencapaian target harian"></progress>
                <p class="leader-muted">
                    {{ $target['remaining'] === 0 ? 'Target tercapai' : 'Sisa '.number_format($target['remaining']).' nomor' }}
                </p>
            </div>

            <div class="leader-dashboard-metric">
                <h2>Stok siap copy</h2>
                <p class="leader-dashboard-value">
                    <strong>{{ number_format($stock['available']) }}</strong>
                    <span class="leader-muted">nomor</span>
                </p>
                <dl class="leader-dashboard-stock" aria-label="Rincian stok tim">
                    <div><dt>Total</dt><dd>{{ number_format($stock['contacts']) }}</dd></div>
                    <div><dt>Dihubungi</dt><dd>{{ number_format($stock['contacted']) }}</dd></div>
                    <div><dt>Direservasi</dt><dd>{{ number_format($stock['reserved']) }}</dd></div>
                </dl>
            </div>

            <div class="leader-dashboard-metric leader-dashboard-recent">
                <div class="leader-dashboard-heading">
                    <h2>Copy terbaru</h2>
                    <x-filament::link size="sm" :href="\App\Filament\Leader\Pages\LeaderActivities::getUrl(panel: 'leader')">Lihat riwayat</x-filament::link>
                </div>

                @if ($recentCopies->isEmpty())
                    <p class="leader-muted leader-recent-list">Belum ada copy terkonfirmasi.</p>
                @else
                    <ul class="leader-recent-list" role="list">
                        @foreach ($recentCopies as $activity)
                            @php($name = $activity->contact_name ?: $activity->visiblePhoneFor($leader))
                            @php($occurredAt = $activity->occurred_at)
                            <li>
                                <span class="leader-recent-name" title="{{ $name }}">{{ $name }}</span>
                                @if ($occurredAt)
                                    <time class="leader-recent-time" datetime="{{ $occurredAt->toIso8601String() }}" title="{{ $occurredAt->format('d M Y H:i') }}">
                                        {{ $occurredAt->format($occurredAt->isToday() ? 'H:i' : 'd M, H:i') }}
                                    </time>
                                @else
                                    <span class="leader-recent-time" title="Waktu tidak diketahui">—</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
