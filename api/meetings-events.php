<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function envValue(string $key): string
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

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
if (!in_array($method, $allowedMethods, true)) {
    header('Allow: GET, POST, PUT, PATCH, DELETE');
    respond(405, ['error' => 'Método no permitido']);
}

$apiKey = envValue('MEETINGS_EVENTS_API_KEY');
$providedKey = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
$authorized = $apiKey !== '' && $providedKey !== '' && hash_equals($apiKey, $providedKey);

$storageDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage';
$storageFile = $storageDirectory . DIRECTORY_SEPARATOR . 'meetings-events.json';

if (!is_dir($storageDirectory) && !mkdir($storageDirectory, 0750, true) && !is_dir($storageDirectory)) {
    respond(500, ['error' => 'No se pudo preparar el almacenamiento']);
}

if (!file_exists($storageFile) && file_put_contents($storageFile, "[]\n", LOCK_EX) === false) {
    respond(500, ['error' => 'No se pudo crear el almacenamiento']);
}

function readRecords(string $storageFile): array
{
    $handle = fopen($storageFile, 'rb');
    if ($handle === false || !flock($handle, LOCK_SH)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        respond(500, ['error' => 'No se pudo leer el almacenamiento']);
    }

    $contents = stream_get_contents($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    $records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
    if (!is_array($records)) {
        respond(500, ['error' => 'El archivo de almacenamiento contiene JSON inválido']);
    }

    return array_values($records);
}

function categorizeMeetingImages(array $record): array
{
    $type = (string) ($record['type'] ?? '');
    foreach (['image', 'thumbnail'] as $field) {
        $image = $record[$field] ?? '';
        if (!is_string($image) || strpos($image, './images/') !== 0 || strpos(substr($image, 9), '/') !== false) {
            continue;
        }

        $name = substr($image, 9);
        if (preg_match('/^rec-event(?:-small)?[1-4]\.jpg$/', $name) === 1) {
            $record[$field] = './images/meet/' . $name;
        } elseif (preg_match('/^upce-[1-4]\.jpg$/', $name) === 1) {
            $directory = $type === 'reunion' ? 'reuniones' : 'meet';
            $record[$field] = './images/' . $directory . '/' . $name;
        }
    }

    return $record;
}

function validDateTime(?string $value): bool
{
    if ($value === null || $value === '') {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value);
    if ($date === false) {
        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);
    }
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
}

if ($method === 'GET') {
    $records = array_map('categorizeMeetingImages', readRecords($storageFile));
    $id = isset($_GET['id']) ? trim((string) $_GET['id']) : '';
    $type = isset($_GET['type']) ? trim((string) $_GET['type']) : '';

    if ($id !== '') {
        foreach ($records as $record) {
            if (($record['id'] ?? '') === $id) {
                $isPublicRecord = (($record['type'] ?? '') === 'evento' && ($record['status'] ?? '') === 'publicado')
                    || (($record['type'] ?? '') === 'reunion' && ($record['status'] ?? '') === 'confirmado');
                if (!$authorized && !$isPublicRecord) {
                    respond(404, ['error' => 'Registro no encontrado']);
                }
                respond(200, ['data' => $record]);
            }
        }
        respond(404, ['error' => 'Registro no encontrado']);
    }

    $filtered = array_values(array_filter($records, static function (array $record) use ($authorized, $type): bool {
        if (!$authorized) {
            $isPublicRecord = (($record['type'] ?? '') === 'evento' && ($record['status'] ?? '') === 'publicado')
                || (($record['type'] ?? '') === 'reunion' && ($record['status'] ?? '') === 'confirmado');
            if (!$isPublicRecord) {
                return false;
            }
        }
        if ($type !== '' && ($record['type'] ?? '') !== $type) {
            return false;
        }
        return true;
    }));

    usort($filtered, static function (array $a, array $b): int {
        return strcmp((string) ($a['start_at'] ?? ''), (string) ($b['start_at'] ?? ''));
    });

    $limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT, [
        'options' => ['default' => 100, 'min_range' => 1, 'max_range' => 500],
    ]);
    $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0],
    ]);
    if ($limit === false || $offset === false) {
        respond(422, ['error' => 'limit debe estar entre 1 y 500, y offset debe ser positivo']);
    }

    $data = array_slice($filtered, $offset, $limit);
    respond(200, [
        'data' => $data,
        'count' => count($data),
        'total' => count($filtered),
        'has_more' => ($offset + count($data)) < count($filtered),
    ]);
}

