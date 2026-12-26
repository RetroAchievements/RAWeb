<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Unlock requests don't have a 'type' value.
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('type', 30)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('tickets')->whereNull('type')->delete();

        Schema::table('tickets', function (Blueprint $table) {
            $table->string('type', 30)->nullable(false)->change();
        });
    }
};
