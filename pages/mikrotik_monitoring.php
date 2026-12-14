<?php
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/mikrotik_monitor.php';
requirePermission('nas.manage');
$db=getPanelDB();
if($_SERVER['REQUEST_METHOD']==='POST'){
    if(!verifyCsrf($_POST['csrf_token']??'')) redirectWithMessage(APP_BASE_URL.'/pages/mikrotik_monitoring.php','درخواست نامعتبر است.','error');
    $id=(int)($_POST['nas_id']??0);
    $q=$db->prepare('SELECT * FROM nas_devices WHERE id=:id'); $q->execute(['id'=>$id]); $nas=$q->fetch();
    if(!$nas) redirectWithMessage(APP_BASE_URL.'/pages/mikrotik_monitoring.php','NAS پیدا نشد.','error');
    $monitor=isset($_POST['monitor_enabled'])?1:0; $snmp=isset($_POST['snmp_enabled'])?1:0;
    $interval=max(30,min(3600,(int)($_POST['monitor_interval_seconds']??60)));
    $community=trim((string)($_POST['snmp_community']??''));
    try {
        $encrypted=$community!==''?encryptMikrotikPassword($community):$nas['snmp_community_enc'];
        if($snmp && !$encrypted) throw new RuntimeException('برای فعال‌سازی SNMP باید Community را وارد کنید.');
        if($snmp && !function_exists('snmp2_real_walk')) throw new RuntimeException('افزونه PHP SNMP نصب نیست؛ ابتدا آن را نصب و سپس فعال کنید.');
        $db->prepare('UPDATE nas_devices SET monitor_enabled=:monitor,snmp_enabled=:snmp,snmp_community_enc=:community,monitor_interval_seconds=:interval WHERE id=:id')
            ->execute(['monitor'=>$monitor,'snmp'=>$monitor?$snmp:0,'community'=>$encrypted,'interval'=>$interval,'id'=>$id]);
        logActivity($_SESSION['user_id'],$_SESSION['username'],'mikrotik_monitor_settings_updated','nas',$id,'MikroTik monitoring settings updated');
        redirectWithMessage(APP_BASE_URL.'/pages/mikrotik_monitoring.php','تنظیمات مانیتورینگ ذخیره شد.','success');
    } catch(Throwable $e) { redirectWithMessage(APP_BASE_URL.'/pages/mikrotik_monitoring.php','ذخیره تنظیمات ناموفق بود: '.$e->getMessage(),'error'); }
}
$nasRows=$db->query("SELECT n.*,s.checked_at,s.api_status,s.snmp_status,s.router_identity,s.router_version,s.routerboard_model,s.uptime_seconds,s.cpu_load,s.total_memory,s.free_memory,s.temperature_c,s.interface_count
FROM nas_devices n LEFT JOIN mikrotik_monitor_samples s ON s.id=(SELECT MAX(s2.id) FROM mikrotik_monitor_samples s2 WHERE s2.nas_id=n.id)
WHERE n.nas_type='mikrotik' ORDER BY n.name")->fetchAll();
$pageTitle='مانیتورینگ MikroTik';
require_once __DIR__.'/../includes/layout_header.php';
?>
<div class="card">
 <div class="card-header"><div><h2 class="card-title">مانیتورینگ روترها</h2><div class="card-subtitle">RouterOS API برای سلامت دستگاه و SNMP برای شمارنده‌های Interface</div></div></div>
 <div class="alert alert-info">این بخش فقط خواندنی است. هیچ تنظیمی روی روتر تغییر نمی‌دهد و هیچ کاربری را قطع نمی‌کند. برای SNMP، دسترسی شبکه را به IP سرور مانیتورینگ محدود کنید.</div>
 <?php if(!function_exists('snmp2_real_walk')): ?><div class="alert alert-warning">افزونه PHP SNMP در این محیط در دسترس نیست؛ مانیتورینگ API مستقل از آن کار می‌کند.</div><?php endif; ?>
 <?php if(!$nasRows): ?><div class="empty-state">هنوز روتر MikroTik ثبت نشده است.</div><?php endif; ?>
 <?php foreach($nasRows as $n): ?>
 <section style="border:1px solid var(--border);border-radius:12px;padding:16px;margin:14px 0">
  <div class="card-header"><div><h3 class="card-title"><?php echo e($n['name']); ?></h3><div class="card-subtitle mono"><?php echo e($n['nas_ip']); ?></div></div>
   <span class="badge <?php echo $n['monitor_last_status']==='success'?'status-active':'status-disabled'; ?>"><?php echo e($n['monitor_last_status']?:'غیرفعال'); ?></span></div>
  <div class="grid grid-4" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px;margin:14px 0">
   <div><small>CPU</small><h3><?php echo $n['cpu_load']===null?'-':(int)$n['cpu_load'].'%'; ?></h3></div>
   <div><small>RAM آزاد</small><h3><?php echo $n['free_memory']?e(mikrotikFormatBytes((int)$n['free_memory'])):'-'; ?></h3></div>
   <div><small>Uptime</small><h3><?php echo $n['uptime_seconds']?e(gmdate('d\d H\h i\m', (int)$n['uptime_seconds'])):'-'; ?></h3></div>
   <div><small>Interfaceهای SNMP</small><h3><?php echo (int)$n['interface_count']; ?></h3></div>
  </div>
  <div class="form-hint">آخرین نمونه: <?php echo e($n['checked_at']?:'هنوز نمونه‌ای ثبت نشده'); ?> · API: <?php echo e($n['api_status']?:'-'); ?> · SNMP: <?php echo e($n['snmp_status']?:'-'); ?> · نسخه: <?php echo e($n['router_version']?:'-'); ?> · مدل: <?php echo e($n['routerboard_model']?:'-'); ?></div>
  <?php
  $ifs=$db->prepare('SELECT if_name,in_bps,out_bps,checked_at FROM mikrotik_interface_samples WHERE nas_id=:nas1 AND id IN (SELECT MAX(id) FROM mikrotik_interface_samples WHERE nas_id=:nas2 GROUP BY if_index) ORDER BY if_name');
  $ifs->execute(['nas1'=>$n['id'],'nas2'=>$n['id']]); $interfaces=$ifs->fetchAll();
  ?>
  <?php if($interfaces): ?><div class="table-wrap" style="margin-top:12px"><table class="data-table"><thead><tr><th>Interface</th><th>دریافت</th><th>ارسال</th><th>نمونه</th></tr></thead><tbody>
  <?php foreach($interfaces as $i): ?><tr><td class="mono"><?php echo e($i['if_name']); ?></td><td><?php echo $i['in_bps']===null?'-':e(mikrotikFormatBits((int)$i['in_bps'])); ?></td><td><?php echo $i['out_bps']===null?'-':e(formatBits((int)$i['out_bps'])); ?></td><td><?php echo e($i['checked_at']); ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
  <form method="POST" style="margin-top:16px">
   <?php echo csrfField(); ?><input type="hidden" name="nas_id" value="<?php echo (int)$n['id']; ?>">
   <div class="form-row">
    <div class="form-group"><label><input type="checkbox" name="monitor_enabled" value="1" <?php echo $n['monitor_enabled']?'checked':''; ?>> فعال‌سازی مانیتورینگ API</label></div>
    <div class="form-group"><label><input type="checkbox" name="snmp_enabled" value="1" <?php echo $n['snmp_enabled']?'checked':''; ?>> فعال‌سازی SNMP</label></div>
    <div class="form-group"><label class="form-label">فاصله نمونه‌برداری (ثانیه)</label><input class="form-control" type="number" min="30" max="3600" name="monitor_interval_seconds" value="<?php echo (int)$n['monitor_interval_seconds']; ?>"></div>
   </div>
   <div class="form-group"><label class="form-label">SNMP Community</label><input class="form-control" type="password" name="snmp_community" autocomplete="new-password" placeholder="<?php echo $n['snmp_community_enc']?'برای حفظ مقدار فعلی خالی بگذارید':'Community اختصاصی و محدودشده'; ?>"></div>
   <button class="btn btn-primary" type="submit">ذخیره تنظیمات</button>
  </form>
 </section>
 <?php endforeach; ?>
</div>
<?php
function formatBytes(int $bytes): string { $units=['B','KB','MB','GB','TB']; $i=0; $v=(float)$bytes; while($v>=1024 && $i<count($units)-1){$v/=1024;$i++;} return number_format($v,1).' '.$units[$i]; }
function formatBits(int $bps): string { $units=['bps','Kbps','Mbps','Gbps']; $i=0; $v=(float)$bps; while($v>=1000 && $i<count($units)-1){$v/=1000;$i++;} return number_format($v,2).' '.$units[$i]; }
require_once __DIR__.'/../includes/layout_footer.php';
