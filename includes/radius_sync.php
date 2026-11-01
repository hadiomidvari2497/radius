<?php
/**
 * includes/radius_sync.php
 * RADIUS Sync — Phase 1: Dynamic Attributes support
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/radius_attrs.php';

function syncAccountToRadius(string $username, string $plainPassword, ?string $groupName = null): void {
    $radiusDb = getRadiusDB();
    $radiusDb->beginTransaction();
    try {
        $radiusDb->prepare("DELETE FROM radcheck WHERE username=:u AND attribute='Cleartext-Password'")->execute(['u'=>$username]);
        $radiusDb->prepare("INSERT INTO radcheck (username,attribute,op,value) VALUES (:u,'Cleartext-Password',':=',:v)")->execute(['u'=>$username,'v'=>$plainPassword]);
        $radiusDb->commit();
    } catch(Throwable $e) { $radiusDb->rollBack(); throw $e; }
}
function setAccountExpiration(string $username, ?string $expiresAt): void {
    $radiusDb = getRadiusDB();
    $radiusDb->prepare("DELETE FROM radcheck WHERE username=:u AND attribute='Expiration'")->execute(['u'=>$username]);
    if($expiresAt===null||$expiresAt===''||$expiresAt==='0000-00-00 00:00:00') return;
    $ts = strtotime($expiresAt); if($ts===false) return;
    $rf = date('d M Y H:i:s', $ts);
    $radiusDb->prepare("INSERT INTO radcheck (username,attribute,op,value) VALUES (:u,'Expiration',':=',:v)")->execute(['u'=>$username,'v'=>$rf]);
}
function setAccountRadiusEnabled(string $username, bool $enabled): void {
    $radiusDb = getRadiusDB();
    $radiusDb->beginTransaction();
    try {
        $radiusDb->prepare("DELETE FROM radcheck WHERE username=:u AND attribute='Auth-Type'")->execute(['u'=>$username]);
        if(!$enabled) $radiusDb->prepare("INSERT INTO radcheck (username,attribute,op,value) VALUES (:u,'Auth-Type',':=','Reject')")->execute(['u'=>$username]);
        $radiusDb->commit();
    } catch(Throwable $e) { $radiusDb->rollBack(); throw $e; }
}
function syncFullAccount(string $username, ?string $plainPassword=null, ?string $expiresAt=null, bool $enabled=true): void {
    if($plainPassword!==null) syncAccountToRadius($username, $plainPassword);
    setAccountExpiration($username, $expiresAt);
    setAccountRadiusEnabled($username, $enabled);
    syncAccountRadiusAttrs($username);
}
function removeAccountFromRadius(string $username): void {
    $radiusDb = getRadiusDB();
    $radiusDb->beginTransaction();
    try {
        foreach(['radcheck','radreply','radusergroup'] as $tbl) $radiusDb->prepare("DELETE FROM {$tbl} WHERE username=:u")->execute(['u'=>$username]);
        $radiusDb->commit();
    } catch(Throwable $e) { $radiusDb->rollBack(); throw $e; }
}
function disconnectActiveSession(string $username, string $nasIp, string $nasSecret, ?string $sessionId=null): array {
    $attrs = "User-Name = \"{$username}\"\n";
    if($sessionId) $attrs .= "Acct-Session-Id = \"{$sessionId}\"\n";
    $cmd = sprintf('echo %s | radclient -x %s:3799 disconnect %s 2>&1', escapeshellarg(trim($attrs)), escapeshellarg($nasIp), escapeshellarg($nasSecret));
    $out = shell_exec($cmd);
    $ok = $out!==null && (stripos($out, 'Disconnect-ACK')!==false);
    return ['success'=>$ok, 'message'=>$ok?'Disconnect sent.':'Failed: '.trim((string)$out)];
}
/**
 * @deprecated Use saveAccountAttributes() which handles dynamic attribute sync
 */
function setSimultaneousUse(string $username, int $count): void {
    $radiusDb = getRadiusDB();
    $count = max(1, $count);

    $radiusDb->beginTransaction();
    try {
        $radiusDb->prepare(
            "DELETE FROM radcheck WHERE username = :u AND attribute = 'Simultaneous-Use'"
        )->execute(['u' => $username]);
        $radiusDb->prepare(
            "INSERT INTO radcheck (username,attribute,op,value) VALUES (:u,'Simultaneous-Use',':=',:c)"
        )->execute(['u' => $username, 'c' => (string) $count]);
        $radiusDb->commit();
    } catch (Throwable $e) {
        if ($radiusDb->inTransaction()) $radiusDb->rollBack();
        throw $e;
    }
}
