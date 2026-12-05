<?php
// Handles emails sent by the website, such as welcome, booking, and contact messages.

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    // Fills in an email layout with the supplied details and returns the finished message.
    public static function render(string $template, array $vars): string
    {
        extract($vars);

        ob_start();
        require __DIR__ . "/../templates/emails/$template.php";

        return ob_get_clean();
    }

    // Makes a one-hour reset link for this user (a row from the users table) and emails it to them.
    public static function sendPasswordReset(array $user): bool
    {
        $siteUrl = (require __DIR__ . '/../config/config.php')['site_url'];
        $token = User::createToken((int) $user['id'], 'reset', 60);
        $html = self::render('password-reset', ['resetUrl' => $siteUrl . '/reset-password?token=' . $token]);

        return self::send($user['email'], 'Reset your Untitled Cinema password', $html, null, true);
    }
    // Sends an email using the settings in config.php.
    public static function send(string $to, string $subject, string $body, ?string $replyTo = null, bool $html = false): bool
    {
        $mail = (require __DIR__ . '/../config/config.php')['mail'];

        $phpMailer = new PHPMailer(true);

        try {
            $phpMailer->isSMTP();
            $phpMailer->Host = $mail['host'];
            $phpMailer->Port = $mail['port'];
            $phpMailer->SMTPAuth = true;
            $phpMailer->Username = $mail['user'];
            $phpMailer->Password = $mail['password'];
            $phpMailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $phpMailer->CharSet = 'UTF-8';

            $phpMailer->setFrom($mail['from'], 'Untitled Cinema');
            $phpMailer->addAddress($to);
            if ($replyTo !== null) {
                $phpMailer->addReplyTo($replyTo);
            }

            $phpMailer->Subject = $subject;
            $phpMailer->Body = $body;

            if ($html) {
                $phpMailer->isHTML(true);
                // Some email apps can't display formatted messages, so make a plain-text copy.
                // Add line breaks after paragraphs, table rows, and headings, then remove the formatting.
                $phpMailer->AltBody = trim(strip_tags(preg_replace('/<\/(p|tr|h\d)>/i', "$0\n", $body)));
            }

            $phpMailer->send();

            return true;
        } catch (Exception $e) {
            // If sending fails, record the error in the server log.
            error_log('Mailer: ' . $phpMailer->ErrorInfo);

            return false;
        }
    }
}
