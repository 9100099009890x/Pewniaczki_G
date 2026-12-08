<?php
declare(strict_types=1);

function db(): mysqli {
    static $db = null;
    if ($db instanceof mysqli) return $db;
    $file = __DIR__ . '/config.local.php';
    if (!is_file($file)) throw new RuntimeException('Baza nie jest skonfigurowana. Uruchom START_PEWNIACZKI.bat.');
    $cfg = require $file;
    $db = new mysqli($cfg['host'], $cfg['user'], $cfg['password'], $cfg['database'], $cfg['port']);
    $db->set_charset('utf8mb4');
    return $db;
}
function all_rows(mysqli_result $result): array { return $result->fetch_all(MYSQLI_ASSOC); }
function rows(string $sql, string $types = '', array $params = []): array {
    $stmt = db()->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $r = $stmt->get_result();
    $out = $r ? all_rows($r) : [];
    $stmt->close();
    return $out;
}
function run_sql(string $sql, string $types = '', array $params = []): int {
    $stmt = db()->prepare($sql);
    if ($types !== '') $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $id = (int)db()->insert_id;
    $stmt->close();
    return $id;
}
function one(string $sql, string $types = '', array $params = []): ?array {
    return rows($sql, $types, $params)[0] ?? null;
}
function json_response(int $status, array $payload): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function success(mixed $data = null, int $status = 200): never { json_response($status, ['ok'=>true,'data'=>$data]); }
function fail(int $status, string $message, string $code='ERROR'): never { json_response($status, ['ok'=>false,'error'=>['code'=>$code,'message'=>$message]]); }
function body_json(): array {
    if (!str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) fail(415, 'Wymagane Content-Type: application/json', 'MEDIA_TYPE');
    $raw = file_get_contents('php://input');
    if ($raw === false || strlen($raw) > 35000) fail(413, 'Zbyt duże żądanie');
    $data = json_decode($raw, true);
    if (!is_array($data) || array_is_list($data)) fail(400,'Niepoprawny format danych JSON','VALIDATION');
    return $data;
}
function string_field(array $data, string $key, int $max, bool $required=true): string {
    $v = $data[$key] ?? null;
    if (!is_string($v)) { if ($required) fail(400, "Pole $key jest wymagane",'VALIDATION'); return ''; }
    $v = trim($v);
    if (($required && $v === '') || mb_len($v) > $max) fail(400, "Niepoprawna wartość pola $key", 'VALIDATION');
    return $v;
}
function public_user(array $user): array {
    return ['id'=>(int)$user['id'],'username'=>$user['username'],'email'=>$user['email'],'role'=>$user['role'],'isActive'=>(bool)$user['is_active']];
}
function session_cookie(bool $clear=false, string $value=''): void {
    setcookie('pewniaczki_sid', $value, [
       'expires'=>$clear?time()-3600:time()+604800,
       'path'=>'/', 'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off',
       'httponly'=>true, 'samesite'=>'Strict'
    ]);
}
function new_session(int $userId): void {
    $token = bin2hex(random_bytes(32));
    run_sql('INSERT INTO sessions(user_id,token_hash,expires_at) VALUES (?, ?, DATE_ADD(NOW(),INTERVAL 7 DAY))','is',[$userId,hash('sha256',$token)]);
    session_cookie(false,$token);
}
function current_user(): ?array {
    $token = $_COOKIE['pewniaczki_sid'] ?? '';
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/',$token)) return null;
    $row = one('SELECT u.id,u.username,u.email,u.role,u.is_active FROM sessions s JOIN users u ON u.id=s.user_id WHERE s.token_hash=? AND s.expires_at > NOW() LIMIT 1','s',[hash('sha256',$token)]);
    return $row ?: null;
}
function auth(bool $admin=false): array {
    $user=current_user();
    if ($user===null) fail(401,'Zaloguj się, aby kontynuować','UNAUTHORIZED');
    if (!(bool)$user['is_active']) fail(403,'Konto zostało zablokowane','BLOCKED');
    if ($admin && $user['role']!=='ADMIN') fail(403,'Brak uprawnień administratora','FORBIDDEN');
    return $user;
}
function event_map(array $e): array {
    return ['id'=>(int)$e['id'], 'externalId'=>$e['external_id'], 'startAt'=>str_replace(' ','T',$e['starts_at']).'Z', 'status'=>$e['status'],'venue'=>$e['venue'],'source'=>$e['source'],
     'sport'=>['id'=>(int)$e['sport_id'],'name'=>$e['sport_name'],'slug'=>$e['sport_slug']],
     'league'=>['id'=>(int)$e['league_id'],'name'=>$e['league_name']],
     'homeTeam'=>['name'=>$e['home_team']], 'awayTeam'=>['name'=>$e['away_team']],
     'favorite'=>isset($e['favorite_id']) && $e['favorite_id']!==null ? ['id'=>(int)$e['favorite_id'],'note'=>$e['note']] : null];
}
function mb_len(string $s): int { return function_exists('mb_strlen')?mb_strlen($s):strlen($s); }
function mb_sub(string $s, int $max): string { return function_exists('mb_substr')?mb_substr($s,0,$max):substr($s,0,$max); }
