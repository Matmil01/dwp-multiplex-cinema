<?php

// A model reads and saves one kind of site information. User handles account details and login attempts.
class User
{
    // List the details shown on the admin Users page; passwords are not included.
    public static function all(): array
    {
        return Db::connection()->query(
            'SELECT id, name, email, role, created_at FROM users ORDER BY name'
        )->fetchAll();
    }

    // True if the user has an active booking for a showing that hasn't started yet.
    public static function hasUpcomingBookings(int $id): bool
    {
        $stmt = Db::connection()->prepare(
            "SELECT 1 FROM bookings b JOIN showings s ON s.id = b.showing_id
             WHERE b.user_id = ? AND b.status <> 'cancelled' AND s.show_datetime >= NOW()
             LIMIT 1"
        );
        $stmt->execute([$id]);

        return (bool) $stmt->fetchColumn();
    }

    // Delete a customer who has never booked. Returns false if the user has bookings, is an admin, or doesn't exist.
    // Admins are excluded so nobody can delete themselves or the last admin.
    public static function deleteIfUnused(int $id): bool
    {
        $stmt = Db::connection()->prepare(
            "DELETE FROM users
             WHERE id = ? AND role = 'customer'
               AND NOT EXISTS (SELECT 1 FROM bookings WHERE bookings.user_id = users.id)"
        );
        $stmt->execute([$id]);

        return $stmt->rowCount() === 1;
    }

    // Return true if an account already uses this email address.
    public static function emailExists(string $email): bool
    {
        $stmt = Db::connection()->prepare('SELECT 1 FROM users WHERE email = ?');
        $stmt->execute([$email]);

        return (bool) $stmt->fetchColumn();
    }

    public static function find(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    public static function findByEmail(string $email): ?array
    {
        $stmt = Db::connection()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);

        return $stmt->fetch() ?: null;
    }

    // Signing up always creates a customer account; visitors can't choose admin access.
    // PHP saves a one-way scrambled version of the password, with random extra data, instead of the original.
    // Returns the id of the new account.
    public static function create(string $name, string $email, string $password): int
    {
        $db = Db::connection();
        $db->prepare(
            'INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)'
        )->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);

        return (int) $db->lastInsertId();
    }

    // Make a new one-time link secret for this user. Only its scrambled copy is saved; the plain secret is returned to put in the email.
    // Any older unused secret of the same type is removed, so only the latest link works.
    public static function createToken(int $userId, string $type, int $validMinutes): string
    {
        $db = Db::connection();
        $token = bin2hex(random_bytes(32));

        $db->prepare('DELETE FROM user_tokens WHERE user_id = ? AND type = ?')->execute([$userId, $type]);
        $db->prepare(
            'INSERT INTO user_tokens (user_id, type, token_hash, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)'
        )->execute([$userId, $type, hash('sha256', $token), $validMinutes]);

        return $token;
    }

    // Use up a link secret: returns the user it belongs to, or null if it is unknown, expired, or already used.
    // The delete decides who wins if the same link is opened twice at once.
    public static function consumeToken(string $token, string $type): ?int
    {
        $db = Db::connection();
        $hash = hash('sha256', $token);

        $stmt = $db->prepare('SELECT user_id FROM user_tokens WHERE token_hash = ? AND type = ? AND expires_at > NOW()');
        $stmt->execute([$hash, $type]);
        $userId = $stmt->fetchColumn();

        if ($userId === false) {
            return null;
        }

        $delete = $db->prepare('DELETE FROM user_tokens WHERE token_hash = ?');
        $delete->execute([$hash]);

        return $delete->rowCount() === 1 ? (int) $userId : null;
    }

    public static function markVerified(int $id): void
    {
        Db::connection()->prepare(
            'UPDATE users SET email_verified_at = NOW() WHERE id = ?'
        )->execute([$id]);
    }

    // Save a new password and lift any login block, so a user who got locked out can get back in.
    public static function setPassword(int $id, string $password): void
    {
        Db::connection()->prepare(
            'UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL WHERE id = ?'
        )->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    // After each wrong password, add one to the counter. On the fifth, block login for 15 minutes.
    // Set the block time first because the database checks the old counter before increasing it.
    public static function recordFailedLogin(int $id): void
    {
        Db::connection()->prepare(
            'UPDATE users
             SET locked_until = IF(failed_logins + 1 >= 5, NOW() + INTERVAL 15 MINUTE, locked_until),
                 failed_logins = failed_logins + 1
             WHERE id = ?'
        )->execute([$id]);
    }

    // After a correct password, clear the failed-attempt count and any temporary block.
    public static function clearFailedLogins(int $id): void
    {
        Db::connection()->prepare(
            'UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?'
        )->execute([$id]);
    }
}
