-- Creates the tables and indexes used by Untitled Cinema
SET default_storage_engine=InnoDB;

-- Keep TMDB's movie number to avoid importing the same movie twice.
CREATE TABLE movies (
   id INT AUTO_INCREMENT PRIMARY KEY,
   tmdb_id INT UNIQUE,
   title VARCHAR(100) NOT NULL,
   release_year SMALLINT NOT NULL,
   description TEXT,
   duration_minutes INT,
   poster_url VARCHAR(150)
);

-- Store each genre name once, even when many movies share it.
CREATE TABLE genres (
   id INT AUTO_INCREMENT PRIMARY KEY,
   name VARCHAR(20) NOT NULL UNIQUE
);

-- Connect movies to genres. Each row says which genre belongs to which movie.
-- The same genre cannot be added to the same movie twice.
CREATE TABLE movie_genres (
   movie_id INT NOT NULL,
   genre_id INT NOT NULL,
   PRIMARY KEY (movie_id, genre_id),
   FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE,
   FOREIGN KEY (genre_id) REFERENCES genres(id) ON DELETE CASCADE
);

-- Store each person once so they can be connected to many movies.
CREATE TABLE people (
   id INT AUTO_INCREMENT PRIMARY KEY,
   tmdb_person_id INT UNIQUE,
   name VARCHAR(100) NOT NULL
);

-- Connect people to movies and record whether each person is a director, writer, or cast member.
-- Cast order controls whose name appears first; directors and writers do not have an order number.
CREATE TABLE movie_credits (
   id INT AUTO_INCREMENT PRIMARY KEY,
   movie_id INT NOT NULL,
   person_id INT NOT NULL,
   role ENUM('director', 'writer', 'cast') NOT NULL,
   billing_order INT,
   FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE,
   FOREIGN KEY (person_id) REFERENCES people(id) ON DELETE CASCADE
);

-- One row for each screen. Its format identifies it, and the seat counts and aisle position describe its layout.
-- The seat picker draws seats from these settings instead of storing every seat separately. Each screen has one price.
CREATE TABLE screens (
   id INT AUTO_INCREMENT PRIMARY KEY,
   type VARCHAR(10) NOT NULL,
   seat_rows TINYINT NOT NULL,
   seats_per_row TINYINT NOT NULL,
   aisle_after TINYINT NOT NULL,
   ticket_price DECIMAL(6,2) NOT NULL
);

-- A showing is one movie playing on one screen at a particular date and time.
-- Its end time is worked out from the movie's length. Removing a movie or screen also removes its showings.
CREATE TABLE showings (
   id INT AUTO_INCREMENT PRIMARY KEY,
   movie_id INT NOT NULL,
   screen_id INT NOT NULL,
   show_datetime DATETIME NOT NULL,
   FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE,
   FOREIGN KEY (screen_id) REFERENCES screens(id) ON DELETE CASCADE
);

-- News articles are separate from the movie and showing information above.
-- Articles dated in the future stay hidden from the public site (see visible_news in views.sql).
-- image_path stores where an uploaded image is saved inside public/, not the image itself.
CREATE TABLE news (
   id INT AUTO_INCREMENT PRIMARY KEY,
   title VARCHAR(100) NOT NULL,
   body TEXT NOT NULL,
   image_path VARCHAR(150),
   published_at DATE NOT NULL
);

-- One row holds the cinema details that admins can change. Its id is always 1 because there is one cinema.
-- The rule below stops the closing time from being earlier than the opening time.
CREATE TABLE company_info (
   id INT PRIMARY KEY DEFAULT 1,
   tagline VARCHAR(150) NOT NULL,
   description TEXT,
   opening_time TIME NOT NULL,
   closing_time TIME NOT NULL,
   street VARCHAR(30),
   house_number VARCHAR(10),
   postal_code VARCHAR(10),
   city VARCHAR(20),
   country VARCHAR(20),
   phone VARCHAR(30),
   CHECK (opening_time < closing_time)
);

-- Store a protected version of the password, not the password itself.
-- failed_logins counts consecutive wrong passwords; locked_until says when another login attempt is allowed.
-- email_verified_at is empty until the owner clicks the link we email; unverified accounts can't log in.
-- created_at is empty for accounts that existed before signup dates were recorded.
-- Each email can belong to only one account. New accounts are customers; admin access is set up separately (see seeddata.sql).
CREATE TABLE users (
   id INT AUTO_INCREMENT PRIMARY KEY,
   name VARCHAR(100) NOT NULL,
   email VARCHAR(150) NOT NULL UNIQUE,
   password_hash VARCHAR(255) NOT NULL,
   role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
   failed_logins TINYINT NOT NULL DEFAULT 0,
   locked_until DATETIME NULL,
   email_verified_at DATETIME NULL,
   created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP
);

-- One-time links sent by email (type 'verify' now; 'reset' for password resets later).
-- Only a scrambled copy of the secret is stored, so a leaked database can't be used to build working links.
CREATE TABLE user_tokens (
   id INT AUTO_INCREMENT PRIMARY KEY,
   user_id INT NOT NULL,
   type ENUM('verify', 'reset') NOT NULL,
   token_hash CHAR(64) NOT NULL UNIQUE,
   expires_at DATETIME NOT NULL,
   FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Copy the seat price into the booking so later price changes do not alter old invoices.
-- Keep bookings if a user or showing is deleted: the database refuses those deletions, preserving booking history.
-- Cancelled bookings stay here for history, and created_at is filled in automatically.
CREATE TABLE bookings (
   id INT AUTO_INCREMENT PRIMARY KEY,
   user_id INT NOT NULL,
   showing_id INT NOT NULL,
   status ENUM('paid', 'cancelled') NOT NULL DEFAULT 'paid',
   price_per_seat DECIMAL(6,2) NOT NULL,
   created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
   FOREIGN KEY (user_id) REFERENCES users(id),
   FOREIGN KEY (showing_id) REFERENCES showings(id)
);

-- One row for each reserved seat. Row B and seat number 4 together mean seat B4.
-- showing_id could be found through the booking, but keeping it here lets the database stop two customers
-- from booking the same seat, even if they try at the same time. This intentionally repeats a detail to enforce that rule.
-- Cancelling a booking removes its seat rows, making those seats available again.
CREATE TABLE booking_seats (
   id INT AUTO_INCREMENT PRIMARY KEY,
   booking_id INT NOT NULL,
   showing_id INT NOT NULL,
   seat_row CHAR(1) NOT NULL,
   seat_number TINYINT NOT NULL,
   UNIQUE (showing_id, seat_row, seat_number),
   FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
   FOREIGN KEY (showing_id) REFERENCES showings(id)
);

-- Keep recent sign-up, contact, login, confirmation-link, and password-reset requests for each IP address.
-- The website counts attempts within a time period and blocks more once the limit is reached.
-- These records are separate from the other tables. The website deletes attempts older than a day.
CREATE TABLE rate_limits (
   id INT AUTO_INCREMENT PRIMARY KEY,
   ip VARCHAR(45) NOT NULL,
   action VARCHAR(20) NOT NULL,
   attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
   INDEX idx_rate_limits_lookup (action, ip, attempted_at)
);

-- An index is like the list at the back of a book: it helps the database find matching records faster.
-- These help with common searches: showings by time and movies by title.
-- The exam requires at least two indexes that the website uses.
CREATE INDEX idx_showings_show_datetime ON showings (show_datetime);
CREATE INDEX idx_movies_title ON movies (title);
