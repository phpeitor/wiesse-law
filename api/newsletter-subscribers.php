<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'form-submissions.php';

serveFormSubmissions('NEWSLETTER_SUBSCRIBERS_API_KEY', 'newsletter-subscribers.json');
