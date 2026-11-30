<?php

// A model reads and saves one kind of site information. Showing handles when and where movies play.
class Showing
{
    // Return the four screens in the order used across the site, from 16mm to IMAX.
    public static function screens(): array
    {
        return Db::connection()->query(
            "SELECT id, type FROM screens ORDER BY FIELD(type, '16mm', '35mm', '70mm', 'imax')"
        )->fetchAll();
    }

    // Get every screen and its future showings for the public Screens page, including screens with none scheduled.
    public static function upcomingByScreen(): array
    {
        return Db::connection()->query(
            "SELECT sc.id AS screen_id, sc.type AS screen_type,
                    s.id AS showing_id, s.show_datetime, m.id AS movie_id, m.title AS movie_title
             FROM screens sc
             LEFT JOIN showings s ON s.screen_id = sc.id AND s.show_datetime >= NOW()
             LEFT JOIN movies m ON m.id = s.movie_id
               ORDER BY FIELD(sc.type, '16mm', '35mm', '70mm', 'imax'), s.show_datetime"
        )->fetchAll();
    }

    // Get today's showings, one per movie time, for the front page to group and display.
    // today_showings is a saved database query that already combines the needed details.
    public static function today(): array
    {
        return Db::connection()->query(
            'SELECT * FROM today_showings ORDER BY show_datetime'
        )->fetchAll();
    }

    // Get the first showing from tomorrow onward for each screen type, with movie details and genres.
    public static function laterThisWeekPreview(int $limit): array
    {
        $stmt = Db::connection()->prepare(
            "SELECT m.id AS movie_id, m.title, m.release_year, m.duration_minutes, m.poster_url,
                    sc.type AS screen_type,
                    s.show_datetime AS next_show_datetime,
                    GROUP_CONCAT(DISTINCT g.name ORDER BY g.name SEPARATOR ', ') AS genres
             FROM showings s
             JOIN movies m ON m.id = s.movie_id
             JOIN screens sc ON sc.id = s.screen_id
             LEFT JOIN movie_genres mg ON mg.movie_id = m.id
             LEFT JOIN genres g ON g.id = mg.genre_id
             WHERE s.show_datetime >= CURDATE() + INTERVAL 1 DAY
               AND s.id = (
                   SELECT s2.id
                   FROM showings s2
                   JOIN screens sc2 ON sc2.id = s2.screen_id
                   WHERE sc2.type = sc.type
                     AND s2.show_datetime >= CURDATE() + INTERVAL 1 DAY
                   ORDER BY s2.show_datetime, s2.id
                   LIMIT 1
                 )
             GROUP BY m.id, m.title, m.release_year, m.duration_minutes, m.poster_url, sc.type, s.show_datetime
             ORDER BY FIELD(sc.type, '16mm', '35mm', '70mm', 'imax')
             LIMIT ?"
        );
        // The database needs the result limit as a number, so send it in that form.
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    // Get all showings on one date with the movie title and length for the admin schedule.
    public static function forDate(string $date): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT s.id, s.screen_id, s.movie_id, s.show_datetime, m.title AS movie_title, m.duration_minutes
             FROM showings s
             JOIN movies m ON m.id = s.movie_id
             WHERE DATE(s.show_datetime) = ?
             ORDER BY s.show_datetime'
        );
        $stmt->execute([$date]);

        return $stmt->fetchAll();
    }

    // Get one showing and its movie title to fill the admin editing form.
    public static function find(int $id): ?array
    {
        $stmt = Db::connection()->prepare(
            'SELECT s.*, m.title AS movie_title FROM showings s JOIN movies m ON m.id = s.movie_id WHERE s.id = ?'
        );
        $stmt->execute([$id]);

        // Return nothing if there is no showing with this number.
        return $stmt->fetch() ?: null;
    }

    // Get a showing with its movie title, screen layout, and ticket price for the seat picker.
    public static function findForBooking(int $id): ?array
    {
        $stmt = Db::connection()->prepare(
            'SELECT s.id, s.show_datetime, m.title AS movie_title,
                    sc.type AS screen_type, sc.seat_rows, sc.seats_per_row, sc.aisle_after, sc.ticket_price
             FROM showings s
             JOIN movies m ON m.id = s.movie_id
             JOIN screens sc ON sc.id = s.screen_id
             WHERE s.id = ?'
        );
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    // Get a movie's upcoming showtimes and screen types for its public details page.
    public static function upcomingForMovie(int $movieId): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT s.id, s.show_datetime, sc.type AS screen_type
             FROM showings s
             JOIN screens sc ON sc.id = s.screen_id
             WHERE s.movie_id = ? AND s.show_datetime >= NOW()
             ORDER BY s.show_datetime'
        );
        $stmt->execute([$movieId]);

        return $stmt->fetchAll();
    }

    // Save a showing. The database checks for overlaps no matter which part of the site changes it.
    // If that check refuses the change, this method turns the reason into a message for the admin.
    public static function save(array $input): int
    {
        $db = Db::connection();

        // Use the movie's saved length, not a length supplied by the form.
        $runtimeQuery = $db->prepare('SELECT duration_minutes FROM movies WHERE id = ?');
        $runtimeQuery->execute([$input['movie_id']]);
        // A missing or invalid length can't be used to check for overlaps, so require a valid one first.
        if ((int) $runtimeQuery->fetchColumn() <= 0) {
            throw new RuntimeException('Set a runtime greater than zero for this movie in Movies before scheduling it.');
        }

        // Don't move or change a showing after seats have been booked for it.
        // Only check this when editing an existing showing; a new one has no number yet.
        if (!empty($input['id'])) {
            $bookedSeat = $db->prepare('SELECT 1 FROM booking_seats WHERE showing_id = ? LIMIT 1');
            $bookedSeat->execute([$input['id']]);
            if ($bookedSeat->fetchColumn()) {
                throw new RuntimeException('This showing has bookings, so it can\'t be changed. Cancel its bookings first.');
            }
        }

        $params = [$input['movie_id'], $input['screen_id'], $input['show_datetime']];

        try {
            // Without a showing number, create a new showing.
            if (empty($input['id'])) {
                $db->prepare(
                    'INSERT INTO showings (movie_id, screen_id, show_datetime) VALUES (?, ?, ?)'
                )->execute($params);

                return (int) $db->lastInsertId();
            }

            // Otherwise, update the existing showing with its new movie, screen, and time.
            $db->prepare(
                'UPDATE showings SET movie_id = ?, screen_id = ?, show_datetime = ? WHERE id = ?'
            )->execute([...$params, $input['id']]);

            return (int) $input['id'];
        } catch (PDOException $e) {
            // The database uses this error when a showing would overlap another one.
            if ($e->getCode() === '45000') {
                // Show the database's explanation in a message the admin can understand.
                throw new RuntimeException($e->errorInfo[2] ?? $e->getMessage());
            }

            throw $e;
        }
    }

    public static function delete(int $id): void
    {
        // A showing with booked seats can't be deleted, so those bookings are not lost.
        try {
            Db::connection()->prepare('DELETE FROM showings WHERE id = ?')->execute([$id]);
        } catch (PDOException $e) {
            // If bookings still refer to this showing, show a clear message instead of a database error.
            if (($e->errorInfo[1] ?? 0) === 1451) {
                throw new RuntimeException('This showing has bookings and can\'t be deleted.');
            }

            throw $e;
        }
    }
}
