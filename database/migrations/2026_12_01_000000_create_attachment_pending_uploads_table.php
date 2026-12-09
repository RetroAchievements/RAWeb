<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Holds files that are still on their way. These files haven't
 * been checked/accepted yet by the server. Rows in this table
 * move to the `attachments` table when the upload is accepted
 * by the server and are also pruned at that time from this table.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('attachment_pending_uploads', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->morphs('attachable'); // adds attachable_type, attachable_id, and an index

            $table->string('file_name');
            $table->unsignedBigInteger('size_bytes');

            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index('expires_at'); // for fast pruning
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachment_pending_uploads');
    }
};
