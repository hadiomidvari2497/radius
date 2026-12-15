<?php
require_once __DIR__ . '/mikrotik_api.php';
require_once __DIR__ . '/telegram_alerts.php';

function mikrotikUptimeSeconds(string $uptime): ?int
{
    if (!preg_match('/^(?:(\d+)w)?(?:(\d+)d)?(?:(\d+)h)?(?:(\d+)m)?(?:(\d+)s)?$/', $uptime, $m)) return null;
    return (int)($m[1]??0)*604800 + (int)($m[2]??0)*86400 + (int)($m[3]??0)*3600 + (int)($m[4]??0)*60 + (int)($m[5]??0);
}

function mikrotikSnmpInterfaces(array $nas): array
{
    if (empty($nas['snmp_enabled'])) return ['status'=>'disabled','interfaces'=>[]];
    if (!function_exists('snmp2_real_walk')) return ['status'=>'unsupported','interfaces'=>[]];
    if (empty($nas['snmp_community_enc'])) return ['status'=>'error','interfaces'=>[]];
    $community = decryptMikrotikPassword((string)$nas['snmp_community_enc']);
    $host = trim((string)($nas['api_host'] ?: $nas['nas_ip']));
    if (!filter_var($host,FILTER_VALIDATE_IP) && !preg_match('/^[a-z0-9.-]+$/i',$host)) throw new RuntimeException('Invalid SNMP host.');
    if (function_exists('snmp_set_quick_print')) @snmp_set_quick_print(true);
    if (function_exists('snmp_set_valueretrieval') && defined('SNMP_VALUE_PLAIN')) @snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
    $walk = static function(string $oid) use ($host,$community): array {
        $r=@snmp2_real_walk($host,$community,$oid,1500000,1);
        return is_array($r)?$r:[];
    };
    $names=$walk('1.3.6.1.2.1.2.2.1.2');
    $in=$walk('1.3.6.1.2.1.2.2.1.10');
    $out=$walk('1.3.6.1.2.1.2.2.1.16');
    if (!$names || !$in || !$out) return ['status'=>'error','interfaces'=>[]];
    $byIndex=static function(array $rows): array {
        $mapped=[];
        foreach($rows as $oid=>$value) if(preg_match('/\.(\d+)$/',(string)$oid,$m)) $mapped[(int)$m[1]]=$value;
        return $mapped;
    };
    $n=$byIndex($names); $i=$byIndex($in); $o=$byIndex($out); $items=[];
    foreach($n as $idx=>$name) $items[]=['if_index'=>$idx,'if_name'=>mb_substr(trim((string)$name),0,190),
        'in_octets'=>isset($i[$idx])?(int)$i[$idx]:null,'out_octets'=>isset($o[$idx])?(int)$o[$idx]:null];
    return ['status'=>'success','interfaces'=>$items];
}

