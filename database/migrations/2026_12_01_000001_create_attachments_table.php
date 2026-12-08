<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Holds files accepted by the server. Rows in this table arrive
 * here from attachment_pending_uploads.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();

            $table->morphs('attachable');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('kind', 20); // AttachmentKind
            $table->string('storage_key')->unique(); // the file's path inside our bucket
            $table->string('file_name');
            $table->unsignedBigInteger('size_bytes');

            $table->unsignedInteger('emulator_id')->nullable();
            $table->string('emulator_version', 32)->nullable();
            $table->string('emulator_core', 96)->nullable();

            $table->timestamps();

            $table->foreign('emulator_id')->references('id')->on('emulators')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
