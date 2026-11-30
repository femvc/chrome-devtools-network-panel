<?php
require_once __DIR__ . '/rank_common.php';

rankRequirePost();
$payload = rankReadPostData();
rankRequireToken($payload);
unset($payload['token_key']);

if (isset($payload['record']) && is_array($payload['record'])) {
    $records = [$payload['record']];
} elseif (isset($payload['records']) && is_array($payload['records'])) {
    $records = $payload['records'];
} elseif (isset($payload['result']) && is_array($payload['result']) && isset($payload['result']['items']) && is_array($payload['result']['items'])) {
    $records = $payload['result']['items'];
} elseif (isset($payload['items']) && is_array($payload['items'])) {
    $records = $payload['items'];
} elseif (array_keys($payload) === range(0, count($payload) - 1)) {
    $records = $payload;
} else {
    $records = [$payload];
}

if (!$records) {
    rankRespond(400, ['success' => false, 'error' => 'At least one record is required']);
}

foreach ($records as $index => $record) {
    if (!is_array($record) || rankRecordTimestamp($record) === null) {
        rankRespond(400, [
            'success' => false,
            'error' => 'Each record must include a valid startedDateTime',
            'recordIndex' => $index,
        ]);
    }

    $recordRequestId = $record['request_id'] ?? null;
    if (!is_string($recordRequestId) || trim($recordRequestId) === '') {
        rankRespond(400, [
            'success' => false,
            'error' => count($records) === 1
                ? 'request_id must be provided as a non-empty string'
                : 'Each record in a batch must include a non-empty request_id string',
            'recordIndex' => $index,
        ]);
    }
    $record['request_id'] = trim($recordRequestId);
    $records[$index] = $record;
}

$saveResult = rankAppendRecords($records);
$savedCount = $saveResult['savedCount'];
rankRespond($savedCount > 0 ? 201 : 200, [
    'success' => true,
    'result' => [
        'num_items' => $savedCount,
        'duplicate_items' => $saveResult['duplicateCount'],
        'deleted_items' => $saveResult['deletedCount'],
    ],
]);
