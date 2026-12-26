<?php

namespace App\Filament\Admin\Resources\ContactHistories\Pages;

use App\Filament\Admin\Resources\ContactHistories\ContactHistoryResource;
use Filament\Resources\Pages\ListRecords;

class ListContactHistories extends ListRecords
{
    protected static string $resource = ContactHistoryResource::class;
}
