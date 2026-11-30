<?php

// A model reads and saves one kind of site information. User handles account details and login attempts.
class User
{
    // List the details shown on the admin Users page; passwords are not included.
    public static function all(): array
    {
        return Db::connection()->query(
            'SELECT name, email, role FROM users ORDER BY name'
        )->fetchAll();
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
    public static function create(string $name, string $email, string $password): void
    {
        Db::connection()->prepare(
            'INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)'
        )->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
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
