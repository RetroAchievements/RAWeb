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
