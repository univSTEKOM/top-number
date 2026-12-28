@use('App\Filament\Leader\Pages\LeaderActivities')
@use('App\Filament\Leader\Pages\LeaderAssistantInputs')

<x-filament::tabs label="Jenis aktivitas">
    <x-filament::tabs.item tag="a" :href="LeaderActivities::getUrl(panel: 'leader')" :active="! $showInputs">
        Copy &amp; status kontak
    </x-filament::tabs.item>
    <x-filament::tabs.item tag="a" :href="LeaderAssistantInputs::getUrl(panel: 'leader')" :active="$showInputs">
        Input Asisten Marketing
    </x-filament::tabs.item>
</x-filament::tabs>
