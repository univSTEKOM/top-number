<?php

namespace App\Filament\Assistant\Pages;

class AssistantProfile extends AssistantPage
{
    protected static ?string $slug = 'profil';

    protected static ?string $title = 'Profil';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.assistant.pages.profile';

    protected function getViewData(): array
    {
        return ['assistant' => static::assistant()];
    }
}
