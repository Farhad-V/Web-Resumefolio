<?php
// Dedicated empty, isolated test databases only. No application route loads this file.
require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use App\Models\Profile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Ramsey\Uuid\Uuid;
$owner=$argv[1]??'';$run=getenv('QUALITY_RUN');
if(!in_array($owner,['core','forge'],true)||!preg_match('/\A[a-f0-9]{32}\z/',(string)$run)||!$app->environment('testing')||DB::selectOne('SELECT DATABASE() AS name')->name!==($owner==='core'?'resumefolio_core_test':'projectforge_test'))exit(2);
if($owner==='forge'){echo json_encode(['run'=>$run,'actors'=>0]);exit;}
if(User::query()->exists())exit(2);
$password=bin2hex(random_bytes(24)).'aA!';$users=[];
DB::transaction(function()use(&$users,$password,$run){
    foreach(['owner','other'] as $name){
        $user=User::factory()->create(['email_normalized'=>"journey-$name-$run@example.test",'password_hash'=>Hash::make($password)]);
        $profile=Profile::query()->where('owner_id',$user->id)->sole();
        $users[]=['id'=>$user->getAuthIdentifier(),'email'=>$user->email_normalized,'password'=>$password,'profileId'=>(string)Uuid::fromBytes($profile->id)];
    }
});
echo json_encode(['run'=>$run,'purpose'=>'live-core-journey','users'=>$users],JSON_THROW_ON_ERROR);
