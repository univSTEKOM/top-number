<?php

namespace App\Filament\Owner\Resources\Contacts\Pages;

use App\Filament\Owner\Resources\Contacts\ContactResource;
use Filament\Resources\Pages\ListRecords;

class ListContacts extends ListRecords
{
    protected static string $resource = ContactResource::class;
}
