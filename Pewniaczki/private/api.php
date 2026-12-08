<?php
declare(strict_types=1);
require_once __DIR__.'/common.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
header('X-Content-Type-Options: nosniff');
$path=parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH)?:'/';
$method=strtoupper($_SERVER['REQUEST_METHOD']??'GET');
try {
 db();
 if ($path==='/api/health' && $method==='GET') success(['service'=>'pewniaczki-v4','db'=>'connected','timestamp'=>gmdate('c')]);
 if ($path==='/api/auth/register' && $method==='POST') {
   $d=body_json();
   $username=strtolower(string_field($d,'username',30));
   $email=strtolower(string_field($d,'email',190));
   $pass=string_field($d,'password',72);
   if (!preg_match('/^[a-z0-9_-]{3,30}$/',$username) || $username==='admin') fail(400,'Login: 3–30 znaków, małe litery, cyfry, _ lub -','VALIDATION');
   if (!filter_var($email,FILTER_VALIDATE_EMAIL)) fail(400,'Niepoprawny adres e-mail','VALIDATION');
   if (strlen($pass)<10) fail(400,'Hasło musi mieć minimum 10 znaków','VALIDATION');
   if (one('SELECT id FROM users WHERE username=? OR email=? LIMIT 1','ss',[$username,$email])) fail(409,'Login lub e-mail jest już zajęty','DUPLICATE');
   $hash=password_hash($pass,PASSWORD_DEFAULT);
   $id=run_sql('INSERT INTO users(username,email,password_hash) VALUES (?,?,?)','sss',[$username,$email,$hash]);
   new_session($id);
   success(['id'=>$id,'username'=>$username,'email'=>$email,'role'=>'USER','isActive'=>true],201);
 }
 if ($path==='/api/auth/login' && $method==='POST') {
   $d=body_json();
   $login=strtolower(string_field($d,'login',190));
   $password=string_field($d,'password',120);
   $user=one('SELECT * FROM users WHERE username=? OR email=? LIMIT 1','ss',[$login,$login]);
   if (!$user || !password_verify($password,$user['password_hash'])) fail(401,'Nieprawidłowy login lub hasło','INVALID_CREDENTIALS');
   if (!(bool)$user['is_active']) fail(403,'Konto jest zablokowane','BLOCKED');
   new_session((int)$user['id']);
   success(public_user($user));
 }
 if ($path==='/api/auth/logout' && $method==='POST') {
   $token=$_COOKIE['pewniaczki_sid']??'';
   if (is_string($token) && preg_match('/^[a-f0-9]{64}$/',$token)) run_sql('DELETE FROM sessions WHERE token_hash=?','s',[hash('sha256',$token)]);
   session_cookie(true);success(['loggedOut'=>true]);
 }
 if ($path==='/api/auth/me' && $method==='GET') success(public_user(auth()));
 $user=auth();
 if ($path==='/api/sports' && $method==='GET') success(rows('SELECT id,name,slug FROM sports ORDER BY name'));
 if ($path==='/api/leagues' && $method==='GET') success(rows('SELECT l.id,l.name,l.country,l.sport_id AS sportId,s.name AS sportName FROM leagues l JOIN sports s ON s.id=l.sport_id ORDER BY l.name'));
 if ($path==='/api/events' && $method==='GET') {
   $search=trim((string)($_GET['search']??''));if (strlen($search)>100) fail(400,'Za długa fraza wyszukiwania','VALIDATION');
   $leagueId=(int)($_GET['leagueId']??0);$sportId=(int)($_GET['sportId']??0);$only=($_GET['onlyUpcoming']??'0')==='1';
   $sql='SELECT e.*,s.name sport_name,s.slug sport_slug,l.name league_name,h.name home_team,a.name away_team,f.id favorite_id,f.note FROM events e JOIN sports s ON s.id=e.sport_id JOIN leagues l ON l.id=e.league_id JOIN teams h ON h.id=e.home_team_id JOIN teams a ON a.id=e.away_team_id LEFT JOIN favorites f ON f.event_id=e.id AND f.user_id=? WHERE 1=1';
   $args=[(int)$user['id']];$types='i';
   if ($leagueId>0) {$sql.=' AND e.league_id=?';$types.='i';$args[]=$leagueId;}
   if ($sportId>0) {$sql.=' AND e.sport_id=?';$types.='i';$args[]=$sportId;}
   if ($only) $sql.=' AND e.starts_at>=UTC_TIMESTAMP()';
   if ($search!=='') {$sql.=' AND (h.name LIKE ? OR a.name LIKE ? OR l.name LIKE ?)';$v='%'.$search.'%';$types.='sss';array_push($args,$v,$v,$v);}
   $sql.=' ORDER BY e.starts_at ASC LIMIT 100';
   $records=rows($sql,$types,$args);
   success(array_map('event_map',$records));
 }
 if ($path==='/api/favorites' && $method==='GET') {
   $list=rows('SELECT f.id,f.event_id AS eventId,f.note,f.created_at AS createdAt,e.external_id, h.name homeTeam,a.name awayTeam,l.name league FROM favorites f JOIN events e ON e.id=f.event_id JOIN teams h ON h.id=e.home_team_id JOIN teams a ON a.id=e.away_team_id JOIN leagues l ON l.id=e.league_id WHERE f.user_id=? ORDER BY f.created_at DESC','i',[(int)$user['id']]);
   success($list);
 }
 if ($path==='/api/favorites' && $method==='POST') {
   $d=body_json();$eventId=filter_var($d['eventId']??null,FILTER_VALIDATE_INT);
   if (!$eventId || $eventId<1) fail(400,'Podaj poprawne eventId','VALIDATION');
   if (!one('SELECT id FROM events WHERE id=?','i',[$eventId])) fail(404,'Nie ma takiego wydarzenia','NOT_FOUND');
   $id=run_sql('INSERT INTO favorites(user_id,event_id) VALUES (?,?)','ii',[(int)$user['id'],$eventId]);
   success(['id'=>$id,'eventId'=>$eventId,'note'=>null],201);
 }
 if (preg_match('~^/api/favorites/(\d+)$~',$path,$m) && in_array($method,['PUT','DELETE'],true)) {
   $id=(int)$m[1];
   $exists=one('SELECT id FROM favorites WHERE id=? AND user_id=?','ii',[$id,(int)$user['id']]);
   if (!$exists) fail(404,'Nie znaleziono zapisanego wydarzenia','NOT_FOUND');
   if ($method==='DELETE') { run_sql('DELETE FROM favorites WHERE id=? AND user_id=?','ii',[$id,(int)$user['id']]);success(['deleted'=>true]); }
   $d=body_json();$note=$d['note']??null;
   if (!is_null($note) && (!is_string($note) || mb_len($note)>250)) fail(400,'Notatka może mieć maksymalnie 250 znaków','VALIDATION');
   run_sql('UPDATE favorites SET note=? WHERE id=? AND user_id=?','sii',[$note,$id,(int)$user['id']]);success(['id'=>$id,'note'=>$note]);
 }
 if ($path==='/api/demo' && $method==='GET') {
   $eventId=filter_var($_GET['eventId']??null,FILTER_VALIDATE_INT);
   if (!$eventId || $eventId<1 || !one('SELECT id FROM events WHERE id=?','i',[$eventId])) fail(404,'Nie znaleziono wydarzenia','NOT_FOUND');
   $sources=['Próbka A','Próbka B','Próbka C','Próbka D','Próbka E'];
   $matrix=[];
   foreach ($sources as $i=>$label) {
      $a=42+((($eventId*17+$i*13)%48));$b=30+((($eventId*11+$i*19)%52));$c=30+((($eventId*23+$i*7)%48));
      $matrix[]=['source'=>$label,'values'=>[$a,$b,$c]];
   }
   success(['source'=>'SYNTHETIC','label'=>'Dane demonstracyjne, nie są kursami ani ofertami zakładów','rows'=>$matrix]);
 }
 if (str_starts_with($path,'/api/admin/')) {
   auth(true);
   if ($path==='/api/admin/users' && $method==='GET') {
      success(rows('SELECT u.id,u.username,u.email,u.role,u.is_active AS isActive,u.created_at AS createdAt,(SELECT COUNT(*) FROM favorites f WHERE f.user_id=u.id) AS favoritesCount FROM users u ORDER BY u.created_at DESC'));
   }
   if (preg_match('~^/api/admin/users/(\d+)/status$~',$path,$m) && $method==='PATCH') {
      $target=(int)$m[1];$d=body_json();
      if (!array_key_exists('isActive',$d) || !is_bool($d['isActive'])) fail(400,'Wymagany parametr isActive','VALIDATION');
      if ($target===(int)$user['id']) fail(400,'Nie możesz zablokować własnego konta','SELF_CHANGE');
      $other=one('SELECT id,role FROM users WHERE id=?','i',[$target]);
      if (!$other) fail(404,'Nie znaleziono użytkownika','NOT_FOUND');
      if ($other['role']==='ADMIN') fail(403,'Nie można blokować administratora','FORBIDDEN');
      run_sql('UPDATE users SET is_active=? WHERE id=?','ii',[$d['isActive']?1:0,$target]);
      if (!$d['isActive']) run_sql('DELETE FROM sessions WHERE user_id=?','i',[$target]);
      success(['id'=>$target,'isActive'=>$d['isActive']]);
   }
   if ($path==='/api/admin/logs' && $method==='GET') success(rows('SELECT sl.*,l.name AS league FROM sync_logs sl JOIN leagues l ON l.id=sl.league_id ORDER BY sl.created_at DESC LIMIT 30'));
   if ($path==='/api/admin/sync' && $method==='POST') {
      $d=body_json();$lid=filter_var($d['leagueId']??null,FILTER_VALIDATE_INT);
      if (!$lid || $lid<1) fail(400,'Niepoprawna liga','VALIDATION');
      $league=one('SELECT * FROM leagues WHERE id=?','i',[$lid]);if (!$league) fail(404,'Liga nie istnieje','NOT_FOUND');
      $url='https://www.thesportsdb.com/api/v1/json/3/eventsnextleague.php?id='.rawurlencode($league['external_id']);
      $context=stream_context_create(['http'=>['timeout'=>7,'ignore_errors'=>true,'header'=>"User-Agent: Pewniaczki-School/4.0\r\n"]]);
      $json=@file_get_contents($url,false,$context);
      if ($json===false) fail(503,'Zewnętrzne API jest niedostępne. Dane testowe pozostają w bazie.','API_UNAVAILABLE');
      $parsed=json_decode($json,true);if (!is_array($parsed) || !array_key_exists('events',$parsed)) fail(502,'Nieprawidłowa odpowiedź dostawcy danych','API_INVALID');
      $incoming=is_array($parsed['events'])?$parsed['events']:[];$imported=0;$skipped=0;
      foreach (array_slice($incoming,0,50) as $item) {
         if (!is_array($item) || empty($item['idEvent']) || empty($item['strHomeTeam']) || empty($item['strAwayTeam']) || empty($item['dateEvent'])) {$skipped++;continue;}
         $home=mb_sub((string)$item['strHomeTeam'],150);$away=mb_sub((string)$item['strAwayTeam'],150);
         $iso=(string)$item['dateEvent'].' '.(!empty($item['strTime'])?substr((string)$item['strTime'],0,8):'12:00:00');
         $timestamp=strtotime($iso.' UTC');if ($timestamp===false) {$skipped++;continue;}
         $sid=(int)$league['sport_id'];
         $homeId=run_sql('INSERT INTO teams(sport_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)','is',[$sid,$home]);
         $awayId=run_sql('INSERT INTO teams(sport_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)','is',[$sid,$away]);
         $ext='sportsdb-'.mb_sub((string)$item['idEvent'],70);$date=gmdate('Y-m-d H:i:s',$timestamp);
         run_sql('INSERT INTO events(external_id,sport_id,league_id,home_team_id,away_team_id,starts_at,source) VALUES (?,?,?,?,?,? ,\'thesportsdb\') ON DUPLICATE KEY UPDATE starts_at=VALUES(starts_at)','siiiis',[$ext,$sid,$lid,$homeId,$awayId,$date]);$imported++;
      }
      run_sql('INSERT INTO sync_logs(league_id,status,received,imported,skipped) VALUES (?,\'ok\',?,?,?)','iiii',[$lid,count($incoming),$imported,$skipped]);
      success(['received'=>count($incoming),'imported'=>$imported,'skipped'=>$skipped]);
   }
 }
 fail(404,'Nieznany endpoint','NOT_FOUND');
} catch (mysqli_sql_exception $e) {
 error_log('Pewniaczki SQL: '.$e->getMessage());
 if ((int)$e->getCode()===1062) fail(409,'Taki wpis już istnieje','DUPLICATE');
 fail(500,'Błąd zapisu lub odczytu bazy MySQL. Sprawdź działanie XAMPP.','DATABASE_ERROR');
} catch (Throwable $e) {
 error_log('Pewniaczki API: '.$e->getMessage());
 fail(500,'Wewnętrzny błąd serwera','SERVER_ERROR');
}
