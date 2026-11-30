<?php

// Prepares the admin dashboard with today's showings, today's bookings, and the total number of users.
class AdminDashboardController
{
    public function index(): void
    {
        $showingsToday = count(Showing::today());
        $bookingsToday = Booking::countForToday();
        $totalUsers = count(User::all());

        require __DIR__ . '/../templates/admin/index.php';
    }
}
