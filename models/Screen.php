<?php

// A model reads and saves one kind of site information. Screen handles ticket prices for each screen.
class Screen
{
    // Prices are whole kroner. Stripe requires at least 2.50 kr, so the minimum is 3 kr; the maximum is 9,999 kr.
    public const MIN_PRICE = 3;
    public const MAX_PRICE = 9999;

    // Get each screen's price as a whole number for the Settings form.
    public static function prices(): array
    {
        return Db::connection()->query(
            "SELECT id, type, CAST(ticket_price AS UNSIGNED) AS ticket_price FROM screens ORDER BY FIELD(type, '16mm', '35mm', '70mm', 'imax')"
        )->fetchAll();
    }

    // $prices pairs each screen with the price entered in Settings. Check every price before saving any of them.
    public static function savePrices(array $prices): void
    {
        // First check every entry. Prices must contain digits only, so reject decimals, negatives, letters, and blanks.
        foreach ($prices as $price) {
            if (!is_string($price) || !ctype_digit($price)) {
                throw new RuntimeException('Every price must be a whole number of kroner.');
            }
            if ((int) $price < self::MIN_PRICE || (int) $price > self::MAX_PRICE) {
                throw new RuntimeException('Prices must be between ' . self::MIN_PRICE . ' and ' . self::MAX_PRICE . ' kr.');
            }
        }

        // All prices passed the checks, so save them now.
        $update = Db::connection()->prepare('UPDATE screens SET ticket_price = ? WHERE id = ?');

        foreach ($prices as $screenId => $price) {
            $update->execute([(int) $price, (int) $screenId]);
        }
    }
}
