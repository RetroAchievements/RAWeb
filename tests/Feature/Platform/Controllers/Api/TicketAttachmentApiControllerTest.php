<?php

declare(strict_types=1);

use App\Community\Enums\TicketState;
use App\Models\Achievement;
use App\Models\Attachment;
use App\Models\Emulator;
use App\Models\EmulatorUserAgent;
use App\Models\Game;
use App\Models\PendingAttachment;
use App\Models\PlayerSession;
use App\Models\Role;
use App\Models\System;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Attachments\AttachmentStorage;
use Carbon\CarbonInterface;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\FakeAttachmentStorage;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['feature.ticket_attachments' => true]);

    app()->instance(AttachmentStorage::class, new FakeAttachmentStorage());
});

function fakeTicketAttachmentStorage(): FakeAttachmentStorage
{
    $storage = app(AttachmentStorage::class);
    assert($storage instanceof FakeAttachmentStorage);

    return $storage;
}

function createAttachableTicket(array $ticketAttributes = [], array $emulatorAttributes = []): Ticket
{
    $system = System::factory()->create();
    $game = Game::factory()->create(['system_id' => $system->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

    $emulator = Emulator::factory()->create([
        'can_debug_triggers' => true,
        'softcore_only' => false,
        ...$emulatorAttributes,
    ]);

    return Ticket::factory()->forAchievement($achievement)->create([
        'reporter_id' => User::factory()->create(['points_hardcore' => 500])->id,
        'emulator_id' => $emulator->id,
        'emulator_version' => '1.19.1',
        'emulator_core' => 'mesen_libretro',
        ...$ticketAttributes,
    ]);
}

function createPendingTicketAttachment(Ticket $ticket, string $fileName, ?CarbonInterface $expiresAt = null): PendingAttachment
{
    return PendingAttachment::create([
        'user_id' => $ticket->reporter_id,
        'attachable_type' => $ticket->getMorphClass(),
        'attachable_id' => $ticket->id,
        'file_name' => $fileName,
        'size_bytes' => 1024,
        'expires_at' => $expiresAt ?? now()->addDay(),
    ]);
}

describe('requestUpload', function () {
    it('given the reporter on an open debuggable ticket, returns a presigned upload URL', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'Super Mario Bros. (World).state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertOk();

        $pendingAttachment = PendingAttachment::sole();
        $response->assertExactJson([
            'uploadId' => $pendingAttachment->id,
            'uploadUrl' => 'https://attachments.test/upload/pending/' . $pendingAttachment->id,
        ]);
        expect($pendingAttachment->user_id)->toEqual($ticket->reporter_id);
        expect($pendingAttachment->file_name)->toEqual('Super Mario Bros. (World).state');
        expect($pendingAttachment->size_bytes)->toEqual(2048);
    });

    it('given a guest, responds unauthorized', function () {
        // ARRANGE
        $ticket = createAttachableTicket();

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertUnauthorized();
    });

    it('given a fresh account, responds forbidden', function () {
        // ARRANGE
        $reporter = User::factory()->create(['points_hardcore' => 0, 'points' => 0]);
        $ticket = createAttachableTicket(['reporter_id' => $reporter->id]);
        $this->actingAs($reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
        expect(PendingAttachment::count())->toEqual(0);
    });

    it('given a non-reporter user on an open debuggable ticket, returns a presigned upload URL', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $this->actingAs($otherUser);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertOk();
        expect(PendingAttachment::sole()->user_id)->toEqual($otherUser->id);
    });

    it('given a non-reporter who already attached a file to the ticket, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        Attachment::factory()->forTicket($ticket)->create(['user_id' => $otherUser->id]);
        $this->actingAs($otherUser);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
        expect(PendingAttachment::count())->toEqual(0);
    });

    it('given a non-reporter on a ticket at the attachment limit, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        Attachment::factory()->forTicket($ticket)->count(5)->create();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $this->actingAs($otherUser);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
        expect(PendingAttachment::count())->toEqual(0);
    });

    it('given the reporter on a ticket at the attachment limit, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        Attachment::factory()->forTicket($ticket)->count(5)->create();
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
        expect(PendingAttachment::count())->toEqual(0);
    });

    it('given a non-reporter with an active pending upload on the ticket, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $this->actingAs($otherUser);
        $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'before.state',
            'sizeBytes' => 2048,
        ])->assertOk();

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'after.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
        expect(PendingAttachment::count())->toEqual(1);
    });

    it('given a non-reporter whose previous upload URL has expired, returns a presigned upload URL', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $expiredUpload = PendingAttachment::create([
            'user_id' => $otherUser->id,
            'attachable_type' => $ticket->getMorphClass(),
            'attachable_id' => $ticket->id,
            'file_name' => 'before.state',
            'size_bytes' => 2048,
            'expires_at' => now()->addDay(),
        ]);
        $expiredUpload->created_at = now()->subMinutes(16);
        $expiredUpload->save();
        $this->actingAs($otherUser);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'after.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertOk();
    });

    it('given a quarantined ticket, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['state' => TicketState::Quarantined]);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
    });

    it('given a resolved ticket, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['state' => TicketState::Resolved]);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
    });

    it('given an emulator that cannot debug triggers, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket([], ['can_debug_triggers' => false]);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
    });

    it('given the ticket attachments feature flag is disabled, responds forbidden', function () {
        // ARRANGE
        config(['feature.ticket_attachments' => false]);
        $ticket = createAttachableTicket();
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertForbidden();
    });

    it('given a disallowed file extension, responds with a validation error', function (string $fileName) {
        // ARRANGE
        $ticket = createAttachableTicket();
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => $fileName,
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['fileName' => 'This file type cannot be attached.']);
        expect(PendingAttachment::count())->toEqual(0);
    })->with([
        'executable' => ['game.exe'],
        'RAIntegration .rap file' => ['Sonic 2.state3.rap'],
    ]);

    it('given a file size exceeding the limit, responds with a validation error', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 157_286_401,
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['sizeBytes']);
        expect(PendingAttachment::count())->toEqual(0);
    });

    it('given a ticket at capacity including active pending uploads, rejects', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        Attachment::factory()->forTicket($ticket)->count(4)->create();
        createPendingTicketAttachment($ticket, 'game.srm');
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertExactJson(['error' => 'file_limit_reached']);
        expect(PendingAttachment::count())->toEqual(1);
    });

    it('given another user has an active pending upload filling the last slot, rejects', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        Attachment::factory()->forTicket($ticket)->count(4)->create();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        PendingAttachment::create([
            'user_id' => $otherUser->id,
            'attachable_type' => $ticket->getMorphClass(),
            'attachable_id' => $ticket->id,
            'file_name' => 'game.srm',
            'size_bytes' => 1024,
            'expires_at' => now()->addDay(),
        ]);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertExactJson(['error' => 'file_limit_reached']);
    });

    it('given a pending upload whose signed URL has expired, does not count it towards the attachment limit', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        Attachment::factory()->forTicket($ticket)->count(4)->create();
        $expiredUpload = createPendingTicketAttachment($ticket, 'game.srm');
        $expiredUpload->created_at = now()->subMinutes(16);
        $expiredUpload->save();
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 2048,
        ]);

        // ASSERT
        $response->assertOk();
        expect(PendingAttachment::count())->toEqual(2);
    });
});

