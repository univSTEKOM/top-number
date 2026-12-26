<?php

namespace App\Filament\Admin\Resources\CopyBatches\Pages;

use App\Filament\Admin\Resources\CopyBatches\ContactCopyBatchResource;
use Filament\Resources\Pages\ViewRecord;

class ViewContactCopyBatch extends ViewRecord
{
    protected static string $resource = ContactCopyBatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContactCopyBatchResource::resolveAction(),
        ];
    }
}
