<?php
require_once __DIR__ . '/config.php';
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<title>HD Radius | مدیریت کاربران</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
:root{font-family:Tahoma,Arial,sans-serif;color-scheme:light dark;--bg:var(--tg-theme-bg-color,#f3f5fa);--surface:var(--tg-theme-secondary-bg-color,#fff);--surface2:var(--tg-theme-section-bg-color,#f8f9fc);--ink:var(--tg-theme-text-color,#172033);--muted:var(--tg-theme-hint-color,#778197);--accent:var(--tg-theme-button-color,#5b55d9);--accentText:var(--tg-theme-button-text-color,#fff);--line:rgba(127,140,160,.2);--green:#169b69;--red:#d94d61;--amber:#b77a19;--shadow:0 12px 32px rgba(30,40,70,.07)}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);padding:calc(14px + env(safe-area-inset-top)) 13px calc(28px + env(safe-area-inset-bottom));font-size:14px}button,input,select,textarea{font:inherit}button{cursor:pointer}main{max-width:760px;margin:auto}.top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:4px 2px 17px}.brand{font-size:20px;font-weight:900;letter-spacing:-.4px}.sub{color:var(--muted);font-size:12px;margin-top:5px}.secure{border:1px solid var(--line);border-radius:999px;padding:8px 11px;font-size:11px;color:var(--muted);white-space:nowrap}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}.stat{background:var(--surface);border:1px solid var(--line);border-radius:16px;padding:13px 8px;box-shadow:var(--shadow)}.stat b{display:block;font-size:22px;font-weight:900;letter-spacing:-.5px}.stat span{display:block;font-size:10px;color:var(--muted);margin-top:5px}.toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:20px 1px 10px}.section-title{font-size:16px;font-weight:900}.btn{border:0;border-radius:12px;padding:11px 14px;font-weight:800}.primary{background:var(--accent);color:var(--accentText)}.soft{background:var(--surface);border:1px solid var(--line);color:var(--ink)}.danger{background:rgba(217,77,97,.12);color:var(--red);border:1px solid rgba(217,77,97,.2)}.small{padding:8px 11px;font-size:12px}.filters{display:grid;grid-template-columns:1.6fr 1fr 1fr;gap:8px;margin:10px 0 12px}.field label{display:block;font-size:11px;font-weight:800;color:var(--muted);margin:0 0 7px}.field input,.field select,.field textarea{width:100%;border:1px solid var(--line);background:var(--surface);color:var(--ink);border-radius:12px;padding:12px;outline:none;min-width:0}.field textarea{min-height:76px;resize:vertical}.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--accent);box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 15%,transparent)}.list{display:grid;gap:9px}.user{background:var(--surface);border:1px solid var(--line);border-radius:16px;padding:13px;display:grid;grid-template-columns:minmax(0,1fr) auto;gap:10px;box-shadow:0 4px 16px rgba(30,40,70,.035)}.user-name{font-weight:900;font-size:15px;overflow-wrap:anywhere}.user-meta{font-size:11px;color:var(--muted);margin-top:7px;line-height:1.8}.user-side{display:flex;align-items:center;gap:6px;flex-direction:column;justify-content:center}.pill{display:inline-flex;align-items:center;border-radius:999px;padding:5px 9px;font-size:10px;font-weight:800;white-space:nowrap}.active{background:rgba(22,155,105,.12);color:var(--green)}.disabled{background:rgba(217,77,97,.12);color:var(--red)}.expired{background:rgba(183,122,25,.13);color:var(--amber)}.suspended{background:rgba(183,122,25,.13);color:var(--amber)}.empty{background:var(--surface);border:1px dashed var(--line);border-radius:16px;padding:30px 15px;text-align:center;color:var(--muted);line-height:1.9}.notice{display:none;margin:12px 0;padding:12px 14px;border-radius:13px;font-size:12px;line-height:1.8}.notice.show{display:block}.notice.error{background:rgba(217,77,97,.12);color:var(--red)}.notice.ok{background:rgba(22,155,105,.12);color:var(--green)}.overlay{display:none;position:fixed;inset:0;z-index:10;background:rgba(8,15,30,.55);padding:12px;align-items:flex-end;justify-content:center}.overlay.show{display:flex}.sheet{width:min(760px,100%);max-height:92dvh;overflow:auto;background:var(--bg);border:1px solid var(--line);border-radius:22px 22px 16px 16px;padding:15px;box-shadow:0 24px 80px rgba(0,0,0,.24)}.sheet-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;position:sticky;top:-15px;background:var(--bg);padding:5px 0 10px;z-index:2}.sheet-title{font-weight:900;font-size:16px}.close{border:1px solid var(--line);background:var(--surface);color:var(--ink);border-radius:10px;width:36px;height:36px;font-size:20px}.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:11px}.wide{grid-column:1/-1}.section-card{background:var(--surface);border:1px solid var(--line);border-radius:15px;padding:13px;margin:12px 0}.section-card h4{margin:0 0 10px;font-size:13px}.attrs{display:grid;grid-template-columns:1fr 1fr;gap:10px}.attr-hint{font-size:10px;color:var(--muted);margin-top:4px;line-height:1.6}.actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}.actions .btn{flex:1;min-width:110px}.history{font-size:11px;line-height:1.9;color:var(--muted);border-top:1px solid var(--line);padding-top:8px;margin-top:8px}.quota{font-size:11px;color:var(--muted);margin-top:7px}.loading{padding:22px;text-align:center;color:var(--muted)}.footer{text-align:center;color:var(--muted);font-size:10px;margin:22px 0 4px}
@media(max-width:520px){.stats{grid-template-columns:repeat(2,1fr)}.filters{grid-template-columns:1fr 1fr}.filters .field:first-child{grid-column:1/-1}.form-grid,.attrs{grid-template-columns:1fr}.user{padding:11px}.user-side .btn{padding:8px}.toolbar{margin-top:16px}}
</style>
</head>
<body>
<main>
<header class="top">
 <div><div class="brand">HD Radius</div><div class="sub" id="who">در حال بررسی دسترسی امن…</div></div>
 <div class="secure">🛡️ مدیریت کاربران</div>
</header>
<div id="notice" class="notice"></div>
<section class="stats">
 <div class="stat"><b id="total">—</b><span>کل کاربران</span></div>
 <div class="stat"><b id="activeCount">—</b><span>فعال</span></div>
 <div class="stat"><b id="expiredCount">—</b><span>منقضی</span></div>
 <div class="stat"><b id="disabledCount">—</b><span>غیرفعال</span></div>
</section>
<div class="toolbar"><div class="section-title">فهرست کاربران</div><button class="btn primary" id="newUser">＋ کاربر جدید</button></div>
<div class="filters">
 <div class="field"><label for="query">جست‌وجو</label><input id="query" placeholder="نام کاربری، نام یا موبایل…" autocomplete="off"></div>
 <div class="field"><label for="filterStatus">وضعیت</label><select id="filterStatus"><option value="">همه وضعیت‌ها</option><option value="active">فعال</option><option value="disabled">غیرفعال</option><option value="expired">منقضی</option><option value="suspended">محدودشده</option></select></div>
 <div class="field"><label for="filterGroup">گروه</label><select id="filterGroup"><option value="">همه گروه‌ها</option></select></div>
</div>
<div id="users" class="list"><div class="empty">در حال دریافت کاربران…</div></div>
<button class="btn soft" id="loadMore" type="button" style="width:100%;margin-top:12px" hidden>نمایش کاربران بیشتر</button>
<div class="footer">تمام عملیات با سطح دسترسی حساب متصل‌شده و مالکیت اکانت کنترل می‌شود.</div>
</main>

<div class="overlay" id="editor">
 <section class="sheet">
  <div class="sheet-head"><div class="sheet-title" id="editorTitle">کاربر جدید</div><button class="close" type="button" data-close>×</button></div>
  <form id="accountForm">
   <input type="hidden" id="accountId">
   <div class="section-card">
    <h4>اطلاعات حساب</h4>
    <div class="form-grid">
     <div class="field" id="usernameWrap"><label for="username">نام کاربری *</label><input id="username" minlength="3" maxlength="64" pattern="[A-Za-z0-9_.-]+" required autocomplete="off"></div>
     <div class="field"><label for="password">رمز عبور <span id="passwordHint">(حداقل ۸ کاراکتر)</span></label><input id="password" type="password" minlength="8" maxlength="128" autocomplete="new-password" placeholder="در ویرایش خالی بگذارید"></div>
     <div class="field"><label for="fullName">نام و نام خانوادگی</label><input id="fullName" maxlength="100"></div>
     <div class="field"><label for="mobile">شماره موبایل</label><input id="mobile" maxlength="20" inputmode="tel"></div>
     <div class="field"><label for="groupId">گروه کاربر</label><select id="groupId"><option value="">بدون گروه</option></select></div>
     <div class="field"><label for="planId">پلن اشتراک</label><select id="planId"><option value="">بدون پلن</option></select></div>
     <div class="field wide"><label for="note">یادداشت مدیریتی</label><textarea id="note" maxlength="2000" placeholder="توضیحات داخلی درباره این کاربر…"></textarea></div>
    </div>
   </div>
   <div class="section-card" id="accountSummary" hidden><h4>وضعیت و مصرف</h4><div class="attr-hint" id="summaryText"></div></div>
   <div class="section-card" id="attributesCard"><h4>ویژگی‌های اختصاصی RADIUS</h4><div class="attrs" id="attributes"></div><div class="attr-hint">مقادیر این بخش همراه با حساب در RADIUS همگام‌سازی می‌شوند.</div></div>
   <div class="actions"><button class="btn primary" type="submit" id="saveAccount">ذخیره اطلاعات</button><button class="btn soft" type="button" data-close>انصراف</button></div>
   <div id="accountActions" class="actions" hidden><button class="btn soft" type="button" id="toggleStatus">غیرفعال‌کردن کاربر</button><button class="btn danger" type="button" id="deleteAccount" hidden>حذف دائمی</button></div>
   <div id="accountHistory" class="history" hidden></div>
  </form>
 </section>
</div>
<script>
(() => {
 const tg=window.Telegram?.WebApp;
 const initData=tg?.initData||'';
 const api='api/telegram_admin.php';
 const $=id=>document.getElementById(id);
 let plans=[],groups=[],attributes=[],canDelete=false,accounts=[],editing=null,nextOffset=0,hasMore=false;
 if(tg){tg.ready();tg.expand();try{tg.setHeaderColor('secondary_bg_color');tg.setBackgroundColor('bg_color');}catch(e){}}
 const labels={active:'فعال',disabled:'غیرفعال',expired:'منقضی',suspended:'محدودشده'};
 function notice(message,type='ok'){const n=$('notice');n.textContent=message;n.className='notice show '+type;window.scrollTo({top:0,behavior:'smooth'});setTimeout(()=>n.classList.remove('show'),5500);}
 function requestId(){const b=new Uint8Array(16);crypto.getRandomValues(b);return Array.from(b,x=>x.toString(16).padStart(2,'0')).join('');}
 async function call(action,data={}){
  const res=await fetch(api,{method:'POST',headers:{'Content-Type':'application/json'},cache:'no-store',body:JSON.stringify({initData,action,...data})});
  const body=await res.json();if(!res.ok||!body.ok)throw new Error(body.error||'درخواست ناموفق بود.');return body;
 }
 function statusOf(a){if(a.status==='disabled')return 'disabled';if(a.plan_expires_at&&new Date(a.plan_expires_at.replace(' ','T'))<new Date())return 'expired';return a.status||'active';}
 function fillSelect(select,items,firstLabel,selected=''){select.replaceChildren();const first=document.createElement('option');first.value='';first.textContent=firstLabel;select.append(first);for(const item of items){const o=document.createElement('option');o.value=String(item.id);o.textContent=item.name+(item.duration_days?' · '+item.duration_days+' روز':'');select.append(o);}select.value=selected==null?'':String(selected);}
 function renderAttributeFields(values={}){
  const wrap=$('attributes');wrap.replaceChildren();
  if(!attributes.length){const p=document.createElement('div');p.className='attr-hint';p.textContent='ویژگی پیش‌فرضی برای تکمیل تعریف نشده است.';wrap.append(p);return;}
  for(const a of attributes){const box=document.createElement('div');box.className='field';const label=document.createElement('label');label.textContent=a.name;label.htmlFor='attr-'+a.id;const input=document.createElement('input');input.id='attr-'+a.id;input.dataset.attributeId=a.id;input.type=a.attr_type==='integer'?'number':a.attr_type==='date'?'datetime-local':'text';input.value=values[a.id]??'';input.placeholder=a.description||'';box.append(label,input);wrap.append(box);}
 }
 function attributeMap(rows){const out={};for(const r of rows||[])out[r.attribute_id]=r.attr_value;return out;}
 function renderUsers(rows,append=false){
  const host=$('users');if(!append){accounts=[];host.replaceChildren();}accounts=accounts.concat(rows||[]);
  if(!accounts.length){const empty=document.createElement('div');empty.className='empty';empty.textContent='کاربری با این مشخصات پیدا نشد.';host.append(empty);return;}
  for(const a of (rows||[])){
   const item=document.createElement('article');item.className='user';
   const main=document.createElement('div');const name=document.createElement('div');name.className='user-name';name.textContent=a.full_name||a.username;
   const meta=document.createElement('div');meta.className='user-meta';meta.textContent='@'+a.username+'  ·  '+(a.plan_name||'بدون پلن')+'  ·  '+(a.group_name||'بدون گروه')+'  ·  '+(a.plan_expires_at||'بدون انقضا');
   main.append(name,meta);
   const side=document.createElement('div');side.className='user-side';const pill=document.createElement('span');const s=statusOf(a);pill.className='pill '+s;
   pill.textContent=labels[s]||s;const btn=document.createElement('button');btn.className='btn soft small';btn.type='button';btn.textContent='جزئیات و ویرایش';btn.addEventListener('click',()=>openDetail(a.id));side.append(pill,btn);item.append(main,side);host.append(item);
  }
 }
 async function loadUsers(){
  $('users').innerHTML='<div class="loading">در حال دریافت فهرست کاربران…</div>';
  try{const r=await call('list',{query:$('query').value.trim(),status:$('filterStatus').value,group_id:$('filterGroup').value});renderUsers(r.accounts);}
  catch(e){$('users').textContent=e.message;notice(e.message,'error');}
 }
 async function boot(){
  if(!initData){notice('این صفحه باید از داخل ربات HD Radius باز شود.','error');return;}
  try{
   const r=await call('bootstrap');plans=r.plans||[];groups=r.groups||[];attributes=r.attributes||[];canDelete=!!r.can_delete;
   $('who').textContent=r.user.username+' · '+(r.user.role==='admin'?'مدیر سیستم':'ریسلر');
   $('total').textContent=r.stats.total;$('activeCount').textContent=r.stats.active;$('expiredCount').textContent=r.stats.expired;$('disabledCount').textContent=r.stats.disabled;
   fillSelect($('groupId'),groups,'بدون گروه');fillSelect($('filterGroup'),groups,'همه گروه‌ها');fillSelect($('planId'),plans,'بدون پلن');
   $('deleteAccount').hidden=!canDelete;renderAttributeFields();await loadUsers();
   const targetId=new URLSearchParams(window.location.search).get('account_id');if(targetId&&/^\d+$/.test(targetId))await openDetail(Number(targetId));
  }catch(e){notice(e.message,'error');}
 }
 function openEditor(){ $('editor').classList.add('show'); }
 function closeEditor(){ $('editor').classList.remove('show');editing=null; }
 document.querySelectorAll('[data-close]').forEach(x=>x.addEventListener('click',closeEditor));
 $('editor').addEventListener('click',e=>{if(e.target===$('editor'))closeEditor();});
 $('newUser').addEventListener('click',()=>{
  editing=null;$('accountForm').reset();$('accountId').value='';$('editorTitle').textContent='ساخت کاربر جدید';$('usernameWrap').hidden=false;$('username').required=true;$('password').required=true;$('password').placeholder='رمز اولیه کاربر';$('passwordHint').textContent='(اجباری)';$('accountActions').hidden=true;$('accountHistory').hidden=true;$('accountSummary').hidden=true;fillSelect($('groupId'),groups,'بدون گروه');fillSelect($('planId'),plans,'بدون پلن');renderAttributeFields();openEditor();
 });
 async function openDetail(id){
  try{
   const r=await call('detail',{account_id:id});const a=r.account;editing=a;
   $('editorTitle').textContent='مدیریت کاربر · '+a.username;$('accountId').value=a.id;$('username').value=a.username;$('usernameWrap').hidden=true;$('username').required=false;
   $('password').value='';$('password').required=false;$('password').placeholder='برای تغییر رمز، مقدار جدید وارد کنید';$('passwordHint').textContent='(اختیاری)';
   $('fullName').value=a.full_name||'';$('mobile').value=a.mobile||'';$('note').value=a.note||'';
   fillSelect($('groupId'),groups,'بدون گروه',a.group_id);fillSelect($('planId'),plans,'بدون پلن',a.plan_id);
   renderAttributeFields(attributeMap(a.attributes));
   $('accountSummary').hidden=false;$('summaryText').textContent='شناسه: '+a.id+' · ایجاد: '+(a.created_at||'—')+' · آپلود: '+Number(a.used_upload_mb||0).toLocaleString('fa-IR')+' MB · دانلود: '+Number(a.used_download_mb||0).toLocaleString('fa-IR')+' MB · سقف کل پلن: '+(a.total_limit_mb==null?'نامحدود':Number(a.total_limit_mb).toLocaleString('fa-IR')+' MB');
   $('accountActions').hidden=false;$('toggleStatus').textContent=a.status==='disabled'?'فعال‌کردن کاربر':'غیرفعال‌کردن کاربر';$('deleteAccount').hidden=!canDelete;
   const history=$('accountHistory');history.hidden=!(a.history||[]).length;history.replaceChildren();
   if((a.history||[]).length){const title=document.createElement('strong');title.textContent='سوابق پلن';history.append(title);for(const h of a.history){const line=document.createElement('div');line.textContent=(h.plan_name_snapshot||'پلن')+' · '+(h.expires_at||'بدون انقضا')+' · '+(h.assigned_at||'');history.append(line);}}
   openEditor();
  }catch(e){notice(e.message,'error');}
 }
 $('accountForm').addEventListener('submit',async e=>{
  e.preventDefault();const payload={request_id:requestId(),username:$('username').value.trim(),password:$('password').value,full_name:$('fullName').value.trim(),mobile:$('mobile').value.trim(),note:$('note').value,group_id:Number($('groupId').value)||null,plan_id:Number($('planId').value)||null,attributes:{}};
  document.querySelectorAll('[data-attribute-id]').forEach(input=>payload.attributes[input.dataset.attributeId]=input.value);
  const action=editing?'update':'create';if(editing)payload.account_id=Number(editing.id);
  const message=editing?'تغییرات کاربر '+editing.username+' ذخیره شود؟':'کاربر '+payload.username+' ساخته شود؟';
  const yes=tg?.showConfirm?await new Promise(resolve=>tg.showConfirm(message,resolve)):window.confirm(message);if(!yes)return;
  $('saveAccount').disabled=true;
  try{await call(action,payload);closeEditor();notice(editing?'اطلاعات کاربر به‌روزرسانی شد.':'کاربر با موفقیت ساخته شد.');await boot();}
  catch(err){notice(err.message,'error');}
  finally{$('saveAccount').disabled=false;}
 });
 $('toggleStatus').addEventListener('click',async()=>{
  if(!editing)return;const next=editing.status==='disabled'?'active':'disabled';const yes=tg?.showConfirm?await new Promise(resolve=>tg.showConfirm((next==='active'?'کاربر فعال':'کاربر غیرفعال')+' شود؟',resolve)):window.confirm('وضعیت کاربر تغییر کند؟');if(!yes)return;
  try{await call('set_status',{request_id:requestId(),account_id:Number(editing.id),status:next,confirmed:true});closeEditor();notice('وضعیت کاربر تغییر کرد.');await boot();}catch(e){notice(e.message,'error');}
 });
 $('deleteAccount').addEventListener('click',async()=>{
  if(!editing||!canDelete)return;const yes=tg?.showConfirm?await new Promise(resolve=>tg.showConfirm('حذف دائمی اکانت '+editing.username+'؟ این عملیات قابل بازگشت نیست.',resolve)):window.confirm('حذف دائمی اکانت؟');if(!yes)return;
  try{await call('delete',{request_id:requestId(),account_id:Number(editing.id),confirmed:true});closeEditor();notice('اکانت حذف شد.');await boot();}catch(e){notice(e.message,'error');}
 });
 $('loadMore').addEventListener('click',()=>loadUsers(true));
 let searchTimer;['query','filterStatus','filterGroup'].forEach(id=>$(id).addEventListener(id==='query'?'input':'change',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(loadUsers,id==='query'?250:0);}));
 boot();
})();
</script>
</body>
</html>
