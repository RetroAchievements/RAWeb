<?php

declare(strict_types=1);

namespace App\Platform\Data;

use App\Data\UserPermissionsData;
use App\Models\Achievement;
use App\Models\Emulator;
use App\Models\PlayerAchievement;
use App\Models\User;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('CreateAchievementTicketPageProps')]
class CreateAchievementTicketPagePropsData extends Data
{
    public function __construct(
        public AchievementData $achievement,
        public UserPermissionsData $can,
        /** @var Collection<int, EmulatorData> */
        public Collection $emulators,
        /** @var GameHashData[] */
        public array $gameHashes,
        public AttachmentRulesData $attachmentRules,
        /** Replaces attachmentRules when the selected emulator stores save states as .sav files. */
        public AttachmentRulesData $savSaveStateAttachmentRules,
        /** @var int[] */
        public array $savSaveStateEmulatorIds,
        /** @var int[] */
        public array $rapFileEmulatorIds,
        /** @var TicketCreationSessionData[] */
        public array $sessions = [],
        public ?int $selectedMode = null,
        public bool $didLogicChangeSinceLastPlayed = false,
    ) {
    }

    public static function fromAchievement(
        Achievement $achievement,
        User $user,
        ?PlayerAchievement $playerAchievement = null,
    ): self {
        $emulators = Emulator::query()
            ->forSystem($achievement->game->system->id)
            ->active()
            ->get()
            ->map(fn (Emulator $emulator) => EmulatorData::fromEmulator($emulator));

        $gameHashes = GameHashData::fromCollection($achievement->game->hashes);

        return new self(
            achievement: AchievementData::fromAchievement($achievement, $playerAchievement)->include(
                'description',
                'game',
                'game.system',
                'unlockedAt',
                'unlockedHardcoreAt',
            ),
            can: UserPermissionsData::fromUser($user)->include('createTicketAttachments'),
            emulators: $emulators,
            gameHashes: $gameHashes,
            attachmentRules: AttachmentRulesData::fromConfig(),
            savSaveStateAttachmentRules: AttachmentRulesData::fromConfig(shouldTreatSavAsSaveState: true),
            savSaveStateEmulatorIds: Emulator::SavSaveStateEmulatorIds,
            rapFileEmulatorIds: Emulator::RapFileEmulatorIds,
        );
    }
}
