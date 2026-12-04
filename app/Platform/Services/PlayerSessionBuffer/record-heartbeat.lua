-- Records one emulator heartbeat on a buffered session hash.
--
-- Why Lua:
--   Redis runs Lua scripts atomically in one network round-trip.
--   This script must read the hash, check the keep-alive window, and write
--   back only when the session still matches.
--   - Separate PHP HMGET/HSET calls race with concurrent pings and key expiry.
--     Writing to an expired key would recreate a partial hash without session_id.
--   - Redis MULTI/EXEC transactions cannot branch on values read mid-transaction.
--   - One eval call keeps the high-frequency ping path to a single round-trip.
--
-- Returns:
--   1 = Heartbeat buffered in Redis. Caller skips the queued DB path.
--   0 = Cache miss or mismatch. Caller falls back to the normal queued path.
--
-- KEYS[1] = Prefixed session hash key (Laravel prepends the Redis prefix to KEYS).
-- KEYS[2] = Prefixed pending set key.
-- ARGV[1] = Pending set member ("{userId}:{gameId}").
-- ARGV[2] = Current Unix timestamp in seconds.
-- ARGV[3] = Rich presence text, or empty string when omitted.
-- ARGV[4] = Effective game hash ID, or "0" for multi-disc or unknown hashes.
-- ARGV[5] = SHA-1 hash of the emulator User-Agent header.
-- ARGV[6] = Keep-alive window in minutes (matches PlayerSession::KEEP_ALIVE_MINUTES).
-- ARGV[7] = Hash key TTL in seconds.

-- 1. Read session metadata and verify the hash exists for this emulator and ROM.
--    A missing created_at means the key expired or was never seeded.
local values = redis.call('HMGET', KEYS[1], 'created_at', 'duration', 'last_heartbeat_at', 'game_hash_id', 'user_agent_hash')
local createdAt = tonumber(values[1])
local duration = tonumber(values[2])
local lastHeartbeatAt = tonumber(values[3])

if not createdAt or values[4] ~= ARGV[4] or values[5] ~= ARGV[5] then
    return 0
end

-- 2. Reject stale sessions whose last heartbeat passed the keep-alive window.
local now = tonumber(ARGV[2])
local keepAliveMinutes = tonumber(ARGV[6])
if (now - lastHeartbeatAt) > (keepAliveMinutes * 60) then
    return 0
end

-- 3. Compute elapsed duration in whole minutes (minimum 1, matching ResumePlayerSessionAction).
--    Fall back to the DB path if the jump from stored duration hits the keep-alive limit.
local newDuration = math.max(1, math.floor(math.abs(now - createdAt) / 60))
if (newDuration - duration) >= keepAliveMinutes then
    return 0
end

-- 4. Advance duration only when it increases. Out-of-order pings can not reduce this.
local isDirty = false
if newDuration > duration then
    redis.call('HSET', KEYS[1], 'duration', newDuration)
    isDirty = true
end

-- 5. Advance last_heartbeat_at only for strictly newer timestamps.
--    Preserve existing rich_presence text when a ping sends an empty string.
if now > lastHeartbeatAt then
    redis.call('HSET', KEYS[1], 'last_heartbeat_at', now)
    if ARGV[3] ~= '' then
        redis.call('HSET', KEYS[1], 'rich_presence', ARGV[3])
    end
    isDirty = true
end

-- 6. Add "{userId}:{gameId}" to the pending set only when a field changed.
--    Same-second duplicate pings skip unnecessary MariaDB flush work.
if isDirty then
    redis.call('SADD', KEYS[2], ARGV[1])
end

-- 7. Extend the hash TTL on every hit to keep active sessions alive in Redis.
redis.call('EXPIRE', KEYS[1], tonumber(ARGV[7]))

return 1
