<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/common.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
  $db=db();
  $root=dirname(__DIR__);
  $dir=$root.'/backup'; if (!is_dir($dir)) mkdir($dir,0700,true);
  $file=$dir.'/Pewniaczki_backup_'.date('Ymd_His').'.sql';
  $h=fopen($file,'wb'); if ($h===false) throw new RuntimeException('Brak zapisu pliku backup.');
  fwrite($h,"-- Pewniaczki backup MySQL. Uwaga: zawiera dane kont i ich adresy e-mail.\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
  $tables=[];
  $rs=$db->query('SHOW TABLES');while($row=$rs->fetch_row())$tables[]=$row[0];
  foreach ($tables as $table) {
     $safe='`'.str_replace('`','``',$table).'`';
     $r=$db->query('SHOW CREATE TABLE '.$safe)->fetch_row();
     fwrite($h,"DROP TABLE IF EXISTS $safe;\n".$r[1].";\n\n");
     $result=$db->query('SELECT * FROM '.$safe);
     while($row=$result->fetch_assoc()) {
       $fields=array_map(fn($key)=>'`'.str_replace('`','``',(string)$key).'`',array_keys($row));
       $values=array_map(fn($v)=>$v===null?'NULL':"'".$db->real_escape_string((string)$v)."'",array_values($row));
       fwrite($h,'INSERT INTO '.$safe.' ('.implode(',',$fields).') VALUES ('.implode(',',$values).');' ."\n");
     }
     fwrite($h,"\n");
  }
  fwrite($h,"SET FOREIGN_KEY_CHECKS=1;\n");fclose($h);
  echo "WYKONANO KOPIE ZAPASOWA:\n".$file."\nUwaga: plik moze zawierac prywatne dane uzytkownikow.\n";
  exit(0);
} catch(Throwable $e){fwrite(STDERR,"BLAD EKSPORTU: ".$e->getMessage()."\n");exit(1);}
