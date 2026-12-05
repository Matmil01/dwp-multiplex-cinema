MOVIES(
    id INT PK,
    tmdb_id INT UNIQUE,
    title VARCHAR(100),
    release_year SMALLINT,
    description TEXT,
    duration_minutes INT,
    poster_url VARCHAR(150)
)

GENRES(
    id INT PK,
    name VARCHAR(20) UNIQUE
)

MOVIE_GENRES(
    movie_id INT PK, FK -> MOVIES.id,
    genre_id INT PK, FK -> GENRES.id
)

PEOPLE(
    id INT PK,
    tmdb_person_id INT UNIQUE,
    name VARCHAR(100)
)

MOVIE_CREDITS(
    id INT PK,
    movie_id INT FK -> MOVIES.id,
    person_id INT FK -> PEOPLE.id,
    role ENUM('director', 'writer', 'cast'),
    billing_order INT
)

SCREENS(
    id INT PK,
    type VARCHAR(10),
    seat_rows TINYINT,
    seats_per_row TINYINT,
    aisle_after TINYINT,
    ticket_price DECIMAL(6,2)
)

SHOWINGS(
    id INT PK,
    movie_id INT FK -> MOVIES.id,
    screen_id INT FK -> SCREENS.id,
    show_datetime DATETIME
)

NEWS(
    id INT PK,
    title VARCHAR(100),
    body TEXT,
    image_path VARCHAR(150),
    published_at DATE
)

COMPANY_INFO(
    id INT PK,
    tagline VARCHAR(150),
    description TEXT,
    opening_time TIME,
    closing_time TIME,
    street VARCHAR(30),
    house_number VARCHAR(10),
    postal_code VARCHAR(10),
    city VARCHAR(20),
    country VARCHAR(20),
    phone VARCHAR(30)
)

USERS(
    id INT PK,
    name VARCHAR(100),
    email VARCHAR(150) UNIQUE,
    password_hash VARCHAR(255),
    role ENUM('customer', 'admin'),
    failed_logins TINYINT,
    locked_until DATETIME,
    email_verified_at DATETIME,
    created_at DATETIME
)

USER_TOKENS(
    id INT PK,
    user_id INT FK -> USERS.id,
    type ENUM('verify', 'reset'),
    token_hash CHAR(64) UNIQUE,
    expires_at DATETIME
)

BOOKINGS(
    id INT PK,
    user_id INT FK -> USERS.id,
    showing_id INT FK -> SHOWINGS.id,
    status ENUM('paid', 'cancelled'),
    price_per_seat DECIMAL(6,2),
    created_at DATETIME
)

BOOKING_SEATS(
    id INT PK,
    booking_id INT FK -> BOOKINGS.id,
    showing_id INT FK -> SHOWINGS.id,
    seat_row CHAR(1),
    seat_number TINYINT,
    UNIQUE (showing_id, seat_row, seat_number)
)

RATE_LIMITS(
    id INT PK,
    ip VARCHAR(45),
    action VARCHAR(20),
    attempted_at DATETIME
)