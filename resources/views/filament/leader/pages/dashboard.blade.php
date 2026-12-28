<x-filament-panels::page>
    @livewire(\App\Filament\Leader\Widgets\LeaderOverview::class)

    <x-filament::section heading="Grafik aktivitas">
        <div class="leader-chart-layout">
            <div @class(['leader-chart-grid', 'leader-chart-grid-single' => $leader->isSpecialChannel()])>
                @livewire(\App\Filament\Leader\Widgets\LeaderActivityChart::class, ['lazy' => true])
                @unless ($leader->isSpecialChannel())
                    @livewire(\App\Filament\Leader\Widgets\LeaderTeamChart::class, ['showInputTrend' => true, 'lazy' => true], key('team-inputs'))
                @endunless
                <div class="leader-chart-comparison">
                    @livewire(\App\Filament\Leader\Widgets\LeaderTeamChart::class, ['lazy' => true], key('team-comparison'))
                </div>
            </div>
        </div>
    </x-filament::section>
</x-filament-panels::page>
