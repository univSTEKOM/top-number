<?php

namespace App\Filament\Owner\Widgets;

use Filament\Widgets\Widget;

class OwnerWelcomeWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.owner.widgets.welcome';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->isOwner() && $user->isActive();
    }
}
