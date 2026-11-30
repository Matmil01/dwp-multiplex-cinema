<?php

// Connects the booking system to Stripe for ticket payments and refunds.
class StripePayment
{
    private \Stripe\StripeClient $client;
    private string $siteUrl;

    public function __construct()
    {
        $config = require __DIR__ . '/../config/config.php';
        $this->siteUrl = $config['site_url'];

        if ($config['stripe']['secret_key'] === '') {
            throw new RuntimeException('STRIPE_SECRET_KEY is not set.');
        }

        $this->client = new \Stripe\StripeClient($config['stripe']['secret_key']);
    }

    public function createCheckout(string $productName, float $ticketPrice, int $quantity, string $successPath, string $cancelPath): array
    {
        $session = $this->client->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [[
                'price_data' => [
                    'currency' => 'dkk',
                    // Stripe expects prices in øre, so 95 kr must be sent as 9500 øre.
                    'unit_amount' => (int) round($ticketPrice * 100),
                    'product_data' => ['name' => $productName],
                ],
                'quantity' => $quantity,
            ]],
            'success_url' => $this->siteUrl . $successPath,
            'cancel_url' => $this->siteUrl . $cancelPath,
        ]);

        return ['id' => $session->id, 'url' => $session->url];
    }

    // Checks whether the customer paid for this checkout. Returns Stripe's payment reference
    // if they did; otherwise returns null. The reference is needed to refund the payment.
    public function paidIntent(string $sessionId): ?string
    {
        $session = $this->client->checkout->sessions->retrieve($sessionId);

        return $session->payment_status === 'paid' ? (string) $session->payment_intent : null;
    }

    // Refunds the full payment if the booking could not be completed after the customer paid.
    public function refund(string $paymentIntent): void
    {
        $this->client->refunds->create(['payment_intent' => $paymentIntent]);
    }
}
