<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
fay_headers();fay_session();
$installed=is_file(FAY_CONFIG);$error='';$success=false;
$fields=['host'=>'','name'=>'','user'=>''];
if($_SERVER['REQUEST_METHOD']==='POST'&&!$installed){
    try{
        if(!fay_same_origin()||!hash_equals(fay_csrf(),(string)($_POST['csrf']??'')))throw new InvalidArgumentException('حدّثي الصفحة وحاولي مجددًا.');
        if (!preg_match('/^[a-f0-9]{64}$/D', (string)getenv('FAY_SETUP_HASH')) || !hash_equals((string)getenv('FAY_SETUP_HASH'),hash('sha256',trim((string)($_POST['setup_key']??'')))))throw new InvalidArgumentException('رمز التهيئة غير صحيح.');
        foreach($fields as $k=>$v)$fields[$k]=trim((string)($_POST[$k]??''));
        if(!preg_match('/^[A-Za-z0-9.-]{3,150}$/D',$fields['host'])||!preg_match('/^[A-Za-z0-9_]{1,100}$/D',$fields['name'])||!preg_match('/^[A-Za-z0-9_]{1,100}$/D',$fields['user']))throw new InvalidArgumentException('تحققي من اسم الخادم واسم القاعدة والمستخدم.');
        $pw=(string)($_POST['password']??'');$research=(string)($_POST['research_password']??'');
        if($pw===''||strlen($research)<12)throw new InvalidArgumentException('اكتبي كلمة مرور القاعدة واختاري كلمة مرور للباحث من 12 حرفًا أو أكثر.');
        $cfg=$fields+['password'=>$pw,'research_hash'=>password_hash($research,PASSWORD_DEFAULT)];
        $db=fay_pdo($cfg);fay_install($db);
        // Exclusive creation prevents editing an already initialized configuration.
        $file=fopen(FAY_CONFIG,'x');
        if(!$file)throw new RuntimeException('Unable to save configuration');
        $payload="<?php\nreturn ".var_export($cfg,true).";\n";
        if(fwrite($file,$payload)!==strlen($payload)){fclose($file);@unlink(FAY_CONFIG);throw new RuntimeException('Configuration write failed');}
        fclose($file);@chmod(FAY_CONFIG,0600);
        $installed=true;$success=true;
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){$error='تعذّر ربط قاعدة البيانات أو حفظ الإعدادات. تحققي من بيانات MySQL في لوحة الاستضافة ومن صلاحية الكتابة. لم نعرض كلمات المرور.';}
}
?><!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>تهيئة فَيْء</title><style>body{margin:0;background:#e0ece1;color:#103f35;font:16px/1.8 Tahoma,Arial}main{max-width:620px;margin:35px auto;padding:26px;background:#f7f2e8;border-radius:22px;box-shadow:0 10px 30px #103f3515}h1{margin-top:0}label{display:block;margin:15px 0}input{display:block;margin-top:3px;width:100%;box-sizing:border-box;padding:13px;border:1px solid #9abdaf;border-radius:8px;font:inherit;direction:ltr}button,a.btn{display:inline-block;background:#21785c;color:white;font:inherit;font-weight:bold;padding:13px 22px;text-decoration:none;border:0;border-radius:10px;cursor:pointer}.error{background:#fce9df;padding:12px;border-radius:10px}.note{background:#e6edde;border-radius:10px;padding:12px} @media(max-width:680px){main{margin:15px}}</style></head><body><main><h1>تهيئة قاعدة بيانات فَيْء</h1>
<?php if($installed): ?><p class="note"><?= $success?'تم إنشاء جداول فَيْء وربط قاعدة البيانات.':'تمت تهيئة هذه النسخة مسبقًا.' ?></p><a class="btn" href="index.php">فتح المنصة</a> <a class="btn" href="research.php">لوحة الباحث</a><p>يمكن حذف setup.php من الاستضافة بعد التأكد من نجاح الإعداد.</p>
<?php else: ?><p>استخدمي HTTPS، وانقلي بيانات MySQL من لوحة الاستضافة الخاصة بك. لا ترسلي كلمة المرور في المحادثة.</p><?php if($error):?><p role="alert" class="error"><?=h($error)?></p><?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(fay_csrf())?>">
<label>رمز التهيئة من ملف setup-key.txt<input name="setup_key" type="password" required autocomplete="off"></label>
<label>MySQL Hostname<input name="host" value="<?=h($fields['host'])?>" required placeholder="sqlXXX.infinityfree.com"></label>
<label>MySQL Database Name<input name="name" value="<?=h($fields['name'])?>" required></label>
<label>MySQL Username<input name="user" value="<?=h($fields['user'])?>" required></label>
<label>MySQL Password<input type="password" name="password" required autocomplete="off"></label>
<label>كلمة مرور جديدة للباحث (12 حرفًا على الأقل)<input type="password" name="research_password" required minlength="12" autocomplete="new-password"></label>
<button>ربط قاعدة البيانات</button></form><?php endif;?></main></body></html>
