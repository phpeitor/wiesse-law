<?php
declare(strict_types=1);

function formSubmissionsRespond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function formSubmissionsEnvValue(string $key): string
{
    $envPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env';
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

function formSubmissionsParseDate(?string $value): ?DateTimeImmutable
{
    if ($value === null || $value === '') {
        return null;
    }

    try {
        $date = new DateTimeImmutable($value);
    } catch (Exception $exception) {
        return null;
    }

    $errors = DateTimeImmutable::getLastErrors();
    return $errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)
        ? null
        : $date;
}

function serveFormSubmissions(string $apiKeyName, string $storageFileName): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET');
        formSubmissionsRespond(405, ['error' => 'Método no permitido']);
    }

    $apiKey = formSubmissionsEnvValue($apiKeyName);
    if ($apiKey === '') {
        formSubmissionsRespond(503, ['error' => 'La API no está configurada']);
    }

    $providedKey = (string) ($_SERVER['HTTP_X_API_KEY'] ?? '');
    if ($providedKey === '' || !hash_equals($apiKey, $providedKey)) {
        formSubmissionsRespond(401, ['error' => 'No autorizado']);
    }

    if ((isset($_GET['since']) && !is_string($_GET['since'])) || (isset($_GET['until']) && !is_string($_GET['until']))) {
        formSubmissionsRespond(422, ['error' => 'since y until deben ser fechas válidas']);
    }

    $since = formSubmissionsParseDate(isset($_GET['since']) ? $_GET['since'] : null);
    $until = formSubmissionsParseDate(isset($_GET['until']) ? $_GET['until'] : null);
    if ((isset($_GET['since']) && $since === null) || (isset($_GET['until']) && $until === null)) {
        formSubmissionsRespond(422, ['error' => 'since y until deben ser fechas válidas']);
    }
    if ($since !== null && $until !== null && $since > $until) {
        formSubmissionsRespond(422, ['error' => 'since no puede ser posterior a until']);
    }

    $limit = filter_var($_GET['limit'] ?? 100, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1, 'max_range' => 500],
    ]);
    $offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0],
    ]);
    if ($limit === false || $offset === false) {
        formSubmissionsRespond(422, ['error' => 'limit debe estar entre 1 y 500, y offset debe ser positivo']);
    }

    $storagePath = dirname(__DIR__, 2)
        . DIRECTORY_SEPARATOR . 'storage'
        . DIRECTORY_SEPARATOR . $storageFileName;
    if (!file_exists($storagePath)) {
        $records = [];
    } else {
        $handle = fopen($storagePath, 'rb');
        if ($handle === false || !flock($handle, LOCK_SH)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            formSubmissionsRespond(500, ['error' => 'No se pudo leer el almacenamiento']);
        }

        $contents = stream_get_contents($handle);
        flock($handle, LOCK_UN);
        fclose($handle);

        $records = json_decode($contents === false || trim($contents) === '' ? '[]' : $contents, true);
        if (!is_array($records)) {
            formSubmissionsRespond(500, ['error' => 'El almacenamiento no contiene JSON válido']);
        }
    }

    $filteredRecords = array_values(array_filter($records, static function ($record) use ($since, $until): bool {
        if (!is_array($record) || ($since === null && $until === null)) {
            return is_array($record);
        }

        $createdAt = formSubmissionsParseDate(isset($record['created_at']) ? (string) $record['created_at'] : null);
        return $createdAt !== null
            && ($since === null || $createdAt >= $since)
            && ($until === null || $createdAt <= $until);
    }));

    $total = count($filteredRecords);
    $data = array_slice($filteredRecords, $offset, $limit);
    formSubmissionsRespond(200, [
        'data' => $data,
        'count' => count($data),
        'total' => $total,
        'has_more' => ($offset + count($data)) < $total,
    ]);
}
