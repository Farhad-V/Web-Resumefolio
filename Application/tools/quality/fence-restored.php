<?php
// Only an independent restored test stack may invalidate copied sessions.
require '/app/vendor/autoload.php';
$app=require '/app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
$owner=$argv[1]??'';$run=getenv('QUALITY_RUN');
if(getenv('QUALITY_RESTORED')!=='true'||!preg_match('/\A[a-f0-9]{32}\z/',(string)$run)||!$app->environment('testing')||DB::selectOne('SELECT DATABASE() AS name')->name!==($owner==='core'?'resumefolio_core_test':'projectforge_test'))exit(2);
$counts=[];
DB::transaction(function()use(&$counts,$owner){foreach($owner==='core'?['sessions','identity_oauth_codes','identity_oauth_tokens']:['sessions','identity_sessions'] as $table)if(Schema::hasTable($table)){$counts[$table]=DB::table($table)->count();DB::table($table)->delete();}});
echo json_encode(['run'=>$run,'fencedSessions'=>$counts,'workersStarted'=>false],JSON_THROW_ON_ERROR);
