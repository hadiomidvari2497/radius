<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/mikrotik_api.php';

$lock = fopen(sys_get_temp_dir() . '/radius-mikrotik-reconcile.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { echo "Already running; skipped.\n"; exit(0); }

$panelDb=getPanelDB(); $radiusDb=getRadiusDB();
$list=$panelDb->query("SELECT * FROM nas_devices WHERE is_active=1 AND api_enabled=1 AND api_sync_enabled=1 ORDER BY id")->fetchAll();
$ok=0; $failed=0; $closed=0;
foreach($list as $nas) {
 try {
  $r=reconcileMikrotikNasSessions($nas,$panelDb,$radiusDb); $ok++; $closed+=$r['closed_sessions'];
  echo sprintf("[%s] %s active=%d open=%d closed=%d ambiguous=%d\n",date('Y-m-d H:i:s'),$nas['name'],$r['router_active_ppp'],$r['radacct_open_before'],$r['closed_sessions'],$r['preserved_ambiguous']);
 } catch(Throwable $e) {
  $failed++; $msg=mb_substr($e->getMessage(),0,480);
  $panelDb->prepare("UPDATE nas_devices SET api_last_check=NOW(),api_last_status='error',api_last_error=:e WHERE id=:id")->execute(['e'=>$msg,'id'=>$nas['id']]);
  $panelDb->prepare("INSERT INTO mikrotik_reconcile_logs(nas_id,status,details) VALUES(:id,'error',:d)")->execute(['id'=>$nas['id'],'d'=>$msg]);
  error_log('MikroTik reconciliation failed for NAS #'.$nas['id'].': '.$msg);
  echo sprintf("[%s] %s ERROR %s\n",date('Y-m-d H:i:s'),$nas['name'],$msg);
 }
}
echo "Completed: success={$ok}, failed={$failed}, closed={$closed}\n";
flock($lock,LOCK_UN); fclose($lock);
