<?php
// LalBox shared server backend
// Upload this file beside app-hub.html on a PHP-enabled hosting account.
session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$DATA_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$UPLOAD_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'uploads';
$DATA_FILE = $DATA_DIR . DIRECTORY_SEPARATOR . 'db.json';
$APP_DIR = $UPLOAD_DIR . DIRECTORY_SEPARATOR . 'apps';
$VIDEO_DIR = $UPLOAD_DIR . DIRECTORY_SEPARATOR . 'videos';
$LOGO_DIR = $UPLOAD_DIR . DIRECTORY_SEPARATOR . 'logos';

function ensure_dirs() {
    global $DATA_DIR, $UPLOAD_DIR, $APP_DIR, $VIDEO_DIR, $LOGO_DIR, $DATA_FILE;
    foreach ([$DATA_DIR, $UPLOAD_DIR, $APP_DIR, $VIDEO_DIR, $LOGO_DIR] as $dir) {
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
    }
    if (!file_exists($DATA_FILE)) {
        $initial = [
            'admin_password_hash' => password_hash('hamim8292', PASSWORD_DEFAULT),
            'apps' => [],
            'videos' => [],
            'settings' => [
                'telegram' => 'https://t.me/+ILNSo74VxUE3ODM9',
                'whatsapp' => '01352508146',
                'themeColor' => '#d92535',
                'autoColors' => true,
                'siteLogo' => ''
            ]
        ];
        @file_put_contents($DATA_FILE, json_encode($initial, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
function read_db() {
    global $DATA_FILE;
    ensure_dirs();
    $raw = @file_get_contents($DATA_FILE);
    $db = json_decode($raw ?: '', true);
    if (!is_array($db)) $db = [];
    $db += ['apps'=>[], 'videos'=>[], 'settings'=>[]];
    return $db;
}
function write_db($db) {
    global $DATA_FILE;
    return @file_put_contents($DATA_FILE, json_encode($db, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}
function json_out($data, $status=200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
function body_json() {
    $raw = file_get_contents('php://input');
    $v = json_decode($raw ?: '{}', true);
    return is_array($v) ? $v : [];
}
function require_admin() {
    if (empty($_SESSION['lalbox_admin'])) json_out(['ok'=>false,'error'=>'Admin login required.'], 401);
}
function public_state($db) {
    return ['ok'=>true,'apps'=>$db['apps'],'videos'=>$db['videos'],'settings'=>$db['settings'],'isAdmin'=>!empty($_SESSION['lalbox_admin'])];
}
function clean_name($name) {
    $name = basename($name ?: 'file');
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
    return trim($name, '._-') ?: 'file';
}
function save_upload($field, $dir, $allowedExts) {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return '';
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) json_out(['ok'=>false,'error'=>'Upload failed for '.$field.'.'], 400);
    $name = clean_name($f['name']);
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) json_out(['ok'=>false,'error'=>'Invalid file type for '.$field.'.'], 400);
    if (!is_uploaded_file($f['tmp_name'])) json_out(['ok'=>false,'error'=>'Invalid uploaded file.'], 400);
    $stored = bin2hex(random_bytes(12)).'_'.$name;
    $dest = $dir . DIRECTORY_SEPARATOR . $stored;
    if (!move_uploaded_file($f['tmp_name'], $dest)) json_out(['ok'=>false,'error'=>'Could not save uploaded file. Check hosting write permission.'], 500);
    $folder = basename($dir);
    return 'uploads/'.$folder.'/'.$stored;
}
function delete_relative_file($url) {
    if (!$url || strpos($url, 'uploads/') !== 0) return;
    $path = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $url);
    if (is_file($path)) @unlink($path);
}
function normalize_url($v) {
    $v = trim((string)$v);
    return $v;
}

ensure_dirs();
$action = $_GET['action'] ?? 'state';
$db = read_db();

if ($action === 'state') json_out(public_state($db));

if ($action === 'login') {
    $input = body_json();
    $password = (string)($input['password'] ?? '');
    if (password_verify($password, $db['admin_password_hash'] ?? '')) {
        session_regenerate_id(true);
        $_SESSION['lalbox_admin'] = true;
        json_out(public_state($db));
    }
    json_out(['ok'=>false,'error'=>'Incorrect password.'], 401);
}
if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    json_out(['ok'=>true]);
}
if ($action === 'download') {
    $id = (string)($_GET['id'] ?? '');
    foreach ($db['apps'] as &$app) {
        if ((string)$app['id'] !== $id) continue;
        $target = $app['fileUrl'] ?: ($app['downloadUrl'] ?? '');
        if (!$target) json_out(['ok'=>false,'error'=>'No APK is available for this app.'], 404);
        $app['downloadCount'] = (int)($app['downloadCount'] ?? 0) + 1;
        write_db($db);
        if (strpos($target, 'uploads/') === 0) {
            $path = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target);
            if (!is_file($path)) json_out(['ok'=>false,'error'=>'The APK file is missing from the server.'], 404);
            header('Content-Type: application/vnd.android.package-archive');
            header('Content-Disposition: attachment; filename="'.basename($path).'"');
            header('Content-Length: '.filesize($path));
            readfile($path);
            exit;
        }
        header('Location: '.$target, true, 302); exit;
    }
    json_out(['ok'=>false,'error'=>'App not found.'], 404);
}

require_admin();

if ($action === 'app_save') {
    global $APP_DIR, $LOGO_DIR;
    $id = trim((string)($_POST['id'] ?? ''));
    $index = -1;
    if ($id !== '') foreach ($db['apps'] as $i=>$x) if ((string)$x['id'] === $id) {$index=$i;break;}
    $old = $index >= 0 ? $db['apps'][$index] : [];
    if ($id === '') $id = 'app_'.bin2hex(random_bytes(6));
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') json_out(['ok'=>false,'error'=>'App name is required.'], 400);
    $fileUrl = $old['fileUrl'] ?? ($old['downloadUrl'] ?? '');
    if (!empty($_FILES['apk']) && $_FILES['apk']['error'] !== UPLOAD_ERR_NO_FILE) {
        if (!empty($old['fileUrl'])) delete_relative_file($old['fileUrl']);
        $fileUrl = save_upload('apk', $APP_DIR, ['apk']);
    }
    $iconUrl = trim((string)($_POST['iconUrl'] ?? ''));
    if (!empty($_FILES['logoFile']) && $_FILES['logoFile']['error'] !== UPLOAD_ERR_NO_FILE) {
        if (!empty($old['iconUrl']) && strpos($old['iconUrl'], 'uploads/') === 0) delete_relative_file($old['iconUrl']);
        $iconUrl = save_upload('logoFile', $LOGO_DIR, ['jpg','jpeg','png','webp','gif']);
    } elseif ($iconUrl === '') $iconUrl = $old['iconUrl'] ?? '';
    $item = [
        'id'=>$id,
        'name'=>$name,
        'category'=>trim((string)($_POST['category'] ?? 'Other')) ?: 'Other',
        'version'=>trim((string)($_POST['version'] ?? '1.0.0')),
        'size'=>trim((string)($_POST['size'] ?? '')),
        'description'=>trim((string)($_POST['description'] ?? '')),
        'password'=>trim((string)($_POST['password'] ?? '')),
        'appVideoUrl'=>normalize_url($_POST['appVideoUrl'] ?? ''),
        'downloadCount'=>(int)($old['downloadCount'] ?? 0),
        'icon'=>'A',
        'iconUrl'=>$iconUrl,
        'downloadUrl'=>$fileUrl,
        'fileUrl'=>$fileUrl,
        'updatedAt'=>date('c')
    ];
    if ($index >= 0) $db['apps'][$index]=$item; else array_unshift($db['apps'],$item);
    if (!write_db($db)) json_out(['ok'=>false,'error'=>'Could not save app data. Check data folder write permission.'], 500);
    json_out(['ok'=>true,'apps'=>$db['apps']]);
}
if ($action === 'app_delete') {
    $input=body_json(); $id=(string)($input['id']??'');
    foreach($db['apps'] as $a) if((string)$a['id']===$id){if(!empty($a['fileUrl']))delete_relative_file($a['fileUrl']);if(!empty($a['iconUrl']))delete_relative_file($a['iconUrl']);}
    $db['apps']=array_values(array_filter($db['apps'],fn($a)=>(string)$a['id']!==$id));
    write_db($db); json_out(['ok'=>true,'apps'=>$db['apps']]);
}
if ($action === 'video_save') {
    global $VIDEO_DIR;
    $id=trim((string)($_POST['id']??''));$index=-1;if($id!=='')foreach($db['videos'] as $i=>$x)if((string)$x['id']===$id){$index=$i;break;}
    $old=$index>=0?$db['videos'][$index]:[];if($id==='')$id='vid_'.bin2hex(random_bytes(6));
    $fileUrl=$old['fileUrl']??'';
    if(!empty($_FILES['file'])&&$_FILES['file']['error']!==UPLOAD_ERR_NO_FILE){if($fileUrl)delete_relative_file($fileUrl);$fileUrl=save_upload('file',$VIDEO_DIR,['mp4','webm','mov','m4v','avi']);}
    $v=['id'=>$id,'title'=>trim((string)($_POST['title']??'')),'description'=>trim((string)($_POST['description']??'')),'videoUrl'=>normalize_url($_POST['videoUrl']??''),'posterUrl'=>normalize_url($_POST['posterUrl']??''),'fileUrl'=>$fileUrl,'updatedAt'=>date('c')];
    if($v['title']==='')json_out(['ok'=>false,'error'=>'Video title is required.'],400);if($index>=0)$db['videos'][$index]=$v;else array_unshift($db['videos'],$v);write_db($db);json_out(['ok'=>true,'videos'=>$db['videos']]);
}
if ($action === 'video_delete') {
    $input=body_json();$id=(string)($input['id']??'');foreach($db['videos'] as $v)if((string)$v['id']===$id&& !empty($v['fileUrl']))delete_relative_file($v['fileUrl']);$db['videos']=array_values(array_filter($db['videos'],fn($v)=>(string)$v['id']!==$id));write_db($db);json_out(['ok'=>true,'videos'=>$db['videos']]);
}
if ($action === 'settings_save') {
    global $LOGO_DIR;
    $s=$db['settings'];$logo=$s['siteLogo']??'';
    if(!empty($_FILES['siteLogoFile'])&&$_FILES['siteLogoFile']['error']!==UPLOAD_ERR_NO_FILE){if($logo)delete_relative_file($logo);$logo=save_upload('siteLogoFile',$LOGO_DIR,['jpg','jpeg','png','webp','gif']);}
    $s['siteLogo']=$logo;$s['telegram']=normalize_url($_POST['tg']??$s['telegram']);$s['whatsapp']=trim((string)($_POST['wa']??$s['whatsapp']));$s['themeColor']=preg_match('/^#[0-9a-fA-F]{6}$/',(string)($_POST['themeColor']??''))?$_POST['themeColor']:$s['themeColor'];$s['autoColors']=isset($_POST['autoColors']);
    $pass=trim((string)($_POST['pass']??''));if($pass!=='')$db['admin_password_hash']=password_hash($pass,PASSWORD_DEFAULT);$db['settings']=$s;write_db($db);json_out(['ok'=>true,'settings'=>$s]);
}
json_out(['ok'=>false,'error'=>'Unknown action.'],400);
