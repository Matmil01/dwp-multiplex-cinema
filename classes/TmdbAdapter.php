<?php

// Gets movie information from TMDB and converts it into the format this website uses.
class TmdbAdapter
{
    private const BASE_URL = 'https://api.themoviedb.org/3';
    // "w200" asks TMDB for a poster image about 200 pixels wide.
    private const IMAGE_BASE_URL = 'https://image.tmdb.org/t/p/w200';

    private string $readToken;

    public function __construct(?string $readToken = null)
    {
        $config = require __DIR__ . '/../config/config.php';
        $this->readToken = $readToken ?? $config['tmdb']['read_token'];
    }

    // Search TMDB and return possible matches for the admin to choose from.
    public function searchMovies(string $query): array
    {
        $data = $this->request('/search/movie', ['query' => $query, 'include_adult' => 'false']);

        return array_map(function (array $result): array {
            // Keep the details the movie picker needs. Use empty text if TMDB leaves a field out.
            return [
                'id' => $result['id'],
                'title' => $result['title'] ?? '',
                'year' => substr($result['release_date'] ?? '', 0, 4),
                'posterUrl' => $result['poster_path'] ? self::IMAGE_BASE_URL . $result['poster_path'] : null,
                'overview' => $result['overview'] ?? '',
            ];
        }, $data['results'] ?? []);
    }

    // Get one movie's details and convert them to the fields this website saves.
    public function getMovieDetails(int $tmdbId): array
    {
        // Ask TMDB to include the cast and crew with the movie details, in the same request.
        $data = $this->request("/movie/{$tmdbId}", ['append_to_response' => 'credits']);

        $crew = $data['credits']['crew'] ?? [];

        // Find the first crew member TMDB lists as the director.
        $director = null;
        foreach ($crew as $member) {
            if ($member['job'] === 'Director') {
                $director = ['tmdb_person_id' => $member['id'], 'name' => $member['name']];
                break;
            }
        }

        // A person may have several writing credits. Keep each writer only once.
        $writers = [];
        $seenWriterIds = [];
        foreach ($crew as $member) {
            if (in_array($member['job'], ['Writer', 'Screenplay', 'Story'], true) && !in_array($member['id'], $seenWriterIds, true)) {
                $writers[] = ['tmdb_person_id' => $member['id'], 'name' => $member['name']];
                $seenWriterIds[] = $member['id'];
            }
        }

        // Put cast members in the order TMDB lists them in the credits, then keep the first four.
        $castList = $data['credits']['cast'] ?? [];
        usort($castList, fn(array $a, array $b) => ($a['order'] ?? 999) <=> ($b['order'] ?? 999));

        $cast = array_map(
            fn(array $c) => ['tmdb_person_id' => $c['id'], 'name' => $c['name']],
            array_slice($castList, 0, 4)
        );

        // Use this website's field names and keep only the first two genre names.
        return [
            'tmdb_id' => $data['id'],
            'title' => $data['title'] ?? '',
            'description' => $data['overview'] ?? '',
            'duration_minutes' => $data['runtime'] ?? null,
            'release_year' => $data['release_date'] ? (int) substr($data['release_date'], 0, 4) : null,
            'poster_url' => $data['poster_path'] ? self::IMAGE_BASE_URL . $data['poster_path'] : null,
            'genres' => array_column(array_slice($data['genres'] ?? [], 0, 2), 'name'),
            'director' => $director,
            'writers' => $writers,
            'cast' => $cast,
        ];
    }

    // Send a request to TMDB and return the information it sends back.
    private function request(string $path, array $query): array
    {
        if ($this->readToken === '') {
            throw new RuntimeException('TMDB_READ_TOKEN is not set.');
        }

        // Add the search options to the web address, for example: query=alien.
        $url = self::BASE_URL . $path . '?' . http_build_query($query);

        // Ask for a JSON reply, include our access token, and stop waiting after 10 seconds.
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->readToken,
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT => 10,
        ]);

        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        // If TMDB cannot be reached or reports a problem, save the details in the server log
        // and show a simple message on the admin page.
        if ($response === false) {
            error_log('TMDB request failed: ' . $error);
            throw new RuntimeException('Could not reach the movie database. Please try again.');
        }

        if ($status !== 200) {
            error_log('TMDB request returned HTTP ' . $status . ': ' . $response);
            throw new RuntimeException('Could not get results from the movie database. Please try again.');
        }

        // Convert TMDB's reply into data PHP can use.
        $decoded = json_decode($response, true);

        if (!is_array($decoded)) {
            throw new RuntimeException('TMDB returned an unexpected response.');
        }

        return $decoded;
    }
}
