<?php
// pages/attributes.php — مدیریت RADIUS Attributeها و Vendorها (فقط ادمین)
require_once __DIR__ . '/../includes/account_helpers.php';
require_once __DIR__ . '/../includes/radius_attrs.php';
if (!isAdmin()) { http_response_code(403); die(__('admin_only')); }
$pageTitle = __('radius_attributes');
$panelDb = getPanelDB();
$message = ''; $messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && verifyCsrf($_POST['csrf_token'] ?? '')) {
    $postAction = $_POST['action'] ?? '';
    try {
        if ($postAction === 'add_vendor') {
            $r = addRadiusVendor(trim($_POST['vendor_name']??''), $_POST['vendor_id']!==''?(int)$_POST['vendor_id']:null, trim($_POST['vendor_description']??'')?:null);
            $message=$r['message']; $messageType=$r['success']?'success':'error';
            if($r['success']) logActivity($_SESSION['user_id'],$_SESSION['username'],'vendor_added','radius_vendors',$r['id'],$_POST['vendor_name']);
        } elseif ($postAction === 'edit_vendor') {
            $r = updateRadiusVendor((int)$_POST['vendor_id_pk'], trim($_POST['vendor_name']??''), $_POST['vendor_vendor_id']!==''?(int)$_POST['vendor_vendor_id']:null, trim($_POST['vendor_description']??'')?:null);
            $message=$r['message']; $messageType=$r['success']?'success':'error';
        } elseif ($postAction === 'delete_vendor') {
            $r = deleteRadiusVendor((int)$_POST['vendor_id_pk']);
            $message=$r['message']; $messageType=$r['success']?'success':'error';
        } elseif ($postAction === 'add_attr') {
            $r = addRadiusAttribute(['vendor_id'=>$_POST['attr_vendor_id']!==''?(int)$_POST['attr_vendor_id']:null,'name'=>trim($_POST['attr_name']??''),'attr_type'=>$_POST['attr_type']??'string','radius_table'=>$_POST['radius_table']??'radcheck','radius_op'=>$_POST['radius_op']??':=','is_default'=>isset($_POST['is_default'])?1:0,'sort_order'=>(int)($_POST['sort_order']??999),'description'=>trim($_POST['attr_description']??'')?:null]);
            $message=$r['message']; $messageType=$r['success']?'success':'error';
            if($r['success']) logActivity($_SESSION['user_id'],$_SESSION['username'],'radius_attr_added','radius_attributes',$r['id'],$_POST['attr_name']);
        } elseif ($postAction === 'edit_attr') {
            $r = updateRadiusAttribute((int)$_POST['attr_id'], ['vendor_id'=>$_POST['attr_vendor_id']!==''?(int)$_POST['attr_vendor_id']:null,'name'=>trim($_POST['attr_name']??''),'attr_type'=>$_POST['attr_type']??'string','radius_table'=>$_POST['radius_table']??'radcheck','radius_op'=>$_POST['radius_op']??':=','is_default'=>isset($_POST['is_default'])?1:0,'sort_order'=>(int)($_POST['sort_order']??999),'description'=>trim($_POST['attr_description']??'')?:null]);
            $message=$r['message']; $messageType=$r['success']?'success':'error';
        } elseif ($postAction === 'delete_attr') {
            $r = deleteRadiusAttribute((int)$_POST['attr_id']);
            $message=$r['message']; $messageType=$r['success']?'success':'error';
        }
    } catch (Throwable $e) { $message=__('error_prefix').$e->getMessage(); $messageType='error'; }
}

$vendors = getRadiusVendors();
$selectedVendorId = isset($_GET['vendor']) ? (int)$_GET['vendor'] : null;
$attributes = getRadiusAttributes($selectedVendorId);

