<?php

declare(strict_types=1);

use App\Models\Achievement;
use App\Models\Attachment;
use App\Models\Game;
use App\Models\Role;
use App\Models\System;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Attachments\AttachmentStorage;
use Database\Seeders\RolesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Fixtures\FakeAttachmentStorage;

use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance(AttachmentStorage::class, new FakeAttachmentStorage());
});

function createDownloadableTicketAttachment(): Attachment
{
    $system = System::factory()->create();
    $game = Game::factory()->create(['system_id' => $system->id]);
    $achievement = Achievement::factory()->promoted()->create(['game_id' => $game->id]);

    $ticket = Ticket::factory()->forAchievement($achievement)->create([
        'reporter_id' => User::factory()->create()->id,
        'assignee_id' => User::factory()->create()->id,
    ]);

    return Attachment::factory()->forTicket($ticket)->create([
        'storage_key' => 'attachments/01JDOWNLOADTESTKEY0000000',
        'file_name' => 'Chrono Trigger (USA).state',
    ]);
}

function createUserWithRole(string $role): User
{
    seed(RolesTableSeeder::class);

    /** @var User $user */
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('given an authorized user, redirects to the signed download URL and logs the download to the activitylog', function (string $actor) {
    // ARRANGE
    $attachment = createDownloadableTicketAttachment();
    /** @var Ticket $ticket */
    $ticket = $attachment->attachable;

    $user = match ($actor) {
        'reporter' => $ticket->reporter,
        'assignee' => $ticket->assignee,
        'developer' => createUserWithRole(Role::DEVELOPER),
        'junior developer' => createUserWithRole(Role::DEVELOPER_JUNIOR),
        'ticket manager' => createUserWithRole(Role::TICKET_MANAGER),
        default => throw new InvalidArgumentException("Unknown actor: {$actor}."),
    };
    $this->actingAs($user);

    // ACT
    $response = $this->get(route('attachment.download', ['attachment' => $attachment]));

    // ASSERT
    $response->assertRedirect(
        'https://attachments.test/download/attachments/01JDOWNLOADTESTKEY0000000?filename=Chrono%20Trigger%20%28USA%29.state'
    );

    $activity = Activity::where('event', 'downloaded')->sole();
    expect($activity->subject_type)->toEqual('attachment');
    expect($activity->subject_id)->toEqual($attachment->id);
    expect($activity->causer_id)->toEqual($user->id);
})->with(['reporter', 'assignee', 'developer', 'junior developer', 'ticket manager']);

it('given an unauthorized user, responds forbidden and does not log a download to the activitylog', function () {
    // ARRANGE
    $attachment = createDownloadableTicketAttachment();
    $this->actingAs(User::factory()->create());

    // ACT
    $response = $this->get(route('attachment.download', ['attachment' => $attachment]));

    // ASSERT
    $response->assertForbidden();
    expect(Activity::where('event', 'downloaded')->exists())->toBeFalse();
});

it('given a non-reporter who uploaded the attachment, allows downloading it and logs the download to the activitylog', function () {
    // ARRANGE
    $attachment = createDownloadableTicketAttachment();
    $uploader = User::factory()->create();
    $attachment->update(['user_id' => $uploader->id]);
    $this->actingAs($uploader);

    // ACT
    $response = $this->get(route('attachment.download', ['attachment' => $attachment]));

    // ASSERT
    $response->assertRedirect(
        'https://attachments.test/download/attachments/01JDOWNLOADTESTKEY0000000?filename=Chrono%20Trigger%20%28USA%29.state'
    );
    expect(Activity::where('event', 'downloaded')->sole()->causer_id)->toEqual($uploader->id);
});

it('given a user who uploaded a different attachment on the same ticket, responds forbidden', function () {
    // ARRANGE
    $attachment = createDownloadableTicketAttachment();
    /** @var Ticket $ticket */
    $ticket = $attachment->attachable;
    $otherUploader = User::factory()->create();
    Attachment::factory()->forTicket($ticket)->create(['user_id' => $otherUploader->id]);
    $this->actingAs($otherUploader);

    // ACT
    $response = $this->get(route('attachment.download', ['attachment' => $attachment]));

    // ASSERT
    $response->assertForbidden();
});

it('given a guest, redirects to login', function () {
    // ARRANGE
    $attachment = createDownloadableTicketAttachment();

    // ACT
    $response = $this->get(route('attachment.download', ['attachment' => $attachment]));

    // ASSERT
    $response->assertRedirect(route('login'));
});

it('given the ticket attachments feature flag is disabled, still allows downloading existing attachments', function () {
    // ARRANGE
    config(['feature.ticket_attachments' => false]);
    $attachment = createDownloadableTicketAttachment();
    /** @var Ticket $ticket */
    $ticket = $attachment->attachable;
    $this->actingAs($ticket->reporter);

    // ACT
    $response = $this->get(route('attachment.download', ['attachment' => $attachment]));

    // ASSERT
    $response->assertRedirect(
        'https://attachments.test/download/attachments/01JDOWNLOADTESTKEY0000000?filename=Chrono%20Trigger%20%28USA%29.state'
    );
});
