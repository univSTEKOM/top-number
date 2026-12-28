<x-filament-widgets::widget>
    @if ($showInputTrend)
        @include('filament.leader.partials.daily-trend')
    @else
        @php($scale = max(1, $reference, ...array_column($rows, 'count')))

        <section class="leader-chart-card" data-tone="{{ $tone }}">
            <header class="leader-chart-heading">
                <div>
                    <h3>{{ $heading }}</h3>
                    <p class="leader-muted">{{ $period }}</p>
                </div>
                @if ($reference > 0)
                    <p class="leader-chart-key">{{ $referenceLabel }} {{ number_format($reference) }}</p>
                @endif
            </header>

            <ul class="leader-comparison-rows" role="list" style="--target-position: {{ 100 * $reference / $scale }}%">
                @forelse ($rows as $row)
                    <li>
                        <div class="leader-comparison-label">
                            <span>{{ $row['label'] }}</span>
                            <strong>{{ number_format($row['count']) }}</strong>
                        </div>
                        <div class="leader-comparison-track" aria-hidden="true" style="--bar-width: {{ 100 * $row['count'] / $scale }}%">
                            <div class="leader-comparison-fill"></div>
                        </div>
                    </li>
                @empty
                    <li class="leader-muted">{{ $emptyMessage }}</li>
                @endforelse
            </ul>
        </section>
    @endif
</x-filament-widgets::widget>
