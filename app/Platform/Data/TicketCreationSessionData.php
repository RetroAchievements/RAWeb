<?php

declare(strict_types=1);

namespace App\Platform\Data;

use Carbon\Carbon;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript('TicketCreationSession')]
class TicketCreationSessionData extends Data
{
    public function __construct(
        public int $id,
        public ?Carbon $lastPlayedAt,
        public bool $isUnlockSession,
        public ?string $emulator = null,
        public ?string $emulatorVersion = null,
        public ?string $emulatorCore = null,
        public ?int $gameHashId = null,
        public ?bool $isHardcore = null,
    ) {
    }
}
