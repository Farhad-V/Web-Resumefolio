<?php
// Synthetic accounts for a separate, empty local test database. No authentication bypass.
require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
$owner=$argv[1]??'';$run=getenv('QUALITY_RUN');
if(!in_array($owner,['core','forge'],true)||!preg_match('/\A[a-f0-9]{32}\z/',(string)$run)||!$app->environment('testing')||DB::selectOne('SELECT DATABASE() AS name')->name!==($owner==='core'?'resumefolio_core_test':'projectforge_test'))exit(2);
if($owner==='forge'){echo json_encode(['run'=>$run,'actors'=>0]);exit;}
if(User::query()->exists())exit(2);
$password=bin2hex(random_bytes(24)).'aA!';$users=[];
DB::transaction(function()use(&$users,$password,$run){
    foreach(['admin','concurrent-admin','ordinary'] as $name){
        $factory=$name==='ordinary'?User::factory():User::factory()->administrator();
        $code=bin2hex(random_bytes(24));
        $attributes=['email_normalized'=>"admin-review-$name-$run@example.test",'password_hash'=>Hash::make($password)];
        if($name!=='ordinary')$attributes['two_factor_recovery_codes']=encrypt(json_encode([$code],JSON_THROW_ON_ERROR));
        $user=$factory->create($attributes);
        $users[]=['id'=>$user->getAuthIdentifier(),'email'=>$user->email_normalized,'password'=>$password,'role'=>$name,'recoveryCode'=>$name==='ordinary'?null:$code];
    }
});
echo json_encode(['run'=>$run,'purpose'=>'live-administration','users'=>$users],JSON_THROW_ON_ERROR);
