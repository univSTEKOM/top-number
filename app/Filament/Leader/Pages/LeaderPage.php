<?php

namespace App\Filament\Leader\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;

abstract class LeaderPage extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->canAccessPanel(Filament::getPanel('leader')) ?? false;
    }

    protected function leader(): User
    {
        abort_unless(static::canAccess(), 403);

        return auth()->user();
    }
}
