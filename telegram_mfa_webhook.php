<?php
require_once __DIR__ . '/includes/mfa.php';
$secret=(string)(getenv('TELEGRAM_MFA_WEBHOOK_SECRET')?:'');
$provided=(string)($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'');
if($secret===''||$provided===''||!hash_equals($secret,$provided)){http_response_code(403);exit;}
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit;}
$u=json_decode((string)file_get_contents('php://input'),true);$m=is_array($u)?($u['message']??null):null;
$c=is_array($m)?($m['chat']??[]):[];$from=is_array($m)?($m['from']??[]):[];$txt=trim((string)($m['text']??''));
if(($c['type']??'')==='private'&&!empty($c['id'])&&!empty($from['id'])&&(string)$c['id']===(string)$from['id']&&preg_match('/^\/start\s+([a-f0-9]{32})$/',$txt,$match)){mfaHandleTelegramLinkStart($match[1],(string)$c['id']);}
http_response_code(200);echo 'ok';
