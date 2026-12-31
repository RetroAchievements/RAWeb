<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Models\Achievement;
use App\Models\Game;
use App\Models\Ticket;
use App\Platform\Enums\AchievementPoints;
use App\Platform\Enums\AchievementType;
use App\Platform\Events\AchievementCreated;
use App\Platform\Events\AchievementDeleted;
use App\Platform\Events\AchievementMoved;
use App\Platform\Events\AchievementPointsChanged;
use App\Platform\Events\AchievementPromoted;
use App\Platform\Events\AchievementRestored;
use App\Platform\Events\AchievementTypeChanged;
use App\Platform\Events\AchievementUnpromoted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AchievementTest extends TestCase
{
    use RefreshDatabase;

    public function testItRendersListWithEmptyDatabase(): void
    {
        $this->get('achievementList.php')->assertSuccessful();
    }

    public function testItDispatchedModelEventsOnSpecificAttributeChanges(): void
    {
        Event::fake([
            AchievementCreated::class,
            AchievementDeleted::class,
            AchievementPromoted::class,
            AchievementRestored::class,
            AchievementUnpromoted::class,
            AchievementPointsChanged::class,
            AchievementTypeChanged::class,
            AchievementMoved::class,
        ]);

        $game = Game::factory()->create();

        $achievement = Achievement::factory()->for($game)->create([
            'points' => 0,
        ]);
        Event::assertDispatched(AchievementCreated::class);

        $achievement->is_promoted = true;
        $achievement->save();
        Event::assertDispatched(AchievementPromoted::class);

        $achievement->is_promoted = false;
        $achievement->save();
        Event::assertDispatched(AchievementUnpromoted::class);

        $achievement->points = AchievementPoints::cases()[4];
        $achievement->save();
        Event::assertDispatched(AchievementPointsChanged::class);

        $achievement->type = AchievementType::Progression;
        $achievement->save();
        Event::assertDispatched(AchievementTypeChanged::class);

        $achievement->type = AchievementType::WinCondition;
        $achievement->save();
        Event::assertDispatched(AchievementTypeChanged::class);

        $game2 = Game::factory()->create();
        $achievement->game_id = $game2->id;
        $achievement->save();
        Event::assertDispatched(AchievementMoved::class);

        $achievement->delete();
        Event::assertDispatched(AchievementDeleted::class);

        $achievement->restore();
        Event::assertDispatched(AchievementRestored::class);
    }

    public function testItDeletesAndRestoresUnlockRequestsWithTheAchievement(): void
    {
        $achievement = Achievement::factory()->for(Game::factory())->create();
        Ticket::factory()->forAchievement($achievement)->unlockRequest()->create();

        $achievement->delete();
        $this->assertEquals(0, $achievement->unlockRequests()->count());

        $achievement->restore();
        $this->assertEquals(1, $achievement->unlockRequests()->count());

        Event::fake([AchievementDeleted::class]);
        $achievement->forceDelete();
        $this->assertEquals(0, $achievement->unlockRequests()->withTrashed()->count());
    }
}
