<?php

$apiKey = $argv[1] ?? '';
$secret = $argv[2] ?? '';
$bodyFile = $argv[3] ?? '';

if (! $apiKey || ! $secret || ! $bodyFile) {
    fwrite(STDERR, "Usage: php sign_request.php <api_key> <secret> <body_file>\n");
    exit(1);
}

$body = file_get_contents($bodyFile);
$timestamp = (string) time();
$signature = hash_hmac('sha256', $timestamp . '.' . $body, $secret);

echo "X-API-Key: {$apiKey}\n";
echo "X-Timestamp: {$timestamp}\n";
echo "X-Signature: {$signature}\n";
echo "---BODY---\n{$body}\n";
