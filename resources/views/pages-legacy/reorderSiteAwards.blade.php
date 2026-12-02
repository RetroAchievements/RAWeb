<?php

use App\Enums\Permissions;
use App\Platform\Actions\SortGamesIntoHubsAction;
use App\Models\GameBadge;
use App\Models\User;

if (!authenticateFromCookie($user, $permissions, $userDetails, Permissions::Registered)) {
    abort(401);
}

$prefersSeeingSavedHiddenRows = request()->cookie('prefers_seeing_saved_hidden_rows_when_reordering') === 'true';

$targetUser = User::whereName($user)->first();

$userAwards = getUsersSiteAwards($targetUser, applyBadgePreferences: true);
[$gameAwards, $eventAwards, $siteAwards, $eventData, $eventAwardData] = SeparateAwards($userAwards);

$hasSomeAwards = !empty($gameAwards) || !empty($eventAwards) || !empty($siteAwards);

$awardCounter = 0;
$renderedSectionCount = 0;

$renderedSectionCount += (!empty($gameAwards)) ? 1 : 0;
$renderedSectionCount += (!empty($eventAwards)) ? 1 : 0;
$renderedSectionCount += (!empty($siteAwards)) ? 1 : 0;

$initialSectionOrders = getInitialSectionOrders($gameAwards, $eventAwards, $siteAwards);

$gameAwardGameIds = array_map(fn ($award) => (int) $award['AwardData'], $gameAwards);
$badgeCounts = empty($gameAwardGameIds) ? [] : GameBadge::query()
    ->whereIn('game_id', $gameAwardGameIds)
    ->selectRaw('game_id, COUNT(*) as aggregate')
    ->groupBy('game_id')
    ->pluck('aggregate', 'game_id')
    ->all();

$sort = request()->query('sort');
$hubs = request()->query('hubs');
if (!empty($sort) || !empty($hubs)) {
    $hubs = preg_replace('/[^0-9,]/', '', $hubs ?? ''); // strip anything that's not a number or comma

    $requestedHubIds = array_map('intval', str_getcsv($hubs ?? ''));
    $requestedSorts = str_getcsv($sort ?? 'series,releasedAt,title');
    $sortedGameAwardGameIds = (new SortGamesIntoHubsAction()->execute($gameAwardGameIds, $requestedHubIds, $requestedSorts, $targetUser));

    usort($gameAwards, function ($a, $b) use ($sortedGameAwardGameIds) {
        $indexA = array_search($a['AwardData'], $sortedGameAwardGameIds);
        $indexB = array_search($b['AwardData'], $sortedGameAwardGameIds);

        return $indexA <=> $indexB;
    });
}

?>
<x-app-layout pageTitle="Reorder Site Awards">
<script>
function handleSaveAllClick() {
    const mappedTableRows = reorderSiteAwards.collectMappedTableRows();

    try {
        const withComputedDisplayOrderValues = reorderSiteAwards.computeDisplayOrderValues(mappedTableRows);

        postAllAwardsDisplayOrder(withComputedDisplayOrderValues);
        reorderSiteAwards.moveHiddenRowsToTop();
    } catch (error) {
        showStatusFailure(error);
    }
}

