<?php

// Handles the admin schedule: showing the timetable and adding, editing, moving, copying, or deleting showings.
class AdminScheduleController
{
    // Before handling a schedule request, make sure there are enough future showings.
    public function __construct()
    {
        AutoSchedule::ensureBuffer();
    }

    public function index(string $date, array $query): void
    {
        $this->showPage($this->validDate($date), null, null, $query);
    }

    // Use the requested date if it is real; otherwise use today's date.
    private function validDate(string $date): string
    {
        $parsed = DateTime::createFromFormat('Y-m-d', $date);

        return $parsed && $parsed->format('Y-m-d') === $date ? $date : date('Y-m-d');
    }

    // Only allow showings to start during the cinema's opening hours.
    // Times from the database include seconds (10:00:00); keep just hours and minutes (10:00).
    private function requireOpeningHours(string $time): void
    {
        $company = CompanyInfo::find();
        $opening = substr($company['opening_time'], 0, 5);
        $closing = substr($company['closing_time'], 0, 5);

        // Times written as HH:MM compare in the same order as they do on a clock.
        if ($time < $opening || $time >= $closing) {
            throw new RuntimeException("Showings must start within opening hours ($opening to $closing).");
        }
    }

    // Check that a showing sent from the schedule grid has a valid date, time, movie, and screen.
    private function validateGridInput(array $input): void
    {
        $parsed = DateTime::createFromFormat('Y-m-d H:i:s', $input['show_datetime'] ?? '');
        if (!$parsed || $parsed->format('Y-m-d H:i:s') !== $input['show_datetime']) {
            throw new RuntimeException('Invalid showing time.');
        }
        // In "2026-10-31 20:05:00", the time is "20:05".
        $this->requireOpeningHours(substr($input['show_datetime'], 11, 5));
        if ((int) ($input['movie_id'] ?? 0) === 0 || (int) ($input['screen_id'] ?? 0) === 0) {
            throw new RuntimeException('Invalid movie or screen.');
        }
    }

    public function handlePost(string $date, array $post, array $query): void
    {
        $date = $this->validDate($date);
        $action = $post['action'] ?? '';

        if ($action === 'save') {
            $this->save($date, $post);
        } elseif ($action === 'delete') {
            $this->delete($date, (int) ($post['id'] ?? 0));
        } elseif ($action === 'move') {
            $this->move($post);
        } elseif ($action === 'duplicate') {
            $this->duplicate($post);
        } else {
            $this->index($date, $query);
        }
    }

    // Save the movie, screen, and time chosen for this date.
    public function save(string $date, array $input): void
    {
        $saveError = null;

        if ((int) ($input['movie_id'] ?? 0) === 0) {
            $saveError = 'Pick a movie from the search results before saving.';
        } elseif ((int) ($input['screen_id'] ?? 0) === 0) {
            $saveError = 'Pick a screen.';
        } elseif (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $input['show_time'] ?? '')) {
            $saveError = 'Pick a valid showing time.';
        } else {
            try {
                $this->requireOpeningHours($input['show_time']);
                // The form has only a time, so add the selected date and seconds to make a full date and time.
                Showing::save([
                    'id' => ($input['id'] ?? '') !== '' ? (int) $input['id'] : null,
                    'movie_id' => (int) $input['movie_id'],
                    'screen_id' => (int) ($input['screen_id'] ?? 0),
                    'show_datetime' => $date . ' ' . ($input['show_time'] ?? '') . ':00',
                ]);
                header('Location: /admin/schedule?date=' . urlencode($date) . '&saved=1');
                exit;
            } catch (PDOException $e) {
                // Let the site's general error handler record the details and show a generic error page.
                throw $e;
            } catch (RuntimeException $e) {
                $saveError = $e->getMessage();
            }
        }

        // If saving failed, put the submitted details back in the form so they can be corrected.
        $editor = [
            'id' => ($input['id'] ?? '') !== '' ? (int) $input['id'] : null,
            'movie_id' => (int) ($input['movie_id'] ?? 0),
            'movie_title' => $input['movie_title'] ?? '',
            'screen_id' => (int) ($input['screen_id'] ?? 0),
            'show_time' => $input['show_time'] ?? '',
        ];

