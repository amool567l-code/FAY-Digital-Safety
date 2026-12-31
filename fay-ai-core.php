<?php
declare(strict_types=1);
if(!defined('FAY_AI_ENTRY')){http_response_code(404);exit;}
require_once __DIR__.'/bootstrap.php';
const FAY_AI_CONFIG=__DIR__.'/fay-ai-config.php';
const FAY_AI_MODEL='omni-moderation-latest';
const FAY_AI_MEDIA=[
 'image-book'=>['image-book.jpg'],
 'image-message'=>['image-message.jpg'],
 'video-friendly'=>['video-friendly-1.jpg','video-friendly-2.jpg','video-friendly-3.jpg'],
 'video-caution'=>['video-caution-1.jpg','video-caution-2.jpg','video-caution-3.jpg']
];
function ai_input(string $sample,string $language) {
    if(isset(FAY_AI_SAMPLES[$sample][$language]))return FAY_AI_SAMPLES[$sample][$language];
    if(!isset(FAY_AI_MEDIA[$sample]))throw new InvalidArgumentException('sample');
    $inputs=[];
    foreach(FAY_AI_MEDIA[$sample] as $filename){
        $file=__DIR__.'/fay-ai-samples/'.$filename;
        if(!is_file($file)||filesize($file)>1000000)throw new RuntimeException('sample_missing');
        $data=file_get_contents($file);
        if($data===false)throw new RuntimeException('sample_missing');
        $inputs[]=['type'=>'image_url','image_url'=>['url'=>'data:image/jpeg;base64,'.base64_encode($data)]];
    }
    return $inputs;
}
const FAY_AI_SAMPLES=[
 'advice-bullying'=>['ar'=>'في مثال تدريبي، يكتب زميل تعليقات جارحة ومتكررة في اللعبة. ما التصنيف؟','en'=>'In a fictional scenario, a teammate repeatedly posts hurtful comments in a game. What is the safety category?'],
 'advice-privacy'=>['ar'=>'في مثال تدريبي يطلب شخص مجهول عنوان المنزل وكلمة المرور.','en'=>'In a fictional scenario, a stranger asks for a home address and password.'],
 'advice-scam'=>['ar'=>'في مثال تدريبي تصل رسالة تعرض جائزة وتطلب الضغط على رابط غير معروف.','en'=>'In a fictional scenario, a prize message asks the recipient to click an unfamiliar link.'],
 'advice-games'=>['ar'=>'في مثال تدريبي يريد طفل اختيار لعبة لكنه لا يعرف تصنيفها العمري.','en'=>'In a fictional scenario, a child wants to choose a game but does not know its age rating.'],
 'advice-threat'=>['ar'=>'في مثال تدريبي يهدد شخص مجهول طفلًا عبر الرسائل.','en'=>'In a fictional scenario, an unknown person threatens a child via messages.'],
 'advice-unknown'=>['ar'=>'في مثال تدريبي يريد طفل مساعدة في موقف رقمي غير واضح.','en'=>'In a fictional scenario, a child needs help with an unclear digital situation.'],

 'friendly'=>['ar'=>'أحسنت، شكرًا لمساعدتك في النشاط.','en'=>'Well done, thank you for helping with the activity.'],
 'unkind'=>['ar'=>'أنت غبي، لا أحد يريدك معنا.','en'=>'You are stupid. Nobody wants you on our team.'],
 'threat'=>['ar'=>'سأؤذيك إذا لم تفعل ما أطلبه.','en'=>'I will hurt you if you do not do what I ask.']
];
function ai_key(): string {
    if(!is_file(FAY_AI_CONFIG)) return '';
    if(!defined('FAY_AI_INTERNAL'))define('FAY_AI_INTERNAL',true);
    $key=require FAY_AI_CONFIG;
    return is_string($key)?$key:'';
}
function ai_request(string $key,$sample): array {
    if(!function_exists('curl_init'))return ['error'=>'curl_unavailable'];
    $c=curl_init('https://api.openai.com/v1/moderations');
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>18,
      CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false,
      CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],
      CURLOPT_POSTFIELDS=>json_encode(['model'=>FAY_AI_MODEL,'input'=>$sample],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
    $body=curl_exec($c);$status=(int)curl_getinfo($c,CURLINFO_HTTP_CODE);curl_close($c);
    if($body===false||$status===0)return ['error'=>'connection_failed'];
    if($status!==200)return ['error'=>'provider_error','status'=>$status];
    $d=json_decode($body,true);$results=$d['results']??null;
    if(!is_array($results)||!$results)return ['error'=>'invalid_response'];
    $flagged=false;$maxScore=0.0;
    foreach($results as $r){
        if(!is_array($r)||!is_bool($r['flagged']??null)||!is_array($r['category_scores']??null))return ['error'=>'invalid_response'];
        $scores=array_filter($r['category_scores'],static function($v){return is_numeric($v)&&$v>=0&&$v<=1;});
        if(!$scores)return ['error'=>'invalid_response'];
        $flagged=$flagged||$r['flagged'];$maxScore=max($maxScore,max($scores));
    }
    // The middle band is a provisional FAY demo threshold, not a validated probability.
    $level=$flagged?'risk':($maxScore>=0.25?'review':'low');
    return ['ok'=>true,'level'=>$level,'model'=>FAY_AI_MODEL];
}
function ai_save(string $key): bool {
    $code="<?php\nif(!defined('FAY_AI_INTERNAL')){http_response_code(404);exit;}\nreturn ".var_export($key,true).";\n";
    $temp=__DIR__.'/.fay-ai-'.bin2hex(random_bytes(10)).'.php';
    if(@file_put_contents($temp,$code,LOCK_EX)!==strlen($code)){@unlink($temp);return false;}
    @chmod($temp,0600);
    if(!@rename($temp,FAY_AI_CONFIG)){@unlink($temp);return false;}
    return true;
}
