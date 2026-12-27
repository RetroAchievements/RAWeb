<?php

declare(strict_types=1);

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Actions\ViewOnSiteAction;
use App\Filament\Resources\UserResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Components\Attributes\Unexposed;

class Details extends ViewRecord
{
    protected static string $resource = UserResource::class;

    public static function authorizeResourceAccess(): void
    {
        abort_unless(UserResource::canAccess() || UserResource::can('manageDeveloperRoles'), 403);
    }

    /**
     * Hide sub-navigation tabs for code reviewers, who can open only this page. Every other tab returns 403.
     */
    #[Unexposed]
    public function getSubNavigation(): array
    {
        if (!UserResource::canAccess()) {
            return [];
        }

        return parent::getSubNavigation();
    }

    protected function getHeaderActions(): array
    {
        return [
            ViewOnSiteAction::make('view-on-site'),
            Actions\EditAction::make()
                ->visible(fn (): bool => UserResource::canAccess()),
        ];
    }
}
