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
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<meta name="color-scheme" content="light dark">
<title>HD Radius | مدیریت تلگرام</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<style>
:root{font-family:Tahoma,Arial,sans-serif;color-scheme:light dark;--bg:var(--tg-theme-bg-color,#f4f6fb);--card:var(--tg-theme-secondary-bg-color,#fff);--text:var(--tg-theme-text-color,#172033);--muted:var(--tg-theme-hint-color,#778197);--accent:var(--tg-theme-button-color,#6558e8);--line:rgba(127,140,160,.22)}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--text);padding:16px 14px 34px}main{max-width:620px;margin:auto}.top{display:flex;align-items:center;justify-content:space-between;margin:4px 0 18px}.brand{font-size:19px;font-weight:800}.role{font-size:12px;color:var(--muted);margin-top:5px}.card{background:var(--card);border:1px solid var(--line);border-radius:18px;padding:16px;margin:12px 0;box-shadow:0 5px 22px rgba(30,40,70,.04)}.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:9px}.stat{background:var(--bg);border-radius:13px;padding:12px 8px;text-align:center}.stat b{display:block;font-size:23px;margin-bottom:5px}.stat span{font-size:11px;color:var(--muted)}.tabs{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin:12px 0}.tab,button{border:0;border-radius:12px;padding:12px 10px;font:inherit;font-weight:700;cursor:pointer}.tab{background:var(--card);color:var(--text);border:1px solid var(--line);font-size:13px}.tab.active,button.primary{background:var(--accent);color:#fff}.view{display:none}.view.active{display:block}label{display:block;font-size:13px;font-weight:700;margin:13px 0 7px}input,select{width:100%;padding:13px;border-radius:11px;border:1px solid var(--line);background:var(--bg);color:var(--text);font:inherit;outline:none}button{width:100%;margin-top:14px}.secondary{background:var(--bg);color:var(--text);border:1px solid var(--line)}.hint{color:var(--muted);font-size:12px;line-height:1.8}.notice{padding:12px;border-radius:12px;margin:12px 0;font-size:13px;display:none}.notice.show{display:block}.notice.error{background:rgba(220,50,70,.12);color:#e15b6b}.notice.ok{background:rgba(30,160,100,.12);color:#28a36d}.result{padding:12px;border:1px solid var(--line);border-radius:12px;margin:8px 0;cursor:pointer}.result.selected{border:2px solid var(--accent)}.result small{display:block;color:var(--muted);margin-top:6px}.empty{text-align:center;color:var(--muted);padding:20px}.footer{text-align:center;color:var(--muted);font-size:11px;margin:20px 0}
</style>
</head>
<body>
<main>
<header class="top"><div><div class="brand">HD Radius</div><div class="role" id="who">در حال بررسی دسترسی…</div></div><div>🛡️</div></header>
<div id="notice" class="notice"></div>
<section class="card">
<div class="stats">
<div class="stat"><b id="total">—</b><span>کل اکانت‌ها</span></div>
<div class="stat"><b id="active">—</b><span>فعال</span></div>
<div class="stat"><b id="expired">—</b><span>منقضی</span></div>
</div>
</section>
<nav class="tabs">
<button class="tab active" data-view="create">ساخت اکانت</button>
<button class="tab" data-view="renew">تمدید</button>
<button class="tab" data-view="search">جست‌وجو</button>
</nav>
<section id="view-create" class="card view active">
<h3>➕ ساخت اکانت جدید</h3>
<form id="createForm">
<label for="username">نام کاربری</label><input id="username" name="username" minlength="3" maxlength="64" pattern="[A-Za-z0-9_.-]+" required autocomplete="off">
<label for="password">رمز عبور</label><input id="password" name="password" type="password" minlength="8" maxlength="128" required autocomplete="new-password">
<label for="createPlan">پلن اولیه</label><select id="createPlan"><option value="0">بدون پلن</option></select>
<p class="hint">رمز عبور فقط برای ساخت اکانت ارسال می‌شود و در وضعیت مکالمه تلگرام ذخیره نمی‌شود.</p>
<button class="primary" type="submit">ساخت اکانت</button>
</form>
</section>
<section id="view-renew" class="card view">
<h3>🔄 تمدید اشتراک</h3>
<label for="renewSearch">نام کاربری اکانت</label><input id="renewSearch" placeholder="نام کاربری را وارد کنید" autocomplete="off">
<button class="secondary" id="findRenew" type="button">جست‌وجوی اکانت</button>
<div id="renewResults"></div>
<label for="renewPlan">پلن جدید</label><select id="renewPlan"><option value="">ابتدا اکانت را انتخاب کنید</option></select>
<button class="primary" id="renewSubmit" type="button" disabled>تأیید و تمدید</button>
</section>
<section id="view-search" class="card view">
<h3>🔎 جست‌وجوی اکانت</h3>
<label for="searchTerm">نام کاربری، نام یا موبایل</label><input id="searchTerm" placeholder="عبارت جست‌وجو">
<button class="primary" id="searchSubmit" type="button">جست‌وجو</button>
<div id="searchResults"></div>
</section>
<div class="footer">اتصال امن از طریق حساب تأییدشده HD Radius</div>
</main>
<script>
(() => {
 const tg=window.Telegram?.WebApp;
 const initData=tg?.initData||'';
 const api='api/telegram_admin.php';
 let plans=[];
 let selectedAccount=null;
 if(tg){tg.ready();tg.expand();if(tg.setHeaderColor)tg.setHeaderColor('secondary_bg_color');}
 const $=id=>document.getElementById(id);
 function notice(message,type='ok'){const n=$('notice');n.textContent=message;n.className='notice show '+type;window.scrollTo({top:0,behavior:'smooth'});}
 async function call(action,data={}) {
   const response=await fetch(api,{method:'POST',headers:{'Content-Type':'application/json'},cache:'no-store',body:JSON.stringify({initData,action,...data})});
   const result=await response.json();
   if(!response.ok||!result.ok)throw new Error(result.error||'درخواست ناموفق بود.');
   return result;
 }
 function requestId(){const b=new Uint8Array(16);crypto.getRandomValues(b);return Array.from(b,x=>x.toString(16).padStart(2,'0')).join('');}
 function fillPlans(){
   for(const id of ['createPlan','renewPlan']){
     const select=$(id);select.innerHTML='';
     if(id==='createPlan'){const o=document.createElement('option');o.value='0';o.textContent='بدون پلن';select.append(o);}
     for(const p of plans){const o=document.createElement('option');o.value=p.id;o.textContent=p.name+' ('+p.duration_days+' روز)';select.append(o);}
   }
 }
 function renderAccounts(target,accounts,selectable=false){
   const el=$(target);el.replaceChildren();
   if(!accounts.length){el.innerHTML='<div class="empty">موردی پیدا نشد.</div>';return;}
   for(const a of accounts){
     const item=document.createElement('div');item.className='result'+(selectedAccount&&selectedAccount.id===a.id?' selected':'');
     const name=document.createElement('strong');name.textContent=a.username;
     const small=document.createElement('small');small.textContent=(a.plan_name||'بدون پلن')+' · '+(a.plan_expires_at||'بدون تاریخ انقضا')+' · '+a.status;
     item.append(name,small);
     if(selectable)item.addEventListener('click',()=>{selectedAccount=a;renderAccounts(target,accounts,true);$('renewSubmit').disabled=false;});
     el.append(item);
   }
 }
 async function boot(){
   if(!initData){notice('این صفحه باید از داخل ربات HD Radius باز شود.','error');return;}
   try{
     const r=await call('bootstrap');plans=r.plans||[];fillPlans();
     $('who').textContent=r.user.username+' · '+(r.user.role==='admin'?'مدیر سیستم':'ریسلر');
     $('total').textContent=r.stats.total;$('active').textContent=r.stats.active;$('expired').textContent=r.stats.expired;
   }catch(e){notice(e.message,'error');}
 }
 document.querySelectorAll('.tab').forEach(btn=>btn.addEventListener('click',()=>{
   document.querySelectorAll('.tab').forEach(x=>x.classList.toggle('active',x===btn));
   document.querySelectorAll('.view').forEach(x=>x.classList.toggle('active',x.id==='view-'+btn.dataset.view));
 }));
 $('createForm').addEventListener('submit',async e=>{
   e.preventDefault();
   const payload={username:$('username').value.trim(),password:$('password').value,plan_id:Number($('createPlan').value),request_id:requestId()};
   const confirmText='اکانت '+payload.username+' ساخته شود؟';
   const yes=tg?.showConfirm?await new Promise(resolve=>tg.showConfirm(confirmText,resolve)):window.confirm(confirmText);
   if(!yes)return;
   try{const r=await call('create',payload);$('password').value='';notice('اکانت '+payload.username+' با موفقیت ساخته شد.');await boot();}
   catch(err){notice(err.message,'error');}
 });
 $('findRenew').addEventListener('click',async()=>{
   try{const r=await call('search',{query:$('renewSearch').value.trim()});selectedAccount=null;$('renewSubmit').disabled=true;renderAccounts('renewResults',r.accounts,true);}
   catch(e){notice(e.message,'error');}
 });
 $('renewSubmit').addEventListener('click',async()=>{
   if(!selectedAccount)return;
   const planId=Number($('renewPlan').value);
   const plan=plans.find(p=>Number(p.id)===planId);
   const message='اشتراک '+selectedAccount.username+' با پلن '+(plan?.name||'انتخاب‌شده')+' تمدید شود؟';
   const yes=tg?.showConfirm?await new Promise(resolve=>tg.showConfirm(message,resolve)):window.confirm(message);
   if(!yes)return;
   try{await call('renew',{account_id:selectedAccount.id,plan_id:planId,confirmed:true,request_id:requestId()});notice('اشتراک '+selectedAccount.username+' تمدید شد.');selectedAccount=null;$('renewResults').replaceChildren();$('renewSubmit').disabled=true;await boot();}
   catch(e){notice(e.message,'error');}
 });
 $('searchSubmit').addEventListener('click',async()=>{
   try{const r=await call('search',{query:$('searchTerm').value.trim()});renderAccounts('searchResults',r.accounts);}
   catch(e){notice(e.message,'error');}
 });
 boot();
})();
</script>
</body>
</html>
