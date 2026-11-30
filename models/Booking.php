<?php

// A model reads and saves one kind of site information. Booking handles bookings, seats, and their rules.
class Booking
{
    // Maximum number of seats one customer can book at a time; the help text uses this value.
    public const MAX_SEATS = 5;

    // A showing can be booked until its start time.
    public static function isOpen(array $showing): bool
    {
        return strtotime($showing['show_datetime']) >= time();
    }

    // Check the selected seats against the booking rules. Return their rows and numbers, or stop with an error message.
    public static function validateSeats(array $showing, array $seats): array
    {
        if (!self::isOpen($showing)) {
            throw new RuntimeException('This showing has already started.');
        }

        $seats = array_values(array_unique($seats));

        if (count($seats) === 0) {
            throw new RuntimeException('Pick at least one seat.');
        }
        if (count($seats) > self::MAX_SEATS) {
            throw new RuntimeException('You can book up to ' . self::MAX_SEATS . ' seats at a time.');
        }

        // Split labels like "B4" into row B and seat 4, then check they exist on this screen.
        $positions = [];
        foreach ($seats as $seat) {
            $position = self::parseSeat($seat, $showing);
            if ($position === null) {
                throw new RuntimeException('That seat does not exist on this screen.');
            }
            $positions[] = $position;
        }

        if (self::leavesLoneSeat($positions, self::takenSeats((int) $showing['id']))) {
            throw new RuntimeException('Please don\'t leave a single empty seat between your seats and another booking.');
        }

        return $positions;
    }

