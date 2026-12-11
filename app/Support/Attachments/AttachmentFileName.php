<?php

declare(strict_types=1);

namespace App\Support\Attachments;

class AttachmentFileName
{
    /**
     * @var list<string>
     */
    private const SAVE_STATE_PATTERNS = [
        '\.state\d*$',
        '\.state\.auto$',
        '\.\d{3}$',
        '\.(gs|fc|pj|ss|ds|ml)\d$',
        '\.pj$',
        '\.s\d{2}$',
        '\.p2s$',
        '\.sgm$',
    ];

    /**
     * @var list<string>
     */
    private const BATTERY_SAVE_PATTERNS = [
        '\.(srm|sav|mcd|mcr|ps2|gci|dsv|eep|sra|fla|bin)$',
    ];

    /**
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
            ...self::BATTERY_SAVE_PATTERNS,
            ...self::ARCHIVE_PATTERNS,
        ];
    }

    /**
     * @return list<string>
     */
    public static function batterySavePatterns(): array
    {
        return self::BATTERY_SAVE_PATTERNS;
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
