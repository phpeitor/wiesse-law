<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function blogRespond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$storageFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'blog-posts.json';

if (!is_readable($storageFile)) {
    blogRespond(500, ['error' => 'No se pudo cargar el blog']);
}

$contents = file_get_contents($storageFile);
$records = json_decode($contents === false ? '' : $contents, true);
if (!is_array($records)) {
    blogRespond(500, ['error' => 'El archivo del blog contiene JSON inválido']);
}

$published = array_values(array_filter($records, static function (array $record): bool {
    return ($record['status'] ?? '') === 'publicado';
}));

usort($published, static function (array $a, array $b): int {
    return strcmp((string) ($b['published_at'] ?? ''), (string) ($a['published_at'] ?? ''));
});

$limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT, [
    'options' => ['default' => 100, 'min_range' => 1, 'max_range' => 500],
]);
if ($limit === false) {
    blogRespond(422, ['error' => 'limit debe estar entre 1 y 500']);
}

$data = array_slice($published, 0, $limit);
blogRespond(200, [
    'data' => $data,
    'count' => count($data),
    'total' => count($published),
]);
