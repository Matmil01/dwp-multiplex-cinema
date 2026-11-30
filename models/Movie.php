<?php

// A model reads and saves one kind of site information. Movie handles movies, genres, directors, writers, and cast.
class Movie
{
    // These are the details stored for each movie. Other parts of the site can read them.
    public $id;
    public $tmdb_id;
    public $title;
    public $description;
    public $release_year;
    public $duration_minutes;
    public $poster_url;
    public $genres;
    public $director;
    public $writers;
    public $cast;

    // When a Movie is made from saved details, copy each value into its matching field.
    // Make sure the movie id is a whole number.
    public function __construct(array $row)
    {
        $this->id = (int) $row['id'];
        $this->tmdb_id = $row['tmdb_id'];
        $this->title = $row['title'];
        $this->description = $row['description'];
        $this->release_year = $row['release_year'];
        $this->duration_minutes = $row['duration_minutes'];
        $this->poster_url = $row['poster_url'];
        $this->genres = $row['genres'];
        $this->director = $row['director'];
        $this->writers = $row['writers'];
        $this->cast = $row['cast'];
    }

    // Build the short line under a movie title with its year, genres, and length.
    // Leave out any details that are missing, for example: "1999 · Drama, Sci-Fi · 136 min".
    public function metadataLine(): string
    {
        $meta = array_filter([
            $this->release_year,
            implode(', ', $this->genres),
            $this->duration_minutes ? $this->duration_minutes . ' min' : null,
        ]);

        return implode(' · ', $meta);
    }

    // Get movies for the admin catalog and schedule picker, without their showing times.
    // The public movie list uses allWithStatus() instead.
    public static function all(): array
    {
        // This query has no values from a form or address in it, so it can be sent as written.
        $stmt = Db::connection()->query(
            'SELECT id, title, duration_minutes, release_year, poster_url FROM movies ORDER BY title'
        );
        $movies = $stmt->fetchAll();

        // Add genres to each movie in the list. The & lets this loop update the list itself.
        foreach ($movies as &$movie) {
            $movie['genres'] = self::genresFor((int) $movie['id']);
        }

        return $movies;
    }

    // Get movies with a status based on their showings: now showing, previously shown, or not scheduled.
    // Used by the public movie list and its status filters.
    public static function allWithStatus(): array
    {
        // Check each movie's showings to see whether it has any in the future or in the past.
        $stmt = Db::connection()->query(
            'SELECT m.id, m.title, m.duration_minutes, m.release_year, m.poster_url,
                    MAX(CASE WHEN s.show_datetime >= NOW() THEN 1 ELSE 0 END) AS has_upcoming,
                    MAX(CASE WHEN s.show_datetime < NOW() THEN 1 ELSE 0 END) AS has_past
             FROM movies m
             LEFT JOIN showings s ON s.movie_id = m.id
             GROUP BY m.id
             ORDER BY m.title'
        );
        $movies = $stmt->fetchAll();

        foreach ($movies as &$movie) {
            $movie['genres'] = self::genresFor((int) $movie['id']);
            // Choose the status: future showing, past showings only, or no showings.
            $movie['status'] = $movie['has_upcoming']
                ? 'now_showing'
                : ($movie['has_past'] ? 'previously_shown' : 'not_scheduled');
        }

        return $movies;
    }

