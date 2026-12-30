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
$recovery=null;
if($owner==='core') {
    $normalized=[];
    foreach(['artifacts','storage_reservations','storage_accounts','storage_references','image_admissions'] as $table) {
        $rows=DB::table($table)->get()->map(function($row)use($table){
            if(in_array($table,['artifacts','storage_reservations'],true)){unset($row->version,$row->updated_at);}
            if($table==='storage_reservations')unset($row->payload_identity);
            return $row;
        });
        $normalized[$table]=digestRows($rows);
    }
    $recovery=['stable'=>$normalized,'artifacts'=>[], 'reservations'=>[], 'auditCount'=>DB::table('audit_events')->where('event_type','storage.copy_recovered')->count()];
    foreach(Artifact::query()->get() as $artifact)$recovery['artifacts'][]=['id'=>(string)Uuid::fromBytes($artifact->id),'version'=>(int)$artifact->version];
    foreach(DB::table('storage_reservations')->get() as $row){
        $consumers=DB::table('storage_references')->where('reservation_id',$row->id)->where('consumer_type','artifact')->pluck('consumer_id')->map(fn($id)=>(string)Uuid::fromBytes($id))->all();
        $recovery['reservations'][]=['id'=>(string)Uuid::fromBytes($row->id),'version'=>(int)$row->version,'identity'=>bin2hex($row->payload_identity??''),'artifacts'=>$consumers];
    }
}
if($owner==='core')foreach(Artifact::query()->get() as $artifact){
    $path=Storage::disk('local')->path($artifact->storage_key);$stat=@lstat($path)?:['dev'=>null,'ino'=>null];
    $hash=is_file($path)&&!is_link($path)?hash_file('sha256',$path):null;
    $valid=$hash===bin2hex($artifact->sha256)&&filesize($path)===(int)$artifact->size_bytes;
    if($valid)$bytesValid++;
    $servable=false;
    try {DB::transaction(function()use($artifact){$file=app(ArtifactContent::class)->verified($artifact);fclose($file);});$servable=true;$available++;}catch(Throwable){}
    $files[]=['id'=>(string)Uuid::fromBytes($artifact->id),'sha256'=>$hash,'bytes'=>(int)$artifact->size_bytes,'bytesValid'=>$valid,'servable'=>$servable,'device'=>$stat['dev'],'inode'=>$stat['ino']];
}
echo json_encode(['run'=>$run,'owner'=>$owner,'domain'=>$domain,'recovery'=>$recovery,'recoveryMode'=>$owner==='core'?['enabled'=>config('storage_admission.copy_recovery_enabled')===true,'maintenance'=>$app->isDownForMaintenance()]:null,'files'=>$files,'fileCount'=>count($files),'bytesValid'=>$bytesValid,'available'=>$available,'sessions'=>DB::table($owner==='core'?'sessions':'identity_sessions')->count()],JSON_THROW_ON_ERROR);
