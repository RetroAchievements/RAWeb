<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            // The bucket's ETag - quotes included. For a single-part upload, it's the MD5 hash of the file's bytes.
            $table->string('etag', 64)->nullable()->after('size_bytes');
        });
    }

    public function down(): void
    {
        Schema::table('attachments', function (Blueprint $table) {
            $table->dropColumn('etag');
        });
    }
};
