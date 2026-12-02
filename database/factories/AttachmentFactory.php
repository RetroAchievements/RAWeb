<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Attachment;
use App\Models\Ticket;
use App\Platform\Enums\AttachmentKind;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Attachment>
 */
class AttachmentFactory extends Factory
{
    protected $model = Attachment::class;

    public function definition(): array
    {
        return [
            'attachable_type' => (new Ticket())->getMorphClass(),
            'attachable_id' => Ticket::factory(),
            'user_id' => null,
            'kind' => AttachmentKind::SaveState,
            'storage_key' => 'attachments/' . Str::ulid(),
            'file_name' => $this->faker->word() . '.zip',
            'size_bytes' => 4096,
            'emulator_id' => null,
            'emulator_version' => null,
            'emulator_core' => null,
        ];
    }

    public function forTicket(Ticket $ticket): static
    {
        return $this->state(fn () => [
            'attachable_type' => $ticket->getMorphClass(),
            'attachable_id' => $ticket->id,
            'user_id' => $ticket->reporter_id,
            'emulator_id' => $ticket->emulator_id,
            'emulator_version' => $ticket->emulator_version,
            'emulator_core' => $ticket->emulator_core,
        ]);
    }
}
