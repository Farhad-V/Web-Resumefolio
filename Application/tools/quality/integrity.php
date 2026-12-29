<?php
require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Models\Artifact;
use App\Services\ArtifactContent;
use Ramsey\Uuid\Uuid;
$owner=$argv[1]??''; $run=getenv('QUALITY_RUN');
if (!preg_match('/\A[a-f0-9]{32}\z/',(string)$run)||!$app->environment('testing')||DB::selectOne('SELECT DATABASE() AS name')->name!==($owner==='core'?'resumefolio_core_test':'projectforge_test')) exit(2);
function digestRows($rows): array {
    $values=[];
    foreach($rows as $row){$parts=[];foreach((array)$row as $key=>$value)$parts[$key]=$value===null?null:base64_encode((string)$value);ksort($parts);$values[]=json_encode($parts,JSON_THROW_ON_ERROR);}
    sort($values,SORT_STRING);
    return ['rows'=>count($values),'sha256'=>hash('sha256',implode("\n",$values))];
}
$tables=$owner==='core'?['profiles','resumes','resume_drafts','publication_revisions','live_publications','resume_artifacts','publication_artifacts','publication_shares','storage_reservations','storage_references','jobs','submission_outbox']:['identity_actors','repositories','repository_grants','issues','issue_events'];
$domain=[];
foreach($tables as $table)if(Schema::hasTable($table))$domain[$table]=digestRows(DB::table($table)->get());
if($owner==='core')$domain['users']=digestRows(DB::table('users')->select('id','state','is_admin','session_generation','password_hash','projectforge_entitlement')->get());
$files=[];$available=0;$bytesValid=0;
if($owner==='core')foreach(Artifact::query()->get() as $artifact){
    $path=Storage::disk('local')->path($artifact->storage_key);$stat=@lstat($path)?:['dev'=>null,'ino'=>null];
    $hash=is_file($path)&&!is_link($path)?hash_file('sha256',$path):null;
    $valid=$hash===bin2hex($artifact->sha256)&&filesize($path)===(int)$artifact->size_bytes;
    if($valid)$bytesValid++;
    $servable=false;
    try {DB::transaction(function()use($artifact){$file=app(ArtifactContent::class)->verified($artifact);fclose($file);});$servable=true;$available++;}catch(Throwable){}
    $files[]=['id'=>(string)Uuid::fromBytes($artifact->id),'sha256'=>$hash,'bytes'=>(int)$artifact->size_bytes,'bytesValid'=>$valid,'servable'=>$servable,'device'=>$stat['dev'],'inode'=>$stat['ino']];
}
echo json_encode(['run'=>$run,'owner'=>$owner,'domain'=>$domain,'files'=>$files,'fileCount'=>count($files),'bytesValid'=>$bytesValid,'available'=>$available,'sessions'=>DB::table($owner==='core'?'sessions':'identity_sessions')->count()],JSON_THROW_ON_ERROR);
