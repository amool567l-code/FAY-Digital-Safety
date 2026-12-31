<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
fay_headers();fay_session();
$error='';$configured=is_file(FAY_CONFIG);
if($_SERVER['REQUEST_METHOD']==='POST'){
  if(!fay_same_origin()||!hash_equals(fay_csrf(),(string)($_POST['csrf']??'')))$error='حدّثي الصفحة وحاولي مرة أخرى.';
  elseif(isset($_POST['logout'])){$_SESSION=[];session_destroy();header('Location: research.php');exit;}
  elseif($configured){
    $now=time();
    if((int)($_SESSION['blocked_until']??0)>$now)$error='محاولات كثيرة. انتظري قليلًا.';
    else{
      try{
        $cfg=fay_config();
        if(password_verify((string)($_POST['password']??''),$cfg['research_hash'])){
          session_regenerate_id(true);$_SESSION=['researcher'=>true,'until'=>$now+7200,'csrf'=>bin2hex(random_bytes(32))];header('Location: research.php');exit;
        }
        $_SESSION['attempts']=(int)($_SESSION['attempts']??0)+1;
        if($_SESSION['attempts']>=5){$_SESSION['blocked_until']=$now+60;$_SESSION['attempts']=0;}
        $error='كلمة المرور غير صحيحة.';
      }catch(Throwable $e){$error='تعذّر قراءة الإعدادات.';}
    }
  }
}
if($configured&&fay_authorized()){define('FAY_RESEARCH_VIEW',true);require __DIR__.'/research-view.php';exit;}
?><!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>فَيْء | دخول الباحث</title><style>body{background:#dcece1;color:#103f35;font:16px/1.8 Tahoma,Arial;margin:0}main{max-width:440px;margin:50px auto;background:#f7f2e8;padding:28px;border-radius:23px;box-shadow:0 12px 40px #103f3520}input,button{width:100%;box-sizing:border-box;padding:13px;display:block;margin-top:10px;border:1px solid #97bcab;border-radius:10px;font:inherit}button{background:#21785c;color:white;cursor:pointer;font-weight:bold}a{color:#21785c}h1{margin-top:0}@media(max-width:500px){main{margin:16px}}</style></head><body><main><h1>فَيْء | لوحة الباحث</h1>
<?php if(!$configured):?><p>قاعدة البيانات غير مهيأة بعد.</p><a href="setup.php">تهيئة قاعدة البيانات</a>
<?php else: ?><p>هذه اللوحة خاصة بالباحث. بيانات الاختبار تجريبية فقط.</p><?php if($error):?><p role="alert"><?=h($error)?></p><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=h(fay_csrf())?>"><label>كلمة مرور الباحث<input type="password" name="password" required autocomplete="current-password"></label><button>دخول</button></form><?php endif;?><p><a href="index.php">العودة للمنصة</a></p></main></body></html>