describe('store', function () {
    it('given a reporter with no session for the game, registers the attachment with the ticket emulator metadata', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state');
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        $response->assertExactJson(['success' => true]);
        $attachment = $ticket->attachments()->sole();
        expect($attachment->emulator_id)->toEqual($ticket->emulator_id);
        expect($attachment->emulator_version)->toEqual('1.19.1');
        expect($attachment->emulator_core)->toEqual('mesen_libretro');
    });

    it('given a reporter who switched cores after creating the ticket, registers the attachment with the core from their most recent session', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['created_at' => now()->subWeek()]);
        EmulatorUserAgent::create(['emulator_id' => $ticket->emulator_id, 'client' => 'RetroArch']);
        PlayerSession::factory()->create([
            'user_id' => $ticket->reporter_id,
            'game_id' => $ticket->achievement->game_id,
            'user_agent' => 'RetroArch/1.19.1 (Linux 6.1) mesen_libretro/0.9.9',
            'updated_at' => now()->subDays(3),
        ]);
        PlayerSession::factory()->create([
            'user_id' => $ticket->reporter_id,
            'game_id' => $ticket->achievement->game_id,
            'user_agent' => 'RetroArch/1.20.0 (Linux 6.1) fceumm_libretro/1.52',
            'updated_at' => now()->subHour(),
        ]);
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state');
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        $attachment = $ticket->attachments()->sole();
        expect($attachment->emulator_id)->toEqual($ticket->emulator_id);
        expect($attachment->emulator_version)->toEqual('1.20.0');
        expect($attachment->emulator_core)->toEqual('fceumm');
    });

    it('given a reporter whose only session for the game is from before ticket creation, registers the attachment with the ticket emulator metadata', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['created_at' => now()->subWeek()]);
        EmulatorUserAgent::create(['emulator_id' => $ticket->emulator_id, 'client' => 'RetroArch']);
        PlayerSession::factory()->create([
            'user_id' => $ticket->reporter_id,
            'game_id' => $ticket->achievement->game_id,
            'user_agent' => 'RetroArch/1.18.0 (Linux 6.1) fceumm_libretro/1.52',
            'updated_at' => now()->subDays(10),
        ]);
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state');
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        $attachment = $ticket->attachments()->sole();
        expect($attachment->emulator_version)->toEqual('1.19.1');
        expect($attachment->emulator_core)->toEqual('mesen_libretro');
    });

    it('given a non-reporter who has a session for the game, registers the attachment with the emulator from that session', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $otherEmulator = Emulator::factory()->create();
        EmulatorUserAgent::create(['emulator_id' => $otherEmulator->id, 'client' => 'PCSX2']);
        PlayerSession::factory()->create([
            'user_id' => $otherUser->id,
            'game_id' => $ticket->achievement->game_id,
            'user_agent' => 'PCSX2 v2.4.0 (KDE Flatpak runtime 6.8)',
        ]);
        $this->actingAs($otherUser);

        $uploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $uploadId, 1024);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $uploadId,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        $attachment = $ticket->attachments()->sole();
        expect($attachment->emulator_id)->toEqual($otherEmulator->id);
        expect($attachment->emulator_version)->toEqual('2.4.0');
        expect($attachment->emulator_core)->toBeNull();
    });

    it('given another user attempts to register the upload, responds not found', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state');
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        $this->actingAs(User::factory()->create(['points_hardcore' => 500]));

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertNotFound();
        expect(Attachment::count())->toEqual(0);
        expect(fakeTicketAttachmentStorage()->has('pending/' . $pendingAttachment->id))->toBeTrue();
    });

    it('given an expired pending upload, responds with upload_expired', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state', now()->subMinute());
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertExactJson(['error' => 'upload_expired']);
        expect(Attachment::count())->toEqual(0);
    });

    it('given a ticket awaiting reporter feedback, sets ticket state to Open on upload', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['state' => TicketState::Request]);
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state');
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->fresh()->state)->toEqual(TicketState::Open);
    });

    it('given a developer resolves the ticket while the upload is being copied, does not reopen it', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['state' => TicketState::Request]);
        $pendingAttachment = createPendingTicketAttachment($ticket, 'game.state');
        fakeTicketAttachmentStorage()->putObject('pending/' . $pendingAttachment->id, 1024);
        fakeTicketAttachmentStorage()->duringCopy = function () use ($ticket) {
            $resolvedTicket = $ticket->fresh();
            $resolvedTicket->state = TicketState::Resolved;
            $resolvedTicket->save();
        };
        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $pendingAttachment->id,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->attachments()->count())->toEqual(1);
        expect($ticket->fresh()->state)->toEqual(TicketState::Resolved);
    });

    it('given a non-reporter uploads to a ticket awaiting reporter feedback, does not change ticket state', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['state' => TicketState::Request]);
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $this->actingAs($otherUser);

        $uploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $uploadId, 1024);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $uploadId,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->attachments()->sole()->user_id)->toEqual($otherUser->id);
        expect($ticket->fresh()->state)->toEqual(TicketState::Request);
    });

    it('given a non-reporter with no session for the game, leaves emulator metadata null', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $this->actingAs($otherUser);

        $uploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $uploadId, 1024);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $uploadId,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        $attachment = $ticket->attachments()->sole();
        expect($attachment->emulator_id)->toBeNull();
        expect($attachment->emulator_version)->toBeNull();
        expect($attachment->emulator_core)->toBeNull();
    });

    it('given a non-reporter who already registered a file, rejects registering an older pending upload', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherUser = User::factory()->create(['points_hardcore' => 500]);
        $this->actingAs($otherUser);

        $firstUploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'first.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $firstUploadId, 1024);

        $this->travel(16)->minutes();

        $secondUploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'second.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $secondUploadId, 1024);

        $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $secondUploadId,
            'kind' => 'save_state',
        ])->assertOk();

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $firstUploadId,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertUnprocessable();
        $response->assertJson(['error' => 'file_limit_reached']);
        expect($ticket->attachments()->count())->toEqual(1);
    });

    it('given the reporter already attached a file, registers another upload', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        Attachment::factory()->forTicket($ticket)->create(['user_id' => $ticket->reporter_id]);
        $this->actingAs($ticket->reporter);

        $uploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'second.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $uploadId, 1024);

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $uploadId,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->attachments()->count())->toEqual(2);
    });

    it('given the ticket was resolved after requesting the upload URL, still registers the upload without reopening the ticket', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $this->actingAs($ticket->reporter);

        $uploadId = $this->postJson(route('api.ticket.attachment-upload.store', ['ticket' => $ticket]), [
            'fileName' => 'game.state',
            'sizeBytes' => 1024,
        ])->json('uploadId');
        fakeTicketAttachmentStorage()->putObject('pending/' . $uploadId, 1024);

        $ticket->state = TicketState::Resolved;
        $ticket->save();

        // ACT
        $response = $this->postJson(route('api.ticket.attachment.store', ['ticket' => $ticket]), [
            'uploadId' => $uploadId,
            'kind' => 'save_state',
        ]);

        // ASSERT
        $response->assertOk();
        expect($ticket->attachments()->count())->toEqual(1);
        expect($ticket->fresh()->state)->toEqual(TicketState::Resolved);
    });
});

