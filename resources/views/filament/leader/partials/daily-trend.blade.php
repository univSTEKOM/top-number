@php($scale = max(1, $reference, ...$counts))

<figure class="leader-chart-card" data-tone="{{ $tone }}">
    <figcaption class="leader-chart-heading">
        <div>
            <h3>{{ $heading }}</h3>
            <p class="leader-muted">7 hari terakhir</p>
        </div>
        <p class="leader-chart-key">{{ $referenceLabel }} {{ number_format($reference) }}</p>
    </figcaption>

    <div class="leader-trend-plot">
        <div class="leader-trend-guide" aria-hidden="true" style="--target-height: {{ 100 * $reference / $scale }}%"></div>
        <ol class="leader-trend-days" role="list">
            @foreach ($labels as $index => $label)
                @php($count = $counts[$index])
                <li @if ($loop->last) aria-current="date" @endif>
                    <span class="leader-trend-date">{{ $label }}</span>
                    <div class="leader-trend-column" style="--bar-height: {{ 100 * $count / $scale }}%">
                        <span class="leader-trend-count">{{ number_format($count) }}</span>
                        <span class="leader-trend-bar" aria-hidden="true"></span>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</figure>
