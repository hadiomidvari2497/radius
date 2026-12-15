<?php
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/permissions.php';
require_once __DIR__ . '/../includes/mikrotik_api.php';
requirePermission('nas.manage');

$panelDb=getPanelDB();
$nasId=(int)($_GET['id']??$_POST['nas_id']??0);
$stmt=$panelDb->prepare('SELECT * FROM nas_devices WHERE id=:id');
$stmt->execute(['id'=>$nasId]); $nas=$stmt->fetch();
if(!$nas){http_response_code(404);die('NAS not found.');}
$returnUrl=APP_BASE_URL.'/pages/nas_api.php?id='.$nasId;

if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!verifyCsrf($_POST['csrf_token']??'')) redirectWithMessage($returnUrl,'درخواست نامعتبر است.','error');
 $action=$_POST['action']??'';
 if($action==='save'){
  $host=trim($_POST['api_host']??'');
  $port=(int)($_POST['api_port']??8728);
  $username=trim($_POST['api_username']??'');
  $password=(string)($_POST['api_password']??'');
  $enabled=isset($_POST['api_enabled'])?1:0;
  $sync=isset($_POST['api_sync_enabled'])?1:0;
  if($host===''||$port<1||$port>65535||$username==='') redirectWithMessage($returnUrl,'آدرس، پورت معتبر و نام کاربری API الزامی است.','error');
  if($enabled && !$password && empty($nas['api_password_enc'])) redirectWithMessage($returnUrl,'برای فعال‌سازی API باید رمز عبور را وارد کنید.','error');
  try{
   $before = [
    'api_host' => $nas['api_host'], 'api_port' => (int) $nas['api_port'],
    'api_username' => $nas['api_username'], 'api_enabled' => (int) $nas['api_enabled'],
    'api_sync_enabled' => (int) $nas['api_sync_enabled'],
   ];
   $encrypted=$password!==''?encryptMikrotikPassword($password):$nas['api_password_enc'];
   $up=$panelDb->prepare('UPDATE nas_devices SET api_host=:host,api_port=:port,api_username=:username,api_password_enc=:password,api_enabled=:enabled,api_sync_enabled=:sync,api_last_error=NULL WHERE id=:id');
   $up->execute(['host'=>$host,'port'=>$port,'username'=>$username,'password'=>$encrypted,'enabled'=>$enabled,'sync'=>$enabled?$sync:0,'id'=>$nasId]);
   $after = [
    'api_host' => $host, 'api_port' => $port, 'api_username' => $username,
    'api_enabled' => $enabled, 'api_sync_enabled' => ($enabled ? $sync : 0),
    'api_password_changed' => ($password !== ''),
   ];
   logActivity($_SESSION['user_id'],$_SESSION['username'],'mikrotik_api_settings_updated','nas',$nasId,'MikroTik API settings updated',$before,$after);
   redirectWithMessage($returnUrl,'تنظیمات API میکروتیک ذخیره شد.','success');
  }catch(Throwable $e){error_log('MikroTik settings save failed: '.$e->getMessage());redirectWithMessage($returnUrl,'ذخیره تنظیمات ناموفق بود: '.$e->getMessage(),'error');}
 }
 if($action==='test'){
  try{
   $fresh=$panelDb->prepare('SELECT * FROM nas_devices WHERE id=:id');$fresh->execute(['id'=>$nasId]);$current=$fresh->fetch();
   if(empty($current['api_enabled'])||empty($current['api_password_enc']))throw new RuntimeException('ابتدا تنظیمات API را ذخیره و فعال کنید.');
   $client=connectMikrotikNas($current);
   try{$identity=$client->identity();$sessions=$client->activePpp();}finally{$client->close();}
   $supported=0;foreach($sessions as $s)if(in_array(strtolower($s['service']??''),['ovpn','l2tp'],true))$supported++;
   $panelDb->prepare("UPDATE nas_devices SET api_last_check=NOW(),api_last_status='success',api_last_error=NULL WHERE id=:id")->execute(['id'=>$nasId]);
   redirectWithMessage($returnUrl,'اتصال موفق بود؛ روتر: '.$identity.'، نشست‌های OVPN/L2TP: '.$supported,'success');
  }catch(Throwable $e){
   $msg=mb_substr($e->getMessage(),0,480);
   $panelDb->prepare("UPDATE nas_devices SET api_last_check=NOW(),api_last_status='error',api_last_error=:e WHERE id=:id")->execute(['e'=>$msg,'id'=>$nasId]);
   redirectWithMessage($returnUrl,'تست اتصال ناموفق بود: '.$msg,'error');
  }
 }
}

