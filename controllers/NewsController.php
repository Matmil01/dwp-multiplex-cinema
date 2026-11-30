<?php

// Shows the public news list and individual article pages.
class NewsController
{
    public function index(): void
    {
        // Get the articles for the news list, newest first.
        $articles = News::all();

        require __DIR__ . '/../templates/news.php';
    }

    public function show(int $id): void
    {
        // Find this article. It won't be returned if it is unpublished or doesn't exist.
        $article = News::find($id);

        if (!$article) {
            http_response_code(404);
            $title = 'Article not found';
            $message = 'That article does not exist or is not published yet.';
            require __DIR__ . '/../templates/error.php';
            return;
        }

        require __DIR__ . '/../templates/news-article.php';
    }
}
