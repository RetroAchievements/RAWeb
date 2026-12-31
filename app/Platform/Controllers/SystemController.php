<?php

declare(strict_types=1);

namespace App\Platform\Controllers;

use App\Actions\GetUserDeviceKindAction;
use App\Data\UserPermissionsData;
use App\Http\Controller;
use App\Models\System;
use App\Models\User;
use App\Platform\Actions\BuildGameListAction;
use App\Platform\Data\SystemData;
use App\Platform\Data\SystemGameListPagePropsData;
use App\Platform\Enums\GameListType;
use App\Platform\Requests\GameListRequest;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class SystemController extends Controller
{
    public function games(GameListRequest $request, System $system): InertiaResponse
    {
        $this->authorize('view', $system);

        /** @var ?User $user */
        $user = $request->user();

        $persistenceCookieName = 'datatable_view_preference_system_games';
        $request->setPersistenceCookieName($persistenceCookieName);

        $request->setDefaultPageSize(100);

        $isMobile = (new GetUserDeviceKindAction())->execute() === 'mobile';

        $paginatedData = (new BuildGameListAction())->execute(
            GameListType::System,
            targetId: $system->id,
            user: $user,
            filters: $request->getFilters(targetSystemId: $system->id),
            sort: $request->getSort(),
            perPage: $request->getPageSize(),

            /**
             * Ignore page params on mobile.
             * They're _always_ desktop-generated. Desktop uses smaller
             * page sizes, so respecting these params is highly undesirable.
             */
            page: $isMobile ? 1 : $request->getPage(),
        );

        $can = UserPermissionsData::fromUser($user)->include('develop');

        $props = new SystemGameListPagePropsData(
            system: SystemData::from($system)->include('iconUrl'),
            paginatedGameListEntries: $paginatedData,
            can: $can,
            persistenceCookieName: $persistenceCookieName,
            persistedViewPreferences: $request->getCookiePreferences(),
        );

        return Inertia::render('system/games', $props);
    }
}
