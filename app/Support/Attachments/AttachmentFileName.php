<?php

declare(strict_types=1);

namespace App\Support\Attachments;

/**
 * Uploads are only allowed on tickets for emulators that can debug triggers.
 */
class AttachmentFileName
{
    /**
     * @var list<string>
     */
    private const SAVE_STATE_PATTERNS = [
        '\.state\d*$', // RetroArch (Game.state1), RALibretro (Game-core.state1, older Game-core.001.state), BizHawk (Game.Core.QuickSave1.State)
        '\.state\.auto$', // RetroArch auto save state
        '\.\d{3}$', // RASnes9x (Game.000 to Game.009)
        '\.fc\d$', // RANes (Game.fc0)
        '\.pj\d?$', // Project64 (Game.pj0, "Save As" Game.pj). Project64 zips states by default (Game.pj0.zip), which the archive pattern accepts.
        '\.gs\d$', // RAGens (deprecated)
        '\.ml\d$', // melonDS standalone. It can't debug triggers, but reporters already link these in ticket comments.
        '\.s\d{2}$', // Dolphin (GALE01.s01) and RAMeka (Game.S00)
        '\.p2s$', // PCSX2
        '\.sgm$', // RAVBA
        '\.ppst$', // PPSSPP
        '\.sta$', // RAQUASI88
        '\.aws\.yaml$', // RAppleWin
        '\.co[sr]$', // WinArcadia save states (.cos) and recordings (.cor)
    ];

    private const SAV_PATTERN = '\.sav$';

    /**
     * @var list<string>
     */
    private const BATTERY_SAVE_PATTERNS = [
        '\.srm$', // RetroArch and RASnes9x
        '\.sram$', // RALibretro
        '\.saveram$', // BizHawk
        '\.(mcd|mcr)$', // PlayStation memory cards: DuckStation, PCSX ReARMed core (.mcd), Beetle PSX core (Game.1.mcr)
        '\.ps2$', // PCSX2 memory cards
        '\.(gci|raw)$', // Dolphin GameCube saves (.gci) and memory card images (.raw)
        '\.dsv$', // DeSmuME core
        '\.(eep|sra|fla|mpk)$', // Project64 EEPROM, SRAM, FlashRAM, and Controller Pak stuff
        '\.bin$', // Dolphin Wii save exports (data.bin) and Flycast core VMU saves (vmu_save_A1.bin)
    ];

    /**
     * For folder-based saves (PPSSPP SAVEDATA, PCSX2, and Dolphin folder memory cards)
     * and for Project64's zipped save states.
     *
     * @var list<string>
     */
    private const ARCHIVE_PATTERNS = [
        '\.(zip|7z|rar)$',
    ];

    /**
     * @return list<string>
     */
    public static function patterns(): array
    {
        return [
            ...self::SAVE_STATE_PATTERNS,
            self::SAV_PATTERN,
            ...self::BATTERY_SAVE_PATTERNS,
            ...self::ARCHIVE_PATTERNS,
        ];
    }

    /**
     * @return list<string>
     */
    public static function batterySavePatterns(bool $shouldTreatSavAsSaveState = false): array
    {
        if ($shouldTreatSavAsSaveState) {
            return self::BATTERY_SAVE_PATTERNS;
        }

        return [self::SAV_PATTERN, ...self::BATTERY_SAVE_PATTERNS];
    }

    /**
     * @return list<string>
     */
    public static function archivePatterns(): array
    {
        return self::ARCHIVE_PATTERNS;
    }

    public static function isAllowed(string $fileName): bool
    {
        foreach (self::patterns() as $pattern) {
            if (preg_match('/' . $pattern . '/i', $fileName) === 1) {
                return true;
            }
        }

        return false;
    }
}
