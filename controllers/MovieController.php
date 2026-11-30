<?php

// Shows the movie list and individual movie pages, including upcoming showtimes.
class MovieController
{
    // This is the filter selected in the page address; an empty value means no filter was chosen.
    public function index(string $requestedStatus): void
    {
        // Accept only the four filters the site supports. For anything else, show all movies.
        $validStatuses = ['all', 'now_showing', 'not_scheduled', 'previously_shown'];
        $status = in_array($requestedStatus, $validStatuses, true) ? $requestedStatus : 'all';

        // Get all movies with their current status, such as now showing or previously shown.
        $movies = Movie::allWithStatus();
        // If a filter is selected, keep only movies with that status.
        if ($status !== 'all') {
            $movies = array_filter($movies, fn($movie) => $movie['status'] === $status);
        }

        // Show the movie list with the selected filter.
        require __DIR__ . '/../templates/movies.php';
    }

    // Show the details page for the movie number from the address.
    public function show(int $id): void
    {
        $movie = Movie::find($id);

        // If the movie doesn't exist, tell the browser it wasn't found and show the shared error page.
        if (!$movie) {
            http_response_code(404);
            $title = 'Movie not found';
            $message = 'That movie is not in our catalog.';
            require __DIR__ . '/../templates/error.php';
            return;
        }

        // Get future showings so the movie page can list their times with booking buttons.
        $showings = Showing::upcomingForMovie($movie->id);

        require __DIR__ . '/../templates/movie-details.php';
    }
}
