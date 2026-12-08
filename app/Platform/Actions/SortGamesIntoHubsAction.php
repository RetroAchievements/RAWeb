<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Community\Enums\AwardType;
use App\Models\Game;
use App\Models\GameRelease;
use App\Models\GameSet;
use App\Models\GameSetGame;
use App\Models\PlayerBadge;
use App\Models\User;
use App\Platform\Enums\GameSetType;
use App\Platform\Enums\ReleasedAtGranularity;

class SortGamesIntoHubsAction
{
    protected array $hubGameIds;
    protected array $seriesHubIds;
    protected array $gameSeries;
    protected array $gameTitleOrder;
    protected array $releaseDates;
    protected array $badgeDates;

    /**
     * @param int[] $gameIds
     * @param int[] $hubIds
     * @param string[] $sorts
     */
    public function execute(array $gameIds, array $hubIds, array $sorts, ?User $user = null): array
    {
        $remainingGameIds = $gameIds; // Unprocessed input
        $sortedGameIds = [];          // Output

        // Get the alphabetical order of the requested games so we can do alphabetical sorting.
        $this->gameTitleOrder = Game::select('id')
            ->whereIn('id', $gameIds)
            ->orderBy('sort_title')
            ->toBase()
            ->pluck('id')
            ->toArray();

        // Identify all of the hubs associated to the game list. Create a mapping
        // of hub IDs -> list of games in hub.
        $this->hubGameIds = GameSetGame::select('game_set_id', 'game_id')
            ->whereIn('game_id', $gameIds)
            ->whereHas('gameSet', function ($query) {
                $query->where('type', GameSetType::Hub);
            })
            ->toBase()
            ->get()
            ->mapToGroups(fn ($item) => [$item->game_set_id => $item->game_id])
            ->toArray();

        // If sorting by series, determine which series each game belongs to.
        $seriesGameIds = [];      // List of games associated to any series hubs explicitly requested in the hubs list.
        $this->seriesHubIds = []; // Ordered list of hub IDs for sorting.
        $this->gameSeries = [];   // Primary series associated to each requested game.
        if (in_array('series', $sorts)) {
            $this->buildSeriesHubIds();

            // If a series hub is explicitly in the hubs list, extract the games from that hub
            // so they don't get greedily grabbed by a genre hub first.
            foreach ($hubIds as $hubId) {
                if (in_array($hubId, $this->seriesHubIds)) {
                    $hubGames = array_intersect($remainingGameIds, $this->hubGameIds[$hubId] ?? []);
                    if (!empty($hubGames)) {
                        $seriesGameIds[$hubId] = $hubGames;
                        $remainingGameIds = array_diff($remainingGameIds, $this->hubGameIds[$hubId]);
                    }
                }
            }
        }

        // If sorting by release date, fetch the oldest release date for each game.
        // Items without a release date will default to '9999-99-99' when sorting.
        $this->releaseDates = [];
        if (in_array('releasedAt', $sorts) || in_array('-releasedAt', $sorts)) {
            $this->buildReleaseDates($gameIds);
        }

        // If sorting by earn date, fetch the earn dates for each game.
        $this->badgeDates = [];
        if ($user && (in_array('earnedAt', $sorts) || in_array('-earnedAt', $sorts))) {
            $this->buildBadgeDates($user, $gameIds);
        }

        // Process the hubs list. If the hub is a series, just use the games in the hub.
        // Otherwise, if any games in the hub belong to a series and series is a subsort,
        // pull the rest of the series in so they all get grouped together.
        foreach ($hubIds as $hubId) {
            $hubGames = $seriesGameIds[$hubId] ?? [];
            if (empty($hubGames)) {
                // hub is not a series, or 'series' sort not specified.
                // Just pull in all the remaining games from the hub.
                $hubGames = array_intersect($remainingGameIds, $this->hubGameIds[$hubId] ?? []);

                 // If the 'series' sort was specified, pull in any other games from
                 // the same series as each game from the hub.
                if (!empty($this->gameSeries)) {
                    $additionalHubGames = [];
                    $processedSeriesIds = [];
                    foreach ($hubGames as $hubGame) {
                        // If the game is in a series that hasn't yet been processed...
                        $seriesId = $this->gameSeries[$hubGame] ?? 0;
                        if ($seriesId > 0 && !isset($processedSeriesIds[$seriesId])) {
                            // Mark the series as processed so we don't try to process it again.
                            $processedSeriesIds[$seriesId] = true;

                            // If the series is not an explicitly requested hub, merge all the games from the series into this group.
                            if (!isset($seriesGameIds[$seriesId])) {
                                $additionalGames = array_intersect($remainingGameIds, $this->hubGameIds[$seriesId] ?? []);
                                $additionalHubGames = array_merge($additionalHubGames, $additionalGames);
                                $remainingGameIds = array_diff($remainingGameIds, $additionalGames);
                            }
                        }
                    }
                    if (!empty($additionalHubGames)) {
                        $hubGames = array_unique(array_merge($hubGames, $additionalHubGames));
                    }
                }
            }

            // Sort the games in the hub, append to the sorted list, and remove from the remaining list.
            if (!empty($hubGames)) {
                $sortedGameIds = array_merge($sortedGameIds, $this->sortGames($hubGames, $sorts));
                $remainingGameIds = array_diff($remainingGameIds, $hubGames);
            }
        }

        // Process anything that wasn't handled by the hubs list.
        if (!empty($remainingGameIds)) {
            $sortedGameIds = array_merge($sortedGameIds, $this->sortGames($remainingGameIds, $sorts));
        }

        return $sortedGameIds;
    }

