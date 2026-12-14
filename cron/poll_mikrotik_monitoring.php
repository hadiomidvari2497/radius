<?php
require_once __DIR__ . '/../includes/mikrotik_monitor.php';
$db=getPanelDB(); $lock=fopen(sys_get_temp_dir().'/hd-radius-mikrotik-monitor.lock','c');
if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit(0);
try {
    $rows=$db->query("SELECT * FROM nas_devices WHERE monitor_enabled=1 AND api_enabled=1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as $nas) {
        $interval=max(30,min(3600,(int)($nas['monitor_interval_seconds']??60)));
        $q=$db->prepare('SELECT checked_at FROM mikrotik_monitor_samples WHERE nas_id=:id ORDER BY id DESC LIMIT 1');
        $q->execute(['id'=>$nas['id']]); $last=$q->fetchColumn();
        if($last && time()-strtotime($last)<$interval) continue;
        try { echo json_encode(pollMikrotikNas($nas,$db),JSON_UNESCAPED_UNICODE).PHP_EOL; }
        catch(Throwable $e) { error_log('MikroTik monitor NAS '.(int)$nas['id'].': '.$e->getMessage()); }
    }
} finally { flock($lock,LOCK_UN); fclose($lock); }
