<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
function fay_decoded_rows(PDO $db,string $query): array {
    return array_map(static function($r){return json_decode($r['definition'],true,512,JSON_THROW_ON_ERROR);},$db->query($query)->fetchAll());
}
function fay_export_rows(array $d): array {
  $rows=[['dataset','date','event','item','language','count']];
  foreach($d['counts'] as $k=>$v)$rows[]=['prototype_catalog','','catalog',$k,'',$v];
  $rows[]=['synthetic_baseline','','passed','V51_local_tests','',$d['synthetic_routing']['passed']];
  $rows[]=['synthetic_baseline','','total','V51_local_tests','',$d['synthetic_routing']['total']];
  foreach($d['daily'] as $r)$rows[]=['fictional_demo',$r['day'],$r['event'],$r['item'],$r['language'],$r['total']];
  foreach($d['games_all_time'] as $g){$rows[]=['fictional_demo_all_time','','game_started',$g['game'],'',$g['started']];$rows[]=['fictional_demo_all_time','','game_completed',$g['game'],'',$g['completed']];}
  return $rows;
}
// Produce a valid uncompressed ZIP using standard PHP pack, without optional ZipArchive.
function fay_zip(array $files): string {
  $local='';$central='';$count=0;
  foreach($files as $name=>$body){
    $n=strlen($name);$sz=strlen($body);$crc=crc32($body);$off=strlen($local);
    $local.=pack('VvvvvvVVVvv',0x04034b50,20,0,0,0,33,$crc,$sz,$sz,$n,0).$name.$body;
    $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,0,0,0,33,$crc,$sz,$sz,$n,0,0,0,0,0,$off).$name;
    $count++;
  }
  return $local.$central.pack('VvvvvVVv',0x06054b50,0,0,$count,$count,strlen($central),strlen($local),0);
}
function fay_xlsx(array $rows): string {
  $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$sheet='';
  foreach($rows as $i=>$row){
    $num=$i+1;$sheet.='<row r="'.$num.'">';
    foreach($row as $j=>$v){$a=chr(65+$j).$num;$sheet.=is_int($v)?'<c r="'.$a.'"><v>'.$v.'</v></c>':'<c r="'.$a.'" t="inlineStr"><is><t>'.htmlspecialchars((string)$v,ENT_XML1|ENT_QUOTES,'UTF-8').'</t></is></c>';}
    $sheet.='</row>';
  }
  return fay_zip([
    '[Content_Types].xml'=>'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>',
    '_rels/.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
    'xl/workbook.xml'=>'<workbook xmlns="'.$ns.'" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="FAY demo statistics" sheetId="1" r:id="rId1"/></sheets></workbook>',
    'xl/_rels/workbook.xml.rels'=>'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
    'xl/worksheets/sheet1.xml'=>'<worksheet xmlns="'.$ns.'"><sheetData>'.$sheet.'</sheetData></worksheet>'
  ]);
}
try {
  $action=(string)($_GET['action']??'');
  $method=$_SERVER['REQUEST_METHOD']??'GET';
  if(in_array($action,['summary','csv','xlsx','demo','play_event'],true)&&!fay_authorized())fay_json(['error'=>'login_required'],403);
  $db=fay_pdo();
  if($method==='GET'){
    if($action==='library')fay_json(['items'=>fay_decoded_rows($db,'SELECT definition FROM library_resources ORDER BY sort_order')]);
    if($action==='report')fay_json(['items'=>fay_decoded_rows($db,'SELECT definition FROM report_services ORDER BY sort_order')]);
    if($action==='play'){
      $ages=fay_decoded_rows($db,'SELECT definition FROM play_age_groups ORDER BY age_index');$ids=$games=$lessons=array_fill(0,count($ages),[]);
      foreach($db->query('SELECT age_index,game_id,definition,lesson FROM play_games ORDER BY age_index,`position`') as $r){
        $i=(int)$r['age_index'];$ids[$i][]=$r['game_id'];$games[$i][]=json_decode($r['definition'],true,512,JSON_THROW_ON_ERROR);$lessons[$i][]=json_decode($r['lesson'],true,512,JSON_THROW_ON_ERROR);
      }
      fay_json(['ages'=>$ages,'games'=>$games,'lessons'=>$lessons,'ids'=>$ids,'prototype'=>true]);
    }
    if($action==='audio'){$files=array_map('basename',glob(__DIR__.'/audio/*.mp3')?:[]);fay_json(['files'=>$files]);}
    if($action==='summary')fay_json(fay_summary($db));
    if($action==='csv'||$action==='xlsx'){
      $rows=fay_export_rows(fay_summary($db));fay_headers();
      if($action==='csv'){header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="fay-demo-statistics.csv"');$f=fopen('php://output','wb');fwrite($f,"\xEF\xBB\xBF");foreach($rows as $r)fputcsv($f,$r);fclose($f);exit;}
      $b=fay_xlsx($rows);header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="fay-demo-statistics.xlsx"');echo $b;exit;
    }
  }
  if($method==='POST'&&in_array($action,['demo','play_event'],true)){
    if(!fay_same_origin()||stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)fay_json(['error'=>'origin'],403);
    $raw=file_get_contents('php://input',false,null,0,600);if(strlen($raw)>500)throw new InvalidArgumentException('payload');
    $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($d)||($d['synthetic']??null)!==true)throw new InvalidArgumentException('synthetic only');
    if($action==='demo'){
      $keys=array_keys($d);sort($keys);if($keys!==['event','item','language','synthetic'])throw new InvalidArgumentException('fields');
      $event=$d['event'];$item=$d['item'];$lang=$d['language'];
      $pages=['home','pathways','support','check','advice','report','play','library'];$features=['captions','writing','larger_text','contrast','reduced_motion'];
      if(!in_array($lang,['ar','en'],true)||!(($event==='page_open'&&in_array($item,$pages,true))||($event==='access'&&in_array($item,$features,true))))throw new InvalidArgumentException('invalid event');
      $st=$db->prepare('INSERT INTO research_demo_daily (`day`,`event`,item,`language`,total) VALUES (?,?,?,?,1) ON DUPLICATE KEY UPDATE total=total+1');$st->execute([(new DateTimeImmutable('now',new DateTimeZone('Asia/Riyadh')))->format('Y-m-d'),$event,$item,$lang]);fay_json(['ok'=>true,'synthetic'=>true]);
    }
    $keys=array_keys($d);sort($keys);if($keys!==['event','game_id','synthetic']||!is_string($d['game_id']))throw new InvalidArgumentException('fields');
    if($d['event']==='start')$st=$db->prepare('UPDATE play_demo_totals SET started=started+1 WHERE game_id=?');
    elseif($d['event']==='complete')$st=$db->prepare('UPDATE play_demo_totals SET completed=completed+1 WHERE game_id=? AND started>completed');
    else throw new InvalidArgumentException('invalid event');
    $st->execute([$d['game_id']]);if($st->rowCount()!==1)throw new InvalidArgumentException('game');fay_json(['ok'=>true,'synthetic'=>true]);
  }
  fay_json(['error'=>'not_found'],404);
}catch(InvalidArgumentException|JsonException $e){fay_json(['error'=>'invalid_request'],400);}
catch(Throwable $e){fay_json(['error'=>'database_unavailable'],503);}