    // Check whether this TMDB movie is already in our catalog. Return its movie number if found, or nothing if not.
    public static function existsByTmdbId(int $tmdbId): ?int
    {
        // Search for this TMDB movie number without placing the value directly into the database command.
        $stmt = Db::connection()->prepare('SELECT id FROM movies WHERE tmdb_id = ?');
        $stmt->execute([$tmdbId]);
        $id = $stmt->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    // Get one movie with its genres and people. Used on the details page and to fill the admin form.
    public static function find(int $id): ?self
    {
        $stmt = Db::connection()->prepare('SELECT * FROM movies WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        // If no movie has this number, let the page show its not-found message.
        if (!$row) {
            return null;
        }

        $row['genres'] = self::genresFor($id);
        $row += self::creditsFor($id);

        // Make a Movie from the saved details and return it.
        return new self($row);
    }

    // Create or update a movie and replace its genre and people lists with the details from the form.
    public static function save(array $input): int
    {
        $db = Db::connection();
        // Save the movie, its genres, and its people as one task. If any step fails, undo all of it.
        $db->beginTransaction();

        try {
            // Use the movie number from the form, or check if this TMDB movie is already in the catalog.
            $movieId = $input['id'] ?? null;
            if ($movieId === null && !empty($input['tmdb_id'])) {
                $movieId = self::existsByTmdbId((int) $input['tmdb_id']);
            }

            // If no existing movie was found, save this as a new movie.
            if ($movieId === null) {
                $stmt = $db->prepare(
                    'INSERT INTO movies (tmdb_id, title, description, duration_minutes, poster_url, release_year)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                // Save the entered details, treating blank optional fields as missing values.
                $stmt->execute([
                    $input['tmdb_id'] ?: null,
                    $input['title'],
                    $input['description'],
                    $input['duration_minutes'] ?: null,
                    $input['poster_url'] ?: null,
                    $input['release_year'] ?: null,
                ]);
                // Get the number the database assigned to this new movie.
                $movieId = (int) $db->lastInsertId();
            } else {
                // A changed movie length could make its showings overlap, so check the schedule only when it changes.
                $runtimeQuery = $db->prepare('SELECT duration_minutes FROM movies WHERE id = ?');
                $runtimeQuery->execute([$movieId]);
                $runtimeChanged = (int) $runtimeQuery->fetchColumn() !== (int) $input['duration_minutes'];

                // A movie with showings must have a positive length so schedule conflicts can be checked.
                if ($runtimeChanged && (int) $input['duration_minutes'] <= 0) {
                    $showingQuery = $db->prepare('SELECT id FROM showings WHERE movie_id = ? LIMIT 1');
                    $showingQuery->execute([$movieId]);
                    if ($showingQuery->fetchColumn() !== false) {
                        throw new RuntimeException('This movie has showings. Keep its runtime greater than zero.');
                    }
                }

                $stmt = $db->prepare(
                    'UPDATE movies SET title = ?, description = ?, duration_minutes = ?, poster_url = ?, release_year = ? WHERE id = ?'
                );
                $stmt->execute([
                    $input['title'],
                    $input['description'],
                    $input['duration_minutes'] ?: null,
                    $input['poster_url'] ?: null,
                    $input['release_year'] ?: null,
                    $movieId,
                ]);

                if ($runtimeChanged && (int) $input['duration_minutes'] > 0) {
                    // Recheck this movie's showings with the new length. The database refuses any that would overlap.
                    $db->prepare('UPDATE showings SET movie_id = movie_id WHERE movie_id = ?')
                        ->execute([$movieId]);
                }
            }

            // Replace this movie's genre list with the names entered in the form.
            $db->prepare('DELETE FROM movie_genres WHERE movie_id = ?')->execute([$movieId]);
            foreach (self::splitList($input['genres'] ?? '') as $genreName) {
                $genreId = self::findOrCreateByName('genres', $genreName);
                // Add each genre once, even if the same name was entered twice.
                $db->prepare('INSERT IGNORE INTO movie_genres (movie_id, genre_id) VALUES (?, ?)')
                    ->execute([$movieId, $genreId]);
            }

            // Replace the movie's director, writer, and cast details with the names from the form.
            $db->prepare('DELETE FROM movie_credits WHERE movie_id = ?')->execute([$movieId]);

            // Remove extra spaces around the director's name.
            $director = trim($input['director'] ?? '');
            if ($director !== '') {
                self::attachCreditByName($movieId, $director, 'director', null);
            }

            foreach (self::splitList($input['writers'] ?? '') as $writer) {
                self::attachCreditByName($movieId, $writer, 'writer', null);
            }

            // Keep cast members in the order entered, with the first name listed first.
            foreach (self::splitList($input['cast'] ?? '') as $index => $castName) {
                self::attachCreditByName($movieId, $castName, 'cast', $index + 1);
            }

            // All details saved successfully.
            $db->commit();
            return $movieId;
        } catch (Throwable $e) {
            // If anything failed, undo the changes so the movie isn't only partly saved.
            $db->rollBack();
            // Show a clear message if the new length would make existing showings overlap.
            if ($e instanceof PDOException && $e->getCode() === '45000') {
                throw new RuntimeException('This runtime would make existing showings overlap. Adjust the schedule before changing it.');
            }
            // Let other problems reach the site's general error handler.
            throw $e;
        }
    }

    // Delete a movie and its related details, unless one of its showings has a booking.
    public static function delete(int $id): void
    {
        // The database removes the movie's genres, credits, and showings automatically.
        // It refuses to delete a movie if any of its showings have bookings.
        try {
            Db::connection()->prepare('DELETE FROM movies WHERE id = ?')->execute([$id]);
        } catch (PDOException $e) {
            // If bookings still refer to this movie's showings, show a clear reason instead of a database error.
            if (($e->errorInfo[1] ?? 0) === 1451) {
                throw new RuntimeException('This movie has showings with bookings and can\'t be deleted.');
            }

            throw $e;
        }
    }

    // Get a movie's genre names, such as Drama and Sci-Fi.
    private static function genresFor(int $movieId): array
    {
        // The database connects movies to genres by number, so look up the names for those numbers.
        $stmt = Db::connection()->prepare(
            'SELECT g.name FROM genres g
             JOIN movie_genres mg ON mg.genre_id = g.id
             WHERE mg.movie_id = ?'
        );
        $stmt->execute([$movieId]);

        // Return just the names as a list, such as Drama and Sci-Fi.
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // Get the director, writers, and cast names for one movie, with cast in the entered order.
    private static function creditsFor(int $movieId): array
    {
        // List cast members first in their entered order; directors and writers have no order number.
        $stmt = Db::connection()->prepare(
            'SELECT p.name, mc.role FROM movie_credits mc
             JOIN people p ON p.id = mc.person_id
             WHERE mc.movie_id = ?
             ORDER BY mc.billing_order IS NULL, mc.billing_order'
        );
        $stmt->execute([$movieId]);

        $director = null;
        $writers = [];
        $cast = [];

        // Put each name in the director, writer, or cast list according to their role.
        foreach ($stmt->fetchAll() as $row) {
            match ($row['role']) {
                'director' => $director = $row['name'],
                'writer' => $writers[] = $row['name'],
                'cast' => $cast[] = $row['name'],
            };
        }

        return ['director' => $director, 'writers' => $writers, 'cast' => $cast];
    }

    // Find a genre or person by name, add it if it is new, and return its number.
    private static function findOrCreateByName(string $table, string $name): int
    {
        $db = Db::connection();

        // The table choice comes from this code, not the form. The typed name is sent separately
        // so it can't change the database command.
        $stmt = $db->prepare("SELECT id FROM {$table} WHERE name = ?");
        $stmt->execute([$name]);
        $id = $stmt->fetchColumn();

        if ($id !== false) {
            return (int) $id;
        }

        $db->prepare("INSERT INTO {$table} (name) VALUES (?)")->execute([$name]);

        return (int) $db->lastInsertId();
    }

    // Save a person's role in a movie. Cast members have an order; directors and writers do not.
    private static function attachCreditByName(int $movieId, string $name, string $role, ?int $billingOrder): void
    {
        // Match people by the name entered in the form; it doesn't provide a TMDB person number.
        $personId = self::findOrCreateByName('people', $name);

        Db::connection()->prepare(
            'INSERT INTO movie_credits (movie_id, person_id, role, billing_order) VALUES (?, ?, ?, ?)'
        )->execute([$movieId, $personId, $role, $billingOrder]);
    }

    // Turn comma-separated text like "Drama, Sci-Fi, " into a clean list: Drama and Sci-Fi.
    // Remove extra spaces and skip any empty entries.
    private static function splitList(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn($v) => $v !== ''));
    }
}
