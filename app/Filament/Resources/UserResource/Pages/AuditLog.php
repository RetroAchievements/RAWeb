<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Pages\ResourceAuditLog;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class AuditLog extends ResourceAuditLog
{
    protected static string $resource = UserResource::class;

    /**
     * Code reviewers can open the user list to manage developer roles,
     * but a user's audit log is for moderators and admins only.
     *
     * @param array<string, mixed> $parameters
     */
    public static function canAccess(array $parameters = []): bool
    {
        return Auth::user()?->can('manage', User::class) ?? false;
    }

    public function mount(int|string $record): void
    {
        abort_unless(static::canAccess(), 403);

        parent::mount($record);
    }
}
