<?php
require_once __DIR__ . '/db.php';

function mikrotikCredentialKey(): string {
    $key = base64_decode(getenv('MIKROTIK_CREDENTIAL_KEY') ?: '', true);
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('MIKROTIK_CREDENTIAL_KEY must be base64 for exactly 32 bytes.');
    return $key;
}
function encryptMikrotikPassword(string $plain): string {
    $iv = random_bytes(12); $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', mikrotikCredentialKey(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('Password encryption failed.');
    return base64_encode($iv . $tag . $cipher);
}
function decryptMikrotikPassword(string $encoded): string {
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) throw new RuntimeException('Stored API password is invalid.');
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', mikrotikCredentialKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    if ($plain === false) throw new RuntimeException('Password decryption failed; verify MIKROTIK_CREDENTIAL_KEY.');
    return $plain;
}

final class RouterOsApiClient {
    private $socket;
    public function __construct(string $host, int $port = 8728, int $timeout = 5) {
        if (!filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/^[a-z0-9.-]+$/i', $host)) throw new InvalidArgumentException('Invalid API host.');
        $errno=0; $errstr='';
        $this->socket = @stream_socket_client('tcp://'.$host.':'.$port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if (!$this->socket) throw new RuntimeException('MikroTik API connection failed: '.$errstr.' ('.$errno.')');
        stream_set_timeout($this->socket, $timeout);
    }
    private function writeAll(string $data): void {
        $off=0; $len=strlen($data);
        while ($off<$len) { $n=fwrite($this->socket,substr($data,$off)); if ($n===false||$n===0) throw new RuntimeException('API write failed.'); $off+=$n; }
    }
    private function writeLength(int $n): void {
        if ($n<0x80) $s=chr($n);
        elseif ($n<0x4000) $s=chr(($n>>8)|0x80).chr($n&255);
        elseif ($n<0x200000) $s=chr(($n>>16)|0xc0).chr(($n>>8)&255).chr($n&255);
        elseif ($n<0x10000000) $s=chr(($n>>24)|0xe0).chr(($n>>16)&255).chr(($n>>8)&255).chr($n&255);
        else $s=chr(0xf0).pack('N',$n);
        $this->writeAll($s);
    }
    private function readExact(int $n): string {
        $s='';
        while(strlen($s)<$n) { $part=fread($this->socket,$n-strlen($s)); if($part===false||$part==='') { $m=stream_get_meta_data($this->socket); throw new RuntimeException(!empty($m['timed_out'])?'API request timed out.':'API connection closed.'); } $s.=$part; }
        return $s;
    }
    private function readLength(): int {
        $c=ord($this->readExact(1));
        if(($c&0x80)===0)return $c;
        if(($c&0xc0)===0x80)return (($c&0x3f)<<8)|ord($this->readExact(1));
        if(($c&0xe0)===0xc0)return (($c&0x1f)<<16)|(ord($this->readExact(1))<<8)|ord($this->readExact(1));
        if(($c&0xf0)===0xe0)return (($c&15)<<24)|(ord($this->readExact(1))<<16)|(ord($this->readExact(1))<<8)|ord($this->readExact(1));
        if($c===0xf0)return unpack('N',$this->readExact(4))[1];
        throw new RuntimeException('Invalid API length.');
    }
    private function writeSentence(array $words): void {
        foreach($words as $word) { $word=(string)$word; $this->writeLength(strlen($word)); $this->writeAll($word); }
        $this->writeAll("\0");
    }
    private function readSentence(): array {
        $words=[]; while(true) { $n=$this->readLength(); if($n===0)return $words; $words[]=$this->readExact($n); }
    }
    private function command(array $words): array {
        $this->writeSentence($words); $rows=[];
        while(true) {
            $sentence=$this->readSentence(); if(!$sentence)continue;
            $type=array_shift($sentence); $row=[];
            foreach($sentence as $word) if(str_starts_with($word,'=')) { $p=explode('=',substr($word,1),2); if(count($p)===2)$row[$p[0]]=$p[1]; }
            if($type==='!re')$rows[]=$row;
            elseif($type==='!done')return $rows;
            elseif($type==='!trap'||$type==='!fatal')throw new RuntimeException($row['message']??'RouterOS command failed.');
        }
    }
    public function login(string $username,string $password): void {
        try {
            $this->command(['/login','=name='.$username,'=password='.$password]);
            return;
        } catch (Throwable $plainLoginError) {
            // Legacy RouterOS API (pre-6.43) uses challenge-response login.
            $challengeReply=$this->command(['/login']);
            if (!isset($challengeReply[0]['ret'])) throw $plainLoginError;
            $challenge=hex2bin($challengeReply[0]['ret']);
            if ($challenge===false) throw new RuntimeException('Invalid login challenge.');
            $this->command(['/login','=name='.$username,'=response=00'.md5("\0".$password.$challenge)]);
        }
    }
    public function identity(): string { $r=$this->command(['/system/identity/print']); return (string)($r[0]['name']??'MikroTik'); }
    public function activePpp(): array { return $this->command(['/ppp/active/print']); }
    public function systemResource(): array {
        $rows = $this->command(['/system/resource/print']);
        return $rows[0] ?? [];
    }
    public function routerboardHealth(): array {
        try {
            $rows = $this->command(['/system/health/print']);
            return $rows[0] ?? [];
        } catch (Throwable $e) {
            return [];
        }
    }
    public function interfacePrint(): array {
        return $this->command(['/interface/print', '=.proplist=name,type,running,disabled']);
    }
    public function close(): void { if(is_resource($this->socket))fclose($this->socket); }
    public function __destruct(){ $this->close(); }
}
function connectMikrotikNas(array $nas): RouterOsApiClient {
    $host=trim((string)($nas['api_host']?:$nas['nas_ip']));
    $client=new RouterOsApiClient($host,(int)($nas['api_port']?:8728));
    try { $client->login((string)$nas['api_username'],decryptMikrotikPassword((string)$nas['api_password_enc'])); return $client; }
    catch(Throwable $e){$client->close();throw $e;}
}
function reconcileMikrotikNasSessions(array $nas, PDO $panelDb, PDO $radiusDb): array {
    $client=connectMikrotikNas($nas);
    try { $identity=$client->identity(); $activeRows=$client->activePpp(); }
    finally { $client->close(); }
    $activeUsers=[]; $activeCount=0;
    foreach($activeRows as $row) {
        $service=strtolower((string)($row['service']??''));
        if(!in_array($service,['ovpn','l2tp'],true))continue;
        $name=trim((string)($row['name']??'')); if($name==='')continue;
        $activeUsers[$name]=($activeUsers[$name]??0)+1; $activeCount++;
    }
    $stmt=$radiusDb->prepare('SELECT radacctid,username,acctsessionid,callingstationid,framedipaddress,acctstarttime FROM radacct WHERE acctstoptime IS NULL AND nasipaddress=:ip ORDER BY username,acctstarttime');
    $stmt->execute(['ip'=>$nas['nas_ip']]); $open=$stmt->fetchAll();
    $groups=[]; foreach($open as $row)$groups[$row['username']][]=$row;
    $closed=0; $preserved=0;
    foreach($groups as $username=>$sessions) {
        if(!empty($activeUsers[$username])) { $preserved+=count($sessions); continue; }
        foreach($sessions as $session) {
            $u=$radiusDb->prepare("UPDATE radacct SET acctstoptime=NOW(),acctupdatetime=NOW(),acctsessiontime=GREATEST(0,TIMESTAMPDIFF(SECOND,acctstarttime,NOW())),acctterminatecause='Lost-Carrier' WHERE radacctid=:id AND acctstoptime IS NULL AND nasipaddress=:ip");
            $u->execute(['id'=>$session['radacctid'],'ip'=>$nas['nas_ip']]); if($u->rowCount()>0)$closed++;
        }
    }
    $summary=['router_identity'=>$identity,'router_active_ppp'=>$activeCount,'radacct_open_before'=>count($open),'closed_sessions'=>$closed,'preserved_ambiguous'=>$preserved];
    $panelDb->prepare("UPDATE nas_devices SET api_last_check=NOW(),api_last_status='success',api_last_error=NULL,api_last_reconciled=:n WHERE id=:id")->execute(['n'=>$closed,'id'=>$nas['id']]);
    $panelDb->prepare('INSERT INTO mikrotik_reconcile_logs (nas_id,status,router_identity,router_active_ppp,radacct_open_before,closed_sessions,preserved_ambiguous,details) VALUES (:id,\'success\',:identity,:active,:opened,:closed,:preserved,:details)')->execute(['id'=>$nas['id'],'identity'=>$identity,'active'=>$activeCount,'opened'=>count($open),'closed'=>$closed,'preserved'=>$preserved,'details'=>json_encode($summary,JSON_UNESCAPED_UNICODE)]);
    return $summary;
}