        $this->showPage($date, $saveError, $editor, []);
    }

    public function delete(string $date, int $id): void
    {
        try {
            Showing::delete($id);
        } catch (PDOException $e) {
            // Let the site's general error handler record the details and show a generic error page.
            throw $e;
        } catch (RuntimeException $e) {
            $this->showPage($date, $e->getMessage(), null, []);
            return;
        }

        header('Location: /admin/schedule?date=' . urlencode($date) . '&deleted=1');
        exit;
    }

    // The schedule grid sends changes here without reloading the page. Reply with data its script can read.
    public function move(array $input): void
    {
        // Tell the browser this reply is data for the page, not a new web page.
        header('Content-Type: application/json');
        try {
            $this->validateGridInput($input);
            // Without an existing showing id, this would add a showing instead of moving one.
            if ((int) ($input['id'] ?? 0) === 0) {
                throw new RuntimeException('Invalid showing.');
            }
            Showing::save([
                'id' => (int) ($input['id'] ?? 0),
                'movie_id' => (int) ($input['movie_id'] ?? 0),
                'screen_id' => (int) ($input['screen_id'] ?? 0),
                'show_datetime' => $input['show_datetime'] ?? '',
            ]);
            echo json_encode(['ok' => true]);
        } catch (PDOException $e) {
            // Database errors go to the log and the generic error page, not into the alert.
            throw $e;
        } catch (RuntimeException $e) {
            // Tell the page script the change failed, along with the reason.
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    // Add another showing of the same movie on the same screen, right after the selected one ends.
    public function duplicate(array $input): void
    {
        // Tell the browser this reply is data for the page, not a new web page.
        header('Content-Type: application/json');
        try {
            $this->validateGridInput($input);
            $newId = Showing::save([
                'id' => null,
                'movie_id' => (int) ($input['movie_id'] ?? 0),
                'screen_id' => (int) ($input['screen_id'] ?? 0),
                'show_datetime' => $input['show_datetime'] ?? '',
            ]);
            echo json_encode(['ok' => true, 'id' => $newId]);
        } catch (PDOException $e) {
            // Database errors go to the log and the generic error page, not into the alert.
            throw $e;
        } catch (RuntimeException $e) {
            // Tell the page script the change failed, along with the reason.
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function showPage(string $date, ?string $saveError, ?array $editor, array $query): void
    {
        // If editing a showing, fill the form with its saved details unless a failed save already supplied the edits.
        if ($editor === null && isset($query['edit_id'])) {
            $editor = Showing::find((int) $query['edit_id']);
            if ($editor) {
                $editor['show_time'] = date('H:i', strtotime($editor['show_datetime']));
            }
        }

        // Set the timetable's first and last hour. Round the closing time up if it includes extra minutes.
        $company = CompanyInfo::find();
        $openingHour = (int) substr($company['opening_time'], 0, 2);
        $closingHour = (int) substr($company['closing_time'], 0, 2) + ((int) substr($company['closing_time'], 3, 2) > 0 ? 1 : 0);

        $movies = Movie::all();
        $screens = Showing::screens();

        // Work out where each showing belongs on the timetable and group it under its screen.
        $showingsByScreen = [];
        foreach (Showing::forDate($date) as $showing) {
            $startTimestamp = strtotime($showing['show_datetime']);
            // If a movie's length is missing, use 90 minutes so it still appears on the timetable.
            $duration = $showing['duration_minutes'] ?: 90;

            // Work out where the showing block starts and how wide it should be on the timetable.
            [$showing['left'], $showing['width']] = $this->timelineStyle($showing['show_datetime'], $duration, $openingHour, $closingHour);
            $showing['minutes'] = $this->timelineMinutes($showing['show_datetime'], $openingHour);
            $showing['duration'] = (int) $duration;
            $showing['start_time'] = date('H:i', $startTimestamp);
            // Add the movie's length in seconds to find its ending time.
            $showing['end_time'] = date('H:i', $startTimestamp + $duration * 60);

            $showingsByScreen[$showing['screen_id']][] = $showing;
        }

        // Get the seven dates in this week and the dates used for the previous and next week links.
        $weekStart = strtotime('monday this week', strtotime($date));
        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $weekDays[] = date('Y-m-d', strtotime("+$i days", $weekStart));
        }
        $prevWeek = date('Y-m-d', strtotime('-7 days', strtotime($date)));
        $nextWeek = date('Y-m-d', strtotime('+7 days', strtotime($date)));

        $justSaved = isset($query['saved']);
        $justDeleted = isset($query['deleted']);

        require __DIR__ . '/../templates/admin/schedule.php';
    }

    // Turn a showing's start time and length into its position and width across the timetable.
    // For example, on a 10:00-to-midnight timetable, a 20:00 showing starts about 71% of the way across.
    // Keep the block inside the timetable and at least 3% wide so it remains visible.
    private function timelineStyle(string $showDatetime, int $durationMinutes, int $openingHour, int $closingHour): array
    {
        $startOfSpan = strtotime(date('Y-m-d', strtotime($showDatetime)) . " $openingHour:00");
        $minutesIn = (strtotime($showDatetime) - $startOfSpan) / 60;
        $span = ($closingHour - $openingHour) * 60;

        $left = max(0, min(100, $minutesIn / $span * 100));
        $width = max(3, min(100 - $left, $durationMinutes / $span * 100));

        return [$left, $width];
    }

    // Give the grid script the minutes after opening, so it can line a moved showing up with the timetable.
    private function timelineMinutes(string $showDatetime, int $openingHour): int
    {
        $startOfSpan = strtotime(date('Y-m-d', strtotime($showDatetime)) . " $openingHour:00");

        return (int) round((strtotime($showDatetime) - $startOfSpan) / 60);
    }
}