if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && $method !== 'POST' && !$authorized) {
    respond(401, ['error' => 'No autorizado']);
}

$payload = [];
if ($method !== 'DELETE') {
    $rawBody = file_get_contents('php://input');
    if ($rawBody === false || strlen($rawBody) > 12000) {
        respond(413, ['error' => 'La solicitud es demasiado grande']);
    }
    $payload = json_decode($rawBody, true);
    if (!is_array($payload)) {
        respond(400, ['error' => 'Datos inválidos']);
    }
}

if ($method === 'POST') {
    $type = trim((string) ($payload['type'] ?? ''));
    if (!in_array($type, ['reunion', 'evento'], true)) {
        respond(422, ['error' => 'El tipo debe ser reunion o evento']);
    }
    if ($type === 'evento' && !$authorized) {
        respond(401, ['error' => 'Se requiere autorización para crear eventos']);
    }
}

$handle = fopen($storageFile, 'c+');
if ($handle === false || !flock($handle, LOCK_EX)) {
    if (is_resource($handle)) {
        fclose($handle);
    }
    respond(500, ['error' => 'No se pudo acceder al almacenamiento']);
}

$contents = stream_get_contents($handle);
$records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
if (!is_array($records)) {
    flock($handle, LOCK_UN);
    fclose($handle);
    respond(500, ['error' => 'El archivo de almacenamiento contiene JSON inválido']);
}

