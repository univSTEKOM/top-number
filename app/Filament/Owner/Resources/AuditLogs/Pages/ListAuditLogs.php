<?php

namespace App\Filament\Owner\Resources\AuditLogs\Pages;

use App\Filament\Owner\Resources\AuditLogs\AuditLogResource;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;
}
