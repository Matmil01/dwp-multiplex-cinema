<?php

// Gets all user accounts and displays them on the admin users page.
class AdminUserController
{
    public function index(): void
    {
        $users = User::all();

        require __DIR__ . '/../templates/admin/users.php';
    }
}