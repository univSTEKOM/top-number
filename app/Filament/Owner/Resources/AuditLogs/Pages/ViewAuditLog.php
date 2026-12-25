<?php

namespace App\Filament\Owner\Resources\AuditLogs\Pages;

use App\Filament\Owner\Resources\AuditLogs\AuditLogResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAuditLog extends ViewRecord
{
    protected static string $resource = AuditLogResource::class;
}
