<?php

// Handles seat selection, checkout, payment, booking confirmation, and the booking success page.
class BookingController
{
    // Show the seat map before booking begins.
    public function showSeats(int $showingId, ?int $userId): void
    {
        // Admins can view seats but cannot book them, so send them to the admin seat map.
        if (($_SESSION['role'] ?? '') === 'admin') {
            header('Location: /admin/showing-seats?showing=' . $showingId);
            exit;
        }

        // Check that the showing exists and has not started before showing its seats.
        $showing = $this->bookableShowing($showingId, $userId);

        if ($showing) {
            QuentinBeingAnnoying::ensureNotEmpty($showing);

            // If the customer chose "Change seats" on checkout, select their earlier choices again.
            $checkout = $_SESSION['checkout'] ?? null;
            $selectedSeats = $checkout && (int) $checkout['showing_id'] === (int) $showing['id'] ? $checkout['seats'] : [];

            $this->renderSeatPicker($showing, null, $selectedSeats);
        }
    }

    // Step 1: check the seat choices, keep them temporarily, and open the review page.
    // $seats contains the chosen seat labels, for example ['B4', 'B5'].
    public function book(int $showingId, ?int $userId, array $seats): void
    {
        if (($_SESSION['role'] ?? '') === 'admin') {
            http_response_code(403);
            $title = 'Admins can\'t book seats';
            $message = 'Log in with a customer account to make a booking.';
            require __DIR__ . '/../templates/error.php';
            return;
        }

        $showing = $this->bookableShowing($showingId, $userId);

        if (!$showing) {
            return;
        }

        // Check the seat rules. If a choice isn't allowed, show the reason on the seat map.
        try {
            Booking::validateSeats($showing, $seats);
        } catch (PDOException $e) {
            // Let the site's general error handler record the details and show a generic error page.
            throw $e;
        } catch (RuntimeException $e) {
            $this->renderSeatPicker($showing, $e->getMessage(), $seats);
            return;
        }

        // Keep the seat choices for the review page and remove any repeated labels.
        $_SESSION['checkout'] = ['showing_id' => (int) $showing['id'], 'seats' => array_values(array_unique($seats))];

        header('Location: /checkout');
        exit;
    }

    // Step 2: show the order for review. The booking is not saved yet; the choices are kept temporarily.
    public function checkout(?int $userId): void
    {
        $checkout = $_SESSION['checkout'] ?? null;

        // If no booking is in progress, return to the movie list.
        if (!$checkout) {
            header('Location: /movies');
            exit;
        }

        // Check again in case the showing started while the customer was reviewing the order.
        $showing = $this->bookableShowing($checkout['showing_id'], $userId);

        if (!$showing) {
            return;
        }

        $seats = $checkout['seats'];
        // Multiply the price of one seat by the number of seats to get the total.
        $total = (float) $showing['ticket_price'] * count($seats);

        require __DIR__ . '/../templates/checkout.php';
    }

    // Step 3: send the customer to Stripe to pay.
    public function confirm(?int $userId): void
    {
        $checkout = $_SESSION['checkout'] ?? null;

        if (!$checkout) {
            header('Location: /movies');
            exit;
        }

        $showing = $this->bookableShowing($checkout['showing_id'], $userId);

        if (!$showing) {
            return;
        }

        $payment = new StripePayment();

        // If Stripe already took payment but the customer did not return, finish the booking without charging again.
        if (!empty($checkout['stripe_session_id'])) {
            $earlierPayment = $payment->paidIntent($checkout['stripe_session_id']);

            if ($earlierPayment !== null) {
                $this->finishBooking($userId, $showing, $checkout['seats'], $earlierPayment);
            }
        }

        // Create a Stripe checkout for these tickets. Stripe returns a payment reference and the page address.
        // The last two paths are where Stripe sends the customer after paying or cancelling.
        $session = $payment->createCheckout(
            $showing['movie_title'] . ' - ' . implode(', ', $checkout['seats']),
            (float) $showing['ticket_price'],
            count($checkout['seats']),
            '/checkout/success',
            '/checkout'
        );

        // Keep Stripe's payment reference here so the return page checks this payment, not one named in the address.
        $_SESSION['checkout']['stripe_session_id'] = $session['id'];

        // Send the customer to Stripe to enter card details; their card number is never sent to this site.
        header('Location: ' . $session['url']);
        exit;
    }

