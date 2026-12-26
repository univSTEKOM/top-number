<?php

namespace App\Filament\Admin\Resources;

use Filament\Resources\Resource;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

abstract class SuperAdminResource extends Resource
{
    protected static bool $readOnly = true;

    protected static bool $allowDelete = false;

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $user = auth()->user();

        if (! $user || ! $user->isSuperAdmin() || ! $user->isActive()) {
            return Response::deny('Hanya Superadmin aktif yang diizinkan.');
        }

        $actionName = $action instanceof UnitEnum ? $action->name : $action;

        if (in_array($actionName, ['viewAny', 'view'], true)) {
            return static::canSuperAdminView($record)
                ? Response::allow()
                : Response::deny('Data ini di luar kewenangan Superadmin.');
        }

        if ($actionName === 'create') {
            return ! static::$readOnly
                ? Response::allow()
                : Response::deny('Resource ini bersifat read-only.');
        }

        if ($actionName === 'update') {
            return ! static::$readOnly && static::canSuperAdminMutate($record)
                ? Response::allow()
                : Response::deny('Perubahan data ini tidak diizinkan.');
        }

        if ($actionName === 'delete') {
            return ! static::$readOnly && static::$allowDelete && static::canSuperAdminDelete($record)
                ? Response::allow()
                : Response::deny('Penghapusan data ini tidak diizinkan.');
        }

        return Response::deny('Tindakan ini tidak diizinkan pada panel Superadmin.');
    }

    protected static function canSuperAdminView(?Model $record): bool
    {
        return true;
    }

    protected static function canSuperAdminMutate(?Model $record): bool
    {
        return true;
    }

    protected static function canSuperAdminDelete(?Model $record): bool
    {
        return static::$allowDelete;
    }
}