// Helper for inline JS escaping
function jsEscapeAttr(?string $s): string {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

require_once __DIR__ . '/../includes/layout_header.php';
?>

<div class="card">
    <div class="card-header">
        <div><h2 class="card-title"><?php echo icon('settings'); ?> <?php echo __("radius_attributes"); ?></h2>
        <div class="card-subtitle"><?php echo __e("attributes_subtitle"); ?></div></div>
    </div>
    <?php if ($message): ?><div class="alert alert-<?php echo $messageType; ?>" style="margin:16px 20px 0;"><?php echo e($message); ?></div><?php endif; ?>

    <!-- Tabs -->
    <div style="display:flex; gap:0; border-bottom:2px solid var(--border-color); margin:16px 20px 0;">
        <button type="button" id="tab-btn-vendors" onclick="switchTab('vendors')" style="padding:10px 20px; border:none; background:none; cursor:pointer; font-weight:600; color:var(--accent); border-bottom:2px solid var(--accent); margin-bottom:-2px;"><?php echo __('vendors'); ?></button>
        <button type="button" id="tab-btn-attrs" onclick="switchTab('attributes')" style="padding:10px 20px; border:none; background:none; cursor:pointer; font-weight:600; color:var(--text-muted); margin-bottom:-2px;"><?php echo __('attributes'); ?></button>
    </div>

    <!-- ═══════════════ VENDORS TAB ═══════════════ -->
    <div id="tab-vendors" style="padding:20px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <span><strong><?php echo count($vendors); ?></strong> <?php echo __("vendors_registered"); ?></span>
            <button type="button" class="btn btn-primary btn-sm" onclick="toggle('vendor-form')"><?php echo __('add_vendor'); ?></button>
        </div>

        <div id="vendor-form" style="display:none; padding:16px; background:var(--bg-body); border-radius:8px; margin-bottom:12px;">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>">
                <input type="hidden" name="action" value="add_vendor">
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr auto; gap:8px; align-items:end;">
                    <div><label style="font-size:0.8rem;"><?php echo __('name_req'); ?></label><input name="vendor_name" required class="input" style="width:100%;"></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('vendor_id'); ?></label><input name="vendor_id" type="number" class="input" style="width:100%;" placeholder="<?php echo __e('vendor_example'); ?>"></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('description'); ?></label><input name="vendor_description" class="input" style="width:100%;"></div>
                    <div><button type="submit" class="btn btn-success btn-sm"><?php echo __('save'); ?></button> <button type="button" class="btn btn-secondary btn-sm" onclick="toggle('vendor-form')"><?php echo __('cancel'); ?></button></div>
                </div>
            </form>
        </div>

        <?php if (empty($vendors)): ?>
            <div class="empty-state"><?php echo __('no_vendor_registered'); ?></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>#</th><th><?php echo __('name_label'); ?></th><th><?php echo __('vendor_id'); ?></th><th><?php echo __('description'); ?></th><th><?php echo __('actions'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($vendors as $v):
                    $vName = htmlspecialchars($v['name'], ENT_QUOTES, 'UTF-8');
                    $vDesc = htmlspecialchars($v['description'] ?? '', ENT_QUOTES, 'UTF-8');
                    ?>
                <tr>
                    <td class="mono"><?php echo $v['id']; ?></td>
                    <td><strong><?php echo e($v['name']); ?></strong></td>
                    <td class="mono"><?php echo $v['vendor_id'] ?: '-'; ?></td>
                    <td class="text-muted"><?php echo e($v['description']) ?: '-'; ?></td>
                    <td>
                        <a href="?vendor=<?php echo $v['id']; ?>" class="btn btn-sm btn-secondary" onclick="document.getElementById('vendor-filter').value='<?php echo $v['id']; ?>';switchTab('attributes');return false;"><?php echo __('attributes'); ?></a>
                        <button type="button" class="btn btn-sm btn-secondary" onclick="editVendor('<?php echo $v['id']; ?>','<?php echo $vName; ?>','<?php echo $v['vendor_id']??''; ?>','<?php echo $vDesc; ?>')">✏️</button>
                        <form method="POST" style="display:inline" onsubmit="return confirm(__('delete_vendor_confirm'))"><input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>"><input type="hidden" name="action" value="delete_vendor"><input type="hidden" name="vendor_id_pk" value="<?php echo $v['id']; ?>"><button class="btn btn-sm btn-danger">🗑</button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>

        <div id="edit-vendor-form" style="display:none; margin-top:12px; padding:16px; background:var(--bg-body); border-radius:8px;">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>"><input type="hidden" name="action" value="edit_vendor"><input type="hidden" name="vendor_id_pk" id="ev-id">
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr auto; gap:8px; align-items:end;">
                    <div><label style="font-size:0.8rem;"><?php echo __('name_req'); ?></label><input name="vendor_name" id="ev-name" required class="input" style="width:100%;"></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('vendor_id'); ?></label><input name="vendor_vendor_id" id="ev-vid" type="number" class="input" style="width:100%;"></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('description'); ?></label><input name="vendor_description" id="ev-desc" class="input" style="width:100%;"></div>
                    <div><button type="submit" class="btn btn-success btn-sm"><?php echo __('update'); ?></button> <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('edit-vendor-form').style.display='none'"><?php echo __('cancel'); ?></button></div>
                </div>
            </form>
        </div>
    </div>

    <!-- ═══════════════ ATTRIBUTES TAB ═══════════════ -->
    <div id="tab-attributes" style="display:none; padding:20px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <div style="display:flex; gap:8px; align-items:center;">
                <select id="vendor-filter" onchange="if(this.value)window.location='?vendor='+this.value;else window.location='attributes.php';" class="input" style="width:200px;">
                    <option value=""><?php echo __('all_vendors'); ?></option>
                    <?php foreach($vendors as $v): ?>
                    <option value="<?php echo $v['id']; ?>" <?php echo $selectedVendorId==$v['id']?'selected':''; ?>><?php echo e($v['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <span><strong><?php echo count($attributes); ?></strong> Attribute</span>
            </div>
            <button type="button" class="btn btn-primary btn-sm" onclick="toggle('attr-form')"><?php echo __('add_attribute'); ?></button>
        </div>

        <div id="attr-form" style="display:none; padding:16px; background:var(--bg-body); border-radius:8px; margin-bottom:12px;">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>"><input type="hidden" name="action" value="add_attr">
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end;">
                    <div><label style="font-size:0.8rem;"><?php echo __('name_req'); ?></label><input name="attr_name" required class="input" style="width:100%;" placeholder="<?php echo __e('attr_example'); ?>"></div>
                    <div><label style="font-size:0.8rem;">Vendor</label><select name="attr_vendor_id" class="input" style="width:100%;"><option value="">IETF</option><?php foreach($vendors as $v){if($v['id']==1)continue;echo "<option value=\"{$v['id']}\">".e($v['name'])."</option>";} ?></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('type'); ?></label><select name="attr_type" class="input" style="width:100%;"><?php foreach(['string'=>__('type_string'),'integer'=>__('type_integer'),'ipaddr'=>'IPv4','ipv6addr'=>'IPv6','ipv6prefix'=>__('type_ipv6prefix'),'octets'=>__('type_octets'),'date'=>__('type_date'),'ifid'=>'Interface ID'] as $k=>$l) echo "<option value=\"$k\">$l</option>"; ?></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('table'); ?></label><select name="radius_table" class="input" style="width:100%;"><option value="radcheck">radcheck</option><option value="radreply">radreply</option></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('operator'); ?></label><select name="radius_op" class="input" style="width:100%;"><option value=":=">:=</option><option value="==">==</option><option value="+=">+=</option><option value="-=">-=</option></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('order'); ?></label><input name="sort_order" type="number" value="999" class="input" style="width:100%;"></div>
                    <div style="grid-column:1/-1;"><label style="font-size:0.8rem;"><?php echo __('description'); ?></label><input name="attr_description" class="input" style="width:100%;"></div>
                    <div style="grid-column:1/-1;"><label><input type="checkbox" name="is_default" value="1" checked> پیش‌فرض (در فرم اکانت نمایش داده شود)</label></div>
                </div>
                <div style="margin-top:8px;"><button type="submit" class="btn btn-success btn-sm"><?php echo __('save'); ?></button> <button type="button" class="btn btn-secondary btn-sm" onclick="toggle('attr-form')"><?php echo __('cancel'); ?></button></div>
            </form>
        </div>

        <?php if (empty($attributes)): ?>
            <div class="empty-state"><?php echo __('no_attribute_found'); ?></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>#</th><th><?php echo __('name_label'); ?></th><th>Vendor</th><th><?php echo __('type'); ?></th><th><?php echo __('table'); ?></th><th>Op</th><th><?php echo __('default'); ?></th><th><?php echo __('actions'); ?></th></tr></thead>
                <tbody>
                <?php foreach($attributes as $attr): ?>
                <tr>
                    <td class="mono"><?php echo $attr['id']; ?></td>
                    <td><strong><?php echo e($attr['name']); ?></strong><?php if($attr['description']):?><br><small class="text-muted"><?php echo e($attr['description']); ?></small><?php endif; ?></td>
                    <td><?php echo e($attr['vendor_name']??'IETF'); ?></td>
                    <td><span class="badge"><?php echo e($attr['attr_type']); ?></span></td>
                    <td class="mono"><?php echo e($attr['radius_table']); ?></td>
                    <td class="mono"><?php echo e($attr['radius_op']); ?></td>
                    <td><?php echo $attr['is_default']?'✅':'—'; ?></td>
                    <td>
                        <button type="button" class="btn btn-sm btn-secondary" onclick='editAttr(<?php echo json_encode($attr, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'>✏️</button>
                        <form method="POST" style="display:inline" onsubmit="return confirm(__('delete_confirm'))"><input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>"><input type="hidden" name="action" value="delete_attr"><input type="hidden" name="attr_id" value="<?php echo $attr['id']; ?>"><button class="btn btn-sm btn-danger">🗑</button></form>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>

        <div id="edit-attr-form" style="display:none; margin-top:12px; padding:16px; background:var(--bg-body); border-radius:8px;">
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo csrfToken(); ?>"><input type="hidden" name="action" value="edit_attr"><input type="hidden" name="attr_id" id="ea-id">
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:8px; align-items:end;">
                    <div><label style="font-size:0.8rem;"><?php echo __('name_req'); ?></label><input name="attr_name" id="ea-name" required class="input" style="width:100%;"></div>
                    <div><label style="font-size:0.8rem;">Vendor</label><select name="attr_vendor_id" id="ea-vendor" class="input" style="width:100%;"><option value="">IETF</option><?php foreach($vendors as $v){if($v['id']==1)continue;echo "<option value=\"{$v['id']}\">".e($v['name'])."</option>";} ?></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('type'); ?></label><select name="attr_type" id="ea-type" class="input" style="width:100%;"><?php foreach(['string'=>__('type_string'),'integer'=>__('type_integer'),'ipaddr'=>'IPv4','ipv6addr'=>'IPv6','ipv6prefix'=>__('type_ipv6prefix'),'octets'=>__('type_octets'),'date'=>__('type_date'),'ifid'=>'Interface ID'] as $k=>$l) echo "<option value=\"$k\">$l</option>"; ?></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('table'); ?></label><select name="radius_table" id="ea-table" class="input" style="width:100%;"><option value="radcheck">radcheck</option><option value="radreply">radreply</option></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('operator'); ?></label><select name="radius_op" id="ea-op" class="input" style="width:100%;"><option value=":=">:=</option><option value="==">==</option><option value="+=">+=</option><option value="-=">-=</option></select></div>
                    <div><label style="font-size:0.8rem;"><?php echo __('order'); ?></label><input name="sort_order" id="ea-sort" type="number" class="input" style="width:100%;"></div>
                    <div style="grid-column:1/-1;"><label style="font-size:0.8rem;"><?php echo __('description'); ?></label><input name="attr_description" id="ea-desc" class="input" style="width:100%;"></div>
                    <div style="grid-column:1/-1;"><label><input type="checkbox" name="is_default" id="ea-default" value="1"> پیش‌فرض</label></div>
                </div>
                <div style="margin-top:8px;"><button type="submit" class="btn btn-success btn-sm"><?php echo __('update'); ?></button> <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('edit-attr-form').style.display='none'"><?php echo __('cancel'); ?></button></div>
            </form>
        </div>
    </div>
</div>

<script>
function switchTab(name) {
    document.getElementById('tab-vendors').style.display = (name==='vendors')?'block':'none';
    document.getElementById('tab-attributes').style.display = (name==='attributes')?'block':'none';
    var vb=document.getElementById('tab-btn-vendors'), ab=document.getElementById('tab-btn-attrs');
    if(!vb||!ab)return;
    vb.style.color='var(--text-muted)';
    vb.style.borderBottom='none';
    ab.style.color='var(--text-muted)';
    ab.style.borderBottom='none';
    if(name==='vendors'){vb.style.color='var(--accent)';vb.style.borderBottom='2px solid var(--accent)';}
    else{ab.style.color='var(--accent)';ab.style.borderBottom='2px solid var(--accent)';}
}
function toggle(id) {
    var e=document.getElementById(id);
    if(!e)return;
    e.style.display = (e.style.display==='none'||e.style.display==='') ? 'block' : 'none';
}
function editVendor(id, name, vid, desc) {
    document.getElementById('ev-id').value=id;
    document.getElementById('ev-name').value=name;
    document.getElementById('ev-vid').value=vid;
    document.getElementById('ev-desc').value=desc;
    document.getElementById('edit-vendor-form').style.display='block';
}
function editAttr(a) {
    document.getElementById('ea-id').value=a.id;
    document.getElementById('ea-name').value=a.name;
    document.getElementById('ea-vendor').value=a.vendor_id||'';
    document.getElementById('ea-type').value=a.attr_type;
    document.getElementById('ea-table').value=a.radius_table;
    document.getElementById('ea-op').value=a.radius_op;
    document.getElementById('ea-sort').value=a.sort_order;
    document.getElementById('ea-desc').value=a.description||'';
    document.getElementById('ea-default').checked=(a.is_default==1);
    document.getElementById('edit-attr-form').style.display='block';
}
<?php if($selectedVendorId): ?>
document.addEventListener('DOMContentLoaded',function(){switchTab('attributes');});
<?php endif; ?>
</script>
<?php require_once __DIR__ . '/../includes/layout_footer.php';
