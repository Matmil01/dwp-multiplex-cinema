<?php

// A model reads and saves one kind of site information. News handles article text, image paths, and publish dates.
class News
{
    public $id;
    public $title;
    public $body;
    public $image_path;
    public $published_at;

    public function __construct(array $row)
    {
        $this->id = (int) $row['id'];
        $this->title = $row['title'];
        $this->body = $row['body'];
        $this->image_path = $row['image_path'];
        $this->published_at = $row['published_at'];
    }

    // Show the publish date in a reader-friendly format, such as October 31, 2026.
    public function publishedLabel(): string
    {
        return date('F j, Y', strtotime($this->published_at));
    }

    // Get public articles, newest first.
    public static function all(): array
    {
        return Db::connection()->query(
            'SELECT * FROM visible_news ORDER BY published_at DESC'
        )->fetchAll();
    }

    // Find a published article for the public page. Future-dated or missing articles aren't returned.
    public static function find(int $id): ?News
    {
        $stmt = Db::connection()->prepare('SELECT * FROM visible_news WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        return $row ? new self($row) : null;
    }

    // Get all articles for the admin, including drafts and articles scheduled for later.
    public static function allForAdmin(): array
    {
        return Db::connection()->query(
            'SELECT * FROM news ORDER BY published_at DESC'
        )->fetchAll();
    }

    public static function findForAdmin(int $id): ?array
    {
        $stmt = Db::connection()->prepare('SELECT * FROM news WHERE id = ?');
        $stmt->execute([$id]);

        return $stmt->fetch() ?: null;
    }

    // Make a short preview from the article text without cutting a word in half.
    // The preview is 150 characters unless another length is requested.
    public static function excerpt(string $body, int $length = 150): string
    {
        $body = trim($body);
        // If the text already fits, return it unchanged.
        if (strlen($body) <= $length) {
            return $body;
        }

        // Cut at the length limit, then remove the unfinished word at the end if there is a space.
        $truncated = substr($body, 0, $length);
        $lastSpace = strrpos($truncated, ' ');
        if ($lastSpace !== false) {
            $truncated = substr($truncated, 0, $lastSpace);
        }

        return $truncated . '…';
    }

    // Save article details and the image path selected by the admin page.
    public static function save(array $input): int
    {
        $db = Db::connection();

        // If there is no article number, add a new article; otherwise update the existing one.
        if (empty($input['id'])) {
            $stmt = $db->prepare(
                'INSERT INTO news (title, body, image_path, published_at) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([
                $input['title'],
                $input['body'],
                $input['image_path'] ?: null,
                $input['published_at'],
            ]);

            return (int) $db->lastInsertId();
        }

        $db->prepare(
            'UPDATE news SET title = ?, body = ?, image_path = ?, published_at = ? WHERE id = ?'
        )->execute([
            $input['title'],
            $input['body'],
            $input['image_path'] ?: null,
            $input['published_at'],
            $input['id'],
        ]);

        return (int) $input['id'];
    }

    // Remove the article from saved news. The controller removes its image file separately.
    public static function delete(int $id): void
    {
        Db::connection()->prepare('DELETE FROM news WHERE id = ?')->execute([$id]);
    }
}
