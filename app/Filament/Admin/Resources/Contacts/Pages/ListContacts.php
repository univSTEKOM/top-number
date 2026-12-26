<?php

namespace App\Filament\Admin\Resources\Contacts\Pages;

use App\Filament\Admin\Resources\Contacts\ContactResource;
use App\Filament\Admin\Widgets\AdminLeaderSummaryWidget;
use Filament\Resources\Pages\ListRecords;

class ListContacts extends ListRecords
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            AdminLeaderSummaryWidget::class,
        ];
    }
}
