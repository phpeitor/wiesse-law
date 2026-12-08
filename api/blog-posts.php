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

function blogListAssets(string $directory, string $prefix, array $extensions): array
{
    if (!is_dir($directory)) {
        blogRespond(500, ['error' => 'No se pudo cargar el catálogo de recursos']);
    }

    $assets = [];
    $directories = [$directory];
    while ($directories !== []) {
        $currentDirectory = array_pop($directories);
        $files = scandir($currentDirectory);
        if ($files === false) {
            blogRespond(500, ['error' => 'No se pudo leer el catálogo de recursos']);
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
            if (!is_file($path) || !in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), $extensions, true)) {
                continue;
            }

            $relativePath = substr($path, strlen($directory) + 1);
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
            if (preg_match('~^[A-Za-z0-9][A-Za-z0-9._/-]*$~D', $relativePath) !== 1) {
                continue;
            }

            $assets[] = [
                'path' => $prefix . $relativePath,
                'name' => $file,
            ];
        }
    }

    usort($assets, static fn(array $first, array $second): int => strcasecmp($first['name'], $second['name']));
    return $assets;
}

$assetsRequested = $_GET['assets'] ?? '';
if (is_string($assetsRequested) && $assetsRequested === '1') {
    $projectDirectory = dirname(__DIR__);
    $folder = $_GET['folder'] ?? '';
    $imageDirectory = $projectDirectory . DIRECTORY_SEPARATOR . 'images';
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
            'images' => blogListAssets(
                $imageDirectory,
                $imagePrefix,
                ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif']
            ),
            'videos' => blogListAssets(
                $projectDirectory . DIRECTORY_SEPARATOR . 'resources',
                './resources/',
                ['mp4', 'webm', 'ogv', 'mov']
            ),
        ],
    ]);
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
