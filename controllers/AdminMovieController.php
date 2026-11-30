<?php

// Handles the admin movie page: finding movie details on TMDB, adding or editing movies, and deleting them.
class AdminMovieController
{
    // Starting values for every field in the movie form. Movie details replace these blanks when available.
    private const EMPTY_EDITOR = [
        'id' => null,
        'tmdb_id' => null,
        'title' => '',
        'description' => '',
        'duration_minutes' => null,
        'poster_url' => '',
        'release_year' => null,
        'genres' => '',
        'director' => '',
        'writers' => '',
        'cast' => '',
    ];

    public function index(array $query): void
    {
        $this->showPage($query, null, null);
    }

    public function handlePost(array $post, array $query): void
    {
        $action = $post['action'] ?? '';

        if ($action === 'save') {
            $this->save($post, $query);
        } elseif ($action === 'delete') {
            $this->delete((int) ($post['id'] ?? 0));
        } else {
            $this->index($query);
        }
    }

    // Check the submitted movie details and stop at the first one that needs fixing.
    private function validate(array $input): void
    {
        $title = trim($input['title'] ?? '');
        if ($title === '' || mb_strlen($title) > 100) {
            throw new RuntimeException('Title is required (max 100 characters).');
        }

        $year = trim($input['release_year'] ?? '');
        if (!ctype_digit($year) || (int) $year < 1888 || (int) $year > 2100) {
            throw new RuntimeException('Release year must be between 1888 and 2100.');
        }

        // A movie can be saved without its length, but it can't be scheduled until one is added.
        $duration = trim($input['duration_minutes'] ?? '');
        if ($duration !== '' && (!ctype_digit($duration) || (int) $duration < 1 || (int) $duration > 1000)) {
            throw new RuntimeException('Runtime must be a whole number of minutes between 1 and 1000.');
        }

        foreach (['id', 'tmdb_id'] as $field) {
            $value = trim($input[$field] ?? '');
            if ($value !== '' && !ctype_digit($value)) {
                throw new RuntimeException('Invalid movie id.');
            }
        }

        $poster = trim($input['poster_url'] ?? '');
        $posterScheme = strtolower((string) parse_url($poster, PHP_URL_SCHEME));
        if ($poster !== '' && (mb_strlen($poster) > 150 || !filter_var($poster, FILTER_VALIDATE_URL) || !in_array($posterScheme, ['http', 'https'], true))) {
            throw new RuntimeException('Poster must be a web address (max 150 characters).');
        }

        if (mb_strlen($input['description'] ?? '') > 5000) {
            throw new RuntimeException('Description is too long (max 5000 characters).');
        }

        // Keep each name within the length the database allows.
        $lists = [
            ['Genre', $input['genres'] ?? '', 20],
            ['Director', $input['director'] ?? '', 100],
            ['Writer', $input['writers'] ?? '', 100],
            ['Cast member', $input['cast'] ?? '', 100],
        ];
        foreach ($lists as [$label, $value, $max]) {
            foreach (explode(',', $value) as $name) {
                if (mb_strlen(trim($name)) > $max) {
                    throw new RuntimeException("$label names can be at most $max characters.");
                }
            }
        }
    }

