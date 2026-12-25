<?php

namespace App\Filament\Owner\Resources\CopyBatches\Pages;

use App\Filament\Owner\Resources\CopyBatches\ContactCopyBatchResource;
use Filament\Resources\Pages\ListRecords;

class ListContactCopyBatches extends ListRecords
{
    protected static string $resource = ContactCopyBatchResource::class;
}
