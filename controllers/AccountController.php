<?php

// Handles account requests: showing login, registration, and profile pages, and processing sign-up,
// login, booking cancellation, and logout.
class AccountController
{
    private const PASSWORD_MIN_LENGTH = 8;

    // Start with empty name and email fields, with no error to show.
    public function showRegisterForm(): void
    {
        $name = '';
        $email = '';
        $error = null;

        require __DIR__ . '/../templates/account/register.php';
    }

    // Handle the submitted details after public/index.php has made sure they are text.
    public function register(string $name, string $email, string $password, string $passwordConfirm): void
    {
        $error = null;

        // Allow five registration tries per hour from the same IP address, even if details are invalid.
        if (!RateLimit::allows('register', 5, 3600)) {
            // Mark the request as over the limit, then show the form again with the entered details.
            http_response_code(429);
            $error = 'Too many registration attempts. Please wait up to an hour and try again.';
        } elseif ($name === '' || strlen($name) > 100) {
            $error = 'Please enter your name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < self::PASSWORD_MIN_LENGTH) {
            $error = 'Password must be at least ' . self::PASSWORD_MIN_LENGTH . ' characters.';
        } elseif ($password !== $passwordConfirm) {
            $error = 'Passwords do not match.';
        } elseif (User::emailExists($email)) {
            $error = 'An account with that email already exists.';
        } else {
            // All checks passed. User::create() saves a scrambled version of the password, not the original.
            User::create($name, $email, $password);

            // The account is already saved, so a problem sending this email won't undo registration.
            $siteUrl = (require __DIR__ . '/../config/config.php')['site_url'];
            $html = Mailer::render('welcome', ['name' => $name, 'email' => $email, 'siteUrl' => $siteUrl]);
            Mailer::send($email, 'Welcome to Untitled Cinema', $html, null, true);

            header('Location: /login?reason=registered');
            exit;
        }

        require __DIR__ . '/../templates/account/register.php';
    }

    // Show a message explaining why someone was sent to the login page.
    private const LOGIN_REASONS = [
        'booking' => 'Log in to book seats.',
        'profile' => 'Log in to see your profile.',
        'admin' => 'Log in with an admin account to open the admin area.',
        'registered' => 'Account created. Log in to continue.',
    ];

    public function showLoginForm(string $reason): void
    {
        $email = '';
        $error = null;
        $notice = self::LOGIN_REASONS[$reason] ?? null;

        require __DIR__ . '/../templates/account/login.php';
    }

    public function login(string $email, string $password): void
    {
        // Limit each IP address to 20 login attempts every 15 minutes.
        if (!RateLimit::allows('login', 20, 900)) {
            http_response_code(429);
            $error = 'Too many login attempts. Please wait 15 minutes and try again.';
            $notice = null;

            require __DIR__ . '/../templates/account/login.php';
            return;
        }

        $user = User::findByEmail($email);

        // Stop here if five wrong passwords have locked this account for 15 minutes.
        if ($user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
            $error = 'Too many failed attempts. Please try again in 15 minutes.';
            $notice = null;

            require __DIR__ . '/../templates/account/login.php';
            return;
        }

        // Use the same message for an unknown email and a wrong password, so people can't tell whether an account exists.
        if ($user && password_verify($password, $user['password_hash'])) {
            User::clearFailedLogins((int) $user['id']);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['role'] = $user['role'];

            // Send admins to the dashboard and customers to their profile.
            header('Location: ' . ($user['role'] === 'admin' ? '/admin' : '/profile'));
            exit;
        }

        // If the email belongs to an account, record this wrong password toward its temporary lock.
        if ($user) {
            User::recordFailedLogin((int) $user['id']);
        }

        $error = 'Incorrect email or password.';
        $notice = null;

        require __DIR__ . '/../templates/account/login.php';
    }

    public function profile(?int $userId, array $query): void
    {

        $user = $userId !== null ? User::find($userId) : null;

        if (!$user) {
            header('Location: /login?reason=profile');
            exit;
        }

        $bookings = Booking::forUser($user['id']);

        if (isset($query['cancelled'])) {
            $snackbarType = 'success';
            $snackbarMessage = 'Booking cancelled.';
        } elseif (isset($query['cancel_failed'])) {
            $snackbarType = 'error';
            $snackbarMessage = 'That booking could not be cancelled. It may have already started.';
        }

        require __DIR__ . '/../templates/account/profile.php';
    }

    public function cancelBooking(?int $userId, int $bookingId): void
    {
        if ($userId === null) {
            header('Location: /login?reason=profile');
            exit;
        }

        $cancelled = Booking::cancel($bookingId, $userId);

        header('Location: /profile?' . ($cancelled ? 'cancelled=1' : 'cancel_failed=1'));
        exit;
    }

    public function logout(): void
    {
        $_SESSION = [];
        session_destroy();

        header('Location: /');
        exit;
    }
}
