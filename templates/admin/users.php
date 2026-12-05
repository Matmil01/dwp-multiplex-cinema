<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users - Admin - Untitled Cinema</title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/nav-footer.css">
    <link rel="stylesheet" href="/assets/css/admin.css">
</head>
<body class="site-body">
    <header class="site-header">
        <?php require __DIR__ . '/../../components/admin-navbar.php'; ?>
    </header>

    <main class="site-main">
        <?php require __DIR__ . '/../../components/snackbar.php'; ?>
        <section>
            <h1 class="section-title">Registered Users</h1>
            <?php if (empty($users)): ?>
                <p class="empty-message">No registered users yet.</p>
            <?php else: ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Account Type</th>
                            <th>Registered</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['name'], ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars($user['email'], ENT_QUOTES) ?></td>
                                <td><?= htmlspecialchars(ucfirst($user['role']), ENT_QUOTES) ?></td>
                                <td><?= $user['created_at'] !== null ? htmlspecialchars(date('M j, Y, H:i', strtotime($user['created_at'])), ENT_QUOTES) : 'Unknown' ?></td>
                                <td>
                                    <div class="table-actions">
                                        <form method="post" action="/admin/users/reset">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                            <button type="submit" class="inline-link">Send reset link</button>
                                        </form>
                                        <?php if ($user['role'] === 'customer'): ?>
                                            <form method="post" action="/admin/users/delete" data-confirm="Delete this user?" data-confirm-label="Delete">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                                <button type="submit" class="danger-button">Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
    </main>

    <?php require __DIR__ . '/../../components/footer.php'; ?>
    <script src="/assets/js/confirm-dialog.js"></script>
</body>
</html>