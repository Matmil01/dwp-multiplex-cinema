<?php

// When enabled, copies recent showings forward to keep the schedule filled about two weeks ahead.
class AutoSchedule
{
    private const BUFFER_DAYS = 14;
    private const MAX_ITERATIONS = 6; // safety cap so a bad run can't loop forever

    public static function ensureBuffer(): void
    {
        // Do nothing if automatic scheduling is turned off in config.php.
        if (!(require __DIR__ . '/../config/config.php')['auto_schedule_enabled']) {
            return;
        }

        $db = Db::connection();
        $threshold = (new DateTime())->modify('+' . self::BUFFER_DAYS . ' days');

        for ($i = 0; $i < self::MAX_ITERATIONS; $i++) {
            $furthest = $db->query('SELECT MAX(show_datetime) FROM showings')->fetchColumn();

            if ($furthest === null || new DateTime($furthest) >= $threshold) {
                return;
            }

            self::copyWeekForward($db, $furthest);
        }
    }

    private static function copyWeekForward(PDO $db, string $furthestDatetime): void
    {
        // Repeat the showings from the last week, placing each one a week later.
        $weekStart = (new DateTime($furthestDatetime))->modify('-7 days')->format('Y-m-d H:i:s');

        $stmt = $db->prepare(
            'SELECT s.movie_id, s.screen_id, s.show_datetime FROM showings s
             JOIN movies m ON m.id = s.movie_id
             WHERE s.show_datetime > ? AND s.show_datetime <= ? AND m.duration_minutes > 0'
        );
        $stmt->execute([$weekStart, $furthestDatetime]);

        $insert = $db->prepare(
            'INSERT INTO showings (movie_id, screen_id, show_datetime) VALUES (?, ?, ?)'
        );

        foreach ($stmt->fetchAll() as $row) {
            $newDatetime = (new DateTime($row['show_datetime']))->modify('+7 days')->format('Y-m-d H:i:s');

            try {
                $insert->execute([$row['movie_id'], $row['screen_id'], $newDatetime]);
            } catch (PDOException $e) {
                // If this showing overlaps another, skip it and continue with the rest.
                if ($e->getCode() !== '45000') {
                    throw $e;
                }
            }
        }
    }
}