function pollMikrotikNas(array $nas, PDO $db): array
{
    $now=date('Y-m-d H:i:s'); $apiStatus='error'; $snmpStatus=empty($nas['snmp_enabled'])?'disabled':'error';
    $identity=$version=$model=null; $uptime=$cpu=$totalMem=$freeMem=$temperature=null; $interfaces=[]; $details=[]; $transitionEvent=null;
    try {
        $client=connectMikrotikNas($nas);
        try {
            $identity=$client->identity(); $resource=$client->systemResource();
            $routerboard=$client->routerboardHealth(); $clientInterfaces=$client->interfacePrint();
        } finally { $client->close(); }
        $apiStatus='success'; $version=$resource['version']??null;
        $uptime=isset($resource['uptime'])?mikrotikUptimeSeconds((string)$resource['uptime']):null;
        $cpu=isset($resource['cpu-load'])?max(0,min(100,(int)$resource['cpu-load'])):null;
        $totalMem=isset($resource['total-memory'])?(int)$resource['total-memory']:null;
        $freeMem=isset($resource['free-memory'])?(int)$resource['free-memory']:null;
        $model=$resource['board-name']??($routerboard['model']??null);
        $temperature=isset($routerboard['temperature'])?(float)$routerboard['temperature']:null;
        $details['router_interfaces']=count($clientInterfaces);
    } catch(Throwable $e) { $details['api_error']=mb_substr($e->getMessage(),0,450); }
    if (!empty($nas['snmp_enabled'])) {
        try { $snmp=mikrotikSnmpInterfaces($nas); $snmpStatus=$snmp['status']; $interfaces=$snmp['interfaces']; }
        catch(Throwable $e) { $snmpStatus='error'; $details['snmp_error']=mb_substr($e->getMessage(),0,450); }
    }
    $db->beginTransaction();
    try {
        $db->prepare('INSERT INTO mikrotik_monitor_samples
        (nas_id,checked_at,api_status,snmp_status,router_identity,router_version,routerboard_model,uptime_seconds,cpu_load,total_memory,free_memory,temperature_c,interface_count,details)
        VALUES (:id,:at,:api,:snmp,:identity,:version,:model,:uptime,:cpu,:total,:free,:temp,:count,:details)')
        ->execute(['id'=>$nas['id'],'at'=>$now,'api'=>$apiStatus,'snmp'=>$snmpStatus,'identity'=>$identity,'version'=>$version,
        'model'=>$model,'uptime'=>$uptime,'cpu'=>$cpu,'total'=>$totalMem,'free'=>$freeMem,'temp'=>$temperature,
        'count'=>count($interfaces),'details'=>json_encode($details,JSON_UNESCAPED_UNICODE)]);
        foreach($interfaces as $iface) {
            $q=$db->prepare('SELECT in_octets,out_octets,checked_at FROM mikrotik_interface_samples WHERE nas_id=:nas AND if_index=:idx ORDER BY id DESC LIMIT 1');
            $q->execute(['nas'=>$nas['id'],'idx'=>$iface['if_index']]); $old=$q->fetch(PDO::FETCH_ASSOC);
            $inBps=$outBps=null;
            if($old && $old['checked_at']<$now) {
                $elapsed=max(1,strtotime($now)-strtotime($old['checked_at']));
                if($iface['in_octets']!==null && (int)$iface['in_octets'] >= (int)$old['in_octets']) $inBps=(int)round(((int)$iface['in_octets']-(int)$old['in_octets'])*8/$elapsed);
                if($iface['out_octets']!==null && (int)$iface['out_octets'] >= (int)$old['out_octets']) $outBps=(int)round(((int)$iface['out_octets']-(int)$old['out_octets'])*8/$elapsed);
            }
            $db->prepare('INSERT INTO mikrotik_interface_samples (nas_id,if_index,if_name,checked_at,in_octets,out_octets,in_bps,out_bps)
            VALUES (:nas,:idx,:name,:at,:in,:out,:inbps,:outbps)')
            ->execute(['nas'=>$nas['id'],'idx'=>$iface['if_index'],'name'=>$iface['if_name'],'at'=>$now,'in'=>$iface['in_octets'],
            'out'=>$iface['out_octets'],'inbps'=>$inBps,'outbps'=>$outBps]);
        }
        $q=$db->prepare('SELECT api_status FROM mikrotik_monitor_samples WHERE nas_id=:id ORDER BY id DESC LIMIT 1 OFFSET 1');
        $q->execute(['id'=>$nas['id']]); $oldStatus=$q->fetchColumn();
        if($oldStatus!==false && $oldStatus!==$apiStatus) {
            $db->prepare('INSERT INTO mikrotik_monitor_events (nas_id,event_type,severity,message) VALUES (:id,:type,:severity,:message)')
            ->execute(['id'=>$nas['id'],'type'=>$apiStatus==='success'?'router_recovered':'router_unreachable',
            'severity'=>$apiStatus==='success'?'info':'critical','message'=>$apiStatus==='success'?'Router API connectivity recovered':'Router API connectivity lost']);
            $transitionEvent=$apiStatus==='success'?'router_recovered':'router_unreachable';
        }
        $db->prepare('UPDATE nas_devices SET monitor_last_status=:status,monitor_last_check=:at,monitor_last_error=:error WHERE id=:id')
        ->execute(['status'=>$apiStatus,'at'=>$now,'error'=>$apiStatus==='success'?null:($details['api_error']??'Monitoring failed'),'id'=>$nas['id']]);
        $db->commit();
    } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
    try {
        telegramNotifyMikrotikPoll($nas, [
            'api_status'=>$apiStatus, 'snmp_status'=>$snmpStatus, 'cpu_load'=>$cpu,
            'total_memory'=>$totalMem, 'free_memory'=>$freeMem,
        ], $transitionEvent);
    } catch (Throwable $e) { error_log('MikroTik Telegram notification error: ' . $e->getMessage()); }
    return ['nas_id'=>(int)$nas['id'],'api_status'=>$apiStatus,'snmp_status'=>$snmpStatus,'interfaces'=>count($interfaces)];
}