function postAllAwardsDisplayOrder(awards) {
    showStatusMessage('Updating...');

    // We want the awards to occupy limited space over the network.
    const compressAwards = (award) => ([award.type, award.data, award.extra, award.number].join(','));

    // Pass both sets of awards as CSVs rather than array elements.
    const sortedAwards = awards.filter(award => award.number !== -1).map(compressAwards).join('|');
    const hiddenAwards = awards.filter(award => award.number === -1).map(compressAwards).join('|');

    $.post('/request/user/update-site-awards.php', { sortedAwards, hiddenAwards })
        .done(function (response) {
            showStatusMessage('Awards updated successfully');
            $('aside').html(response.updatedAwardsHTML);

            reorderSiteAwards.store.isFormDirty = false;
            reorderSiteAwards.refreshVisibilityAfterSave();
        })
        .fail(function () {
            showStatusMessage('Error updating awards');
        });
}
</script>
    <?php
    if ($hasSomeAwards) {
        $showSavedHiddenRowsCheckedAttribute = $prefersSeeingSavedHiddenRows ? 'checked' : '';

        echo <<<HTML
            <h2 id='reorder-site-awards-header'>Reorder Site Awards</h2>

            <div class="embedded grid gap-y-4">
                <p>
                    To rearrange your site awards, drag and drop the award rows or use
                    the buttons within each row to move them up or down. Award categories
                    can be reordered using the dropdown menus next to each category name.
                    Remember to save your changes before leaving by clicking the
                    "Save All Changes" button.
                </p>
            </div>

            <div class="flex w-full items-center justify-between mt-3 mb-6">
                <div class="flex flex-col sm:flex-row sm:items-center gap-4">      
                    <label class="flex items-center gap-x-1">
                        <input
                            type="checkbox"
                            onchange="reorderSiteAwards.handleShowSavedHiddenRowsChange(event)"
                            $showSavedHiddenRowsCheckedAttribute
                        >
                            Show previously hidden badges
                        </input>
                    </label>
                    <button onclick='reorderSiteAwards.handleResetOrder()' class="btn btn-danger self-start w-fit">Reset Order</button>
                </div>
                <button onclick='handleSaveAllClick()' class="btn">Save All Changes</button>
            </div>
        HTML;
    } else {
        echo <<<HTML
            <p>You don't have any awards. Earn your first by <a href="/game/1">mastering a game</a>!</p>
        HTML;
    }

    if (!empty($gameAwards)) {
        $headerContent = '';
        if (count($gameAwards) >= 20) {
            $sorts = [
                'title' => 'Title (A-Z)',
                'releasedAt' => 'Release date (oldest first)',
                '-releasedAt' => 'Release date (newest first)',
                'earnedAt' => 'Date earned (oldest first)',
                '-earnedAt' => 'Date earned (newest first)',
                'series,title,releasedAt' => 'Series, then title (A-Z)',
                'series,releasedAt' => 'Series, then release date (oldest first)',
                'series,-releasedAt' => 'Series, then release date (newest first)',
            ];

            $sortOptions = '';
            foreach ($sorts as $sortKey => $label) {
                $sortOptions .= '<option value="' . $sortKey . '"';
                if ($sort === $sortKey) {
                    $sortOptions .= ' selected';
                }
                $sortOptions .= '>' . $label . '</option>';
            }

            $escapedHubs = e($hubs);
            $headerContent = <<<EOS
                <form>
                    <label for="sort" class="ml-2">Sort:</label>
                    <select name="sort">{$sortOptions}</select>
                    <label for="hubs" class="ml-2">Prioritize hubs:</label>
                    <input name="hubs" type="text" placeholder="CSV of hub IDs" class="input" value="{$escapedHubs}" />
                    <button class="btn ml-2" type="submit">Apply</button>
                </form>
            EOS;
        }

        RenderAwardOrderTable(
            "Game Awards",
            $gameAwards,
            $user,
            $awardCounter,
            $renderedSectionCount,
            $prefersSeeingSavedHiddenRows,
            $initialSectionOrders[0],
            $eventData,
            $eventAwardData,
            $badgeCounts,
            $headerContent,
        );
    }

    if (!empty($eventAwards)) {
        RenderAwardOrderTable(
            "Event Awards",
            $eventAwards,
            $user,
            $awardCounter,
            $renderedSectionCount,
            $prefersSeeingSavedHiddenRows,
            $initialSectionOrders[1],
            $eventData,
            $eventAwardData,
        );
    }

    if (!empty($siteAwards)) {
        RenderAwardOrderTable(
            "Site Awards",
            $siteAwards,
            $user,
            $awardCounter,
            $renderedSectionCount,
            $prefersSeeingSavedHiddenRows,
            $initialSectionOrders[2],
            $eventData,
            $eventAwardData,
        );
    }
    ?>
    @if ($hasSomeAwards)
        <x-slot name="sidebar">
            <?php
                RenderSiteAwards(getUsersSiteAwards($targetUser, applyBadgePreferences: true), $user);
            ?>
        </x-slot>
    @endif
</x-app-layout>