    private function buildSeriesHubIds(): void
    {
        // Determine how many games are in each series hub.
        $seriesHubCounts = GameSetGame::selectRaw('game_set_id, count(*) as game_count')
            ->whereIn('game_set_id', array_keys($this->hubGameIds))
            ->whereHas('gameSet', function ($query) {
                $query->where('title', 'LIKE', '[Series - %');
            })
            ->groupBy('game_set_id')
            ->toBase()
            ->pluck('game_count', 'game_set_id')
            ->toArray();

        // Determine how many games are in each subseries hub.
        $subseriesHubCounts = GameSetGame::selectRaw('game_set_id, count(*) as game_count')
            ->whereIn('game_set_id', array_keys($this->hubGameIds))
            ->whereHas('gameSet', function ($query) {
                $query->where('title', 'LIKE', '[Subseries - %');
            })
            ->groupBy('game_set_id')
            ->toBase()
            ->pluck('game_count', 'game_set_id')
            ->toArray();

        // Determine the alphabetical sort order for all known series/subseries.
        $this->seriesHubIds = GameSet::select('id')
            ->whereIn('id', array_merge(array_keys($seriesHubCounts), array_keys($subseriesHubCounts)))
            ->orderByRaw('SUBSTR(sort_title, INSTR(sort_title, "-") + 2)')
            ->toBase()
            ->pluck('id')
            ->toArray();

        $prioritizedSeriesHubIds = $this->seriesHubIds;
        usort($prioritizedSeriesHubIds, function ($a, $b) use ($seriesHubCounts, $subseriesHubCounts) {
            // Sort by largest subseries first
            $subseriesACount = $subseriesHubCounts[$a] ?? 0;
            $subseriesBCount = $subseriesHubCounts[$b] ?? 0;
            if ($subseriesACount !== $subseriesBCount) {
                return $subseriesACount <=> $subseriesBCount;
            }

            // Then largest series
            $seriesACount = $seriesHubCounts[$a] ?? 0;
            $seriesBCount = $seriesHubCounts[$b] ?? 0;
            if ($seriesACount !== $seriesBCount) {
                return $seriesACount <=> $seriesBCount;
            }

            // Then alphabetical
            $alphabeticalIndexA = array_search($a, $this->seriesHubIds);
            $alphabeticalIndexB = array_search($b, $this->seriesHubIds);

            return $alphabeticalIndexA <=> $alphabeticalIndexB;
        });

        // For any games in a series/subseries hub, create an inverse map from the game ID to the hub.
        // Since prioritizedSeriesHubIds is sorted by priority, duplicate entries will keep the first bucket they're associated to.
        foreach ($prioritizedSeriesHubIds as $seriesHubId) {
            foreach ($this->hubGameIds[$seriesHubId] as $gameId) {
                $this->gameSeries[$gameId] ??= $seriesHubId;
            }
        }

        // Games without a series always sort last.
        $this->seriesHubIds[] = 0;
    }

