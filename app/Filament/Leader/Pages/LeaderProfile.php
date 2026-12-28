<?php

namespace App\Filament\Leader\Pages;

class LeaderProfile extends LeaderPage
{
    protected static ?string $slug = 'profil';

    protected static ?string $title = 'Profil';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.leader.pages.profile';

    protected function getViewData(): array
    {
        return ['leader' => $this->leader()];
    }
}
