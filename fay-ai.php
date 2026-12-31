<?php
declare(strict_types=1);
define('FAY_AI_ENTRY',true);
require __DIR__.'/fay-ai-core.php';
try {
    if(($_GET['action']??'')==='scan'){
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!fay_same_origin()||stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)fay_json(['error'=>'invalid_request'],400);
        $raw=file_get_contents('php://input',false,null,0,300);
        $d=json_decode($raw,true);
        if(!is_array($d)||count($d)!==2||!is_string($d['sample']??null)||!is_string($d['language']??null)||!in_array($d['language'],['ar','en'],true)||(!isset(FAY_AI_SAMPLES[$d['sample']])&&!isset(FAY_AI_MEDIA[$d['sample']])))fay_json(['error'=>'invalid_sample'],400);
        $key=ai_key();if($key==='')fay_json(['error'=>'not_configured'],503);
        // Only allowlisted synthetic examples can ever be submitted. Cache successes and errors to limit repeated provider calls.
        $cache=__DIR__.'/.fay-ai-cache.php';
        $fp=@fopen($cache,'c+');
        if(!$fp||!flock($fp,LOCK_EX|LOCK_NB)){if($fp)fclose($fp);fay_json(['error'=>'busy'],503);}
        $prefix="<?php http_response_code(404);exit; ?>\n";
        $contents=stream_get_contents($fp,100000);
        $cached=is_string($contents)&&str_starts_with($contents,$prefix)?json_decode(substr($contents,strlen($prefix)),true):[];
        if(!is_array($cached))$cached=[];
        $id=$d['sample'].':'.(isset(FAY_AI_MEDIA[$d['sample']])?'media':$d['language']);$existing=$cached[$id]??null;
        if(is_array($existing)&&($existing['at']??0)>time()-600&&is_array($existing['result']??null)){
            $out=$existing['result'];$out['cached']=true;
        }else{
            $out=ai_request($key,ai_input($d['sample'],$d['language']));
            $cached[$id]=['at'=>time(),'result'=>$out];$out['cached']=false;
            rewind($fp);ftruncate($fp,0);fwrite($fp,$prefix.json_encode($cached,JSON_UNESCAPED_UNICODE));fflush($fp);
        }
        flock($fp,LOCK_UN);fclose($fp);
        fay_json($out,isset($out['ok'])?200:503);
    }
    if(!fay_authorized()){fay_headers();header('Location: research.php',true,303);exit;}
    fay_headers();header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    $msg='';$success=false;
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        if(!fay_same_origin()||!is_string($_POST['csrf']??null)||!hash_equals(fay_csrf(),$_POST['csrf']))throw new RuntimeException('csrf');
        $key=trim((string)($_POST['key']??''));
        if(!preg_match('/^sk-[A-Za-z0-9_-]{16,300}$/D',$key))$msg='المفتاح غير صالح من حيث الصيغة. لم يُحفَظ.';
        else {
            $test=ai_request($key,FAY_AI_SAMPLES['friendly']['ar']);
            if(!empty($test['ok'])){
                if(ai_save($key)){@unlink(__DIR__.'/.fay-ai-cache.php');$success=true;$msg='نجح الاتصال الحقيقي بنموذج OpenAI وحُفظ المفتاح على الخادم.';}
                else $msg='نجح الاتصال لكن تعذّر حفظ الإعدادات على الخادم.';
            }else $msg='لم ينجح الاتصال. التشخيص: '.($test['error']??'unknown').(isset($test['status'])?' / HTTP '.$test['status']:'').'. لم يُحفَظ المفتاح.';
        }
        unset($key);
    }
    ?><!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>فَيْء | ربط الذكاء الاصطناعي</title><style>body{font-family:Tahoma,Arial,sans-serif;background:#f7f2e8;color:#103f35;padding:22px;line-height:1.8}main{max-width:610px;margin:35px auto;background:white;padding:24px;border-radius:20px}input,button{font:inherit;box-sizing:border-box;width:100%;padding:12px;border-radius:10px}input{border:1px solid #9bb9aa;direction:ltr}button{background:#21785c;color:white;border:0;margin-top:14px}a{color:#21785c}p.msg{padding:12px;background:#f4e0cb;border-radius:8px}p.ok{background:#d7eee1}</style></head><body><main><h1>ربط ذكاء فَيْء الاصطناعي</h1><p>لوحة خاصة بالباحث. يتم اختبار الاتصال باستخدام مثال تعليمي ثابت دون بيانات أطفال.</p><p>الحالة: <?= ai_key()!==''?'مفتاح محفوظ':'غير مهيأ' ?></p><?php if($msg!==''):?><p class="msg <?= $success?'ok':'' ?>"><?=h($msg)?></p><?php endif?><form method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?=h(fay_csrf())?>"><label for="key">مفتاح OpenAI API</label><input id="key" name="key" type="password" required autocomplete="new-password" maxlength="303" placeholder="sk-…"><button>اختبار الاتصال وحفظ المفتاح</button></form><p>لا تشاركي المفتاح أو ملف الإعدادات مع أي شخص. لا تُرفقيه بملفات المسابقة.</p><p><a href="fay-check.html">تجربة مسار الفحص</a> · <a href="research.php">لوحة الباحث</a></p></main></body></html><?php
}catch(Throwable $e){fay_json(['error'=>'service_unavailable'],503);}
