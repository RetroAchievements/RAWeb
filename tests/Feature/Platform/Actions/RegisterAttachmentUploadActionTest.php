<?php

declare(strict_types=1);

use App\Models\Achievement;
use App\Models\Attachment;
use App\Models\Emulator;
use App\Models\Game;
use App\Models\PendingAttachment;
use App\Models\System;
use App\Models\Ticket;
use App\Models\User;
use App\Platform\Actions\RegisterAttachmentUploadAction;
use App\Platform\Enums\AttachmentKind;
use App\Support\Attachments\AttachmentStorage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\FakeAttachmentStorage;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance(AttachmentStorage::class, new FakeAttachmentStorage());
});

function fakeStorageForAttachmentRegistration(): FakeAttachmentStorage
{
    $storage = app(AttachmentStorage::class);
    assert($storage instanceof FakeAttachmentStorage);

    return $storage;
}

function createTicketForAttachmentRegistration(): Ticket
{
    $system = System::factory()->create();
    $game = Game::factory()->create(['system_id' => $system->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

    $emulator = Emulator::factory()->create(['can_debug_triggers' => true, 'softcore_only' => false]);

    return Ticket::factory()->forAchievement($achievement)->create([
        'reporter_id' => User::factory()->create(['points_hardcore' => 500])->id,
        'emulator_id' => $emulator->id,
        'emulator_version' => '1.19.1',
        'emulator_core' => 'mesen_libretro',
    ]);
}

function createPendingAttachmentForRegistration(Ticket $ticket, string $fileName): PendingAttachment
{
    return PendingAttachment::create([
        'user_id' => $ticket->reporter_id,
        'attachable_type' => $ticket->getMorphClass(),
        'attachable_id' => $ticket->id,
        'file_name' => $fileName,
        'size_bytes' => 1024,
        'expires_at' => now()->addDay(),
    ]);
}

it('given a valid pending save state upload, creates the attachment with emulator metadata and deletes the pending upload', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'Mega Man 2 (USA).state');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $pendingAttachment->id, 1024);

    // ACT
    app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
        emulatorId: $ticket->emulator_id,
        emulatorVersion: $ticket->emulator_version,
        emulatorCore: $ticket->emulator_core,
    );

    // ASSERT
    $attachment = Attachment::sole();
    expect($attachment->attachable_id)->toEqual($ticket->id);
    expect($attachment->attachable_type)->toEqual('ticket');
    expect($attachment->user_id)->toEqual($ticket->reporter_id);
    expect($attachment->kind)->toEqual(AttachmentKind::SaveState);
    expect($attachment->file_name)->toEqual('Mega Man 2 (USA).state');
    expect($attachment->size_bytes)->toEqual(1024);
    expect($attachment->emulator_id)->toEqual($ticket->emulator_id);
    expect($attachment->emulator_version)->toEqual('1.19.1');
    expect($attachment->emulator_core)->toEqual('mesen_libretro');

    expect($attachment->storage_key)->toStartWith('attachments/');
    expect(fakeStorageForAttachmentRegistration()->has($attachment->storage_key))->toBeTrue();
    expect(fakeStorageForAttachmentRegistration()->objects[$attachment->storage_key]['fileName'])->toEqual('Mega Man 2 (USA).state');
    expect(fakeStorageForAttachmentRegistration()->has('pending/' . $pendingAttachment->id))->toBeFalse();
    expect(PendingAttachment::count())->toEqual(0);
});

it('given deleting the pending object fails after registration, still returns the attachment and reports the exception', function () {
    // ARRANGE
    Exceptions::fake();

    $storage = new class extends FakeAttachmentStorage {
        public function delete(string $key): void
        {
            throw new RuntimeException("Could not delete {$key}.");
        }
    };
    app()->instance(AttachmentStorage::class, $storage);

    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.state');
    $storage->putObject('pending/' . $pendingAttachment->id, 1024);

    // ACT
    $attachment = app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect(Attachment::sole()->id)->toEqual($attachment->id);
    Exceptions::assertReported(RuntimeException::class);
});

it('given an uploaded file exceeding the size limit, rejects and deletes it while also logging a warning', function () {
    // ARRANGE
    $log = Log::spy();

    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.state');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $pendingAttachment->id, 157_286_401);

    // ACT
    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect($register)->toThrow(ValidationException::class, 'file_too_large');
    expect(Attachment::count())->toEqual(0);
    expect(PendingAttachment::count())->toEqual(0);
    expect(fakeStorageForAttachmentRegistration()->objects)->toBeEmpty();

    /** @var Mockery\Expectation $warning */
    $warning = $log->shouldHaveReceived('warning');
    $warning->once()->withArgs(function (string $message, array $context) use ($ticket) {
        return
            $context['uploaderId'] === $ticket->reporter_id
            && $context['attachableId'] === $ticket->id
            && $context['sizeBytes'] === 157_286_401;
    });
});

