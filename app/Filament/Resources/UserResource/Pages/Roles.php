<?php

declare(strict_types=1);

namespace App\Filament\Resources\UserResource\Pages;

use App\Community\Actions\GrantDeveloperRoleAction;
use App\Community\Actions\ProcessDeveloperRoleChangeAction;
use App\Enums\Permissions;
use App\Filament\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Forms;
use Filament\Resources\Pages\ManageRelatedRecords;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role as SpatieRole;

class Roles extends ManageRelatedRecords
{
    protected static string $resource = UserResource::class;

    protected static string $relationship = 'roles';

    protected static string|BackedEnum|null $navigationIcon = 'fas-lock';

    public function table(Table $table): Table
    {
        /** @var User $user */
        $user = Auth::user();

        // TODO using the resource's table inherits all the actions which open in empty modals
        // see https://github.com/filamentphp/filament/issues/9492
        // return RoleResource::table($table)
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->badge()
                    ->wrap()
                    ->formatStateUsing(fn ($state) => __('permission.role.' . $state))
                    ->color(fn (string $state): string => Role::toFilamentColor($state)),
            ])
            ->headerActions([
                AttachAction::make()
                    ->label(__('Add'))
                    ->color('primary')
                    ->authorize(fn () => $user->can('updateRoles', $this->getRecord()))
                    ->recordTitle(fn (Model $record) => __('permission.role.' . $record->name))
                    ->preloadRecordSelect()
                    ->recordSelectOptionsQuery(function (Builder $query) {
                        /** @var User $targetUser */
                        $targetUser = $this->getRecord();

                        // Start with basic role filtering based on user permissions.
                        $query->whereIn('name', Auth::user()->assignableRoles);

                        // If trying to assign staff developer roles, ensure the user has Role::DEVELOPER.
                        if (!$targetUser->hasRole(Role::DEVELOPER)) {
                            $query->whereNotIn('name', Role::developerStaffRoles());
                        }

                        return $query;
                    })
                    ->form(function ($form) {
                        /** @var User $targetUser */
                        $targetUser = $this->getRecord();

                        $query = Role::query();

                        $query->whereIn('name', Auth::user()->assignableRoles);

                        // If trying to assign staff developer roles, ensure the user has Role::DEVELOPER.
                        if (!$targetUser->hasRole(Role::DEVELOPER)) {
                            $query->whereNotIn('name', Role::developerStaffRoles());
                        }

                        // Get all matching roles and sort by translated label.
                        $options = $query->get()
                            ->mapWithKeys(fn (Role $role) => [$role->id => __('permission.role.' . $role->name)])
                            ->sort()
                            ->toArray();

                        return [
                            Forms\Components\Select::make('recordId')
                                ->label('Role')
                                ->options($options)
                                ->required()
                                ->searchable()
                                ->getSearchResultsUsing(function (string $search) {
                                    /** @var User $targetUser */
                                    $targetUser = $this->getRecord();

                                    $query = Role::query();

                                    $query->whereIn('name', Auth::user()->assignableRoles);

                                    // If trying to assign staff developer roles, ensure the user has Role::DEVELOPER.
                                    if (!$targetUser->hasRole(Role::DEVELOPER)) {
                                        $query->whereNotIn('name', Role::developerStaffRoles());
                                    }

                                    // Get all roles and filter by translated label.
                                    return $query->get()
                                        ->mapWithKeys(fn (Role $role) => [$role->id => __('permission.role.' . $role->name)])
                                        ->filter(fn ($label) => str_contains(strtolower($label), strtolower($search)))
                                        ->sort()
                                        ->toArray();
                                }),
                        ];
                    })
                    ->after(function ($data) {
                        $attachedRole = Role::findById((int) $data['recordId']);

                        if (!in_array($attachedRole->name, [Role::DEVELOPER_JUNIOR, Role::DEVELOPER], true)) {
                            return;
                        }

                        /** @var User $targetUser */
                        $targetUser = $this->getRecord();

                        /** @var User $actingUser */
                        $actingUser = Auth::user();

                        (new GrantDeveloperRoleAction())->execute($targetUser, $attachedRole->name, $actingUser);
                    }),
            ])
            ->paginated(false)
            ->recordActions([
                DetachAction::make()
                    ->label(__('Remove'))
                    ->authorize(fn (SpatieRole $record) => $user->can('detachRole', [$this->getRecord(), $record]))
                    ->after(function (SpatieRole $record) {
                        /** @var User $targetUser */
                        $targetUser = $this->getRecord();

                        // Only reset permissions if it's a developer role being removed.
                        // Users can only have a single kind of developer role attached.
                        if (!in_array($record->name, [
                            Role::DEVELOPER_JUNIOR,
                            Role::DEVELOPER,
                        ])) {
                            return;
                        }

                        // When manually detaching any dev role, remove all staff dev roles.
                        $this->removeDeveloperStaffRoles($targetUser);

                        // Keep legacy permissions in sync.
                        $currentPermissions = (int) $targetUser->getAttribute('Permissions');
                        // Moderators keep their moderation power. A negative value is a legacy ban, and resetting Permissions would let the user log in again.
                        if ($currentPermissions >= Permissions::Unregistered && $currentPermissions < Permissions::Moderator) {
                            $targetUser->setAttribute('Permissions', Permissions::Registered);
                            $targetUser->saveQuietly();
                        }

                        (new ProcessDeveloperRoleChangeAction())->execute($targetUser, $record->name, null, Auth::user());
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    private function removeDeveloperStaffRoles(User $targetUser): void
    {
        foreach (Role::developerStaffRoles() as $staffRole) {
            if ($targetUser->hasRole($staffRole)) {
                $targetUser->removeRole($staffRole);
            }
        }
    }
}
