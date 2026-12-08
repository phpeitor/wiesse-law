<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function staffRespond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function staffEnvValue(string $key): string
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

function staffReadRecords(string $storageFile): array
{
    $handle = fopen($storageFile, 'rb');
    if ($handle === false || !flock($handle, LOCK_SH)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        staffRespond(500, ['error' => 'No se pudo leer el almacenamiento del staff']);
    }

    $contents = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    $records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
    if (!is_array($records)) {
        staffRespond(500, ['error' => 'El archivo del staff contiene JSON inválido']);
    }

    return array_values(array_filter($records, 'is_array'));
}

function staffImageIsValid(string $image): bool
{
    if ($image === '') {
        return true;
    }

    $parts = parse_url($image);
    if (is_array($parts) && isset($parts['scheme'])) {
        return filter_var($image, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            && !empty($parts['host']);
    }

    if (substr($image, 0, 9) !== './images/' || strpos($image, '\\') !== false) {
        return false;
    }

    $path = substr($image, 9);
    if (preg_match('~^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)*$~D', $path) !== 1) {
        return false;
    }

    foreach (explode('/', $path) as $segment) {
        if ($segment === '.' || $segment === '..') {
            return false;
        }
    }

    return true;
}

function staffFields(array $payload, array $existing = []): array
{
    $fields = [
        'name' => 120,
        'role' => 120,
        'description' => 1000,
        'linkedin' => 500,
        'whatsapp' => 500,
        'email' => 254,
        'image' => 500,
    ];
    $record = [];

    foreach ($fields as $field => $maximum) {
        $value = array_key_exists($field, $payload)
            ? $payload[$field]
            : ($existing[$field] ?? '');
        if (!is_scalar($value)) {
            staffRespond(422, ['error' => 'El campo ' . $field . ' no es válido']);
        }
        $value = trim((string) $value);
        if (mb_strlen($value) > $maximum) {
            staffRespond(422, ['error' => 'El campo ' . $field . ' excede el máximo permitido']);
        }
        $record[$field] = $value;
    }

    $status = $payload['status'] ?? $existing['status'] ?? 'activo';
    if (!is_scalar($status)) {
        staffRespond(422, ['error' => 'El estado no es válido']);
    }
    $record['status'] = trim((string) $status);
    if (!in_array($record['status'], ['activo', 'inactivo'], true)) {
        staffRespond(422, ['error' => 'El estado debe ser activo o inactivo']);
    }

    $orderValue = $payload['sort_order'] ?? $existing['sort_order'] ?? 0;
    if (!is_scalar($orderValue)) {
        staffRespond(422, ['error' => 'El orden no es válido']);
    }
    $sortOrder = filter_var($orderValue, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 1000000],
    ]);
    if ($sortOrder === false) {
        staffRespond(422, ['error' => 'El orden debe ser un entero no negativo']);
    }
    $record['sort_order'] = $sortOrder;

    if ($record['name'] === '' || $record['role'] === '') {
        staffRespond(422, ['error' => 'Nombre y cargo son obligatorios']);
    }
    foreach (['linkedin', 'whatsapp'] as $field) {
        if ($record[$field] !== '') {
            $parts = parse_url($record[$field]);
            if (filter_var($record[$field], FILTER_VALIDATE_URL) === false
                || !is_array($parts)
                || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || empty($parts['host'])) {
                staffRespond(422, ['error' => 'El campo ' . $field . ' debe ser una URL HTTP o HTTPS']);
            }
        }
    }
    if ($record['email'] !== '' && filter_var($record['email'], FILTER_VALIDATE_EMAIL) === false) {
        staffRespond(422, ['error' => 'El correo no es válido']);
    }
    if (!staffImageIsValid($record['image'])) {
        staffRespond(422, ['error' => 'La imagen debe ser una ruta ./images/ o una URL HTTP o HTTPS']);
    }

    return array_merge($existing, $record);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
if (!in_array($method, $allowedMethods, true)) {
    header('Allow: GET, POST, PUT, PATCH, DELETE');
    staffRespond(405, ['error' => 'Método no permitido']);
}

$apiKey = staffEnvValue('STAFF_API_KEY');
$providedKey = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
$authorized = $apiKey !== '' && $providedKey !== '' && hash_equals($apiKey, $providedKey);
if ($method !== 'GET' && $apiKey === '') {
    staffRespond(503, ['error' => 'La clave STAFF_API_KEY no está configurada']);
}
if ($method !== 'GET' && !$authorized) {
    staffRespond(401, ['error' => 'No autorizado']);
}

$storageDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
$storageFile = $storageDirectory . DIRECTORY_SEPARATOR . 'staff.json';
if (!is_dir($storageDirectory) && !mkdir($storageDirectory, 0750, true) && !is_dir($storageDirectory)) {
    staffRespond(500, ['error' => 'No se pudo preparar el almacenamiento']);
}
if (!file_exists($storageFile) && file_put_contents($storageFile, "[]\n", LOCK_EX) === false) {
    staffRespond(500, ['error' => 'No se pudo crear el almacenamiento']);
}

if ($method === 'GET') {
    $records = staffReadRecords($storageFile);
    $idValue = $_GET['id'] ?? '';
    if (!is_string($idValue)) {
        staffRespond(422, ['error' => 'El id no es válido']);
    }
    $id = trim($idValue);
    if ($id !== '') {
        foreach ($records as $record) {
            if (($record['id'] ?? '') === $id && ($authorized || ($record['status'] ?? '') === 'activo')) {
                staffRespond(200, ['data' => $record]);
            }
        }
        staffRespond(404, ['error' => 'Miembro del staff no encontrado']);
    }

    $filtered = array_values(array_filter($records, static function (array $record) use ($authorized): bool {
        return $authorized || ($record['status'] ?? '') === 'activo';
    }));
    usort($filtered, static function (array $first, array $second): int {
        $order = (int) ($first['sort_order'] ?? 0) <=> (int) ($second['sort_order'] ?? 0);
        return $order !== 0 ? $order : strcasecmp((string) ($first['name'] ?? ''), (string) ($second['name'] ?? ''));
    });

    $limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT, [
        'options' => ['default' => 100, 'min_range' => 1, 'max_range' => 500],
    ]);
    $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0],
    ]);
    if ($limit === false || $offset === false) {
        staffRespond(422, ['error' => 'limit debe estar entre 1 y 500 y offset no puede ser negativo']);
    }

    $data = array_slice($filtered, $offset, $limit);
    staffRespond(200, [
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
        staffRespond(413, ['error' => 'La solicitud es demasiado grande']);
    }
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        staffRespond(400, ['error' => 'Datos JSON inválidos']);
    }
}

$handle = fopen($storageFile, 'c+');
if ($handle === false || !flock($handle, LOCK_EX)) {
    if (is_resource($handle)) {
        fclose($handle);
    }
    staffRespond(500, ['error' => 'No se pudo acceder al almacenamiento del staff']);
}

$contents = stream_get_contents($handle);
$records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
if (!is_array($records)) {
    flock($handle, LOCK_UN);
    fclose($handle);
    staffRespond(500, ['error' => 'El archivo del staff contiene JSON inválido']);
}
$records = array_values(array_filter($records, 'is_array'));

if ($method === 'POST') {
    $record = staffFields($payload);
    $record['id'] = 'staff-' . bin2hex(random_bytes(8));
    $now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
    $record['created_at'] = $now;
    $record['updated_at'] = $now;
    $records[] = $record;
    $statusCode = 201;
} else {
    $idValue = $_GET['id'] ?? $payload['id'] ?? '';
    if (!is_scalar($idValue)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        staffRespond(422, ['error' => 'El id no es válido']);
    }
    $id = trim((string) $idValue);
    if ($id === '') {
        flock($handle, LOCK_UN);
        fclose($handle);
        staffRespond(422, ['error' => 'El id es obligatorio']);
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
        staffRespond(404, ['error' => 'Miembro del staff no encontrado']);
    }

    if ($method === 'DELETE') {
        array_splice($records, $recordIndex, 1);
        $record = null;
    } else {
        $record = staffFields($payload, $records[$recordIndex]);
        $record['id'] = $id;
        $record['created_at'] = $records[$recordIndex]['created_at'] ?? (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
        $record['updated_at'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
        $records[$recordIndex] = $record;
    }
    $statusCode = 200;
}

$json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
rewind($handle);
if ($json === false || !ftruncate($handle, 0) || fwrite($handle, $json . PHP_EOL) === false || !fflush($handle)) {
    flock($handle, LOCK_UN);
    fclose($handle);
    staffRespond(500, ['error' => 'No se pudo guardar la información del staff']);
}

flock($handle, LOCK_UN);
fclose($handle);

staffRespond($statusCode, [
    'success' => true,
    'message' => $method === 'POST'
        ? 'Miembro del staff creado correctamente.'
        : ($method === 'DELETE' ? 'Miembro del staff eliminado correctamente.' : 'Miembro del staff actualizado correctamente.'),
    'data' => $record,
]);
