<?php

declare(strict_types=1);

namespace App\Platform\Services;

use App\Models\Game;
use App\Models\PlayerStatRanking;
use App\Models\System;
use App\Models\User;
use App\Platform\Enums\PlayerStatRankingKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class BeatenGamesLeaderboardService
{
    private int $pageSize = 25;

    public function buildViewData(Request $request): array|RedirectResponse
    {
        $validatedData = $request->validate([
            'page.number' => 'sometimes|integer|min:1',
            'filter.system' => 'sometimes|integer',
            'filter.kind' => 'sometimes|string',
            'filter.user' => 'sometimes|string',
        ]);

        $foundUserByFilter = null;
        $isUserFilterSet = isset($validatedData['filter']['user']);
        if ($isUserFilterSet) {
            $foundUserByFilter = User::whereName($validatedData['filter']['user'])->first();

            if (!$foundUserByFilter) {
                return ['redirect' => route('ranking.beaten-games')];
            }
        }

        $targetSystemId = (int) ($validatedData['filter']['system'] ?? 0);
        [$gameKindFilterOptions, $leaderboardKind] = $this->determineGameKindFilterOptions(
            $validatedData,
            $targetSystemId,
        );

        // Now get the current page's rows.
        $currentPage = (int) ($validatedData['page']['number'] ?? 1);

        // Fetch the paginated leaderboard data.
        $paginator = $this->getLeaderboardData(
            $request,
            $currentPage,
            $leaderboardKind,
            $targetSystemId,
        );

        // Determine where the authed or target user currently ranks.
        $isUserOnCurrentPage = false;
        $targetUserRankingData = null;
        $userPageNumber = null;
        $targetUser = $foundUserByFilter ?? Auth::user() ?? null;
        if ($targetUser) {
            $targetUserRankingData = $this->getUserRankingData($targetUser->id, $leaderboardKind, $targetSystemId);
            if ($targetUserRankingData) {
                $userPageNumber = (int) $targetUserRankingData['userPageNumber'];
                $isUserOnCurrentPage = (int) $currentPage === $userPageNumber;
            } else {
                $isUserOnCurrentPage = false;
            }
        }

        // If there's an active user filter and we have their ranking data, redirect to that user's page and remove the filter.
        if ($targetUser && $isUserFilterSet) {
            if ($targetUserRankingData) {
                return ['redirect' => route('ranking.beaten-games', ['page[number]' => $userPageNumber])];
            }

            // We could end up here for a number of reasons, such as
            // the target user being untracked or casual-only.
            return ['redirect' => route('ranking.beaten-games')];
        }

        // Grab all the systems so we can build the system filter options.
        $allSystems = System::gameSystems()->active()->orderBy('name')->get(['id', 'name']);

        return [
            'allSystems' => $allSystems,
            'gameKindFilterOptions' => $gameKindFilterOptions,
            'isUserOnCurrentPage' => $isUserOnCurrentPage,
            'leaderboardKind' => $leaderboardKind,
            'targetUserRankingData' => $targetUserRankingData,
            'paginator' => $paginator,
            'selectedConsoleId' => $targetSystemId,
            'userPageNumber' => $userPageNumber,
        ];
    }

    private function attachRankingRowsMetadata(mixed $rankingRows): void
    {
        // Fetch all the usernames for the current page.
        $userIds = $rankingRows->pluck('user_id')->unique();
        $usernames = User::whereIn('id', $userIds)->get(['id', 'username'])->keyBy('id');

        // Fetch all the game metadata for the current page.
        $gameIds = $rankingRows->pluck('last_game_id')->unique()->filter();
        $gameData = Game::whereIn('id', $gameIds)->get(['id', 'title', 'image_icon_asset_path', 'system_id'])->keyBy('id');

        // Fetch all the console metadata for the current page.
        $consoleIds = $gameData->pluck('system_id')->unique()->filter();
        $consoleData = System::whereIn('id', $consoleIds)->get(['id', 'name'])->keyBy('id');

        // Stitch all the fetched metadata back onto the rankings.
        $rankingRows->transform(function ($ranking) use ($usernames, $gameData, $consoleData) {
            $ranking->User = $usernames[$ranking->user_id]->username ?? null;
            $ranking->GameTitle = $gameData[$ranking->last_game_id]->title ?? null;
            $ranking->GameIcon = $gameData[$ranking->last_game_id]->image_icon_asset_path ?? null;

            $consoleId = $gameData[$ranking->last_game_id]->system_id ?? null;
            $ranking->ConsoleName = $consoleId ? $consoleData[$consoleId]->name ?? null : null;

            return $ranking;
        });
    }

    private function determineGameKindFilterOptions(array $validatedData, int $targetSystemId): array
    {
        $allFilterKeys = ['retail', 'hacks', 'homebrew', 'unlicensed', 'prototypes', 'demos'];

        // As a safeguard, set everything to false by default.
        $gameKindFilterOptions = array_fill_keys($allFilterKeys, false);

        // Homebrew systems do not have 'retail' games.
        $isHomebrewSystem = System::isHomebrewSystem($targetSystemId);
        $fallbackKind = $isHomebrewSystem ? 'homebrew' : 'retail';

        // Show retail games only by default. It will be the default filter choice.
        $selectedKind = $validatedData['filter']['kind'] ?? $fallbackKind;

        switch ($selectedKind) {
            case 'retail':
                if (!$isHomebrewSystem) {
                    $gameKindFilterOptions['retail'] = true;
                }
                $gameKindFilterOptions['unlicensed'] = true;

                break;
            case 'homebrew':
                $gameKindFilterOptions['homebrew'] = true;
                break;
            case 'hacks':
                $gameKindFilterOptions['hacks'] = true;
                break;
            case 'all':
                $gameKindFilterOptions = array_fill_keys($allFilterKeys, true);
                if ($isHomebrewSystem) {
                    $gameKindFilterOptions['retail'] = false;
                }

                break;
        }

        return [$gameKindFilterOptions, $selectedKind];
    }

    /**
     * Maps a URL filter kind (eg: 'retail') to the database enum value (eg: 'retail-beaten').
     */
    private function mapFilterKindToDbKind(string $filterKind): PlayerStatRankingKind
    {
        return match ($filterKind) {
            'retail' => PlayerStatRankingKind::RetailBeaten,
            'homebrew' => PlayerStatRankingKind::HomebrewBeaten,
            'hacks' => PlayerStatRankingKind::HacksBeaten,
            'all' => PlayerStatRankingKind::AllBeaten,
            default => PlayerStatRankingKind::RetailBeaten,
        };
    }

    /**
     * @return Builder<PlayerStatRanking>
     */
    private function buildLeaderboardQuery(string $leaderboardKind, ?int $targetSystemId): Builder
    {
        return PlayerStatRanking::query()
            ->where('kind', $this->mapFilterKindToDbKind($leaderboardKind))
            ->when(
                $targetSystemId === 0 || $targetSystemId === null,
                fn (Builder $query) => $query->whereNull('system_id'),
                fn (Builder $query) => $query->where('system_id', $targetSystemId),
            );
    }

    /**
     * Fetch paginated leaderboard rows sorted by highest total, then earliest last_affected_at, then lowest user ID.
     */
    private function getLeaderboardData(
        Request $request,
        int $currentPage,
        string $leaderboardKind,
        ?int $targetSystemId = null,
    ): mixed {
        $leaderboardQuery = $this->buildLeaderboardQuery($leaderboardKind, $targetSystemId);

        $paginator = (clone $leaderboardQuery)
            ->orderByDesc('total')
            ->orderBy('last_affected_at')
            ->orderBy('user_id')
            ->paginate($this->pageSize, ['*'], 'page[number]', $currentPage);

        // Compute rank once for the first row on the page. Subsequent rows either inherit
        // a tied rank or take their 1-based list position when the total drops.
        $firstRowPosition = ($paginator->currentPage() - 1) * $this->pageSize + 1;
        $previousRow = null;
        foreach ($paginator->getCollection()->values() as $index => $row) {
            if ($previousRow === null) {
                $row->rank_number = $this->calculateRank($leaderboardQuery, $row->total);
            } elseif ($row->total === $previousRow->total) {
                $row->rank_number = $previousRow->rank_number;
            } else {
                $row->rank_number = $firstRowPosition + $index;
            }

            $previousRow = $row;
        }

        $this->attachRankingRowsMetadata($paginator->getCollection());

        $paginator->withPath($request->url())->appends($request->query());

        return $paginator;
    }

    /**
     * Fetch a user's ranking row, computed rank, and leaderboard page number.
     */
    private function getUserRankingData(
        int $userId,
        string $leaderboardKind,
        ?int $targetSystemId = null,
    ): ?array {
        $leaderboardQuery = $this->buildLeaderboardQuery($leaderboardKind, $targetSystemId);

        $userData = (clone $leaderboardQuery)->where('user_id', $userId)->first();
        if (!$userData) {
            return null;
        }

        $userData->rank_number = $this->calculateRank($leaderboardQuery, $userData->total);

        // Count tied players listed ahead of this user (earlier last_affected_at, then lower user ID) to find their page.
        $tiedRowsAhead = (clone $leaderboardQuery)
            ->where('total', $userData->total)
            ->where(fn (Builder $query) => $query
                ->where('last_affected_at', '<', $userData->last_affected_at)
                ->orWhere(fn (Builder $query) => $query
                    ->where('last_affected_at', $userData->last_affected_at)
                    ->where('user_id', '<', $userId)
                )
            )
            ->count();

        $this->attachRankingRowsMetadata(collect([$userData]));

        return [
            'userRankingData' => $userData,
            'userRank' => $userData->rank_number,
            'userPageNumber' => (int) ceil(($userData->rank_number + $tiedRowsAhead) / $this->pageSize),
        ];
    }

    /**
     * @param Builder<PlayerStatRanking> $leaderboardQuery
     */
    private function calculateRank(Builder $leaderboardQuery, int $total): int
    {
        return (clone $leaderboardQuery)->where('total', '>', $total)->count() + 1;
    }
}
