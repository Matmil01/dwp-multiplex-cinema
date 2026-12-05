<?php

// Gets all user accounts and displays them on the admin users page; deletes customers who never booked.
class AdminUserController
{
    public function index(array $query): void
    {
        $users = User::all();

        if (isset($query['deleted'])) {
            $snackbarType = 'success';
            $snackbarMessage = 'User deleted.';
        } elseif (($query['delete_failed'] ?? '') === 'upcoming') {
            $snackbarType = 'error';
            $snackbarMessage = 'This user has upcoming bookings and cannot be deleted.';
        } elseif (isset($query['delete_failed'])) {
            $snackbarType = 'error';
            $snackbarMessage = 'This user has booking history (or is an admin) and cannot be deleted.';
        } elseif (isset($query['reset_sent'])) {
            $snackbarType = 'success';
            $snackbarMessage = 'Password reset link sent.';
        } elseif (isset($query['reset_failed'])) {
            $snackbarType = 'error';
            $snackbarMessage = 'The reset link could not be sent.';
        }

        require __DIR__ . '/../templates/admin/users.php';
    }

    // The admin never sees or sets a password; the user gets a link and chooses their own.
    public function sendReset(int $id): void
    {
        $user = User::find($id);
        $sent = $user && Mailer::sendPasswordReset($user);

        header('Location: /admin/users?' . ($sent ? 'reset_sent=1' : 'reset_failed=1'));
        exit;
    }

    public function delete(int $id): void
    {
        if (User::hasUpcomingBookings($id)) {
            $result = 'delete_failed=upcoming';
        } else {
            $result = User::deleteIfUnused($id) ? 'deleted=1' : 'delete_failed=1';
        }

        header('Location: /admin/users?' . $result);
        exit;
    }
}
