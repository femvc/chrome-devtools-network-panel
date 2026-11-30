<?php
const RANK_TOKEN_KEY = '123456'; // Replace this value before deployment.
const RANK_STORAGE_FILE = __DIR__ . '/rank_records.php';
const RANK_STORAGE_HEADER = "<?php die('ACCESS DENIED!');?>\n";

function rankRespond($statusCode, $payload)
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function rankRequirePost()
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        rankRespond(405, ['success' => false, 'error' => 'Method not allowed; use POST']);
    }
}

function rankReadPostData()
{
    $rawBody = file_get_contents('php://input');
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
            rankRespond(400, ['success' => false, 'error' => 'Request body must contain valid JSON']);
        }
        return $payload;
    }

    if ($_POST) return $_POST;
    if (trim($rawBody) === '') return [];
    $payload = json_decode($rawBody, true);
    if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
        rankRespond(400, ['success' => false, 'error' => 'Request body must contain valid JSON or form data']);
    }
    return $payload;
}

function rankRequireToken($payload)
{
    $token = $payload['token_key'] ?? ($_POST['token_key'] ?? null);
    if (!is_string($token) || !hash_equals(RANK_TOKEN_KEY, $token)) {
        rankRespond(403, ['success' => false, 'error' => 'Invalid token_key']);
    }
}

function rankDateTimeParameter($payload, $name)
{
    if (!array_key_exists($name, $payload)) {
        return null;
    }

    $value = $payload[$name];
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) {
        rankRespond(400, ['success' => false, 'error' => $name . ' must use YYYY-MM-DD HH:MM:SS format']);
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d H:i:s') !== $value) {
        rankRespond(400, ['success' => false, 'error' => $name . ' is not a valid date']);
    }
    return $date;
}

function rankRecordTimestamp($record)
{
    if (!isset($record['startedDateTime']) || !is_string($record['startedDateTime'])) {
        return null;
    }
    try {
        return (new DateTimeImmutable($record['startedDateTime']))->getTimestamp();
    } catch (Exception $error) {
        return null;
    }
}

function rankSaveAtTimestamp($record)
{
    if (!isset($record['saveAtDateTime']) || !is_string($record['saveAtDateTime'])) {
        return null;
    }

    $value = $record['saveAtDateTime'];
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d H:i:s') !== $value) {
        return null;
    }
    return $date->getTimestamp();
}

function rankReadRecords()
{
    if (!file_exists(RANK_STORAGE_FILE)) {
        return [];
    }

    $handle = @fopen(RANK_STORAGE_FILE, 'rb');
    if (!$handle) {
        rankRespond(500, ['success' => false, 'error' => 'Unable to read stored records']);
    }
    if (!flock($handle, LOCK_SH)) {
        fclose($handle);
        rankRespond(500, ['success' => false, 'error' => 'Unable to lock stored records']);
    }

    // Skip the PHP guard line; each following line is one JSON record.
    fgets($handle);
    $records = [];
    while (($line = fgets($handle)) !== false) {
        $line = trim($line);
        if ($line === '') continue;
        $record = json_decode($line, true);
        if (is_array($record)) $records[] = $record;
    }

    flock($handle, LOCK_UN);
    fclose($handle);
    return $records;
}

function rankAppendRecords($records)
{
    $handle = @fopen(RANK_STORAGE_FILE, 'c+b');
    if (!$handle) {
        rankRespond(500, ['success' => false, 'error' => 'Unable to open record storage']);
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        rankRespond(500, ['success' => false, 'error' => 'Unable to lock record storage']);
    }

    fseek($handle, 0, SEEK_END);
    if (ftell($handle) === 0 && fwrite($handle, RANK_STORAGE_HEADER) === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        rankRespond(500, ['success' => false, 'error' => 'Unable to initialize record storage']);
    }

    rewind($handle);
    fgets($handle);
    $retainedRecords = [];
    $existingRequestIds = [];
    $existingRecordCount = 0;
    $now = new DateTimeImmutable('now');
    $nowText = $now->format('Y-m-d H:i:s');
    $nowTimestamp = $now->getTimestamp();
    $cutoffTimestamp = $nowTimestamp - (48 * 60 * 60);
    while (($line = fgets($handle)) !== false) {
        $record = json_decode($line, true);
        if (!is_array($record)) continue;
        $existingRecordCount++;
        $timestamp = rankSaveAtTimestamp($record);
        if ($timestamp === null) {
            // Migrate records written before saveAtDateTime was introduced.
            $record['saveAtDateTime'] = $nowText;
            $timestamp = $nowTimestamp;
        }
        if ($timestamp < $cutoffTimestamp) continue;
        $retainedRecords[] = $record;
        if (isset($record['request_id']) && is_string($record['request_id'])) {
            $existingRequestIds[$record['request_id']] = true;
        }
    }

    $deletedCount = $existingRecordCount - count($retainedRecords);
    $savedCount = 0;
    $duplicateCount = 0;
    foreach ($records as $record) {
        $requestId = $record['request_id'];
        if (isset($existingRequestIds[$requestId])) {
            $duplicateCount++;
            continue;
        }
        // Ignore any client-provided saveAtDateTime; this value is authoritative server time.
        $record['saveAtDateTime'] = (new DateTimeImmutable('now'))->format('Y-m-d H:i:s');
        $existingRequestIds[$requestId] = true;
        $retainedRecords[] = $record;
        $savedCount++;
    }

    rewind($handle);
    if (!ftruncate($handle, 0) || fwrite($handle, RANK_STORAGE_HEADER) === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        rankRespond(500, ['success' => false, 'error' => 'Unable to rewrite record storage']);
    }
    foreach ($retainedRecords as $record) {
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG);
        if ($line === false || fwrite($handle, $line . "\n") === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            rankRespond(500, ['success' => false, 'error' => 'Unable to save all records']);
        }
    }

    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return [
        'savedCount' => $savedCount,
        'duplicateCount' => $duplicateCount,
        'deletedCount' => $deletedCount,
    ];
}
