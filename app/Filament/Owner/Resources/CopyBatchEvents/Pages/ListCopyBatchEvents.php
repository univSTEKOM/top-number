<?php

namespace App\Filament\Owner\Resources\CopyBatchEvents\Pages;

use App\Filament\Owner\Resources\CopyBatchEvents\CopyBatchEventResource;
use Filament\Resources\Pages\ListRecords;

class ListCopyBatchEvents extends ListRecords
{
    protected static string $resource = CopyBatchEventResource::class;
}
