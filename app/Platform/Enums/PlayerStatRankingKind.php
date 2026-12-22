<?php

declare(strict_types=1);

namespace App\Platform\Enums;

use App\Models\System;

enum PlayerStatRankingKind: string
{
    case RetailBeaten = 'retail_beaten';
    case HomebrewBeaten = 'homebrew_beaten';
    case HacksBeaten = 'hacks_beaten';
    case AllBeaten = 'all_beaten';

    // TODO points rankings, RetroPoints rankings

    /**
     * @return array<self>
     */
    public static function beatenCases(): array
    {
        return [
            self::RetailBeaten,
            self::HomebrewBeaten,
            self::HacksBeaten,
            self::AllBeaten,
        ];
    }

    /**
     * Return the player_stats types summed for this leaderboard kind.
     * A null system ID targets the overall leaderboard.
     *
     * @return array<string>
     */
    public function statTypes(?int $systemId): array
    {
        $isHomebrewSystem = $systemId !== null && System::isHomebrewSystem($systemId);

        return match ($this) {
            self::RetailBeaten => $isHomebrewSystem
                ? [] // Homebrew systems have no retail games.
                : [
                    PlayerStatType::GamesBeatenHardcoreRetail,
                    PlayerStatType::GamesBeatenHardcoreUnlicensed,
                ],
            self::HomebrewBeaten => [
                PlayerStatType::GamesBeatenHardcoreHomebrew,
            ],
            self::HacksBeaten => [
                PlayerStatType::GamesBeatenHardcoreHacks,
            ],
            self::AllBeaten => $isHomebrewSystem
                ? [
                    PlayerStatType::GamesBeatenHardcoreUnlicensed,
                    PlayerStatType::GamesBeatenHardcoreHomebrew,
                    PlayerStatType::GamesBeatenHardcoreHacks,
                    PlayerStatType::GamesBeatenHardcorePrototypes,
                    PlayerStatType::GamesBeatenHardcoreDemos,
                ]
                : [
                    PlayerStatType::GamesBeatenHardcoreRetail,
                    PlayerStatType::GamesBeatenHardcoreUnlicensed,
                    PlayerStatType::GamesBeatenHardcoreHomebrew,
                    PlayerStatType::GamesBeatenHardcoreHacks,
                    PlayerStatType::GamesBeatenHardcorePrototypes,
                    PlayerStatType::GamesBeatenHardcoreDemos,
                ],
        };
    }
}
