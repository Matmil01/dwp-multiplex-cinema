<?php

// Composer downloads extra PHP code this project uses, like npm does for JavaScript.
// This loads PHPMailer and Stripe from the vendor/ folder.
require __DIR__ . '/../vendor/autoload.php';

// When the code uses one of our classes, find its file in these folders and load it.
spl_autoload_register(function (string $class): void {
    foreach (['controllers', 'models', 'classes', 'demo'] as $folder) {
        $file = __DIR__ . "/../$folder/$class.php";
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});
