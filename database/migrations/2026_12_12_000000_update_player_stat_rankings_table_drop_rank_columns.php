<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('player_stat_rankings', function (Blueprint $table) {
            // Match the leaderboard sort order to read paginated rows in index order and serve rank counts from the index alone.
            // Leading with system_id also satisfies the systems foreign key after dropping the unique index.
            $table->rawIndex('system_id, kind, total DESC, last_affected_at, user_id', 'player_stat_rankings_leaderboard_index');

            $table->dropUnique('player_stat_rankings_leaderboard_unique');
            $table->dropColumn(['rank_number', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::table('player_stat_rankings', function (Blueprint $table) {
            $table->integer('rank_number')->default(0);
            $table->integer('row_number')->default(0);
            $table->index(['system_id', 'kind', 'row_number'], 'player_stat_rankings_leaderboard_unique');
            $table->dropIndex('player_stat_rankings_leaderboard_index');
        });
    }
};