if ($method === 'POST') {
    $title = trim((string) ($payload['title'] ?? ''));
    $description = trim((string) ($payload['description'] ?? ''));
    $startAt = trim((string) ($payload['start_at'] ?? ''));
    $endAt = trim((string) ($payload['end_at'] ?? ''));
    $location = trim((string) ($payload['location'] ?? ''));
    $organizer = trim((string) ($payload['organizer'] ?? ''));
    $contactName = trim((string) ($payload['contact_name'] ?? ''));
    $contactEmail = trim((string) ($payload['contact_email'] ?? ''));
    $contactPhone = trim((string) ($payload['contact_phone'] ?? ''));
    $image = trim((string) ($payload['image'] ?? ''));
    $thumbnail = trim((string) ($payload['thumbnail'] ?? ''));
    $photos = filter_var($payload['photos'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0, 'max_range' => 9999],
    ]);
    $videos = filter_var($payload['videos'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0, 'max_range' => 9999],
    ]);
    if ($photos === false || $videos === false) {
        respond(422, ['error' => 'Fotos y videos deben ser cantidades válidas']);
    }

    if ($title === '' || mb_strlen($title) > 160) {
        respond(422, ['error' => 'Escribe un título de máximo 160 caracteres']);
    }
    if ($description !== '' && mb_strlen($description) > 5000) {
        respond(422, ['error' => 'La descripción excede 5000 caracteres']);
    }
    if (!validDateTime($startAt)) {
        respond(422, ['error' => 'La fecha y hora de inicio no son válidas']);
    }
    if ($endAt !== '' && (!validDateTime($endAt) || strtotime($endAt) <= strtotime($startAt))) {
        respond(422, ['error' => 'La fecha de fin debe ser posterior a la de inicio']);
    }
    if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        respond(422, ['error' => 'El correo de contacto no es válido']);
    }
    if ($contactPhone !== '' && !preg_match('/^\+?[0-9\s-]{7,20}$/', $contactPhone)) {
        respond(422, ['error' => 'El teléfono de contacto no es válido']);
    }

    $type = trim((string) $payload['type']);
    $status = $type === 'reunion'
        ? (string) ($payload['status'] ?? 'pendiente')
        : (string) ($payload['status'] ?? 'borrador');
    $allowedStatuses = $type === 'reunion'
        ? ['pendiente', 'confirmado', 'cancelado']
        : ['borrador', 'publicado', 'cancelado'];
    if (!in_array($status, $allowedStatuses, true)) {
        respond(422, ['error' => 'Estado no válido']);
    }
    if ($type === 'reunion' && !$authorized) {
        $status = 'pendiente';
    }

    $record = [
        'id' => bin2hex(random_bytes(8)),
        'type' => $type,
        'title' => $title,
        'description' => $description,
        'start_at' => $startAt,
        'end_at' => $endAt,
        'location' => $location,
        'organizer' => $organizer,
        'contact_name' => $contactName,
        'contact_email' => $contactEmail,
        'contact_phone' => $contactPhone,
        'image' => $image,
        'thumbnail' => $thumbnail,
        'photos' => $photos,
        'videos' => $videos,
        'status' => $status,
        'created_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
        'updated_at' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
    ];
    $records[] = $record;
} elseif (in_array($method, ['PUT', 'PATCH'], true)) {
    $id = trim((string) ($payload['id'] ?? ($_GET['id'] ?? '')));
    if ($id === '') {
        respond(422, ['error' => 'El id es obligatorio']);
    }

    $recordIndex = null;
    foreach ($records as $index => $record) {
        if (($record['id'] ?? '') === $id) {
            $recordIndex = $index;
            break;
        }
    }
    if ($recordIndex === null) {
        respond(404, ['error' => 'Registro no encontrado']);
    }

    $record = $records[$recordIndex];
    $fields = ['type', 'title', 'description', 'start_at', 'end_at', 'location', 'organizer', 'contact_name', 'contact_email', 'contact_phone', 'image', 'thumbnail', 'photos', 'videos', 'status'];
    foreach ($fields as $field) {
        if (array_key_exists($field, $payload)) {
            $record[$field] = trim((string) $payload[$field]);
        }
    }
    $record['photos'] = filter_var($record['photos'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0, 'max_range' => 9999],
    ]);
    $record['videos'] = filter_var($record['videos'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['default' => 0, 'min_range' => 0, 'max_range' => 9999],
    ]);
    if ($record['photos'] === false || $record['videos'] === false) {
        respond(422, ['error' => 'Fotos y videos deben ser cantidades válidas']);
    }
    $record['updated_at'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

    if (!in_array((string) ($record['type'] ?? ''), ['reunion', 'evento'], true)) {
        respond(422, ['error' => 'El tipo debe ser reunion o evento']);
    }
    if ((string) ($record['title'] ?? '') === '' || mb_strlen((string) $record['title']) > 160) {
        respond(422, ['error' => 'Escribe un título de máximo 160 caracteres']);
    }
    if (!validDateTime((string) ($record['start_at'] ?? ''))) {
        respond(422, ['error' => 'La fecha y hora de inicio no son válidas']);
    }
    $endAt = (string) ($record['end_at'] ?? '');
    if ($endAt !== '' && (!validDateTime($endAt) || strtotime($endAt) <= strtotime((string) $record['start_at']))) {
        respond(422, ['error' => 'La fecha de fin debe ser posterior a la de inicio']);
    }
    if (($record['contact_email'] ?? '') !== '' && !filter_var($record['contact_email'], FILTER_VALIDATE_EMAIL)) {
        respond(422, ['error' => 'El correo de contacto no es válido']);
    }
    $allowedStatuses = $record['type'] === 'reunion'
        ? ['pendiente', 'confirmado', 'cancelado']
        : ['borrador', 'publicado', 'cancelado'];
    if (!in_array((string) ($record['status'] ?? ''), $allowedStatuses, true)) {
        respond(422, ['error' => 'Estado no válido']);
    }
    $records[$recordIndex] = $record;
} else {
    $id = trim((string) ($_GET['id'] ?? $payload['id'] ?? ''));
    if ($id === '') {
        respond(422, ['error' => 'El id es obligatorio']);
    }

    $recordIndex = null;
    foreach ($records as $index => $record) {
        if (($record['id'] ?? '') === $id) {
            $recordIndex = $index;
            break;
        }
    }
    if ($recordIndex === null) {
        respond(404, ['error' => 'Registro no encontrado']);
    }
    array_splice($records, $recordIndex, 1);
}

$json = json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
rewind($handle);
if ($json === false || !ftruncate($handle, 0) || fwrite($handle, $json . PHP_EOL) === false || !fflush($handle)) {
    flock($handle, LOCK_UN);
    fclose($handle);
    respond(500, ['error' => 'No se pudo guardar la información']);
}

flock($handle, LOCK_UN);
fclose($handle);

$message = $method === 'POST'
    ? (($payload['type'] ?? '') === 'reunion' ? 'Reunión registrada correctamente.' : 'Evento registrado correctamente.')
    : ($method === 'DELETE' ? 'Registro eliminado correctamente.' : 'Registro actualizado correctamente.');
$statusCode = $method === 'POST' ? 201 : 200;
respond($statusCode, [
    'success' => true,
    'message' => $message,
    'data' => $method === 'POST' ? $record : ($record ?? null),
]);
