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
:root{
 --bg:var(--tg-theme-secondary-bg-color,#eef1f5);--card:var(--tg-theme-bg-color,#fff);
 --ink:var(--tg-theme-text-color,#14202e);--muted:var(--tg-theme-hint-color,#6d7a8a);
 --accent:var(--tg-theme-button-color,#1769d2);--on-accent:var(--tg-theme-button-text-color,#fff);
 --line:rgba(125,140,160,.2);--ok:#15966a;--warn:#c27c0e;--bad:#d3455b;--off:#8a94a3;
}
*{box-sizing:border-box}
[hidden]{display:none!important}
body{margin:0;background:var(--bg);color:var(--ink);font:14px/1.7 Vazirmatn,Tahoma,system-ui,sans-serif;
 padding:12px 12px calc(92px + env(safe-area-inset-bottom));-webkit-tap-highlight-color:transparent}
button,input,select,textarea{font:inherit;color:inherit}
button{cursor:pointer;border:0;background:none}
button:disabled{opacity:.55;cursor:default}
:focus-visible{outline:2px solid var(--accent);outline-offset:2px}
main{max-width:720px;margin:auto}
header{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:2px 4px 12px}
h1{font-size:19px;margin:0}
.muted{color:var(--muted);font-size:12px}
.link{color:var(--accent);font-weight:700;padding:6px}
.chips{display:flex;gap:8px;overflow-x:auto;scrollbar-width:none;padding-bottom:2px}
.chip{flex:1 0 auto;min-width:72px;background:var(--card);border:2px solid transparent;border-radius:14px;padding:8px 12px;text-align:start}
.chip b{display:block;font-size:21px;line-height:1.3}
.chip span{font-size:11px;color:var(--muted)}
.chip[aria-pressed=true]{border-color:var(--accent)}
.search{display:grid;grid-template-columns:1fr auto;gap:8px;margin:10px 0}
input,select,textarea{width:100%;min-width:0;background:var(--card);border:1px solid var(--line);border-radius:12px;padding:10px 12px;font-size:16px}
.search select{max-width:130px;font-size:13px}
.list{background:var(--card);border-radius:16px;overflow:hidden}
.row{display:flex;gap:11px;align-items:center;width:100%;text-align:start;padding:12px;border-bottom:1px solid var(--line)}
.row:last-child{border:0}
.row[aria-checked=true]{background:color-mix(in srgb,var(--accent) 12%,transparent)}
.avatar{position:relative;flex:none;width:42px;height:42px;border-radius:50%;display:grid;place-items:center;font-weight:800;
 color:var(--tone);background:color-mix(in srgb,var(--tone) 15%,transparent)}
.avatar.online::after{content:"";position:absolute;bottom:0;inset-inline-end:0;width:11px;height:11px;border-radius:50%;background:var(--ok);border:2px solid var(--card)}
.info{flex:1;min-width:0}
.line{display:flex;justify-content:space-between;gap:8px;align-items:baseline}
.name{font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.tag{font-size:11px;font-weight:700;color:var(--tone);white-space:nowrap}
.meter{height:4px;border-radius:4px;background:var(--line);margin-top:6px;overflow:hidden}
.meter i{display:block;height:100%;background:var(--tone)}
.active{--tone:var(--ok)}.expired{--tone:var(--warn)}.suspended{--tone:var(--bad)}.disabled{--tone:var(--off)}
.state{padding:34px 18px;text-align:center;color:var(--muted)}
.skeleton{height:68px;border-bottom:1px solid var(--line);animation:pulse 1.2s infinite alternate;background:var(--line)}
@keyframes pulse{to{opacity:.35}}
.btn{border-radius:12px;padding:11px 14px;font-weight:700;background:var(--card);border:1px solid var(--line)}
.primary{background:var(--accent);color:var(--on-accent);border-color:transparent}
.danger{color:var(--bad);border-color:color-mix(in srgb,var(--bad) 40%,transparent)}
.wide{width:100%}
.dock{position:fixed;inset-inline:0;bottom:0;z-index:3;display:flex;gap:8px;padding:10px 12px calc(10px + env(safe-area-inset-bottom));background:var(--bg);border-top:1px solid var(--line)}
.dock .btn{flex:1}
.overlay{position:fixed;inset:0;z-index:5;background:rgba(5,12,22,.55);display:flex;align-items:flex-end;justify-content:center}
.sheet{width:min(720px,100%);height:94%;display:flex;flex-direction:column;background:var(--bg);border-radius:20px 20px 0 0;animation:up .2s ease-out}
@keyframes up{from{transform:translateY(40px);opacity:0}}
.sheet-head{display:flex;justify-content:space-between;align-items:center;padding:12px 16px 6px;gap:8px}
h2{font-size:17px;margin:0;overflow-wrap:anywhere}
h3{font-size:13px;margin:0 0 8px}
.tabs{display:flex;gap:4px;margin:4px 12px;padding:4px;background:var(--card);border-radius:12px}
.tabs button{flex:1;padding:6px;border-radius:9px;font-size:12px;color:var(--muted)}
.tabs button[aria-selected=true]{background:var(--accent);color:var(--on-accent);font-weight:700}
.body{flex:1;overflow:auto;padding:8px 12px 24px}
.card{background:var(--card);border-radius:14px;padding:13px;margin-bottom:10px}
label{display:block;font-size:12px;color:var(--muted);margin:0 0 4px}
.field{margin-bottom:11px}
.card input,.card select,.card textarea{background:var(--bg)}
.pair{display:flex;gap:8px}.pair>:first-child{flex:1}
.usage b{font-size:28px}
.usage .meter{height:8px;margin:8px 0}
.item{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:9px 0;border-top:1px solid var(--line);font-size:12px}
.stack{display:grid;gap:8px}
.sheet-foot{padding:10px 12px calc(10px + env(safe-area-inset-bottom));border-top:1px solid var(--line)}
.toast{position:fixed;top:10px;inset-inline:12px;z-index:9;max-width:600px;margin:auto;padding:11px 14px;border-radius:12px;background:var(--ok);color:#fff;font-weight:700;box-shadow:0 8px 24px rgba(0,0,0,.2)}
.toast.error{background:var(--bad)}
@media (prefers-reduced-motion:reduce){*{animation:none!important}}
</style>
</head>
<body>
<main>
 <header>
  <div><h1>HD Radius</h1><div class="muted" id="who">در حال بررسی دسترسی…</div></div>
  <button class="link" type="button" id="selectMode">انتخاب چندتایی</button>
 </header>
 <div class="chips" id="chips" role="group" aria-label="فیلتر وضعیت"></div>
 <div class="search">
  <input id="query" type="search" placeholder="نام کاربری، نام یا موبایل" aria-label="جست‌وجو" autocomplete="off">
  <select id="filterGroup" aria-label="گروه"></select>
 </div>
 <div class="list" id="users"></div>
 <button class="btn wide" type="button" id="loadMore" style="margin-top:10px" hidden>نمایش کاربران بیشتر</button>
</main>

<div class="dock" id="mainDock"><button class="btn primary" type="button" id="newUser">کاربر جدید</button></div>
<div class="dock" id="bulkDock" hidden>
 <button class="btn" type="button" data-bulk="enable">فعال‌سازی</button>
 <button class="btn" type="button" data-bulk="disable">غیرفعال‌سازی</button>
 <button class="btn danger" type="button" data-bulk="delete" id="bulkDelete">حذف</button>
</div>

<div class="overlay" id="editor" hidden>
 <section class="sheet" role="dialog" aria-modal="true" aria-labelledby="editorTitle">
  <div class="sheet-head"><h2 id="editorTitle"></h2><button class="link" type="button" id="closeEditor">بستن</button></div>
  <div class="tabs" role="tablist" id="tabs">
   <button type="button" role="tab" data-tab="info">مشخصات</button>
   <button type="button" role="tab" data-tab="sub">اشتراک</button>
   <button type="button" role="tab" data-tab="net">اتصال‌ها</button>
   <button type="button" role="tab" data-tab="radius">RADIUS</button>
  </div>
  <form id="accountForm" class="body" novalidate>
   <div data-pane="info">
    <div class="card">
     <div class="field" id="usernameWrap"><label for="username">نام کاربری</label><input id="username" dir="ltr" maxlength="64" autocomplete="off" autocapitalize="none"></div>
     <div class="field"><label for="password" id="passwordLabel">رمز عبور</label>
      <div class="pair"><input id="password" dir="ltr" maxlength="128" autocomplete="new-password" autocapitalize="none"><button class="btn" type="button" id="generate">ساخت رمز</button></div></div>
     <div class="field"><label for="fullName">نام و نام خانوادگی</label><input id="fullName" maxlength="100"></div>
     <div class="field"><label for="mobile">موبایل</label><input id="mobile" dir="ltr" maxlength="20" inputmode="tel"></div>
     <div class="field"><label for="groupId">گروه</label><select id="groupId"></select></div>
     <div class="field"><label for="note">یادداشت</label><textarea id="note" rows="3" maxlength="2000"></textarea></div>
    </div>
    <div class="stack" id="dangerZone">
     <button class="btn" type="button" id="sendLink">لینک اتصال مشترک به ربات</button>
     <button class="btn" type="button" id="sendProfile">ارسال فایل OVPN به چت</button>
     <button class="btn" type="button" id="toggleStatus"></button>
     <button class="btn danger" type="button" id="deleteAccount">حذف دائمی کاربر</button>
    </div>
   </div>
   <div data-pane="sub">
    <div class="card usage" id="usage"></div>
    <div class="card">
     <div class="field"><label for="planId">پلن</label><select id="planId"></select></div>
     <div class="stack" id="planActions">
      <button class="btn primary" type="button" id="renew">تمدید با پلن انتخاب‌شده</button>
      <button class="btn" type="button" id="resetTraffic">صفر کردن مصرف</button>
     </div>
     <div class="muted">تمدید، مدت را از امروز حساب می‌کند و مصرف را صفر می‌کند.</div>
    </div>
    <div class="card" id="history"></div>
   </div>
   <div data-pane="net"><div class="card" id="sessions"></div></div>
   <div data-pane="radius"><div class="card" id="attributes"></div></div>
  </form>
  <div class="sheet-foot"><button class="btn primary wide" type="submit" form="accountForm" id="saveAccount">ذخیره تغییرات</button></div>
 </section>
</div>
<div class="toast" id="toast" role="status" hidden></div>

<script>
(() => {
 const tg = window.Telegram?.WebApp;
 const initData = tg?.initData || '';
 const $ = id => document.getElementById(id);
 const STATUS = {active:'فعال', expired:'منقضی', suspended:'محدودشده', disabled:'غیرفعال'};
 let boot = null, rows = [], editing = null, status = '', offset = 0, listSeq = 0, selecting = false, busy = false, dirty = false;
 const selected = new Set();

 const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
 const num = v => Number(v || 0).toLocaleString('fa-IR', {maximumFractionDigits:1});
 const size = mb => Number(mb) >= 1024 ? num(mb / 1024) + ' گیگ' : num(mb) + ' مگ';
 const date = v => v ? new Date(String(v).replace(' ', 'T')).toLocaleDateString('fa-IR') : 'بدون انقضا';
 const haptic = type => tg?.HapticFeedback?.notificationOccurred(type);
 const requestId = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
 const ask = message => tg?.isVersionAtLeast?.('6.2') ? new Promise(r => tg.showConfirm(message, r)) : Promise.resolve(window.confirm(message));

 let toastTimer;
 function toast(message, type = 'success') {
  const t = $('toast'); t.textContent = message; t.className = 'toast ' + type; t.hidden = false; haptic(type);
  clearTimeout(toastTimer); toastTimer = setTimeout(() => t.hidden = true, 4000);
 }
 async function call(action, data = {}) {
  let res, body;
  try {
   res = await fetch('api/telegram_admin.php', {method:'POST', headers:{'Content-Type':'application/json'}, cache:'no-store', body:JSON.stringify({initData, action, ...data})});
   body = await res.json();
  } catch (e) { throw new Error('ارتباط با سرور برقرار نشد. اینترنت را بررسی کنید.'); }
  if (!res.ok || !body.ok) throw new Error(body.error || 'درخواست ناموفق بود.');
  return body;
 }
 /* One write at a time; every write carries a fresh request id. */
 async function write(action, data, confirmText, done) {
  if (busy) return false;
  busy = true;
  try {
   if (confirmText && !await ask(confirmText)) return false;
   const controls = document.querySelectorAll('.sheet button, .dock button');
   controls.forEach(b => b.disabled = true);
   try {
    const r = await call(action, {...data, request_id:requestId(), confirmed:true});
    toast(typeof done === 'function' ? done(r) : done);
    return true;
   } finally { controls.forEach(b => b.disabled = false); }
  } catch (e) { toast(e.message, 'error'); return false; }
  finally { busy = false; }
 }

 function options(select, items, emptyLabel, value, currentName) {
  select.replaceChildren(new Option(emptyLabel, ''));
  for (const i of items) select.add(new Option(i.name + (i.duration_days > 0 ? ' (' + num(i.duration_days) + ' روز)' : ''), i.id));
  /* Keep a current value this user cannot assign, so saving never silently removes it. */
  if (value && !items.some(i => String(i.id) === String(value))) select.add(new Option((currentName || 'مورد فعلی') + ' (فعلی)', value));
  select.value = value || '';
 }

 function renderChips() {
  const s = boot.stats;
  $('chips').replaceChildren(...[['', 'همه', s.total], ...Object.keys(STATUS).map(k => [k, STATUS[k], s[k]])].map(([key, label, count]) => {
   const b = el('button', 'chip ' + key); b.type = 'button'; b.setAttribute('aria-pressed', String(status === key));
   b.append(el('b', '', num(count)), el('span', '', label));
   b.onclick = () => { status = key; renderChips(); loadUsers(); };
   return b;
  }));
 }

 function userRow(a) {
  const s = a.effective_status, row = el('button', 'row ' + s); row.type = 'button';
  if (selecting) { row.setAttribute('role', 'checkbox'); row.setAttribute('aria-checked', String(selected.has(a.id))); }
  const avatar = el('span', 'avatar' + (Number(a.online) ? ' online' : ''), selecting && selected.has(a.id) ? '✓' : (a.full_name || a.username).slice(0, 1).toUpperCase());
  const info = el('span', 'info'), top = el('span', 'line'), bottom = el('span', 'line muted');
  const days = a.seconds_left === null ? 'بدون انقضا' : Number(a.seconds_left) <= 0 ? 'تمام‌شده' : num(Math.ceil(a.seconds_left / 86400)) + ' روز مانده';
  const used = Number(a.used_upload_mb) + Number(a.used_download_mb), limit = Number(a.total_limit_mb);
  top.append(el('span', 'name', a.full_name || a.username), el('span', 'tag', STATUS[s]));
  bottom.append(el('span', 'name', a.username + '، ' + (a.plan_name || 'بدون پلن')), el('span', '', days));
  info.style.display = top.style.display = 'flex'; info.style.flexDirection = 'column'; top.style.flexDirection = 'row';
  info.append(top, bottom);
  if (limit > 0) { const m = el('span', 'meter'), i = el('i'); m.style.display = 'block'; i.style.width = Math.min(100, used / limit * 100) + '%'; m.append(i); m.title = size(used) + ' از ' + size(limit); info.append(m); }
  row.append(avatar, info);
  row.onclick = () => {
   if (!selecting) return openDetail(a.id);
   if (!selected.delete(a.id)) selected.add(a.id);
   renderList(); tg?.HapticFeedback?.selectionChanged();
  };
  return row;
 }
 function renderList() {
  const host = $('users');
  if (rows.length) host.replaceChildren(...rows.map(userRow));
  else host.replaceChildren(el('div', 'state', $('query').value || status || $('filterGroup').value ? 'کاربری با این فیلتر پیدا نشد.' : 'هنوز کاربری ندارید. اولین کاربر را بسازید.'));
  document.querySelectorAll('[data-bulk]').forEach(b => b.disabled = busy || !selected.size);
  $('selectMode').textContent = selecting ? 'لغو انتخاب (' + num(selected.size) + ')' : 'انتخاب چندتایی';
 }
 async function loadUsers(append = false) {
  const seq = ++listSeq;
  if (!append) { offset = 0; rows = []; selected.clear(); $('loadMore').hidden = true; $('users').replaceChildren(...[1,2,3,4].map(() => el('div', 'skeleton'))); }
  $('loadMore').disabled = true;
  try {
   const r = await call('list', {query:$('query').value.trim(), status, group_id:$('filterGroup').value, offset});
   if (seq !== listSeq) return; /* a newer search already started */
   rows = rows.concat(r.accounts); offset = r.next_offset; $('loadMore').hidden = !r.has_more; renderList();
  } catch (e) {
   if (seq !== listSeq) return;
   if (!append) { const box = el('div', 'state', e.message), retry = el('button', 'link', 'تلاش دوباره'); retry.onclick = () => loadUsers(); box.append(retry); $('users').replaceChildren(box); }
   else toast(e.message, 'error');
  } finally { if (seq === listSeq) $('loadMore').disabled = false; }
 }
 async function refresh() {
  const group = $('filterGroup').value;
  boot = await call('bootstrap');
  $('who').textContent = boot.user.username + '، ' + (boot.user.role === 'admin' ? 'مدیر سیستم' : 'ریسلر') + (boot.quota !== null ? '، سهمیه ' + num(boot.stats.total) + ' از ' + num(boot.quota) : '');
  options($('filterGroup'), boot.groups, 'همه گروه‌ها', group);
  $('bulkDelete').hidden = !boot.can_delete;
  renderChips(); await loadUsers();
 }
 const reload = () => refresh().catch(e => toast(e.message, 'error'));

 function showTab(name) {
  document.querySelectorAll('[data-tab]').forEach(b => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
  document.querySelectorAll('[data-pane]').forEach(p => p.hidden = p.dataset.pane !== name);
  $('accountForm').scrollTop = 0;
 }
 function renderAttributes(values) {
  const host = $('attributes'); host.replaceChildren();
  if (!boot.attributes.length) host.append(el('div', 'muted', 'ویژگی RADIUS در پنل تعریف نشده است.'));
  for (const a of boot.attributes) {
   const box = el('div', 'field'), label = el('label', '', a.name), input = el('input');
   input.id = label.htmlFor = 'attr-' + a.id; input.dataset.attr = a.id; input.dir = 'ltr';
   /* Text input for dates too: a picker would blank stored RADIUS date formats. */
   input.inputMode = a.attr_type === 'integer' ? 'numeric' : 'text';
   input.value = values[a.id] ?? ''; input.placeholder = a.description || '';
   box.append(label, input); host.append(box);
  }
 }
 function renderAccount(a) {
  const used = Number(a.used_upload_mb) + Number(a.used_download_mb), limit = Number(a.total_limit_mb);
  const usage = $('usage'); usage.replaceChildren(el('div', 'muted', 'مصرف دوره فعلی'), el('b', '', size(used)), el('span', 'muted', limit > 0 ? ' از ' + size(limit) : ' (بدون سقف)'));
  if (limit > 0) { const m = el('div', 'meter'), i = el('i'); i.style.width = Math.min(100, used / limit * 100) + '%'; i.style.background = used >= limit ? 'var(--bad)' : 'var(--accent)'; m.append(i); usage.append(m); }
  usage.append(el('div', 'muted', 'دانلود ' + size(a.used_download_mb) + '، آپلود ' + size(a.used_upload_mb) + '، انقضا: ' + date(a.plan_expires_at)));
  $('history').replaceChildren(el('h3', '', 'سوابق اشتراک'), ...(a.history.length ? a.history.map(h => {
   const line = el('div', 'item'); line.append(el('span', '', h.plan_name_snapshot || 'پلن'), el('span', 'muted', date(h.assigned_at) + ' تا ' + date(h.expires_at))); return line;
  }) : [el('div', 'muted', 'سابقه‌ای ثبت نشده است.')]));
  $('sessions').replaceChildren(el('h3', '', 'نشست‌های آنلاین'), ...(a.sessions.length ? a.sessions.map(s => {
   const line = el('div', 'item'), text = el('div'), off = el('button', 'btn danger', 'قطع اتصال'); off.type = 'button';
   text.append(el('div', '', (s.station || 'دستگاه نامشخص') + ' روی ' + s.nas_ip), el('div', 'muted', 'از ' + new Date(s.started_at.replace(' ', 'T')).toLocaleString('fa-IR') + '، ' + size(s.bytes / 1048576)));
   off.onclick = async () => { if (await write('disconnect', {account_id:a.id, session_id:s.session_id}, 'این نشست قطع شود؟', 'درخواست قطع اتصال تأیید شد.')) line.remove(); };
   line.append(text, off); return line;
  }) : [el('div', 'muted', 'این کاربر الان آنلاین نیست.')]));
 }

 function openEditor(a) {
  editing = a; dirty = false; const isNew = !a;
  $('accountForm').reset();
  $('editorTitle').textContent = isNew ? 'کاربر جدید' : a.username;
  $('usernameWrap').hidden = !isNew; $('tabs').hidden = false;
  $('passwordLabel').textContent = isNew ? 'رمز عبور (حداقل ۸ کاراکتر)' : 'رمز جدید (خالی یعنی بدون تغییر)';
  $('username').value = a?.username || ''; $('fullName').value = a?.full_name || ''; $('mobile').value = a?.mobile || ''; $('note').value = a?.note || '';
  options($('groupId'), boot.groups, 'بدون گروه', a?.group_id, a?.group_name);
  options($('planId'), boot.plans, 'بدون پلن', a?.plan_id, a?.plan_name);
  renderAttributes(Object.fromEntries((a?.attributes || []).map(x => [x.attribute_id, x.attr_value])));
  document.querySelector('[data-tab=net]').hidden = isNew;
  $('usage').hidden = $('history').hidden = $('planActions').hidden = $('dangerZone').hidden = isNew;
  if (a) {
   renderAccount(a);
   $('toggleStatus').textContent = a.status === 'disabled' ? 'فعال‌کردن کاربر' : 'غیرفعال‌کردن کاربر';
   $('deleteAccount').hidden = !boot.can_delete;
  }
  $('saveAccount').textContent = isNew ? 'ساخت کاربر' : 'ذخیره تغییرات';
  showTab('info'); $('editor').hidden = false; document.body.style.overflow = 'hidden';
  tg?.BackButton?.show(); tg?.enableClosingConfirmation?.();
 }
 function closeEditor() {
  $('editor').hidden = true; editing = null; dirty = false; document.body.style.overflow = '';
  tg?.BackButton?.hide(); tg?.disableClosingConfirmation?.();
 }
 async function tryClose() { if (!dirty || await ask('تغییرات ذخیره‌نشده کنار گذاشته شود؟')) closeEditor(); }
 async function openDetail(id) {
  try { openEditor((await call('detail', {account_id:id})).account); }
  catch (e) { toast(e.message, 'error'); }
 }
 async function finish(ok) { if (ok) { closeEditor(); await reload(); } }

 $('accountForm').addEventListener('input', () => dirty = true);
 $('accountForm').addEventListener('submit', async e => {
  e.preventDefault();
  const username = $('username').value.trim(), password = $('password').value;
  let problem = '';
  if (!editing && !/^[A-Za-z0-9_.-]{3,64}$/.test(username)) problem = 'نام کاربری: ۳ تا ۶۴ حرف انگلیسی، عدد، نقطه، خط تیره یا زیرخط.';
  else if ((!editing || password) && password.length < 8) problem = 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
  if (problem) { showTab('info'); return toast(problem, 'error'); }
  const data = {username, password, full_name:$('fullName').value.trim(), mobile:$('mobile').value.trim(), note:$('note').value,
   group_id:Number($('groupId').value) || null, plan_id:Number($('planId').value) || null,
   attributes:Object.fromEntries(Array.from(document.querySelectorAll('[data-attr]'), i => [i.dataset.attr, i.value]))};
  if (editing) data.account_id = Number(editing.id);
  const planChanged = editing && Number(editing.plan_id || 0) !== Number(data.plan_id || 0);
  finish(await write(editing ? 'update' : 'create', data, planChanged ? 'پلن کاربر عوض می‌شود و مصرف صفر می‌شود. ادامه می‌دهید؟' : null, r => (editing ? 'تغییرات ذخیره شد. ' : 'کاربر ساخته شد. ') + (r.delivery || '')));
 });
 $('renew').onclick = async () => {
  const plan = Number($('planId').value);
  if (!plan) return toast('اول یک پلن انتخاب کنید.', 'error');
  const note = dirty ? ' تغییرات ذخیره‌نشده در فرم اعمال نمی‌شوند.' : '';
  finish(await write('renew', {account_id:Number(editing.id), plan_id:plan}, 'اشتراک ' + editing.username + ' تمدید شود؟' + note, 'اشتراک تمدید شد.'));
 };
 $('resetTraffic').onclick = async () => finish(await write('reset_traffic', {account_id:Number(editing.id)}, 'مصرف ' + editing.username + ' صفر شود؟', 'مصرف صفر شد.'));
 $('toggleStatus').onclick = async () => {
  const next = editing.status === 'disabled' ? 'active' : 'disabled';
  finish(await write('set_status', {account_id:Number(editing.id), status:next}, (next === 'active' ? 'فعال‌کردن ' : 'غیرفعال‌کردن ') + editing.username + '؟', 'وضعیت کاربر تغییر کرد.'));
 };
 $('deleteAccount').onclick = async () => finish(await write('delete', {account_id:Number(editing.id)}, 'حذف دائمی ' + editing.username + '؟ قابل بازگشت نیست.', 'کاربر حذف شد.'));
 $('sendLink').onclick = () => write('send_link', {account_id:Number(editing.id)}, null, 'لینک در چت ربات ارسال شد؛ آن را برای مشترک فوروارد کنید.');
 $('sendProfile').onclick = () => write('send_profile', {account_id:Number(editing.id)}, null, 'فایل در چت ربات ارسال شد.');
 $('generate').onclick = () => {
  const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
  let out = '';
  while (out.length < 12) { const n = crypto.getRandomValues(new Uint8Array(1))[0]; if (n < 256 - 256 % chars.length) out += chars[n % chars.length]; }
  $('password').value = out; dirty = true;
 };
 document.querySelectorAll('[data-bulk]').forEach(b => b.onclick = async () => {
  const label = {enable:'فعال', disable:'غیرفعال', delete:'حذف'}[b.dataset.bulk];
  const ok = await write('bulk', {operation:b.dataset.bulk, ids:[...selected]}, num(selected.size) + ' کاربر ' + label + ' شوند؟',
   r => num(r.done) + ' کاربر انجام شد' + (r.failed ? '، ' + num(r.failed) + ' مورد ناموفق' : '') + '.');
  if (ok) { setSelecting(false); reload(); }
 });
 function setSelecting(on) {
  selecting = on; selected.clear(); $('mainDock').hidden = on; $('bulkDock').hidden = !on; renderList();
 }
 $('selectMode').onclick = () => setSelecting(!selecting);
 $('newUser').onclick = () => openEditor(null);
 $('closeEditor').onclick = tryClose;
 $('editor').onclick = e => { if (e.target === $('editor')) tryClose(); };
 document.querySelectorAll('[data-tab]').forEach(b => b.onclick = () => showTab(b.dataset.tab));
 $('loadMore').onclick = () => loadUsers(true);
 let searchTimer;
 $('query').oninput = () => { clearTimeout(searchTimer); searchTimer = setTimeout(loadUsers, 300); };
 $('filterGroup').onchange = () => loadUsers();

 (async () => {
  if (tg) { tg.ready(); tg.expand(); tg.BackButton?.onClick(tryClose); }
  if (!initData) { $('who').textContent = ''; $('mainDock').hidden = true; $('selectMode').hidden = true; $('users').replaceChildren(el('div', 'state', 'این صفحه را از داخل ربات HD Radius باز کنید.')); return; }
  $('newUser').disabled = true;
  try {
   await refresh();
   $('newUser').disabled = false;
   const id = new URLSearchParams(location.search).get('account_id');
   if (/^\d+$/.test(id || '')) await openDetail(Number(id));
  } catch (e) { $('who').textContent = ''; $('users').replaceChildren(el('div', 'state', e.message)); }
 })();
})();
</script>
</body>
</html>
