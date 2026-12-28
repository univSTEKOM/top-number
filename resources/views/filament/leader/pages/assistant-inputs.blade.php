<x-filament-panels::page>
    @include('filament.leader.partials.activity-tabs', ['showInputs' => true])

    {{ $this->table }}
</x-filament-panels::page>