describe('destroy', function () {
    it('deletes the attachment and its stored file in the bucket', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $attachment = Attachment::factory()->forTicket($ticket)->create(['storage_key' => 'attachments/wrong-file']);
        fakeTicketAttachmentStorage()->putObject('attachments/wrong-file', 4096);

        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->deleteJson(route('api.ticket.attachment.destroy', [
            'ticket' => $ticket,
            'attachment' => $attachment,
        ]));

        // ASSERT
        $response->assertOk();
        expect(Attachment::find($attachment->id))->toBeNull();
        expect(fakeTicketAttachmentStorage()->has('attachments/wrong-file'))->toBeFalse();
    });

    it('given the stored file cannot be deleted for some reason, still deletes the attachment and reports the exception', function () {
        // ARRANGE
        Exceptions::fake();

        app()->instance(AttachmentStorage::class, new class extends FakeAttachmentStorage {
            public function delete(string $key): void
            {
                throw new RuntimeException("Could not delete {$key}.");
            }
        });

        $ticket = createAttachableTicket();
        $attachment = Attachment::factory()->forTicket($ticket)->create();

        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->deleteJson(route('api.ticket.attachment.destroy', [
            'ticket' => $ticket,
            'attachment' => $attachment,
        ]));

        // ASSERT
        $response->assertOk();
        expect(Attachment::find($attachment->id))->toBeNull();
        Exceptions::assertReported(RuntimeException::class);
    });

    it('given a delete attempt from a user who did not upload the file, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $attachment = Attachment::factory()->forTicket($ticket)->create(['user_id' => User::factory()->create()->id]);

        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->deleteJson(route('api.ticket.attachment.destroy', [
            'ticket' => $ticket,
            'attachment' => $attachment,
        ]));

        // ASSERT
        $response->assertForbidden();
        expect(Attachment::find($attachment->id))->not->toBeNull();
    });

    it('given a moderator or administrator deletes another users file on a resolved ticket, deletes it and logs who did it', function (string $role) {
        // ARRANGE
        $this->seed(RolesTableSeeder::class);
        $staff = User::factory()->create();
        $staff->assignRole($role);

        $ticket = createAttachableTicket(['state' => TicketState::Resolved]);
        $attachment = Attachment::factory()->forTicket($ticket)->create(['storage_key' => 'attachments/off-topic']);
        fakeTicketAttachmentStorage()->putObject('attachments/off-topic', 4096);

        $this->actingAs($staff);

        // ACT
        $response = $this->deleteJson(route('api.ticket.attachment.destroy', [
            'ticket' => $ticket,
            'attachment' => $attachment,
        ]));

        // ASSERT
        $response->assertOk();
        expect(Attachment::find($attachment->id))->toBeNull();
        expect(fakeTicketAttachmentStorage()->has('attachments/off-topic'))->toBeFalse();
        expect(Activity::where('event', 'deleted')->sole()->causer_id)->toEqual($staff->id);
    })->with([Role::MODERATOR, Role::ADMINISTRATOR]);

    it('given a delete attempt while the ticket is resolved, responds forbidden', function () {
        // ARRANGE
        $ticket = createAttachableTicket(['state' => TicketState::Resolved]);
        $attachment = Attachment::factory()->forTicket($ticket)->create();

        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->deleteJson(route('api.ticket.attachment.destroy', [
            'ticket' => $ticket,
            'attachment' => $attachment,
        ]));

        // ASSERT
        $response->assertForbidden();
        expect(Attachment::find($attachment->id))->not->toBeNull();
    });

    it('given the attachment actually belongs to some other ticket, responds not found', function () {
        // ARRANGE
        $ticket = createAttachableTicket();
        $otherTicket = createAttachableTicket(['reporter_id' => $ticket->reporter_id]);
        $attachment = Attachment::factory()->forTicket($otherTicket)->create();

        $this->actingAs($ticket->reporter);

        // ACT
        $response = $this->deleteJson(route('api.ticket.attachment.destroy', [
            'ticket' => $ticket,
            'attachment' => $attachment,
        ]));

        // ASSERT
        $response->assertNotFound();
        expect(Attachment::find($attachment->id))->not->toBeNull();
    });
});
