<?php
require __DIR__ . '/header.php';
?>
                <h2 style="margin: 0 0 16px; font-size: 18px;">Welcome, <?= htmlspecialchars($name, ENT_QUOTES) ?></h2>

                <p style="margin: 0 0 16px;">Confirm your email address to activate your account. The link works for 24 hours.</p>

                <p style="margin: 0 0 24px;">
                    <a href="<?= htmlspecialchars($verifyUrl, ENT_QUOTES) ?>" style="display: inline-block; padding: 10px 18px; background: #222; color: #ffffff; text-decoration: none;">Confirm email</a>
                </p>

                <p style="margin: 0; color: #666; font-size: 13px;">If you didn't create this account, you can ignore this email.</p>
<?php require __DIR__ . '/footer.php'; ?>