    public function save(array $input, array $query): void
    {
        try {
            $this->validate($input);

            // Convert filled-in number fields to numbers and leave blank ones empty.
            // Remove extra spaces around the title, description, and poster address.
            Movie::save([
                'id' => ($input['id'] ?? '') !== '' ? (int) $input['id'] : null,
                'tmdb_id' => ($input['tmdb_id'] ?? '') !== '' ? (int) $input['tmdb_id'] : null,
                'title' => trim($input['title'] ?? ''),
                'description' => trim($input['description'] ?? ''),
                'duration_minutes' => ($input['duration_minutes'] ?? '') !== '' ? (int) $input['duration_minutes'] : null,
                'poster_url' => trim($input['poster_url'] ?? ''),
                'release_year' => ($input['release_year'] ?? '') !== '' ? (int) $input['release_year'] : null,
                'genres' => $input['genres'] ?? '',
                'director' => $input['director'] ?? '',
                'writers' => $input['writers'] ?? '',
                'cast' => $input['cast'] ?? '',
            ]);
            // Prepare the title for the web address, replacing spaces and other special characters.
            header('Location: /admin/movies?saved=' . urlencode(trim($input['title'] ?? '')));
            exit;
        } catch (PDOException $e) {
            // Let the site's general error handler record the details and show a generic error page.
            throw $e;
        } catch (RuntimeException $e) {
            // Keep the readable reason when a detail is invalid or the movie can't be saved.
            $saveError = $e->getMessage();
        }

        // If saving failed, put the submitted details back in the form so nothing typed is lost.
        // Keep only movie fields; ignore other submitted values such as the button action.
        $editor = array_merge(self::EMPTY_EDITOR, array_intersect_key($input, self::EMPTY_EDITOR));

        $this->showPage($query, $saveError, $editor);
    }

    public function delete(int $id): void
    {
        // A movie with bookings can't be deleted; return to the page and show an error message.
        try {
            Movie::delete($id);
        } catch (RuntimeException $e) {
            header('Location: /admin/movies?delete_blocked=1');
            exit;
        }

        header('Location: /admin/movies?deleted=1');
        exit;
    }

    // Prepare the movie list, form fields, search results, and messages for the admin page.
    private function showPage(array $query, ?string $saveError, ?array $editor): void
    {
        $searchQuery = trim($query['q'] ?? '');
        $searchResults = [];
        $searchError = null;

        // Don't replace what the admin typed after a failed save with details from another movie.
        if ($editor === null && isset($query['tmdb_id'])) {
            // Get the selected movie's details from TMDB and fill the form.
            // Turn lists of genres and people into comma-separated text for the form.
            try {
                $details = (new TmdbAdapter())->getMovieDetails((int) $query['tmdb_id']);
                $editor = array_merge(self::EMPTY_EDITOR, array_intersect_key($details, self::EMPTY_EDITOR), [
                    'genres' => implode(', ', $details['genres']),
                    'director' => $details['director']['name'] ?? '',
                    'writers' => implode(', ', array_column($details['writers'], 'name')),
                    'cast' => implode(', ', array_column($details['cast'], 'name')),
                ]);
            } catch (RuntimeException $e) {
                $searchError = $e->getMessage();
            }
        } elseif ($editor === null && isset($query['edit_id'])) {
            // Load one of our saved movies and fill the form with its details.
            $movie = Movie::find((int) $query['edit_id']);
            if ($movie) {
                $editor = array_merge(self::EMPTY_EDITOR, array_intersect_key(get_object_vars($movie), self::EMPTY_EDITOR), [
                    'genres' => implode(', ', $movie->genres),
                    'director' => $movie->director ?? '',
                    'writers' => implode(', ', $movie->writers),
                    'cast' => implode(', ', $movie->cast),
                ]);
            }
        }

        // Search TMDB when a search term was entered. If it fails, keep the error for the page to show.
        if ($searchQuery !== '') {
            try {
                $searchResults = (new TmdbAdapter())->searchMovies($searchQuery);
            } catch (RuntimeException $e) {
                $searchError = $e->getMessage();
            }
        }

        if ($editor === null) {
            $editor = self::EMPTY_EDITOR;
        }

        $catalog = Movie::all();

        // Choose the message to show after saving or deleting a movie, if there is one.
        if ($saveError) {
            $snackbarType = 'error';
            $snackbarMessage = 'Save failed: ' . $saveError;
        } elseif (isset($query['saved'])) {
            $snackbarType = 'success';
            $snackbarMessage = $query['saved'] . ' saved.';
        } elseif (isset($query['deleted'])) {
            $snackbarType = 'success';
            $snackbarMessage = 'Movie deleted.';
        } elseif (isset($query['delete_blocked'])) {
            $snackbarType = 'error';
            $snackbarMessage = 'This movie has showings with bookings and can\'t be deleted.';
        }

        require __DIR__ . '/../templates/admin/movies.php';
    }
}
