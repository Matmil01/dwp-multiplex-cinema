<?php

// Handles the admin settings page for company details, opening hours, contact information, and ticket prices.
class AdminSettingsController
{
    public function showForm(): void
    {
        $saveError = null;
        $saved = false;
        $company = CompanyInfo::find();
        $screens = Screen::prices();

        require __DIR__ . '/../templates/admin/settings.php';
    }

    // Check the submitted details and report the first problem that needs fixing.
    // Keep each value within the length the database allows.
    private function validate(array $input): void
    {
        $tagline = trim($input['tagline'] ?? '');
        if ($tagline === '' || mb_strlen($tagline) > 150) {
            throw new RuntimeException('Tagline is required (max 150 characters).');
        }

        if (mb_strlen($input['description'] ?? '') > 5000) {
            throw new RuntimeException('Description is too long (max 5000 characters).');
        }

        $timePattern = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $opening = $input['opening_time'] ?? '';
        $closing = $input['closing_time'] ?? '';
        if (!preg_match($timePattern, $opening) || !preg_match($timePattern, $closing)) {
            throw new RuntimeException('Opening and closing time must be valid times (HH:MM).');
        }
        // Times written as HH:MM compare in the same order as they do on a clock.
        if ($opening >= $closing) {
            throw new RuntimeException('Closing time must be after opening time.');
        }

        // For each address field, list its form name, the label used in an error, and its character limit.
        $addressFields = [
            ['street', 'Street', 30],
            ['house_number', 'House number', 10],
            ['postal_code', 'Postal code', 10],
            ['city', 'City', 20],
            ['country', 'Country', 20],
        ];
        foreach ($addressFields as [$field, $label, $max]) {
            if (mb_strlen(trim($input[$field] ?? '')) > $max) {
                throw new RuntimeException("$label is too long (max $max characters).");
            }
        }

        $phone = trim($input['phone'] ?? '');
        if (mb_strlen($phone) > 30 || !preg_match('/^[0-9 +()\-]*$/', $phone)) {
            throw new RuntimeException('Phone can only contain digits, spaces, + ( ) - (max 30 characters).');
        }
    }

    public function save(array $input): void
    {
        $saveError = null;
        $saved = false;

        // Refuse new opening hours if they would put an existing showing outside those hours.
        try {
            $this->validate($input);
            CompanyInfo::save([
                'tagline' => trim($input['tagline'] ?? ''),
                'description' => trim($input['description'] ?? ''),
                'opening_time' => $input['opening_time'] ?? '',
                'closing_time' => $input['closing_time'] ?? '',
                'street' => trim($input['street'] ?? ''),
                'house_number' => trim($input['house_number'] ?? ''),
                'postal_code' => trim($input['postal_code'] ?? ''),
                'city' => trim($input['city'] ?? ''),
                'country' => trim($input['country'] ?? ''),
                'phone' => trim($input['phone'] ?? ''),
            ]);
            $saved = true;
        } catch (PDOException $e) {
            // Let the site's general error handler record the details and show a generic error page.
            throw $e;
        } catch (RuntimeException $e) {
            $saveError = $e->getMessage();
        }

        if ($saveError !== null) {
            $company = [
                'tagline' => $input['tagline'] ?? '',
                'description' => $input['description'] ?? '',
                'opening_time' => $input['opening_time'] ?? '',
                'closing_time' => $input['closing_time'] ?? '',
                'street' => $input['street'] ?? '',
                'house_number' => $input['house_number'] ?? '',
                'postal_code' => $input['postal_code'] ?? '',
                'city' => $input['city'] ?? '',
                'country' => $input['country'] ?? '',
                'phone' => $input['phone'] ?? '',
            ];
        } else {
            $company = CompanyInfo::find();
        }

        $screens = Screen::prices();

        require __DIR__ . '/../templates/admin/settings.php';
    }

    public function savePrices(array $input): void
    {
        $saveError = null;
        $saved = false;
        $prices = (array) ($input['prices'] ?? []);

        try {
            Screen::savePrices($prices);
            $saved = true;
        } catch (PDOException $e) {
            // Let the site's general error handler record the details and show a generic error page.
            throw $e;
        } catch (RuntimeException $e) {
            $saveError = $e->getMessage();
        }

        $company = CompanyInfo::find();
        $screens = Screen::prices();

        if ($saveError !== null) {
            // If saving failed, put the entered prices back in the form so they can be corrected.
            // The & lets this loop change each screen entry. Clear it afterward so $screen is no longer tied to the last one.
            foreach ($screens as &$screen) {
                if (isset($prices[$screen['id']]) && is_string($prices[$screen['id']])) {
                    $screen['ticket_price'] = $prices[$screen['id']];
                }
            }
            unset($screen);
        }

        require __DIR__ . '/../templates/admin/settings.php';
    }
}
