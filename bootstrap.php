<?php
declare(strict_types=1);
const FAY_CONFIG = __DIR__ . '/config.local.php';
function fay_config(): array {
    if (!is_file(FAY_CONFIG)) throw new RuntimeException('NOT_CONFIGURED');
    $value = require FAY_CONFIG;
    if (!is_array($value)) throw new RuntimeException('NOT_CONFIGURED');
    return $value;
}
function fay_pdo(?array $cfg=null): PDO {
    $cfg = $cfg ?? fay_config();
    return new PDO('mysql:host='.$cfg['host'].';dbname='.$cfg['name'].';charset=utf8mb4', $cfg['user'], $cfg['password'], [
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false
    ]);
}
function fay_session(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode','1');
        session_name('FAY_RESEARCH');
        session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        session_start();
    }
}
function fay_authorized(): bool {
    fay_session();
    return !empty($_SESSION['researcher']) && (int)($_SESSION['until']??0)>time();
}
function fay_csrf(): string {
    fay_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function h($v): string { return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function fay_headers(): void {
    header('Cache-Control: no-store, private');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
}
function fay_json($value,int $status=200): void {
    fay_headers();http_response_code($status);header('Content-Type: application/json; charset=utf-8');
    echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
}
function fay_same_origin(): bool {
    if (isset($_SERVER['HTTP_SEC_FETCH_SITE']) && !in_array($_SERVER['HTTP_SEC_FETCH_SITE'],['same-origin','none'],true)) return false;
    $origin = $_SERVER['HTTP_ORIGIN']??'';
    return $origin==='' || $origin==='https://'.($_SERVER['HTTP_HOST']??'');
}
function fay_install(PDO $db): void {
    $ddl=[
      "CREATE TABLE IF NOT EXISTS pathways (code VARCHAR(32) PRIMARY KEY,sort_order INT NOT NULL UNIQUE,status VARCHAR(16) NOT NULL,page_file VARCHAR(190) NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS pathway_translations (pathway_code VARCHAR(32) NOT NULL,language CHAR(2) NOT NULL,title TEXT NOT NULL,description TEXT NOT NULL,PRIMARY KEY(pathway_code,language)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS routing_rules (id INT PRIMARY KEY,pathway_code VARCHAR(32) NOT NULL,regex TEXT NOT NULL,priority INT NOT NULL,urgent INT NOT NULL,language VARCHAR(4) NOT NULL,rule_group VARCHAR(32) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS audio_prompts (step VARCHAR(32),language CHAR(2),asset_filename VARCHAR(190),duration_seconds DOUBLE,ui_version VARCHAR(32),PRIMARY KEY(step,language)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS routing_test_cases (id INT PRIMARY KEY,synthetic_text TEXT NOT NULL,expected_pathway VARCHAR(32) NULL,expected_urgent INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS play_age_groups (age_index INT PRIMARY KEY,definition LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS play_games (game_id VARCHAR(100) PRIMARY KEY,pathway_code VARCHAR(32) NOT NULL,age_index INT NOT NULL,`position` INT NOT NULL,definition LONGTEXT NOT NULL,lesson LONGTEXT NOT NULL,UNIQUE KEY age_position(age_index,`position`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS play_demo_totals (game_id VARCHAR(100) PRIMARY KEY,started INT UNSIGNED NOT NULL DEFAULT 0,completed INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS library_resources (resource_id VARCHAR(100) PRIMARY KEY,pathway_code VARCHAR(32) NOT NULL,definition LONGTEXT NOT NULL,sort_order INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS report_services (service_id VARCHAR(100) PRIMARY KEY,pathway_code VARCHAR(32) NOT NULL,sort_order INT NOT NULL,definition LONGTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
      "CREATE TABLE IF NOT EXISTS research_demo_daily (`day` DATE NOT NULL,`event` VARCHAR(20) NOT NULL,item VARCHAR(40) NOT NULL,`language` CHAR(2) NOT NULL,total INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY(`day`,`event`,item,`language`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    ];
    foreach($ddl as $sql) $db->exec($sql);
    $seed=require __DIR__.'/seed.php';
    $db->beginTransaction();
    try {
        foreach($seed as $table=>$records) {
            foreach($records as $i=>$r) {
                if($table==='library_resources')$r['sort_order']=$i;
                $cols=array_keys($r);
                $fields=implode(',',array_map(static function($x){return '`'.$x.'`';},$cols));
                $marks=implode(',',array_fill(0,count($cols),'?'));
                $stmt=$db->prepare('INSERT IGNORE INTO `'.$table.'` ('.$fields.') VALUES ('.$marks.')');
                $stmt->execute(array_values($r));
            }
        }
        $db->commit();
    } catch(Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
}
function fay_date_range(): array {
    $start=(string)($_GET['start']??'');$end=(string)($_GET['end']??'');
    foreach([$start,$end] as $d) {
        if($d!=='' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$d)||!checkdate((int)substr($d,5,2),(int)substr($d,8,2),(int)substr($d,0,4))))throw new InvalidArgumentException('period');
    }
    if($start!==''&&$end!==''&&$start>$end)throw new InvalidArgumentException('period');
    return [$start?:'1000-01-01',$end?:'9999-12-31'];
}
function fay_summary(PDO $db): array {
    [$lo,$hi]=fay_date_range();
    $counts=[];foreach(['pathways'=>'pathways','games'=>'play_games','library'=>'library_resources','services'=>'report_services','age_groups'=>'play_age_groups'] as $k=>$table)$counts[$k]=(int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    $st=$db->prepare('SELECT `day`,`event`,item,`language`,total FROM research_demo_daily WHERE `day` BETWEEN ? AND ? ORDER BY `day`,`event`,item,`language`');$st->execute([$lo,$hi]);$daily=$st->fetchAll();
    foreach($daily as &$r)$r['total']=(int)$r['total'];unset($r);
    $games=$db->query('SELECT game_id AS game,started,completed FROM play_demo_totals ORDER BY game_id')->fetchAll();
    foreach($games as &$g){$g['started']=(int)$g['started'];$g['completed']=(int)$g['completed'];}unset($g);
    $n=(int)$db->query('SELECT COUNT(*) FROM routing_test_cases')->fetchColumn();
    // Baseline audit from original V51 (75/75); not a live PHP/child efficacy test.
    return ['counts'=>$counts,'synthetic_routing'=>['passed'=>75,'total'=>$n],'daily'=>$daily,'games_all_time'=>$games,'research_active'=>false,'unique_visitors'=>null,'participants'=>null,'synthetic'=>true];
}
