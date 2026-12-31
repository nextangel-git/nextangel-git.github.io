<?php
declare(strict_types=1);
// Only this endpoint is public. No configuration, token or password hash is shipped.
ini_set('display_errors', '0');
require_once __DIR__ . '/admin-core.php';

// One-time provisioning of ONE hash-pinned private bundle. No read, overwrite or arbitrary paths.
if (($_GET['action'] ?? '') === 'setup-compare') {
    $key = $_SERVER['HTTP_X_JKS_SETUP_KEY'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ($_SERVER['HTTP_HOST'] ?? '') !== 'jks.ooo'
        || !in_array($_SERVER['HTTPS'] ?? '', ['on','1'], true)
        || isset($_SERVER['HTTP_ORIGIN']) || time() > 1798733896
        || ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/gzip'
        || !is_string($key) || strlen($key) !== 64
        || !hash_equals('51e57df5f6938fd02bbc3e2189ee3686ce790232c107b1a06d5cd72494438c31', hash('sha256', $key))) {
        JksAdminApi::reply(403, ['error'=>'denied']); exit;
    }
    $compressed = file_get_contents('php://input', false, null, 0, 603115);
    if (!$compressed || !hash_equals('b30146457eee85399cb13c68b329049934c3840e62591e1a8c160cc3d4943e3a', hash('sha256', $compressed))) {
        JksAdminApi::reply(422, ['error'=>'unexpected_bundle']); exit;
    }
    $bytes = gzdecode($compressed, 4000000);
    if (!$bytes || !hash_equals('e7ecdda593940c4e536cacc9cf879ca8f172a0579100ca6bd28b0bbe4d3f24ad', hash('sha256', $bytes))) {
        JksAdminApi::reply(422, ['error'=>'integrity']); exit;
    }
    $directory = dirname(__DIR__, 2) . '/.jks-admin';
    $target = $directory . '/tariffs-2027-compare.json';
    if (!is_file($directory . '/config.php') || is_link($directory) || is_link($target) || file_exists($target)) {
        JksAdminApi::reply(409, ['error'=>'not_empty']); exit;
    }
    umask(0077);
    $out = @fopen($target, 'xb');
    if (!$out) { JksAdminApi::reply(503, ['error'=>'not_created']); exit; }
    $size = fwrite($out, $bytes);
    fclose($out);
    clearstatcache(true, $target);
    if ($size !== strlen($bytes) || (fileperms($target) & 0777) !== 0600 || hash_file('sha256', $target) !== 'e7ecdda593940c4e536cacc9cf879ca8f172a0579100ca6bd28b0bbe4d3f24ad') {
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
