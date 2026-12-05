<?php

// When enabled, books one random seat for Quentin Tarantino so a showing never looks empty in the seat picker.
class QuentinBeingAnnoying
{
    private const EMAIL = 'quentin.tarantino@example.com';

    public static function ensureNotEmpty(array $showing): void
    {
        // Do nothing if Quentin is turned off in config.php.
        if (!((require __DIR__ . '/../config/config.php')['quentin_enabled'] ?? false)) {
            return;
        }

        // Only step in when nobody has booked anything yet.
        if (Booking::takenSeats((int) $showing['id']) !== []) {
            return;
        }

        $row = chr(ord('A') + random_int(0, (int) $showing['seat_rows'] - 1));
        $number = random_int(1, (int) $showing['seats_per_row']);

        try {
            Booking::create(self::userId(), $showing, [$row . $number]);
        } catch (RuntimeException $e) {
            // A real customer took the seat first or the showing just started; nothing to do.
        }
    }

    private static function userId(): int
    {
        $db = Db::connection();

        // The random password hash can't be guessed, so nobody can log in as Quentin.
        $db->prepare('INSERT IGNORE INTO users (name, email, password_hash) VALUES (?, ?, ?)')
            ->execute(['Quentin Tarantino', self::EMAIL, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]);

        $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([self::EMAIL]);

        return (int) $stmt->fetchColumn();
    }
}