    // Save a booking for these seat labels. Called after payment at the end of checkout.
    public static function create(int $userId, array $showing, array $seats): int
    {
        // Check the rules again before saving in case someone else took a seat during checkout.
        $positions = self::validateSeats($showing, $seats);

        $db = Db::connection();
        // Save the booking and all its seats as one operation: either everything is saved, or none of it is.
        $db->beginTransaction();

        try {
            // Save the price paid with the booking, so later price changes don't affect old bookings.
            $db->prepare(
                'INSERT INTO bookings (user_id, showing_id, price_per_seat) VALUES (?, ?, ?)'
            )->execute([$userId, $showing['id'], $showing['ticket_price']]);
            $bookingId = (int) $db->lastInsertId();

            // Prepare the same seat-saving command once, then use it for each selected seat.
            $insertSeat = $db->prepare(
                'INSERT INTO booking_seats (booking_id, showing_id, seat_row, seat_number) VALUES (?, ?, ?, ?)'
            );
            foreach ($positions as $position) {
                $insertSeat->execute([$bookingId, $showing['id'], $position[0], $position[1]]);
            }

            $db->commit();

            return $bookingId;
        } catch (PDOException $e) {
            $db->rollBack();

            // If two customers try to book the same seat at once, the database accepts only the first one.
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException('One of those seats was just taken. Please pick again.');
            }

            throw $e;
        }
    }

    // Split "B4" into row B and seat 4, or return nothing if it isn't a seat on this screen.
    private static function parseSeat(string $seat, array $showing): ?array
    {
        // Accept a capital row letter followed by one or two digits, such as B4 or B12.
        if (!preg_match('/^([A-Z])([0-9]{1,2})$/', $seat, $parts)) {
            return null;
        }

        // Turn the row letter into a number so it can be checked against the screen's row count.
        $rowIndex = ord($parts[1]) - ord('A');
        $number = (int) $parts[2];

        // Reject rows or seat numbers that are outside this screen's layout.
        if ($rowIndex >= (int) $showing['seat_rows'] || $number < 1 || $number > (int) $showing['seats_per_row']) {
            return null;
        }

        return [$parts[1], $number];
    }

    // Check whether these choices would leave one unusable empty seat between occupied seats in a row.
    // Only check spaces next to newly chosen seats; other gaps were already there.
    // For example, if B3 is taken and someone picks B5, the empty B4 would be left unusable.
    private static function leavesLoneSeat(array $positions, array $takenSeats): bool
    {
        // Make a list of seats that are already taken or selected now.
        $occupied = array_flip($takenSeats);
        // Add each newly selected seat to the list.
        foreach ($positions as [$row, $number]) {
            $occupied[$row . $number] = true;
        }

        // Check both sides of each new seat. If the next seat is empty but the one after it is taken,
        // this choice would leave a single unusable gap.
        foreach ($positions as [$row, $number]) {
            foreach ([-1, 1] as $direction) {
                $gap = $row . ($number + $direction);
                $beyond = $row . ($number + 2 * $direction);

                if (!isset($occupied[$gap]) && isset($occupied[$beyond])) {
                    return true;
                }
            }
        }

        return false;
    }

    // A customer can cancel only if the booking isn't already cancelled and the showing hasn't started.
    public static function canCancel(array $booking): bool
    {
        return $booking['status'] !== 'cancelled' && self::isOpen($booking);
    }

    // Cancel a booking and free its seats. If a customer id is given, only cancel that customer's booking.
    // Without a customer id, an admin can cancel any booking.
    public static function cancel(int $bookingId, ?int $userId): bool
    {
        // Only change bookings that are still active and have not started; otherwise leave them unchanged.
        $sql = "UPDATE bookings b JOIN showings s ON s.id = b.showing_id SET b.status = 'cancelled'
                WHERE b.id = ? AND b.status <> 'cancelled' AND s.show_datetime >= NOW()";
        $params = [$bookingId];

        // If a customer is cancelling, also require the booking to belong to them.
        if ($userId !== null) {
            $sql .= ' AND b.user_id = ?';
            $params[] = $userId;
        }

        $db = Db::connection();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            // Free the seats only if the booking was actually cancelled.
            $cancelled = $stmt->rowCount() > 0;

            // Removing these seat records makes the seats available to book again.
            if ($cancelled) {
                $db->prepare('DELETE FROM booking_seats WHERE booking_id = ?')->execute([$bookingId]);
            }

            $db->commit();

            return $cancelled;
        } catch (PDOException $e) {
            $db->rollBack();

            throw $e;
        }
    }

    // Count active bookings for today's showings on the admin dashboard.
    public static function countForToday(): int
    {
        return (int) Db::connection()->query(
            "SELECT COUNT(*) FROM bookings b JOIN showings s ON s.id = b.showing_id
             WHERE DATE(s.show_datetime) = CURDATE() AND b.status <> 'cancelled'"
        )->fetchColumn();
    }

    // Get one booking with customer, showing, movie, screen, and seat details for the success page and invoice email.
    public static function find(int $id): ?array
    {
        $db = Db::connection();

        $stmt = $db->prepare(
            'SELECT b.id, b.user_id, b.status, b.price_per_seat, b.created_at, u.name AS customer_name, u.email AS customer_email,
                    s.show_datetime, m.title AS movie_title, sc.type AS screen_type
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             JOIN showings s ON s.id = b.showing_id
             JOIN movies m ON m.id = s.movie_id
             JOIN screens sc ON sc.id = s.screen_id
             WHERE b.id = ?'
        );
        $stmt->execute([$id]);
        $booking = $stmt->fetch();

        if (!$booking) {
            return null;
        }

        $seats = $db->prepare(
            'SELECT seat_row, seat_number FROM booking_seats WHERE booking_id = ? ORDER BY seat_row, seat_number'
        );
        $seats->execute([$id]);
        $booking['seats'] = $seats->fetchAll();

        return $booking;
    }

    // List bookings for the admin page, with customer details, movie, screen, seat count, and seat labels.
    public static function all(): array
    {
        return Db::connection()->query(
            'SELECT b.id, b.showing_id, b.status, b.price_per_seat, u.name AS customer_name, u.email AS customer_email,
                    s.show_datetime, m.title AS movie_title, sc.type AS screen_type,
                    COUNT(bs.id) AS seat_count,
                    GROUP_CONCAT(CONCAT(bs.seat_row, bs.seat_number) ORDER BY bs.seat_row, bs.seat_number SEPARATOR ", ") AS seat_names
             FROM bookings b
             JOIN users u ON u.id = b.user_id
             JOIN showings s ON s.id = b.showing_id
             JOIN movies m ON m.id = s.movie_id
             JOIN screens sc ON sc.id = s.screen_id
             LEFT JOIN booking_seats bs ON bs.booking_id = b.id
             GROUP BY b.id, b.showing_id, b.status, b.price_per_seat, u.name, u.email, s.show_datetime, m.title, sc.type
             ORDER BY s.show_datetime DESC'
        )->fetchAll();
    }

    // List reserved seats for a showing with the name and email of each customer who booked them.
    public static function seatsForShowing(int $showingId): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT bs.seat_row, bs.seat_number, b.id AS booking_id, u.name AS customer_name, u.email AS customer_email
             FROM booking_seats bs
             JOIN bookings b ON b.id = bs.booking_id
             JOIN users u ON u.id = b.user_id
             WHERE bs.showing_id = ?
             ORDER BY bs.seat_row, bs.seat_number'
        );
        $stmt->execute([$showingId]);

        return $stmt->fetchAll();
    }

    // List a customer's bookings, newest showing first, with the movie, screen, and number of seats.
    public static function forUser(int $userId): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT b.id, b.status, s.show_datetime, m.title AS movie_title, sc.type AS screen_type,
                    COUNT(bs.id) AS seat_count
             FROM bookings b
             JOIN showings s ON s.id = b.showing_id
             JOIN movies m ON m.id = s.movie_id
             JOIN screens sc ON sc.id = s.screen_id
             LEFT JOIN booking_seats bs ON bs.booking_id = b.id
             WHERE b.user_id = ?
             GROUP BY b.id, b.status, s.show_datetime, m.title, sc.type
             ORDER BY s.show_datetime DESC'
        );
        $stmt->execute([$userId]);

        return $stmt->fetchAll();
    }

    // Return seat labels like "B4" that are reserved for this showing. Cancelled bookings' seats aren't included.
    public static function takenSeats(int $showingId): array
    {
        $stmt = Db::connection()->prepare(
            'SELECT CONCAT(seat_row, seat_number) FROM booking_seats WHERE showing_id = ?'
        );
        $stmt->execute([$showingId]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
