<?php
declare(strict_types=1);
// Only this endpoint is public. No configuration, token or password hash is shipped.
ini_set('display_errors', '0');
require_once __DIR__ . '/admin-core.php';

// One-time provisioning of ONE hash-pinned private bundle. No read, overwrite or arbitrary paths.
if (($_GET['action'] ?? '') === 'setup-tariffs') {
    $key = $_SERVER['HTTP_X_JKS_SETUP_KEY'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ($_SERVER['HTTP_HOST'] ?? '') !== 'jks.ooo'
        || !in_array($_SERVER['HTTPS'] ?? '', ['on','1'], true)
        || isset($_SERVER['HTTP_ORIGIN']) || time() > 1798731312
        || ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/gzip'
        || !is_string($key) || strlen($key) !== 64
        || !hash_equals('6587ab065c9b1f3f6b57b2fae53a140162039b52be69c8686c365673416a8b8c', hash('sha256', $key))) {
        JksAdminApi::reply(403, ['error'=>'denied']); exit;
    }
    $compressed = file_get_contents('php://input', false, null, 0, 518427);
    if (!$compressed || !hash_equals('54b249c526679cb27f5b1b210082e2bb6a2e5efc0f97d1fc81dbdf32816341d9', hash('sha256', $compressed))) {
        JksAdminApi::reply(422, ['error'=>'unexpected_bundle']); exit;
    }
    $bytes = gzdecode($compressed, 4000000);
    if (!$bytes || !hash_equals('b01a4563ee708563622518f231bce881bb11688dcb5418c81b3821151c47b659', hash('sha256', $bytes))) {
        JksAdminApi::reply(422, ['error'=>'integrity']); exit;
    }
    $directory = dirname(__DIR__, 2) . '/.jks-admin';
    $target = $directory . '/tariffs-2027.json';
    if (!is_file($directory . '/config.php') || is_link($directory) || is_link($target) || file_exists($target)) {
        JksAdminApi::reply(409, ['error'=>'not_empty']); exit;
    }
    umask(0077);
    $out = @fopen($target, 'xb');
    if (!$out) { JksAdminApi::reply(503, ['error'=>'not_created']); exit; }
    $size = fwrite($out, $bytes);
    fclose($out);
    clearstatcache(true, $target);
    if ($size !== strlen($bytes) || (fileperms($target) & 0777) !== 0600 || hash_file('sha256', $target) !== 'b01a4563ee708563622518f231bce881bb11688dcb5418c81b3821151c47b659') {
        @unlink($target);
        JksAdminApi::reply(503, ['error'=>'not_installed']); exit;
    }
    JksAdminApi::reply(201, ['sha256'=>hash_file('sha256', $target),'size'=>$size,'private'=>true]);exit;
}

try {
    $api = new JksAdminApi(dirname(__DIR__, 2) . '/.jks-admin/config.php');
    JksAdminApi::reply(200, $api->dispatch());
} catch (JksApiError $error) {
    JksAdminApi::reply($error->status, ['error' => $error->errorCode, 'message' => $error->getMessage()]);
} catch (Throwable $error) {
    // Do not return config paths, stack traces, GitHub responses or credentials.
    JksAdminApi::reply(503, ['error' => 'service_unavailable', 'message' => 'Сервис админки временно недоступен. Обратитесь к администратору сайта.']);
}
