<?php
require_once __DIR__ . '/rank_common.php';

rankRequirePost();
$payload = rankReadPostData();
rankRequireToken($payload);

$startDate = rankDateTimeParameter($payload, 'startTime');
$endDate = rankDateTimeParameter($payload, 'endTime');
if ($startDate && $endDate && $startDate > $endDate) {
    rankRespond(400, ['success' => false, 'error' => 'startTime must be earlier than or equal to endTime']);
}

$startTimestamp = $startDate ? $startDate->getTimestamp() : null;
$endTimestamp = $endDate ? $endDate->getTimestamp() : null;
$records = rankReadRecords();
if ($startTimestamp !== null || $endTimestamp !== null) {
    $records = array_values(array_filter($records, function ($record) use ($startTimestamp, $endTimestamp) {
        $timestamp = rankRecordTimestamp($record);
        if ($timestamp === null) return false;
        return ($startTimestamp === null || $timestamp >= $startTimestamp)
            && ($endTimestamp === null || $timestamp <= $endTimestamp);
    }));
}

rankRespond(200, [
    'success' => true,
    'result' => [
        'num_items' => count($records),
        'items' => array_values($records),
    ],
]);
