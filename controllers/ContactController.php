<?php

// Shows the contact form and sends visitors' messages to the cinema owner.
class ContactController
{
    public function showForm(): void
    {
        $name = '';
        $email = '';
        $subject = '';
        $message = '';
        $error = null;
        $snackbarType = null;
        $snackbarMessage = null;

        require __DIR__ . '/../templates/contact.php';
    }

    // These values arrive as text with extra spaces removed by public/index.php.
    public function send(string $name, string $email, string $subject, string $message): void
    {
        $error = null;
        $snackbarType = null;
        $snackbarMessage = null;

        // Limit each IP address to five contact-message attempts per hour, including messages that fail the checks below.
        if (!RateLimit::allows('contact', 5, 3600)) {
            // Tell the browser the limit was reached, then show the form with what was typed.
            http_response_code(429);
            $error = 'You have sent several messages in a short time. Please wait up to an hour before sending another.';
        } elseif ($name === '' || strlen($name) > 100) {
            $error = 'Please enter your name.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            $error = 'Please enter a valid email address.';
        } elseif ($subject === '' || strlen($subject) > 150) {
            $error = 'Please enter a subject.';
        } elseif ($message === '' || strlen($message) > 5000) {
            $error = 'Please enter a message.';
        } else {
            $owner = (require __DIR__ . '/../config/config.php')['mail']['owner'];
            $html = Mailer::render('contact-message', [
                'name' => $name,
                'email' => $email,
                'subject' => $subject,
                'message' => $message,
            ]);

            if (Mailer::send($owner, "Contact form: $subject", $html, $email, true)) {
                $snackbarType = 'success';
                $snackbarMessage = 'Your message has been sent.';
                $name = $email = $subject = $message = '';
            } else {
                $snackbarType = 'error';
                $snackbarMessage = 'Your message could not be sent. Please try again later.';
            }
        }

        require __DIR__ . '/../templates/contact.php';
    }
}
