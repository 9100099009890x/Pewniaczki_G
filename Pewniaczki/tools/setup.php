<?php
declare(strict_types=1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
ini_set('display_errors','0');
$base = dirname(__DIR__);
$local = $base . '/private/config.local.php';
function out(string $s): void { echo $s . PHP_EOL; }
function escaped(mysqli $c, string $v): string { return "'".$c->real_escape_string($v)."'"; }
function upsert_id(mysqli $c, string $query, string $types, array $args): int {
 $s=$c->prepare($query);$s->bind_param($types,...$args);$s->execute();$id=(int)$c->insert_id;$s->close();return $id;
}
try {
 if (!extension_loaded('mysqli')) throw new RuntimeException('PHP w XAMPP nie ma aktywnego rozszerzenia mysqli.');
 if (!is_file($local)) {
   out('[1/5] Pierwsze uruchomienie: tworzenie bazy MySQL...');
   $rootPassword = getenv('MYSQL_ROOT_PASSWORD') ?: '';
   $root = @new mysqli('127.0.0.1','root',$rootPassword,'',3306);
   $root->set_charset('utf8mb4');
   $database = 'pewniaczki_school_v4';
   $user = 'pewniaczki_v4_app';
   $password = bin2hex(random_bytes(18));
   $root->query('CREATE DATABASE IF NOT EXISTS `pewniaczki_school_v4` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
   foreach (['localhost','127.0.0.1'] as $host) {
     $root->query('CREATE USER IF NOT EXISTS '.escaped($root,$user).'@'.escaped($root,$host).' IDENTIFIED BY '.escaped($root,$password));
     $root->query('ALTER USER '.escaped($root,$user).'@'.escaped($root,$host).' IDENTIFIED BY '.escaped($root,$password));
     $root->query('GRANT ALL PRIVILEGES ON `pewniaczki_school_v4`.* TO '.escaped($root,$user).'@'.escaped($root,$host));
   }
   $root->close();
   $cfg=['host'=>'127.0.0.1','port'=>3306,'database'=>$database,'user'=>$user,'password'=>$password];
   file_put_contents($local, "<?php\nreturn ".var_export($cfg,true).";\n",LOCK_EX);
   out('Baza utworzona: '.$database);
 } else { $cfg=require $local;out('[1/5] Konfiguracja bazy juz istnieje.'); }
 $db = new mysqli($cfg['host'],$cfg['user'],$cfg['password'],$cfg['database'],(int)$cfg['port']);
 $db->set_charset('utf8mb4');
 out('[2/5] Migracje bazy...');
 $db->query('CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(140) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
 foreach (glob($base.'/database/migrations/*.sql') as $file) {
   $name=basename($file);
   $s=$db->prepare('SELECT name FROM schema_migrations WHERE name=?');$s->bind_param('s',$name);$s->execute();$r=$s->get_result();$exists=$r->num_rows>0;$s->close();
   if ($exists) {out('  OK '.$name);continue;}
   $sql=file_get_contents($file);
   if ($sql===false) throw new RuntimeException('Nie mozna odczytac migracji '.$name);
   $db->multi_query($sql);
   do { $r=$db->store_result(); if ($r instanceof mysqli_result) $r->free(); } while ($db->more_results() && $db->next_result());
   if ($db->errno) throw new RuntimeException('Migracja '.$name.': '.$db->error);
   $s=$db->prepare('INSERT INTO schema_migrations(name) VALUES (?)');$s->bind_param('s',$name);$s->execute();$s->close();
   out('  Zastosowano '.$name);
 }
 out('[3/5] Dane testowe...');
 $sports=[];
 foreach ([['soccer','Piłka nożna'],['basketball','Koszykówka']] as [$slug,$title]) $sports[$slug]=upsert_id($db,'INSERT INTO sports(slug,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=VALUES(name)','ss',[$slug,$title]);
 $leagues=[];
 foreach ([['4328','Premier League','Anglia','soccer'],['4335','La Liga','Hiszpania','soccer'],['4387','NBA','USA','basketball']] as [$ext,$name,$country,$sport]) {
   $leagues[$ext]=upsert_id($db,'INSERT INTO leagues(external_id,name,country,sport_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),name=VALUES(name)','sssi',[$ext,$name,$country,$sports[$sport]]);
 }
 $matches=[
  ['Arsenal','Chelsea','4328','soccer',1,18,'Emirates Stadium'],
  ['Liverpool','Manchester City','4328','soccer',2,19,'Anfield'],
  ['Tottenham','Newcastle','4328','soccer',4,16,'Tottenham Stadium'],
  ['Real Madrid','FC Barcelona','4335','soccer',2,20,'Santiago Bernabéu'],
  ['Atlético Madryt','Sevilla','4335','soccer',5,19,'Metropolitano'],
  ['Valencia','Villarreal','4335','soccer',6,18,'Mestalla'],
  ['Boston Celtics','Los Angeles Lakers','4387','basketball',1,23,'TD Garden'],
  ['Golden State Warriors','Chicago Bulls','4387','basketball',3,22,'Chase Center'],
  ['Miami Heat','New York Knicks','4387','basketball',4,23,'Kaseya Center']
 ];
 foreach ($matches as $i=>$m) {
   [$home,$away,$league,$sport,$day,$hour,$venue]=$m;
   $sid=$sports[$sport];
   $homeId=upsert_id($db,'INSERT INTO teams(sport_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)','is',[$sid,$home]);
   $awayId=upsert_id($db,'INSERT INTO teams(sport_id,name) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)','is',[$sid,$away]);
   $external='demo-event-'.($i+1);
   $date=gmdate('Y-m-d',strtotime('+'.$day.' day')).' '.str_pad((string)$hour,2,'0',STR_PAD_LEFT).':00:00';
   $lid=$leagues[$league];
   $s=$db->prepare("INSERT INTO events(external_id,sport_id,league_id,home_team_id,away_team_id,starts_at,source,venue) VALUES (?,?,?,?,?,?,'demo',?) ON DUPLICATE KEY UPDATE id=id");
   $s->bind_param('siiiiss',$external,$sid,$lid,$homeId,$awayId,$date,$venue);$s->execute();$s->close();
 }
 out('[4/5] Konto administratora...');
 $exists=$db->query("SELECT id FROM users WHERE username='admin' LIMIT 1")->num_rows>0;
 if (!$exists) {
   $adminPassword='Adm-'.bin2hex(random_bytes(9)).'!';
   $hash=password_hash($adminPassword,PASSWORD_DEFAULT);
   $username='admin';$mail='admin@pewniaczki.local';$role='ADMIN';
   $s=$db->prepare('INSERT INTO users(username,email,password_hash,role) VALUES (?,?,?,?)');
   $s->bind_param('ssss',$username,$mail,$hash,$role);$s->execute();$s->close();
   $p=$base.'/private/ADMIN_PIERWSZE_LOGOWANIE.txt';
   file_put_contents($p,"PEWNIACZKI v4 - DANE ADMINISTRATORA\r\nLogin: admin\r\nHaslo: $adminPassword\r\n\r\nTen plik istnieje tylko lokalnie. Usun go po zapisaniu hasla.\r\n",LOCK_EX);
   out('ADMIN ZOSTAL UTWORZONY. Login i haslo sa w pliku private\\ADMIN_PIERWSZE_LOGOWANIE.txt');
 } else out('Konto admin juz istnieje (bez zmiany hasla).');
 $db->close();
 out('[5/5] GOTOWE - baza, tabele, wydarzenia i administrator.');
 exit(0);
} catch (Throwable $e) {
 fwrite(STDERR,"\nBLAD KONFIGURACJI: ".$e->getMessage()."\n");
 fwrite(STDERR,"Sprawdz czy MySQL jest uruchomiony w XAMPP (port 3306).\n");
 fwrite(STDERR,"Jesli root ma haslo, ustaw je jako zmienna MYSQL_ROOT_PASSWORD.\n");
 exit(1);
}
