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

function blogEnvValue(string $key): string
{
    $envPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($envPath)) {
        return '';
    }

    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        if (trim($name) === $key) {
            return trim($value, " \t\n\r\0\x0B\"");
        }
    }

    return '';
}

function blogReadRecords(string $storageFile): array
{
    $handle = fopen($storageFile, 'rb');
    if ($handle === false || !flock($handle, LOCK_SH)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        blogRespond(500, ['error' => 'No se pudo leer el almacenamiento del blog']);
    }

    $contents = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    $records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
    if (!is_array($records)) {
        blogRespond(500, ['error' => 'El archivo del blog contiene JSON inválido']);
    }

    return array_values(array_filter($records, 'is_array'));
}

function blogValidDate(string $value): bool
{
    foreach (['Y-m-d\TH:i', DateTimeInterface::ATOM] as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        if ($date === false) {
            continue;
        }
        $errors = DateTimeImmutable::getLastErrors();
        if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
            return true;
        }
    }
    return false;
}

function blogPostFields(array $payload, array $existing = []): array
{
    $fields = [
        'type' => ['article', 'video'],
        'category' => null,
        'category_class' => ['c1', 'c2', 'c3', 'c4'],
        'title' => null,
        'description' => null,
        'published_at' => null,
        'comments' => null,
        'video' => null,
        'image' => null,
        'author' => null,
        'author_image' => null,
        'status' => ['publicado', 'borrador'],
    ];
    $record = [];

    foreach ($fields as $field => $allowedValues) {
        $value = array_key_exists($field, $payload)
            ? $payload[$field]
            : ($existing[$field] ?? null);
        if ($value === null && $field === 'comments') {
            $value = 0;
        }
        if (!is_scalar($value)) {
            blogRespond(422, ['error' => 'El campo ' . $field . ' no es válido']);
        }
        $value = trim((string) $value);

        if (is_array($allowedValues) && !in_array($value, $allowedValues, true)) {
            blogRespond(422, ['error' => 'El campo ' . $field . ' no es válido']);
        }

        $maximum = [
            'category' => 80,
            'title' => 180,
            'description' => 5000,
            'video' => 500,
            'image' => 500,
            'author' => 120,
            'author_image' => 500,
        ][$field] ?? null;
        if ($maximum !== null && mb_strlen($value) > $maximum) {
            blogRespond(422, ['error' => 'El campo ' . $field . ' excede el máximo permitido']);
        }

        $record[$field] = $value;
    }

    if ($record['title'] === '' || $record['category'] === '' || $record['author'] === '') {
        blogRespond(422, ['error' => 'Título, categoría y autor son obligatorios']);
    }
    if (!blogValidDate($record['published_at'])) {
        blogRespond(422, ['error' => 'La fecha de publicación no es válida']);
    }

    $comments = filter_var($record['comments'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 1000000],
    ]);
    if ($comments === false) {
        blogRespond(422, ['error' => 'El número de comentarios no es válido']);
    }
    $record['comments'] = $comments;

    return array_merge($existing, $record);
}

function blogAssetFiles(string $directory, string $prefix, array $extensions): array
{
    if (!is_dir($directory) || !is_readable($directory)) {
        blogRespond(500, ['error' => 'No se pudo leer la carpeta ' . $prefix]);
    }

    $assets = [];
    $directories = [$directory];
    while ($directories !== []) {
        $currentDirectory = array_pop($directories);
        $files = scandir($currentDirectory);
        if ($files === false) {
            blogRespond(500, ['error' => 'No se pudo listar la carpeta ' . $prefix]);
        }

        foreach ($files as $file) {
            if ($file === '.' || $file === '..') {
                continue;
            }

            $path = $currentDirectory . DIRECTORY_SEPARATOR . $file;
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                $directories[] = $path;
                continue;
            }

            $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!is_file($path) || !in_array($extension, $extensions, true)) {
                continue;
            }

            $relativePath = substr($path, strlen($directory) + 1);
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
            $encodedPath = implode('/', array_map('rawurlencode', explode('/', $relativePath)));
            $assets[] = [
                'name' => $file,
                'path' => $prefix . $encodedPath,
            ];
        }
    }

    usort($assets, static function (array $first, array $second): int {
        return strnatcasecmp($first['name'], $second['name']);
    });

    return $assets;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
    header('Allow: GET, POST, PUT, PATCH, DELETE');
    blogRespond(405, ['error' => 'Método no permitido']);
}

$apiKey = blogEnvValue('BLOG_POSTS_API_KEY');
if ($apiKey === '') {
    $apiKey = blogEnvValue('MEETINGS_EVENTS_API_KEY');
}
$providedKey = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
$authorized = $apiKey !== '' && $providedKey !== '' && hash_equals($apiKey, $providedKey);
if ($method !== 'GET' && !$authorized) {
    blogRespond(401, ['error' => 'No autorizado']);
}

$storageDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
$storageFile = $storageDirectory . DIRECTORY_SEPARATOR . 'blog-posts.json';
if (!is_dir($storageDirectory) || !is_readable($storageFile)) {
    blogRespond(500, ['error' => 'No se pudo cargar el almacenamiento del blog']);
}

