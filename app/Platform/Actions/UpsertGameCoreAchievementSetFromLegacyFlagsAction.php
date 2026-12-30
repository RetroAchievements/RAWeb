<?php

declare(strict_types=1);

namespace App\Platform\Actions;

use App\Models\AchievementSet;
use App\Models\AchievementSetAchievement;
use App\Models\Game;
use App\Models\GameAchievementSet;
use App\Platform\Enums\AchievementSetType;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UpsertGameCoreAchievementSetFromLegacyFlagsAction
{
    public function execute(Game $game): void
    {
        $game->load(['achievements', 'gameAchievementSets']);

        DB::transaction(function () use ($game) {
            $hasCoreSets = $game->gameAchievementSets()->core()->count() > 0;
            if ($hasCoreSets) {
                $this->updateExistingCoreSetOfGame($game);
            } else {
                $newAchievementSet = $this->createNewAchievementSetFromGame($game);
                $game->achievementSets()->attach($newAchievementSet->id, [
                    'type' => AchievementSetType::Core->value,
                    'order_column' => 0,

                    // Preserve the existing timestamps. Note that updated_at reuses the created_at
                    // value, as none of the fields stored in game_achievement_sets would've changed
                    // from the time of the first achievement promotion.
                    'created_at' => $newAchievementSet->created_at,
                    'updated_at' => $newAchievementSet->created_at,
                ]);

                // The attach is a pivot insert and doesn't fire the GameAchievementSet
                // observer, so we have to sync explicitly here.
                $syncAction = new SyncGameParentGameIdAction();
                foreach (GameAchievementSet::gameIdsAffectedBy($game->id, $newAchievementSet->id) as $affectedGameId) {
                    $syncAction->execute($affectedGameId);
                }
            }
        });
    }

    private function createNewAchievementSetFromGame(Game $game): AchievementSet
    {
        list($officialAchievements, $unofficialAchievements) = $game->achievements->partition(function ($achievement) {
            return $achievement->is_promoted;
        });
        $allAchievements = $officialAchievements->merge($unofficialAchievements);

        // First, create the set.
        $achievementSet = AchievementSet::create([
            'achievements_published' => $officialAchievements->count(),
            'achievements_unpublished' => $unofficialAchievements->count(),
            'players_hardcore' => $game->players_hardcore,
            'players_total' => $game->players_total,
            'points_total' => $officialAchievements->sum('points'),
            'points_weighted' => $officialAchievements->sum('points_weighted'),

            // Preserve the existing timestamps as best as we can.
            'created_at' => $allAchievements->min(fn ($achievement) => $achievement->created_at ?? now()),
            'updated_at' => $allAchievements->max(fn ($achievement) => $achievement->modified_at ?? now()),
        ]);

        // Next, attach all the achievements to the set.
        $allAchievements->each(function ($achievement) use ($achievementSet) {
            $achievementSet->achievements()->attach($achievement->id, [
                'order_column' => $achievement->order_column,

                // Preserve the existing timestamps as best as we can.
                'created_at' => $achievement->created_at ?? now(),
                'updated_at' => $achievement->modified_at ?? now(),
            ]);
        });

        return $achievementSet;
    }

    private function updateExistingCoreSetOfGame(Game $game): void
    {
        // For now, we assume if a game has core sets, there's only one.
        // This may change in the future.
        /** @var AchievementSet $coreSet */
        $coreSet = $game->gameAchievementSets()->core()->first()->achievementSet;

        list($officialAchievements, $unofficialAchievements) = $game->achievements->partition(function ($achievement) {
            return $achievement->is_promoted;
        });
        $allAchievements = $officialAchievements->merge($unofficialAchievements);

        // Update the core set with new totals. Player counts are omitted here because
        // they are synced from the games row and this in-memory model may be stale.
        $coreSet->update([
            'achievements_published' => $officialAchievements->count(),
            'achievements_unpublished' => $unofficialAchievements->count(),
            'points_total' => $officialAchievements->sum('points'),
            'points_weighted' => $officialAchievements->sum('points_weighted'),
            'updated_at' => now(),
        ]);

        // Resync the set's achievement timestamps data.
        // During this sync, newly-uploaded achievements to the server will also be attached.
        /** @var Collection<int, array{created_at: Carbon|string, updated_at: Carbon|string, order_column: int}> $syncData */
        $syncData = $allAchievements->mapWithKeys(function ($achievement) {
            return [
                $achievement->id => [
                    'created_at' => $achievement->created_at ?? now(),
                    'updated_at' => $achievement->modified_at ?? now(),
                    'order_column' => $achievement->order_column,
                ],
            ];
        });

        $this->syncAchievementSetAchievements($coreSet, $syncData);
    }

    /**
     * Sync the set's achievement_set_achievements entities with a single SQL query.
     *
     * @param Collection<int, array{created_at: Carbon|string, updated_at: Carbon|string, order_column: int}> $syncData
     */
    private function syncAchievementSetAchievements(AchievementSet $coreSet, Collection $syncData): void
    {
        if ($syncData->isEmpty()) {
            $this->deleteActiveAchievementsMissingFromSet($coreSet, []);

            return;
        }

        $achievementIds = array_keys($syncData->toArray());

        $this->deleteActiveAchievementsMissingFromSet($coreSet, $achievementIds);

        // Prepare data for the upsert.
        $upsertData = [];
        foreach ($syncData as $achievementId => $pivotData) {
            $upsertData[] = [
                'achievement_set_id' => $coreSet->id,
                'achievement_id' => $achievementId,
                'order_column' => $pivotData['order_column'],
                'created_at' => $pivotData['created_at'],
                'updated_at' => $pivotData['updated_at'],
            ];
        }

        if (!empty($upsertData)) {
            AchievementSetAchievement::upsert(
                $upsertData,
                ['achievement_set_id', 'achievement_id'], // unique keys
                ['order_column', 'updated_at'] // columns to update if exists
            );
        }
    }

    /**
     * @param int[] $achievementIds
     */
    private function deleteActiveAchievementsMissingFromSet(AchievementSet $coreSet, array $achievementIds): void
    {
        $query = AchievementSetAchievement::where('achievement_set_id', $coreSet->id)
            ->whereIn('achievement_id', function ($query) {
                $query->select('id')
                    ->from('achievements')
                    ->whereNull('deleted_at');
            });

        if (!empty($achievementIds)) {
            $query->whereNotIn('achievement_id', $achievementIds);
        }

        $query->delete();
    }
}
