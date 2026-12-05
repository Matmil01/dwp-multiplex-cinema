<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log In - Untitled Cinema</title>
    <link rel="stylesheet" href="/assets/css/base.css">
    <link rel="stylesheet" href="/assets/css/nav-footer.css">
    <link rel="stylesheet" href="/assets/css/forms.css">
</head>
<body class="site-body">
    <header class="site-header">
        <?php require __DIR__ . '/../../components/public-navbar.php'; ?>
    </header>

    <main class="site-main">
        <section>
            <h2 class="section-title">Log In</h2>
            <form method="post" class="form-stack account-form">
                <?= csrfField() ?>
                <?php if ($notice): ?>
                    <p class="form-notice"><?= htmlspecialchars($notice, ENT_QUOTES) ?></p>
                <?php endif; ?>
                <div class="form-field">
                    <label for="email" class="form-label">Email</label>
                    <input type="email" id="email" name="email" class="form-input" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>" required>
                </div>
                <div class="form-field">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" id="password" name="password" class="form-input" required>
                </div>
                <?php if ($error): ?>
                    <p class="form-error"><?= htmlspecialchars($error, ENT_QUOTES) ?></p>
                <?php endif; ?>
                <button type="submit" class="base-button">Log In</button>
            </form>
            <?php if (!empty($unverifiedEmail)): ?>
                <form method="post" action="/verify/resend" class="form-stack account-form">
                    <?= csrfField() ?>
                    <input type="hidden" name="email" value="<?= htmlspecialchars($unverifiedEmail, ENT_QUOTES) ?>">
                    <button type="submit" class="base-button">Send a new confirmation link</button>
                </form>
            <?php endif; ?>
            <p class="form-helper-text">Don't have an account? <a href="/register" class="inline-link">Register</a></p>
            <p class="form-helper-text"><a href="/forgot-password" class="inline-link">Forgot your password?</a></p>
        </section>
    </main>

    <?php require __DIR__ . '/../../components/footer.php'; ?>
</body>
</html>
