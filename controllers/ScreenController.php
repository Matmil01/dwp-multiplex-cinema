<?php

// Prepares the public screen page with the upcoming schedule for each screen.
class ScreenController
{
    public function index(): void
    {
        // Group upcoming showings by screen. List each movie once, with its next showtime;
        // the movie's page lists all of its showtimes.
        $screensSchedule = [];
        foreach (Showing::upcomingByScreen() as $row) {
            // Create a screen entry the first time we encounter it.
            if (!isset($screensSchedule[$row['screen_id']])) {
                $screensSchedule[$row['screen_id']] = [
                    'type' => $row['screen_type'],
                    'movies' => [],
                ];
            }
            // Ignore the blank row for a screen with no showings, and later showings for a movie already listed.
            if ($row['showing_id'] === null || isset($screensSchedule[$row['screen_id']]['movies'][$row['movie_id']])) {
                continue;
            }
            // Store each movie by its id so we can tell if it has already been added.
            $screensSchedule[$row['screen_id']]['movies'][$row['movie_id']] = [
                'movie_id' => $row['movie_id'],
                'movie_title' => $row['movie_title'],
                'next_show_datetime' => $row['show_datetime'],
            ];
        }

        require __DIR__ . '/../templates/screens.php';
    }
}