it('given the ticket is already at the attachment limit, rejects the upload and cleans up the copied object', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();
    $maxFiles = (int) config('attachments.max_files_per_attachable');
    Attachment::factory()->count($maxFiles)->forTicket($ticket)->create();

    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.state');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $pendingAttachment->id, 1024);

    // ACT
    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect($register)->toThrow(ValidationException::class, 'file_limit_reached');
    expect(Attachment::count())->toEqual($maxFiles);
    expect(array_keys(fakeStorageForAttachmentRegistration()->objects))->toEqual(['pending/' . $pendingAttachment->id]);
    expect(PendingAttachment::whereKey($pendingAttachment->id)->exists())->toBeTrue();
});

it('given a concurrent request consumes the pending upload during the copy, throws not found and cleans up the copied object', function () {
    // ARRANGE
    $storage = new class extends FakeAttachmentStorage {
        public function copyPendingToFinal(string $pendingKey, string $finalKey, string $etag, string $fileName): void
        {
            parent::copyPendingToFinal($pendingKey, $finalKey, $etag, $fileName);

            // ... smulate a concurrent registration committing and deleting the pending record ...
            PendingAttachment::query()->delete();
        }
    };
    app()->instance(AttachmentStorage::class, $storage);

    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.state');
    $storage->putObject('pending/' . $pendingAttachment->id, 1024);

    // ACT
    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect($register)->toThrow(ModelNotFoundException::class);
    expect(Attachment::count())->toEqual(0);
    expect(collect(array_keys($storage->objects))->filter(fn (string $key) => str_starts_with($key, 'attachments/')))->toBeEmpty();
});

it('given an empty(!) uploaded file, rejects it and deletes both the pending record and stored object', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.state');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $pendingAttachment->id, 0);

    // ACT
    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect($register)->toThrow(ValidationException::class, 'file_empty');
    expect(Attachment::count())->toEqual(0);
    expect(PendingAttachment::count())->toEqual(0);
    expect(fakeStorageForAttachmentRegistration()->objects)->toBeEmpty();
});

it('given the pending object does not already exist in storage, rejects the upload as missing', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.state');

    // ACT
    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect($register)->toThrow(ValidationException::class, 'upload_missing');
    expect(Attachment::count())->toEqual(0);
});

it('given the same upload is registered twice, rejects the second attempt without deleting the stored file', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'game.srm');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $pendingAttachment->id, 1024);

    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::BatterySave,
    );
    $register();

    // ACT
    $registerAgain = fn () => $register();

    // ASSERT
    expect($registerAgain)->toThrow(ModelNotFoundException::class);
    $attachment = Attachment::sole();
    expect(fakeStorageForAttachmentRegistration()->has($attachment->storage_key))->toBeTrue();
    expect(fakeStorageForAttachmentRegistration()->objects)->toHaveCount(1);
});

it('given a file with the same contents is already attached to the ticket, rejects the upload and deletes the pending upload', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();

    $firstPendingAttachment = createPendingAttachmentForRegistration($ticket, 'Space Panic (USA, Europe).state1');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $firstPendingAttachment->id, 1024, 'save state bytes');
    $firstAttachment = app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $firstPendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    $duplicatePendingAttachment = createPendingAttachmentForRegistration($ticket, 'renamed.state1');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $duplicatePendingAttachment->id, 1024, 'save state bytes');

    // ACT
    $register = fn () => app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $duplicatePendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect($register)->toThrow(ValidationException::class, 'file_already_attached');
    expect(Attachment::sole()->id)->toEqual($firstAttachment->id);
    expect(array_keys(fakeStorageForAttachmentRegistration()->objects))->toEqual([$firstAttachment->storage_key]);
    expect(PendingAttachment::count())->toEqual(0);
});

it('given a file with the same name but different contents, attaches both files', function () {
    // ARRANGE
    $ticket = createTicketForAttachmentRegistration();

    $firstPendingAttachment = createPendingAttachmentForRegistration($ticket, 'Space Panic (USA, Europe).state1');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $firstPendingAttachment->id, 1024, 'first save state bytes');
    app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $firstPendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    $secondPendingAttachment = createPendingAttachmentForRegistration($ticket, 'Space Panic (USA, Europe).state1');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $secondPendingAttachment->id, 1024, 'second save state bytes');

    // ACT
    app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $secondPendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect(Attachment::where('attachable_id', $ticket->id)->count())->toEqual(2);
});

it('given the same file is already attached to a different ticket, still allows attaching the file', function () {
    // ARRANGE
    $otherTicket = createTicketForAttachmentRegistration();
    $otherPendingAttachment = createPendingAttachmentForRegistration($otherTicket, 'Space Panic (USA, Europe).state1');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $otherPendingAttachment->id, 1024, 'save state bytes');
    app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $otherTicket,
        uploader: $otherTicket->reporter,
        uploadId: $otherPendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    $ticket = createTicketForAttachmentRegistration();
    $pendingAttachment = createPendingAttachmentForRegistration($ticket, 'Space Panic (USA, Europe).state1');
    fakeStorageForAttachmentRegistration()->putObject('pending/' . $pendingAttachment->id, 1024, 'save state bytes');

    // ACT
    app(RegisterAttachmentUploadAction::class)->execute(
        attachable: $ticket,
        uploader: $ticket->reporter,
        uploadId: $pendingAttachment->id,
        kind: AttachmentKind::SaveState,
    );

    // ASSERT
    expect(Attachment::where('attachable_id', $ticket->id)->count())->toEqual(1);
});
