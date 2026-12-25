<?php

namespace App\Filament\Owner\Resources\ContactHistories\Pages;

use App\Filament\Owner\Resources\ContactHistories\ContactHistoryResource;
use Filament\Resources\Pages\ListRecords;

class ListContactHistories extends ListRecords
{
    protected static string $resource = ContactHistoryResource::class;
}
