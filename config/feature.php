<?php

return [
    /**
     * Disabling OAuth removes Passport's authorization, token, refresh, and
     * device routes. Existing access tokens remain valid until they expire.
     */
    'oauth' => env('FEATURE_OAUTH', false),

    /**
     * Buffers emulator pings in Redis and flushes them to the database every minute.
     * Keep this off where the scheduler isn't running (ie: local envs).
     */
    'player_session_buffer' => env('FEATURE_PLAYER_SESSION_BUFFER', false),
];
