<?php

// Tracks recent sign-up, login, contact, confirmation-link, and password-reset requests from each IP.
class RateLimit
{
    // Checks whether this address has tried this task too many times recently.
    // If so, returns false. Otherwise, saves this attempt and returns true.

    public static function allows(string $action, int $max, int $windowSeconds): bool
    {
        $db = Db::connection();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $since = date('Y-m-d H:i:s', time() - $windowSeconds);

        $stmt = $db->prepare('SELECT COUNT(*) FROM rate_limits WHERE action = ? AND ip = ? AND attempted_at > ?');
        $stmt->execute([$action, $ip, $since]);

        if ((int) $stmt->fetchColumn() >= $max) {
            return false;
        }

        $db->prepare('INSERT INTO rate_limits (ip, action) VALUES (?, ?)')->execute([$ip, $action]);
        // Delete attempts from more than a day ago; they are no longer needed.
        $db->prepare('DELETE FROM rate_limits WHERE attempted_at < ?')->execute([date('Y-m-d H:i:s', time() - 86400)]);

        return true;
    }
}
