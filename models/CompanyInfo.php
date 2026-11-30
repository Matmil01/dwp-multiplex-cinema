<?php

// A model reads and saves one kind of site information. CompanyInfo handles the cinema's details and opening hours.
class CompanyInfo
{
    // There is only one company-details record, so get that single record.
    public static function find(): array
    {
        return Db::connection()->query('SELECT * FROM company_info WHERE id = 1')->fetch();
    }

    // Refuse new hours if a future showing would fall outside them, so the schedule and published hours agree.
    // For example, closing at 22:00 is not allowed if a showing is scheduled for 23:00 tomorrow.
    public static function save(array $input): void
    {
        $db = Db::connection();

        // Compare only the clock time, not the date. For example, "2026-11-01 23:00:00" becomes "23:00:00".
        // Find future showings that start before opening or at/after closing.
        $stmt = $db->prepare(
            'SELECT m.title, s.show_datetime
             FROM showings s
             JOIN movies m ON m.id = s.movie_id
             WHERE s.show_datetime >= NOW()
               AND (TIME(s.show_datetime) < ? OR TIME(s.show_datetime) >= ?)
             ORDER BY s.show_datetime'
        );
        $stmt->execute([$input['opening_time'], $input['closing_time']]);
        $conflicts = $stmt->fetchAll();

        // If any showings conflict, list them in the error message so the admin knows what needs changing.
        if ($conflicts) {
            $list = implode(', ', array_map(
                fn($row) => "{$row['title']} (" . date('M j, H:i', strtotime($row['show_datetime'])) . ')',
                $conflicts
            ));
            throw new RuntimeException("These upcoming showings fall outside the new hours: $list");
        }

        // If every future showing fits the new hours, save the updated company details.
        $db->prepare(
            'UPDATE company_info SET tagline = ?, description = ?, opening_time = ?, closing_time = ?, street = ?, house_number = ?, postal_code = ?, city = ?, country = ?, phone = ? WHERE id = 1'
        )->execute([
            $input['tagline'],
            $input['description'],
            $input['opening_time'],
            $input['closing_time'],
            $input['street'],
            $input['house_number'],
            $input['postal_code'],
            $input['city'],
            $input['country'],
            $input['phone'],
        ]);
    }
}
