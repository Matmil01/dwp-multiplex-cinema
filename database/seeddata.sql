-- Adds example screens, company details, a movie, showings, and a news article.
INSERT INTO screens (type, seat_rows, seats_per_row, aisle_after, ticket_price) VALUES
    ('16mm', 5, 8, 4, 75.00),
    ('35mm', 8, 12, 6, 95.00),
    ('70mm', 10, 14, 7, 115.00),
    ('imax', 12, 16, 8, 145.00);

INSERT INTO company_info (id, tagline, description, opening_time, closing_time, street, house_number, postal_code, city, country, phone) VALUES
    (1, 'The future sucks. Let''s go back to the 1990s.',
    'A return to the 1990s peak of the motion picture industry, Untitled Cinema is a revival house in suburban Albuquerque, New Mexico. We show only films from 1990 to 1999, each on its own projector: 16mm, 35mm, 70mm or IMAX. Whether you grew up on these films or are seeing them for the first time, come watch them the way they were meant to be seen.',
    '12:00:00', '23:59:00',
    'Spangsbjerg Kirkevej', '103', '6700', 'Esbjerg', 'Danmark',
    '(505) 503-4455');

-- No demo accounts or password data are included. To create the first admin, register on the site and
-- click the confirmation link in the email, then run: UPDATE users SET role = 'admin' WHERE email = 'the-email-you-registered';

-- Add one example movie. Its poster comes from TMDB, like posters for movies added by an admin.
INSERT INTO genres (name) VALUES
    ('Action'),
    ('Sci-Fi');

INSERT INTO movies (title, release_year, description, duration_minutes, poster_url) VALUES
    ('The Matrix', 1999, 'A computer programmer learns that his world is a simulation and joins a rebellion against the machines that run it.', 136, 'https://image.tmdb.org/t/p/w200/dXNAPwY7VrqMAo51EKhhCJfaGb5.jpg');

-- These rows assume a fresh database where generated numbers start at 1. Run this file only on a fresh install.
INSERT INTO movie_genres (movie_id, genre_id) VALUES
    (1, 1), (1, 2);

INSERT INTO people (name) VALUES
    ('Lana Wachowski'),
    ('Lilly Wachowski'),
    ('Keanu Reeves'),
    ('Laurence Fishburne');

INSERT INTO movie_credits (movie_id, person_id, role, billing_order) VALUES
    (1, 1, 'director', NULL),
    (1, 2, 'director', NULL),
    (1, 3, 'cast', 1),
    (1, 4, 'cast', 2);

-- Add one showing per screen at 19:30 on each of the next seven days, starting today.
-- AutoSchedule repeats the latest week to keep future showings available. TIMESTAMP combines a date and time;
-- CURDATE() means today's date. The database also checks that these showings don't overlap.
INSERT INTO showings (movie_id, screen_id, show_datetime)
SELECT 1, s.id, TIMESTAMP(CURDATE() + INTERVAL d.n DAY, '19:30:00')
FROM screens s
CROSS JOIN (
    SELECT 0 AS n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3
    UNION SELECT 4 UNION SELECT 5 UNION SELECT 6
) d;

INSERT INTO news (title, body, image_path, published_at) VALUES
    ('The Matrix on eternal repeat', 'The Matrix plays on all available screens today and tomorrow and probably forever.', NULL, CURDATE());