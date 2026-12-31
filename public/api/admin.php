<?php
declare(strict_types=1);
// Only this endpoint is public. No configuration, token or password hash is shipped.
ini_set('display_errors', '0');
require_once __DIR__ . '/admin-core.php';

// One-time provisioning of ONE hash-pinned private bundle. No read, overwrite or arbitrary paths.
if (($_GET['action'] ?? '') === 'setup-median') {
    $key = $_SERVER['HTTP_X_JKS_SETUP_KEY'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || ($_SERVER['HTTP_HOST'] ?? '') !== 'jks.ooo'
        || !in_array($_SERVER['HTTPS'] ?? '', ['on','1'], true)
        || isset($_SERVER['HTTP_ORIGIN']) || time() > 1798735021
        || ($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/gzip'
        || !is_string($key) || strlen($key) !== 64
        || !hash_equals('02dc6bc1ddb7028c0968599b33c760a0344c56db008e48051fc4d81bce0280cf', hash('sha256', $key))) {
        JksAdminApi::reply(403, ['error'=>'denied']); exit;
    }
    $compressed = file_get_contents('php://input', false, null, 0, 612874);
    if (!$compressed || !hash_equals('7b8304e6de473bf9c277c61d1175eb49b22f2148594d43fff0e385f9feac5656', hash('sha256', $compressed))) {
        JksAdminApi::reply(422, ['error'=>'unexpected_bundle']); exit;
    }
    $bytes = gzdecode($compressed, 4000000);
    if (!$bytes || !hash_equals('7dcc52b2a7df1d01a1b7809f33c375070028b79f1c7557f71984834686b97b69', hash('sha256', $bytes))) {
        JksAdminApi::reply(422, ['error'=>'integrity']); exit;
    }
    $directory = dirname(__DIR__, 2) . '/.jks-admin';
    $target = $directory . '/tariffs-2027-median.json';
    if (!is_file($directory . '/config.php') || is_link($directory) || is_link($target) || file_exists($target)) {
        JksAdminApi::reply(409, ['error'=>'not_empty']); exit;
    }
    umask(0077);
    $out = @fopen($target, 'xb');
    if (!$out) { JksAdminApi::reply(503, ['error'=>'not_created']); exit; }
    $size = fwrite($out, $bytes);
    fclose($out);
    clearstatcache(true, $target);
    if ($size !== strlen($bytes) || (fileperms($target) & 0777) !== 0600 || hash_file('sha256', $target) !== '7dcc52b2a7df1d01a1b7809f33c375070028b79f1c7557f71984834686b97b69') {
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
