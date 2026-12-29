<?php
// Isolated quality fixture only. Never loaded by an application route.
use App\Auth\SessionContext;
use App\Models\Profile;
use App\Models\User;
use App\Services\PublicationShares;
use App\Services\PublishesResumes;
use App\Services\ResumeDrafts;
use App\Services\StorageCapacity;
use App\Services\StorageReservations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function (Throwable $e) {
    fwrite(STDERR, 'Quality fixture failed: '.get_class($e).' at line '.$e->getLine()."\n");
    if ($e instanceof Illuminate\Database\QueryException) fwrite(STDERR, 'Database diagnostic: '.($e->errorInfo[2] ?? $e->getCode())."\n");
    if (DB::transactionLevel() > 0) DB::rollBack();
    exit(1);
});
$run = getenv('QUALITY_RUN');
$owner = $argv[1] ?? '';
$database = $owner === 'core' ? 'resumefolio_core_test' : 'projectforge_test';
if (!preg_match('/\A[a-f0-9]{32}\z/', (string)$run) || !$app->environment('testing') || DB::selectOne('SELECT DATABASE() AS name')->name !== $database) exit(2);
if (($argv[2] ?? '') === 'inspect') { echo json_encode(['users'=>DB::table($owner==='core'?'users':'identity_actors')->count()]); exit; }
if ($owner === 'forge') {
    if (DB::table('identity_actors')->exists()) exit(2);
    $actor=Uuid::uuid7(); $repo=Uuid::uuid7();
    DB::table('identity_actors')->insert(['id'=>$actor->getBytes(),'issuer'=>'https://quality.invalid','core_subject'=>(string)Uuid::uuid7(),'active'=>true,'created_at'=>now(),'updated_at'=>now()]);
    DB::table('repositories')->insert(['id'=>$repo->getBytes(),'owner_id'=>$actor->getBytes(),'display_name'=>'Quality recovery repository','storage_key'=>'quality-'.$run,'state'=>'active','next_issue_no'=>2,'created_at'=>now(),'updated_at'=>now()]);
    DB::table('repository_grants')->insert(['repository_id'=>$repo->getBytes(),'user_id'=>$actor->getBytes(),'role'=>'owner']);
    DB::table('issues')->insert(['id'=>Uuid::uuid7()->getBytes(),'repository_id'=>$repo->getBytes(),'issue_no'=>1,'title'=>'Retain issue after recovery','body'=>'Synthetic retained metadata','state'=>'todo','priority'=>'normal','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
    echo json_encode(['run'=>$run,'repository'=>(string)$repo,'actors'=>1,'issues'=>1],JSON_THROW_ON_ERROR); exit;
}
if ($owner !== 'core' || User::query()->exists()) exit(2);
$password=bin2hex(random_bytes(24)).'aA!'; $hash=Hash::make($password); $result=[];
$drafts=app(ResumeDrafts::class); $publications=app(PublishesResumes::class); $shares=app(PublicationShares::class);
$reservations=app(StorageReservations::class); $capacity=app(StorageCapacity::class);
DB::beginTransaction();
for ($n=0;$n<10;$n++) {
    $user=User::factory()->create(['email_normalized'=>"quality-$n-$run@example.test",'password_hash'=>$hash]);
    $context=new SessionContext(1,hash('sha256',$hash),'',time(),time(),time());
    $profile=Profile::query()->where('owner_id',$user->id)->sole();
    $entries=[['id'=>(string)Uuid::uuid7(),'text'=>"Quality person $n: English experience. Köln, München, Nürnberg; prüfbare Fähigkeiten."]];
    $profile->forceFill(['content_json'=>['entries'=>$entries]])->save();
    $media=[];
    for ($m=0;$m<10;$m++) {
        $body="Quality $run person $n evidence $m\n".str_repeat('Exact private evidence. ',40);
        $ticket=$reservations->reserve($user,$context,(string)Uuid::uuid7(),'text',strlen($body));
        $id=(string)Uuid::fromBytes($ticket->id);
        $receive=$reservations->beginReceive($user,$context,$id,strlen($body));
        $file=$capacity->createTemporary($ticket->temporaryKey());
        $reservations->claimReceivedPayload($user,$context,$id,$receive['token'],$file);
        $reservations->writeReceivedChunk($user,$context,$id,$receive['token'],$file,$body); fclose($file);
        $ticket=$reservations->finishReceive($user,$context,$id,$receive['token']);
        $artifact=$reservations->admitText($user,$context,$id,(int)$ticket->version,"Evidence $m.txt",null)['artifact'];
        $media[]=$artifact['id'];
    }
    $resumes=[];
    for ($r=0;$r<20;$r++) {
        $id=$drafts->create($user,"Quality resume $n-$r",'en',1,[$entries[0]['id']],$context);
        $drafts->create($user,"Quality resume $n-$r",'de',1,[$entries[0]['id']],$context,$id);
        $views=[];
        foreach (['en','de'] as $locale) {
            $drafts->save($user,$id,$locale,1,$entries,$context,$media);
            $review=$publications->review($user,$context,$id,$locale);
            $publication=$publications->publish($user,$context,$id,$locale,['operationId'=>(string)Uuid::uuid7(),'reviewToken'=>$review['reviewToken'],'confirmed'=>true,'displayName'=>"Quality Person $n",'contactMethod'=>"quality-$n@example.test"])['publication'];
            $share=$shares->create($user,$context,$id,$publication['id'],['operationId'=>(string)Uuid::uuid7(),'password'=>$password,'includeFiles'=>true])['share'];
            $views[$locale]=['publication'=>$publication['id'],'shareToken'=>parse_url($share['url'],PHP_URL_FRAGMENT),'version'=>2,'entries'=>$entries];
        }
        $resumes[]=['id'=>$id,'views'=>$views];
    }
    $result[]=['id'=>$user->getAuthIdentifier(),'email'=>$user->email_normalized,'password'=>$password,'resumes'=>$resumes,'media'=>$media];
    fwrite(STDERR,"Seeded quality actor ".($n+1)."/10.\n");
}
DB::commit();
echo json_encode(['run'=>$run,'users'=>$result,'registered'=>10,'resumes'=>200,'publishedLanguageViews'=>400,'mediaPerResume'=>10],JSON_THROW_ON_ERROR);
