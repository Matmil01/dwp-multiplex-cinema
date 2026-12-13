# Untitled Cinema

Fake movie theater for school.

## Stack
- Vanilla PHP (OOP, no framework)
- MariaDB
- PHPMailer (SMTP)
- TMDB API for film metadata
- Stripe (test mode)
- Docker for local development, hosted on Simply.com

## Live site
https://cinema.matmil.dk/

## Get an admin account
No users are seeded. Register on the site, then run:
`UPDATE users SET role = 'admin' WHERE email = 'the-email-you-registered';`
