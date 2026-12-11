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

it('matches battery saves and excludes save states and archives', function () {
    // ACT
    $batterySavePatterns = AttachmentFileName::batterySavePatterns();

    $isBatterySave = fn (string $fileName) => collect($batterySavePatterns)
        ->contains(fn (string $pattern) => preg_match('/' . $pattern . '/i', $fileName) === 1);

    // ASSERT
    expect($isBatterySave('Pokemon Crystal.SRM'))->toBeTrue();
    expect($isBatterySave('Sonic 2.state3'))->toBeFalse();
    expect($isBatterySave('Memory Card Folder.zip'))->toBeFalse();
    expect(AttachmentFileName::patterns())->toContain(...$batterySavePatterns);
});

it('given archive file names, matches only archives', function () {
    // ACT
    $archivePatterns = AttachmentFileName::archivePatterns();

    $isArchive = fn (string $fileName) => collect($archivePatterns)
        ->contains(fn (string $pattern) => preg_match('/' . $pattern . '/i', $fileName) === 1);

    // ASSERT
    expect($isArchive('Memory Card Folder.ZIP'))->toBeTrue();
    expect($isArchive('Advance Wars.7z'))->toBeTrue();
    expect($isArchive('Advance Wars.rar'))->toBeTrue();
    expect($isArchive('Sonic 2.state3'))->toBeFalse();
    expect($isArchive('Pokemon Crystal.srm'))->toBeFalse();
    expect(AttachmentFileName::patterns())->toContain(...$archivePatterns);
});
