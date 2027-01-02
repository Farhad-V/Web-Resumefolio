<?php
// Only the freshly owned synthetic capture stack may dispatch/read these mails.
require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use App\Jobs\SendPasswordRecovery;
use App\Jobs\SendAccountInvitation;
$run=getenv('QUALITY_RUN');$recipient=$argv[1]??'';$purpose=$argv[2]??'recovery';
if(!preg_match('/\A[a-f0-9]{32}\z/',(string)$run)||getenv('QUALITY_MAIL_CAPTURE')!=='true'||getenv('QUALITY_RESTORED')==='true'||!$app->environment('testing')
    ||DB::selectOne('SELECT DATABASE() AS name')->name!=='resumefolio_core_test'||config('database.connections.mysql.host')!=='core-db'
    ||config('database.connections.mysql.username')!=='rf_core_test'||!empty(config('database.connections.mysql.url'))||config('mail.default')!=='smtp'||!empty(config('mail.mailers.smtp.url'))||config('mail.mailers.smtp.host')!=='core-mail'||(string)config('mail.mailers.smtp.port')!=='1025'
    ||!in_array($purpose,['recovery','invitation'],true)||!preg_match('/\A[a-z0-9-]{1,80}-'.preg_quote((string)$run,'/').'@example\.test\z/',$recipient))exit(2);
set_exception_handler(function(Throwable $error){fwrite(STDERR,'Local email verification failed: '.get_class($error)."\n");exit(1);});
abort_unless(DB::table('jobs')->count()<=10&&DB::table('failed_jobs')->count()===0,409);
$expected=array_map(fn($role)=>"admin-review-$role-$run@example.test",['admin','concurrent-admin','ordinary']);
if($purpose==='invitation')foreach(['invite','revoked'] as $name){$address="$name-$run@example.test";if(DB::table('users')->where('email_normalized',$address)->exists())$expected[]=$address;}
$actual=DB::table('users')->pluck('email_normalized')->all();sort($expected);sort($actual);
abort_unless($actual===$expected,409);
foreach(DB::table('jobs')->get(['queue','payload']) as $row){
    $payload=json_decode($row->payload,true,16,JSON_THROW_ON_ERROR);
    abort_unless($row->queue==='default'&&($payload['data']['commandName']??null)===($purpose==='invitation'?SendAccountInvitation::class:SendPasswordRecovery::class),409);
}
// One bounded ordinary queue pass. Never retry an uncertain SMTP delivery.
$code=Artisan::call('queue:work',['connection'=>'database','--queue'=>'default','--stop-when-empty'=>true,'--tries'=>1,'--max-jobs'=>10,'--max-time'=>30]);
abort_unless($code===0&&DB::table('jobs')->count()===0&&DB::table('failed_jobs')->count()===0,409);
$search=Http::timeout(5)->get('http://core-mail:8025/api/v1/search',['query'=>'to:'.$recipient])->throw()->json();
$messages=[];
foreach($search['messages']??[] as $item){
    abort_unless(is_string($item['ID']??null)&&preg_match('/\A[a-zA-Z0-9-]+\z/',$item['ID']),409);
    $message=Http::timeout(5)->get('http://core-mail:8025/api/v1/message/'.$item['ID'])->throw()->json();
    abort_unless(count($message['To']??[])===1&&$message['To'][0]['Address']===$recipient&&empty($message['Cc'])&&empty($message['Bcc'])
        &&($message['From']['Address']??null)==='core-no-reply@quality.invalid',409);
    $messages[]=['to'=>$recipient,'subject'=>$message['Subject'],'text'=>$message['Text']];
}
echo json_encode(['run'=>$run,'count'=>$search['messages_count']??null,'messages'=>$messages,'pendingJobs'=>0,'failedJobs'=>0],JSON_THROW_ON_ERROR);
