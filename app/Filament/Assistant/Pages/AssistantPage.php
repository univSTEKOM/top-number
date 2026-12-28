<?php

namespace App\Filament\Assistant\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;

abstract class AssistantPage extends Page
{
    public static function canAccess(): bool
    {
        return auth()->user()?->canAccessPanel(Filament::getPanel('asisten-marketing')) ?? false;
    }

    protected static function assistant(): User
    {
        abort_unless(static::canAccess(), 403);

        return auth()->user();
    }
}
