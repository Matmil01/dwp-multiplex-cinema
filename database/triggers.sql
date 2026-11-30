DELIMITER $$

-- A trigger is a rule the database runs automatically when information is added or changed.
-- These rules prevent overlapping showings and stop a booking from having more than five seats.
-- Rule 1: Before adding a showing, compare its time and movie length with other showings on that screen.
CREATE TRIGGER trg_showings_no_overlap_insert
BEFORE INSERT ON showings
FOR EACH ROW
BEGIN
    DECLARE new_duration INT;
    DECLARE new_end DATETIME;
    DECLARE conflict_count INT;

    SELECT duration_minutes INTO new_duration FROM movies WHERE id = NEW.movie_id;
    SET new_end = DATE_ADD(NEW.show_datetime, INTERVAL COALESCE(new_duration, 0) MINUTE);

    -- Showings overlap if one starts before the other ends and finishes after the other starts.
    -- For example, 19:00-21:00 overlaps 20:30-22:30.
    SELECT COUNT(*) INTO conflict_count
    FROM showings s
    JOIN movies m ON m.id = s.movie_id
    WHERE s.screen_id = NEW.screen_id
      AND NEW.show_datetime < DATE_ADD(s.show_datetime, INTERVAL COALESCE(m.duration_minutes, 0) MINUTE)
      AND new_end > s.show_datetime;

    IF conflict_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This screen is already booked for an overlapping time.';
    END IF;
END$$

-- Rule 2: Apply the same check when a showing is changed, but don't compare it with its old time.
CREATE TRIGGER trg_showings_no_overlap_update
BEFORE UPDATE ON showings
FOR EACH ROW
BEGIN
    DECLARE new_duration INT;
    DECLARE new_end DATETIME;
    DECLARE conflict_count INT;

    SELECT duration_minutes INTO new_duration FROM movies WHERE id = NEW.movie_id;
    SET new_end = DATE_ADD(NEW.show_datetime, INTERVAL COALESCE(new_duration, 0) MINUTE);

    SELECT COUNT(*) INTO conflict_count
    FROM showings s
    JOIN movies m ON m.id = s.movie_id
    WHERE s.screen_id = NEW.screen_id
      AND s.id != NEW.id
      AND NEW.show_datetime < DATE_ADD(s.show_datetime, INTERVAL COALESCE(m.duration_minutes, 0) MINUTE)
      AND new_end > s.show_datetime;

    IF conflict_count > 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This screen is already booked for an overlapping time.';
    END IF;
END$$

-- Rule 3: Do not allow more than five seats in one booking, even if the website check is missed.
-- Keep this limit the same as the one in models/Booking.php.
CREATE TRIGGER trg_booking_seats_max
BEFORE INSERT ON booking_seats
FOR EACH ROW
BEGIN
    IF (SELECT COUNT(*) FROM booking_seats WHERE booking_id = NEW.booking_id) >= 5 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Max 5 seats per booking.';
    END IF;
END$$

DELIMITER ;