<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (isset($_POST['log_error'])) {
    $err = json_decode($_POST['log_error'], true);
    $log = "[" . date('Y-m-d H:i:s') . "] Message: " . ($err['message'] ?? 'Unknown error') . " at " . ($err['filename'] ?? 'unknown') . ":" . ($err['lineno'] ?? '0') . ":" . ($err['colno'] ?? '0') . "\nStack: " . ($err['stack'] ?? '') . "\n\n";
    file_put_contents('js_errors.txt', $log, FILE_APPEND);
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false]);
}
?>
