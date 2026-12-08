<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/common.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$checks=0;
try {
  $db=db();
  echo "[OK] Polaczenie z MySQL\n";$checks++;
  $tables=['schema_migrations','sports','leagues','teams','events','users','sessions','favorites','sync_logs'];
  foreach($tables as $table){
      $res=$db->query("SHOW TABLES LIKE '".$db->real_escape_string($table)."'");
      if($res->num_rows!==1)throw new RuntimeException('Brak tabeli: '.$table);
  }
  echo "[OK] Struktura 9 tabel (w tym migracje)\n";$checks++;
  $eventCount=(int)$db->query('SELECT COUNT(*) FROM events')->fetch_row()[0];
  if($eventCount<9)throw new RuntimeException('Brak przykladowych wydarzen');
  echo "[OK] Wydarzenia: $eventCount\n";$checks++;
  $admin=$db->query("SELECT username,role,password_hash FROM users WHERE username='admin' LIMIT 1")->fetch_assoc();
  if(!$admin||$admin['role']!=='ADMIN'||!password_get_info($admin['password_hash'])['algo'])throw new RuntimeException('Niepoprawne konto admin');
  echo "[OK] Konto administratora i hashowane haslo\n";$checks++;
  $health=@file_get_contents('http://127.0.0.1:8088/api/health',false,stream_context_create(['http'=>['timeout'=>3,'ignore_errors'=>true]]));
  if($health!==false&&str_contains($health,'"ok":true')) {echo "[OK] REST API /api/health\n";$checks++;}
  else echo "[INFO] Serwer WWW nie odpowiada: uruchom START_PEWNIACZKI.bat, aby przetestowac HTTP.\n";
  echo "\nSUKCES: $checks testow OK.\n";
  exit(0);
}catch(Throwable $e){fwrite(STDERR,'BLAD TESTU: '.$e->getMessage()."\n");exit(1);}
