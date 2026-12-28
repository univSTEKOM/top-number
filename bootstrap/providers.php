<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\AssistantPanelProvider;
use App\Providers\Filament\LeaderPanelProvider;
use App\Providers\Filament\OwnerPanelProvider;

return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
    OwnerPanelProvider::class,
    LeaderPanelProvider::class,
    AssistantPanelProvider::class,
];
