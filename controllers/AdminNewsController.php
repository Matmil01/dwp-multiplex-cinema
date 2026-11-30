<?php

// Handles the admin news page: listing, adding, editing, and deleting articles and their images.
class AdminNewsController
{
    // Folder for uploaded images, and the path saved with each article so the website can display them.
    private const UPLOAD_DIR = __DIR__ . '/../public/assets/uploads/news';
    private const UPLOAD_URL_PREFIX = 'assets/uploads/news';
    private const IMAGE_MAX_BYTES = 2 * 1024 * 1024; // Maximum allowed image size: 2 MB.
    // Allowed image formats and the file endings used when saving them.
    private const IMAGE_ALLOWED_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function index(array $query): void
    {
        $this->showPage($query, null, null);
    }

    // $files contains information about files sent with the form. It is filled when the form allows uploads.
    public function handlePost(array $post, array $files, array $query): void
    {
        $action = $post['action'] ?? '';

        if ($action === 'save') {
            $this->save($post, $files);
        } elseif ($action === 'delete') {
            $this->delete((int) ($post['id'] ?? 0));
        } else {
            $this->index($query);
        }
    }

    // Check the submitted news details and stop at the first problem.
    private function validate(array $input): void
    {
        $title = trim($input['title'] ?? '');
        if ($title === '' || mb_strlen($title) > 100) {
            throw new RuntimeException('Title is required (max 100 characters).');
        }

        $body = trim($input['body'] ?? '');
        if ($body === '' || mb_strlen($body) > 20000) {
            throw new RuntimeException('Text is required (max 20000 characters).');
        }

        // Reject impossible dates like February 31, which PHP would otherwise roll into March.
        $date = DateTime::createFromFormat('Y-m-d', $input['published_at'] ?? '');
        if (!$date || $date->format('Y-m-d') !== $input['published_at']) {
            throw new RuntimeException('Publish date must be a valid date.');
        }

        if (($input['id'] ?? '') !== '' && !ctype_digit($input['id'])) {
            throw new RuntimeException('Invalid news id.');
        }
    }

    public function save(array $input, array $files): void
    {
        $postId = null;
        $currentImagePath = '';

        try {
            $this->validate($input);

            // Get the current image path from the saved article, not from a form value that could be changed.
            $postId = ($input['id'] ?? '') !== '' ? (int) $input['id'] : null;
            $existing = $postId !== null ? News::findForAdmin($postId) : null;
            if ($postId !== null && !$existing) {
                throw new RuntimeException('News post not found.');
            }
            $currentImagePath = $existing['image_path'] ?? '';
            // If no image was selected, keep the image already saved with the article.
            $imagePath = $this->handleImageUpload($files['image'] ?? ['error' => UPLOAD_ERR_NO_FILE], $currentImagePath);

            // Keep the old image until the article is saved successfully, in case saving fails.
            News::save([
                'id' => $postId,
                'title' => trim($input['title'] ?? ''),
                'body' => trim($input['body'] ?? ''),
                'image_path' => $imagePath,
                'published_at' => $input['published_at'] ?? '',
            ]);

            // The article now uses the new image, so remove the old one.
            if ($imagePath !== $currentImagePath) {
                $this->deleteImageIfManaged($currentImagePath);
            }
            header('Location: /admin/news?saved=' . urlencode(trim($input['title'] ?? '')));
            exit;
        } catch (PDOException $e) {
            // Let the site's general error handler record the details and show a generic error page.
            throw $e;
        } catch (RuntimeException $e) {
            $saveError = $e->getMessage();
        }

        // If saving failed, put the submitted text and date back in the form so they can be corrected.
        $editor = [
            'id' => $postId,
            'title' => $input['title'] ?? '',
            'body' => $input['body'] ?? '',
            // The form can't restore a selected file, so keep showing the image already saved.
            'image_path' => $currentImagePath,
            'published_at' => $input['published_at'] ?? '',
        ];

        $this->showPage([], $saveError, $editor);
    }

    public function delete(int $id): void
    {
        // Get the article's image path before deleting it so the image can be removed afterward.
        $existing = News::findForAdmin($id);
        News::delete($id);
        if ($existing) {
            $this->deleteImageIfManaged($existing['image_path']);
        }
        header('Location: /admin/news?deleted=1');
        exit;
    }

    // Fill the editor, load the article list, and prepare any message for the admin page.
    private function showPage(array $query, ?string $saveError, ?array $editor): void
    {
        if ($editor === null && isset($query['edit_id'])) {
            $post = News::findForAdmin((int) $query['edit_id']);
            if ($post) {
                $editor = [
                    'id' => $post['id'],
                    'title' => $post['title'],
                    'body' => $post['body'],
                    'image_path' => $post['image_path'],
                    'published_at' => date('Y-m-d', strtotime($post['published_at'])),
                ];
            }
        }

        if ($editor === null) {
            $editor = [
                'id' => null,
                'title' => '',
                'body' => '',
                'image_path' => '',
                // Start with today's date so the article is published today unless a later date is chosen.
                'published_at' => date('Y-m-d'),
            ];
        }

        $posts = News::allForAdmin();

        if ($saveError) {
            $snackbarType = 'error';
            $snackbarMessage = 'Save failed: ' . $saveError;
        } elseif (isset($query['saved'])) {
            $snackbarType = 'success';
            $snackbarMessage = $query['saved'] . ' saved.';
        } elseif (isset($query['deleted'])) {
            $snackbarType = 'success';
            $snackbarMessage = 'News post deleted.';
        }

        require __DIR__ . '/../templates/admin/news.php';
    }

    // Keep the current image if none was chosen. Check the file itself, give it a new name, and return its saved path.
    private function handleImageUpload(array $file, string $currentPath): string
    {
        // PHP reports whether no file was chosen, the file was too large, or another upload problem occurred.
        if ($file['error'] === UPLOAD_ERR_NO_FILE) {
            return $currentPath;
        }

        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException('Image is too large (max 2MB).');
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Image upload failed.');
        }

        if ($file['size'] > self::IMAGE_MAX_BYTES) {
            throw new RuntimeException('Image is too large (max 2MB).');
        }

        // Check the file's contents to confirm its type. Don't trust the name or type provided by the browser.
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = finfo_file($finfo, $file['tmp_name']);

        if (!isset(self::IMAGE_ALLOWED_TYPES[$mime])) {
            throw new RuntimeException('Image must be a JPEG, PNG, or WEBP.');
        }

        // Create the folders needed for saved images if they don't already exist.
        if (!is_dir(self::UPLOAD_DIR)) {
            mkdir(self::UPLOAD_DIR, 0755, true);
        }

        // Give the image a random name instead of trusting the uploader's filename. Use the ending that
        // matches its actual type, then move it into our upload folder.
        $filename = bin2hex(random_bytes(16)) . '.' . self::IMAGE_ALLOWED_TYPES[$mime];
        if (!move_uploaded_file($file['tmp_name'], self::UPLOAD_DIR . '/' . $filename)) {
            throw new RuntimeException('Could not save the uploaded image.');
        }

        return self::UPLOAD_URL_PREFIX . '/' . $filename;
    }

    // Delete an image only if its path points inside this site's news-image folder.
    private function deleteImageIfManaged(?string $imagePath): void
    {
        if ($imagePath && str_starts_with($imagePath, self::UPLOAD_URL_PREFIX . '/')) {
            $fullPath = __DIR__ . '/../public/' . $imagePath;
            if (is_file($fullPath)) {
                unlink($fullPath);
            }
        }
    }
}