$stmt=$panelDb->prepare('SELECT * FROM nas_devices WHERE id=:id');$stmt->execute(['id'=>$nasId]);$nas=$stmt->fetch();
$logs=$panelDb->prepare('SELECT * FROM mikrotik_reconcile_logs WHERE nas_id=:id ORDER BY id DESC LIMIT 10');$logs->execute(['id'=>$nasId]);$recentLogs=$logs->fetchAll();
$pageTitle='تنظیمات API میکروتیک';
require_once __DIR__.'/../includes/layout_header.php';
?>
<div class="card">
 <div class="card-header"><div><h2 class="card-title">اتصال API روتر: <?php echo e($nas['name']); ?></h2><div class="card-subtitle">پشتیبانی از OVPN و L2TP از طریق PPP Active</div></div><a class="btn btn-secondary" href="<?php echo APP_BASE_URL; ?>/pages/nas.php">بازگشت به NASها</a></div>
 <form method="POST">
  <?php echo csrfField(); ?><input type="hidden" name="nas_id" value="<?php echo $nasId; ?>"><input type="hidden" name="action" value="save">
  <div class="form-row">
   <div class="form-group"><label class="form-label">آدرس یا IP روتر</label><input class="form-control" name="api_host" required value="<?php echo e($nas['api_host']?:$nas['nas_ip']); ?>" placeholder="router.example.com"><div class="form-hint">آدرس IP یا نام میزبان قابل دسترس روتر را وارد کنید.</div></div>
   <div class="form-group"><label class="form-label">پورت API معمولی</label><input class="form-control" type="number" name="api_port" min="1" max="65535" required value="<?php echo (int)($nas['api_port']?:8728)===8729?8728:(int)($nas['api_port']?:8728); ?>"></div>
  </div>
  <div class="form-row">
   <div class="form-group"><label class="form-label">نام کاربری API</label><input class="form-control" name="api_username" required autocomplete="off" value="<?php echo e($nas['api_username']??''); ?>"></div>
   <div class="form-group"><label class="form-label">رمز عبور API</label><input class="form-control" type="password" name="api_password" autocomplete="new-password" placeholder="<?php echo $nas['api_password_enc']?'برای حفظ رمز فعلی خالی بگذارید':'رمز کاربر API'; ?>"><div class="form-hint">رمز به‌صورت AES-256-GCM رمزنگاری می‌شود و در لاگ نمایش داده نمی‌شود.</div></div>
  </div>
  <div class="form-row">
   <div class="form-group"><label><input type="checkbox" name="api_enabled" value="1" <?php echo $nas['api_enabled']?'checked':''; ?>> فعال بودن اتصال API</label><div class="form-hint">برای شروع، ابتدا ذخیره کنید و سپس تست اتصال بگیرید.</div></div>
   <div class="form-group"><label><input type="checkbox" name="api_sync_enabled" value="1" <?php echo $nas['api_sync_enabled']?'checked':''; ?>> فعال بودن اصلاح خودکار نشست‌ها</label><div class="form-hint">تا زمانی که Cron تنظیم نشود، بررسی دوره‌ای اجرا نمی‌شود.</div></div>
  </div>
  <button class="btn btn-primary" type="submit">ذخیره تنظیمات</button>
 </form>
 <div class="divider" style="margin:20px 0"></div>
 <form method="POST"><?php echo csrfField(); ?><input type="hidden" name="nas_id" value="<?php echo $nasId; ?>"><input type="hidden" name="action" value="test"><button class="btn btn-secondary" type="submit" <?php echo !$nas['api_enabled']?'disabled':''; ?>>تست اتصال و خواندن نشست‌ها</button></form>
 <div class="form-hint" style="margin-top:14px">وضعیت آخرین بررسی: <strong><?php echo e($nas['api_last_status']?:'بررسی نشده'); ?></strong> · زمان: <?php echo e($nas['api_last_check']?:'-'); ?> · نشست اصلاح‌شده در اجرای آخر: <?php echo (int)$nas['api_last_reconciled']; ?></div>
 <?php if(!empty($nas['api_last_error'])): ?><div class="alert alert-danger" style="margin-top:10px"><?php echo e($nas['api_last_error']); ?></div><?php endif; ?>
</div>
<div class="card">
 <div class="card-header"><div><h2 class="card-title">آخرین گزارش‌های تطبیق</h2><div class="card-subtitle">۱۰ اجرای آخر برای این روتر</div></div></div>
 <?php if(!$recentLogs): ?><div class="empty-state">هنوز گزارشی ثبت نشده است.</div><?php else: ?>
 <div class="table-wrap"><table class="data-table"><thead><tr><th>زمان</th><th>وضعیت</th><th>نشست فعال روتر</th><th>رکورد باز RADIUS</th><th>اصلاح‌شده</th><th>مبهم / دست‌نخورده</th><th>جزئیات</th></tr></thead><tbody>
 <?php foreach($recentLogs as $log): ?><tr><td><?php echo e($log['created_at']); ?></td><td><?php echo e($log['status']); ?></td><td><?php echo (int)$log['router_active_ppp']; ?></td><td><?php echo (int)$log['radacct_open_before']; ?></td><td><?php echo (int)$log['closed_sessions']; ?></td><td><?php echo (int)$log['preserved_ambiguous']; ?></td><td><?php echo e($log['details']); ?></td></tr><?php endforeach; ?>
 </tbody></table></div><?php endif; ?>
</div>
<div class="card"><h3 class="card-title">پیش‌نیازهای روتر</h3><ul><li>سرویس API معمولی روی پورت TCP/8728 فعال باشد (نه API-SSL).</li><li>برای این اتصال نیازی به گواهی SSL نیست؛ API معمولی رمزنگاری ندارد، پس پورت 8728 را فقط برای IP سرور پنل باز کنید و ترجیحاً ارتباط را از VPN عبور دهید.</li><li>کاربر API اختصاصی با حداقل دسترسی لازم برای خواندن PPP Active و System Identity بسازید.</li><li>در فایروال MikroTik دسترسی پورت TCP/8728 را فقط به IP سرور پنل محدود کنید.</li></ul><p class="form-hint">کلید رمزنگاری MIKROTIK_CREDENTIAL_KEY باید در فایل .env سرور تنظیم شده باشد. راهنمای کامل در MIKROTIK_RECONCILIATION.md قرار دارد.</p></div>
<?php require_once __DIR__.'/../includes/layout_footer.php'; ?>