    // Step 4: when the customer returns from Stripe, check that payment succeeded before saving the booking.
    public function complete(?int $userId): void
    {
        $checkout = $_SESSION['checkout'] ?? null;

        if (!$checkout || empty($checkout['stripe_session_id'])) {
            header('Location: /movies');
            exit;
        }

        $showing = $this->bookableShowing($checkout['showing_id'], $userId);

        if (!$showing) {
            return;
        }

        // A visit to this page does not prove payment. Ask Stripe directly whether it succeeded.
        $paymentIntent = (new StripePayment())->paidIntent($checkout['stripe_session_id']);

        if ($paymentIntent === null) {
            header('Location: /checkout');
            exit;
        }

        $this->finishBooking($userId, $showing, $checkout['seats'], $paymentIntent);
    }

    // Save the booking, email its invoice, and send the customer to the success page.
    // If payment was taken, this reference lets us refund it if the booking cannot be saved.
    private function finishBooking(int $userId, array $showing, array $seats, ?string $paymentIntent = null): void
    {
        // Clear the temporary booking details first so a page refresh cannot create the booking twice.
        unset($_SESSION['checkout']);

        // Check the seat rules again while saving; someone else may have taken a seat during payment.
        try {
            $bookingId = Booking::create($userId, $showing, $seats);
        } catch (RuntimeException $e) {
            $reason = $e->getMessage();

            // Record database details privately and show the customer a simple message.
            if ($e instanceof PDOException) {
                error_log($e);
                $reason = 'Your booking could not be saved.';
            }

            // If payment was taken but the booking failed, refund it automatically.
            if ($paymentIntent !== null) {
                (new StripePayment())->refund($paymentIntent);
                $reason .= ' Your payment has been refunded.';
            }

            // Return to the seat map with the reason and keep the customer's chosen seats selected.
            $this->renderSeatPicker($showing, $reason, $seats);
            exit;
        }

        $this->sendConfirmation($bookingId);

        header('Location: /booking/success?booking=' . $bookingId);
        exit;
    }

    // Only the customer who made the booking can see this page; everyone else sees "not found."
    // This stops someone changing the booking number in the address to see another customer's details.
    public function success(int $bookingId, ?int $userId): void
    {
        $booking = Booking::find($bookingId);

        if (!$booking || $userId === null || (int) $booking['user_id'] !== $userId) {
            http_response_code(404);
            $title = 'Booking not found';
            $message = 'We could not find that booking on your account.';
            require __DIR__ . '/../templates/error.php';
            return;
        }

        $total = (float) $booking['price_per_seat'] * count($booking['seats']);

        require __DIR__ . '/../templates/booking-success.php';
    }

    // The booking is already saved, so an email problem does not undo it or show a booking error.
    // The invoice email is filled in with the booking's details.
    private function sendConfirmation(int $bookingId): void
    {
        $booking = Booking::find($bookingId);
        $html = Mailer::render('booking-invoice', ['booking' => $booking]);

        Mailer::send($booking['customer_email'], "Your booking at Untitled Cinema (#$bookingId)", $html, null, true);
    }

    // Before booking, send signed-out customers to login and reject showings that are missing or have started.
    private function bookableShowing(int $showingId, ?int $userId): ?array
    {
        if ($userId === null) {
            header('Location: /login?reason=booking');
            exit;
        }

        $showing = Showing::findForBooking($showingId);

        if (!$showing || !Booking::isOpen($showing)) {
            http_response_code(404);
            $title = 'Showing not found';
            $message = 'That showing does not exist or has already started.';
            require __DIR__ . '/../templates/error.php';
            return null;
        }

        return $showing;
    }

    // Show the seat map, any error message, the customer's chosen seats, and seats already taken by others.
    private function renderSeatPicker(array $showing, ?string $error, array $selectedSeats): void
    {
        $takenSeats = Booking::takenSeats($showing['id']);

        require __DIR__ . '/../templates/book.php';
    }
}
