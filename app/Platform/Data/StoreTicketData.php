<?php

declare(strict_types=1);

namespace App\Platform\Data;

use App\Community\Enums\TicketType;
use App\Models\Achievement;
use App\Models\GameHash;
use App\Models\Leaderboard;
use App\Platform\Requests\StoreTicketRequest;
use Spatie\LaravelData\Data;

class StoreTicketData extends Data
{
    public function __construct(
        public Achievement|Leaderboard $ticketable,
        public string $mode,
        public TicketType $issue,
        public string $description,
        public ?string $emulator,
        public ?string $emulatorVersion,
        public ?string $core,
        public ?GameHash $gameHash,
        public ?string $extra,
        public ?int $playerSessionId,
    ) {
    }

    public static function fromRequest(StoreTicketRequest $request): self
    {
        $ticketableModel = $request->ticketableModel === 'achievement' ? Achievement::class : Leaderboard::class;
        /** @var Achievement|Leaderboard $ticketable */
        $ticketable = $ticketableModel::find($request->ticketableId);

        return new self(
            ticketable: $ticketable,
            mode: $request->mode,
            issue: TicketType::from($request->issue),
            description: $request->description,
            emulator: $request->emulator,
            emulatorVersion: $request->emulatorVersion,
            core: $request->core,
            gameHash: $request->gameHashId ? GameHash::find($request->gameHashId) : null,
            extra: $request->extra,
            playerSessionId: $request->integer('playerSessionId') ?: null,
        );
    }
}
