<?php

namespace App\Filament\Admin\Resources\CopyBatches\Pages;

use App\Filament\Admin\Resources\CopyBatches\ContactCopyBatchResource;
use App\Filament\Admin\Widgets\AdminCopySignalsWidget;
use Filament\Resources\Pages\ListRecords;

class ListContactCopyBatches extends ListRecords
{
    protected static string $resource = ContactCopyBatchResource::class;

    protected function getFooterWidgets(): array
    {
        return [
            AdminCopySignalsWidget::class,
        ];
    }
}