if ($method === 'GET') {
    if (isset($_GET['assets'])) {
        if ($_GET['assets'] !== '1') {
            blogRespond(422, ['error' => 'El parámetro assets no es válido']);
        }
        if (!$authorized) {
            blogRespond(401, ['error' => 'No autorizado']);
        }

        $siteDirectory = dirname(__DIR__);
        $folder = $_GET['folder'] ?? '';
        $imageDirectory = $siteDirectory . DIRECTORY_SEPARATOR . 'images';
        $imagePrefix = './images/';
        if ($folder !== '') {
            $allowedFolders = ['staff', 'blog', 'meet', 'reuniones'];
            if (!is_string($folder) || !in_array($folder, $allowedFolders, true)) {
                blogRespond(400, ['error' => 'La carpeta de imágenes no es válida']);
            }
            $imageDirectory .= DIRECTORY_SEPARATOR . $folder;
            $imagePrefix .= $folder . '/';
        }

        blogRespond(200, [
            'data' => [
                'images' => blogAssetFiles($imageDirectory, $imagePrefix, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif']),
                'videos' => blogAssetFiles($siteDirectory . DIRECTORY_SEPARATOR . 'resources', './resources/', ['mp4', 'webm', 'ogv', 'mov']),
            ],
        ]);
    }

    $records = blogReadRecords($storageFile);
    $id = trim((string) ($_GET['id'] ?? ''));
    if ($id !== '') {
        foreach ($records as $record) {
            if (($record['id'] ?? '') === $id && ($authorized || ($record['status'] ?? '') === 'publicado')) {
                blogRespond(200, ['data' => $record]);
            }
        }
        blogRespond(404, ['error' => 'Publicación no encontrada']);
    }

    $filtered = array_values(array_filter($records, static function (array $record) use ($authorized): bool {
        return $authorized || ($record['status'] ?? '') === 'publicado';
    }));
    usort($filtered, static function (array $first, array $second): int {
        return strcmp((string) ($second['published_at'] ?? ''), (string) ($first['published_at'] ?? ''));
    });

    $limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT, [
        'options' => ['default' => 100, 'min_range' => 1, 'max_range' => 500],
    ]);
    $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0],
    ]);
    if ($limit === false || $offset === false) {
        blogRespond(422, ['error' => 'limit debe estar entre 1 y 500 y offset no puede ser negativo']);
    }

    $data = array_slice($filtered, $offset, $limit);
    blogRespond(200, [
        'data' => $data,
        'count' => count($data),
        'total' => count($filtered),
        'has_more' => ($offset + count($data)) < count($filtered),
    ]);
}

$payload = [];
if ($method !== 'DELETE') {
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || strlen($rawBody) > 16000) {
        blogRespond(413, ['error' => 'La solicitud es demasiado grande']);
    }
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        blogRespond(400, ['error' => 'Datos JSON inválidos']);
    }
}

$handle = fopen($storageFile, 'c+');
if ($handle === false || !flock($handle, LOCK_EX)) {
    if (is_resource($handle)) {
        fclose($handle);
    }
    blogRespond(500, ['error' => 'No se pudo acceder al almacenamiento del blog']);
}

$contents = stream_get_contents($handle);
$records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
if (!is_array($records)) {
    flock($handle, LOCK_UN);
    fclose($handle);
    blogRespond(500, ['error' => 'El archivo del blog contiene JSON inválido']);
}
$records = array_values(array_filter($records, 'is_array'));

if ($method === 'POST') {
    $record = blogPostFields($payload);
    $record['id'] = 'blog-' . bin2hex(random_bytes(8));
    $records[] = $record;
    $statusCode = 201;
} else {
    $id = trim((string) ($_GET['id'] ?? $payload['id'] ?? ''));
    if ($id === '') {
        flock($handle, LOCK_UN);
        fclose($handle);
        blogRespond(422, ['error' => 'El id es obligatorio']);
    }

    $recordIndex = null;
    foreach ($records as $index => $storedRecord) {
        if (($storedRecord['id'] ?? '') === $id) {
            $recordIndex = $index;
            break;
        }
    }
    if ($recordIndex === null) {
        flock($handle, LOCK_UN);
        fclose($handle);
        blogRespond(404, ['error' => 'Publicación no encontrada']);
    }

    if ($method === 'DELETE') {
        array_splice($records, $recordIndex, 1);
        $record = null;
    } else {
        $record = blogPostFields($payload, $records[$recordIndex]);
        $record['id'] = $id;
        $records[$recordIndex] = $record;
    }
    $statusCode = 200;
}

$json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
rewind($handle);
if ($json === false || !ftruncate($handle, 0) || fwrite($handle, $json . PHP_EOL) === false || !fflush($handle)) {
    flock($handle, LOCK_UN);
    fclose($handle);
    blogRespond(500, ['error' => 'No se pudo guardar la información del blog']);
}

flock($handle, LOCK_UN);
fclose($handle);

blogRespond($statusCode, [
    'success' => true,
    'message' => $method === 'POST'
        ? 'Publicación creada correctamente.'
        : ($method === 'DELETE' ? 'Publicación eliminada correctamente.' : 'Publicación actualizada correctamente.'),
    'data' => $record,
]);
