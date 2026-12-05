<?php
require __DIR__ . '/header.php';
?>
                <h2 style="margin: 0 0 16px; font-size: 18px;">Reset your password</h2>

                <p style="margin: 0 0 16px;">Someone asked to reset the password for this account. The link works for 1 hour.</p>

                <p style="margin: 0 0 24px;">
                    <a href="<?= htmlspecialchars($resetUrl, ENT_QUOTES) ?>" style="display: inline-block; padding: 10px 18px; background: #222; color: #ffffff; text-decoration: none;">Choose a new password</a>
                </p>

                <p style="margin: 0; color: #666; font-size: 13px;">If this wasn't you, ignore this email; your password stays the same.</p>
<?php require __DIR__ . '/footer.php'; ?>
