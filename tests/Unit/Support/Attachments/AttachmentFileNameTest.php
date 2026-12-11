<?php

declare(strict_types=1);

use App\Support\Attachments\AttachmentFileName;

it('given an allowed save state, battery save, or archive file name, accepts the file', function (string $fileName) {
    // ACT
    $isAllowed = AttachmentFileName::isAllowed($fileName);

    // ASSERT
    expect($isAllowed)->toBeTrue();
})->with([
    'numbered RetroArch save state' => ['Game.state3'],
    'uppercase battery save' => ['GAME.SRM'],
    'numbered slot save state' => ['game.s01'],
    'RetroArch auto save state' => ['game.state.auto'],
    'Wii save export' => ['data.bin'],
    'zip archive' => ['Memory Card Folder.ZIP'],
    '7z archive' => ['sstates.7z'],
    'rar archive' => ['saves_wii.RAR'],
    'RALibretro save state' => ['Game-genesis_plus_gx.state3'],
    'RALibretro battery save' => ['Game.sram'],
    'BizHawk save state' => ['Game.Nes.QuickSave1.State'],
    'BizHawk battery save' => ['Game.SaveRAM'],
    'PPSSPP save state' => ['ULUS10064_1.00_0.ppst'],
    'DuckStation save state' => ['SLUS-00594_1.sav'],
    'RAQUASI88 save state' => ['game.sta'],
    'RAppleWin save state' => ['SaveState.aws.yaml'],
    'WinArcadia save state' => ['AUTOSAVE.COS'],
    'Project64 zipped save state' => ['Game.pj0.zip'],
    'Project64 Controller Pak' => ['Game.mpk'],
    'Dolphin memory card image' => ['MemoryCardA.USA.raw'],
]);

it('given a disallowed file extension, rejects the file', function (string $fileName) {
    // ACT
    $isAllowed = AttachmentFileName::isAllowed($fileName);

    // ASSERT
    expect($isAllowed)->toBeFalse();
})->with([
    'disc image' => ['game.iso'],
    'executable' => ['game.exe'],
    'double extension ending in executable' => ['game.state.exe'],
    'RAIntegration orphaned .rap file' => ['game.state.rap'],
    'plain YAML file' => ['config.yaml'],
]);

it('is case-insensitive', function () {
    // ACT
    $patterns = AttachmentFileName::patterns();

    // ASSERT
    expect($patterns)->not->toBeEmpty();
    foreach ($patterns as $pattern) {
        expect(@preg_match('/' . $pattern . '/i', ''))->not->toBeFalse();
    }
});
