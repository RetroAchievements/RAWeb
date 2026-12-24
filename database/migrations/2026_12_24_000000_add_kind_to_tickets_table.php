<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const FACET_COUNT_COLUMNS = [
        'deleted_at',
        'state',
        'type',
        'hardcore',
        'emulator_id',
        'ticketable_type',
        'ticketable_id',
        'assignee_id',
    ];

    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('kind', 30)->default('logic')->after('assignee_id'); // TicketKind
        });

        // Without this new index, the ticket list takes 2x as long to load.
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_facet_counts_index');
            $table->index([...self::FACET_COUNT_COLUMNS, 'kind'], 'tickets_facet_counts_index');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_facet_counts_index');
            $table->index(self::FACET_COUNT_COLUMNS, 'tickets_facet_counts_index');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