    private function buildReleaseDates(array $gameIds): void
    {
        $releases = GameRelease::select('game_id', 'released_at', 'released_at_granularity')
            ->whereIn('game_id', $gameIds)
            ->whereNotNull('released_at')
            ->orderByDesc('released_at')
            ->toBase()
            ->get();

        foreach ($releases as $release) {
            if ($release->released_at_granularity === ReleasedAtGranularity::Year->value) {
                $this->releaseDates[$release->game_id] = substr($release->released_at, 0, 4);
            } elseif ($release->released_at_granularity === ReleasedAtGranularity::Month->value) {
                $this->releaseDates[$release->game_id] = substr($release->released_at, 0, 7);
            } else {
                $this->releaseDates[$release->game_id] = substr($release->released_at, 0, 10);
            }
        }
    }

    private function buildBadgeDates(User $user, array $gameIds): void
    {
        $awards = PlayerBadge::select('award_key', 'awarded_at')
            ->where('user_id', $user->id)
            ->whereIn('award_key', $gameIds)
            ->where('award_type', AwardType::Mastery)
            ->orderBy('award_tier')
            ->orderByDesc('awarded_at')
            ->toBase()
            ->get();

        foreach ($awards as $award) {
            $this->badgeDates[$award->award_key] = $award->awarded_at;
        }
    }

    private function sortGames(array $gameIds, array $sorts): array
    {
        usort($gameIds, function ($a, $b) use ($sorts) {
            foreach ($sorts as $sort) {
                switch ($sort) {
                    case 'series':
                        $seriesIndexA = array_search($this->gameSeries[$a] ?? 0, $this->seriesHubIds);
                        $seriesIndexB = array_search($this->gameSeries[$b] ?? 0, $this->seriesHubIds);

                        if ($seriesIndexA !== $seriesIndexB) {
                            return $seriesIndexA <=> $seriesIndexB;
                        }
                        break;

                    case 'title':
                        $sortTitleIndexA = array_search($a, $this->gameTitleOrder);
                        $sortTitleIndexB = array_search($b, $this->gameTitleOrder);

                        if ($sortTitleIndexA !== $sortTitleIndexB) {
                            return $sortTitleIndexA <=> $sortTitleIndexB;
                        }
                        break;

                    case '-title':
                        $sortTitleIndexA = array_search($a, $this->gameTitleOrder);
                        $sortTitleIndexB = array_search($b, $this->gameTitleOrder);

                        if ($sortTitleIndexA !== $sortTitleIndexB) {
                            return $sortTitleIndexB <=> $sortTitleIndexA;
                        }
                        break;

                    case 'releasedAt':
                        $releasedAtA = ($this->releaseDates[$a] ?? '9999') . '-99-99';
                        $releasedAtB = ($this->releaseDates[$b] ?? '9999') . '-99-99';

                        if ($releasedAtA !== $releasedAtB) {
                            return $releasedAtA <=> $releasedAtB;
                        }
                        break;

                    case '-releasedAt':
                        $releasedAtA = $this->releaseDates[$a] ?? '0000';
                        $releasedAtB = $this->releaseDates[$b] ?? '0000';

                        if ($releasedAtA !== $releasedAtB) {
                            return $releasedAtB <=> $releasedAtA;
                        }
                        break;

                    case 'earnedAt':
                        $earnedAtA = $this->badgeDates[$a] ?? '9999-99-99';
                        $earnedAtB = $this->badgeDates[$b] ?? '9999-99-99';

                        if ($earnedAtA !== $earnedAtB) {
                            return $earnedAtA <=> $earnedAtB;
                        }
                        break;

                    case '-earnedAt':
                        $earnedAtA = $this->badgeDates[$a] ?? '0000-00-00';
                        $earnedAtB = $this->badgeDates[$b] ?? '0000-00-00';

                        if ($earnedAtA !== $earnedAtB) {
                            return $earnedAtB <=> $earnedAtA;
                        }
                        break;
                }
            }

            $sortTitleIndexA = array_search($a, $this->gameTitleOrder);
            $sortTitleIndexB = array_search($b, $this->gameTitleOrder);

            return $sortTitleIndexA <=> $sortTitleIndexB;
        });

        return $gameIds;
    }
}
