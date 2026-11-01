<?php
/**
 * includes/radius_attrs.php
 * Dynamic RADIUS Attribute Builder — Helper functions
 * Phase 1: HD Radius v5 Enterprise Upgrade
 */

require_once __DIR__ . '/db.php';

// ═══════════════ VENDORS ═══════════════
function getRadiusVendors(): array {
    $db = getPanelDB();
    return $db->query('SELECT * FROM radius_vendors ORDER BY name')->fetchAll();
}
function addRadiusVendor(string $name, ?int $vendorId, ?string $description = null): array {
    $db = getPanelDB();
    try {
        $stmt = $db->prepare('INSERT INTO radius_vendors (name, vendor_id, description) VALUES (?, ?, ?)');
        $stmt->execute([$name, $vendorId, $description]);
        return ['success' => true, 'id' => (int)$db->lastInsertId(), 'message' => 'Vendor added.'];
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) return ['success' => false, 'message' => 'Vendor already exists.'];
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}
function updateRadiusVendor(int $id, string $name, ?int $vendorId, ?string $description = null): array {
    $db = getPanelDB();
    $db->prepare('UPDATE radius_vendors SET name=?, vendor_id=?, description=? WHERE id=?')->execute([$name, $vendorId, $description, $id]);
    return ['success' => true, 'message' => 'Vendor updated.'];
}
function deleteRadiusVendor(int $id): array {
    $db = getPanelDB();
    $db->prepare('DELETE FROM radius_vendors WHERE id=?')->execute([$id]);
    return ['success' => true, 'message' => 'Vendor deleted.'];
}

// ═══════════════ ATTRIBUTES ═══════════════
function getRadiusAttributes(?int $vendorId = null, ?bool $isDefault = null): array {
    $db = getPanelDB();
    $where = []; $params = [];
    if ($vendorId !== null) { $where[] = 'ra.vendor_id=?'; $params[] = $vendorId; }
    if ($isDefault !== null) { $where[] = 'ra.is_default=?'; $params[] = $isDefault ? 1 : 0; }
    $sql = 'SELECT ra.*, rv.name AS vendor_name FROM radius_attributes ra LEFT JOIN radius_vendors rv ON rv.id=ra.vendor_id';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY ra.sort_order ASC, ra.name ASC';
    $stmt = $db->prepare($sql); $stmt->execute($params);
    return $stmt->fetchAll();
}
function getDefaultAttributes(): array { return getRadiusAttributes(isDefault: true); }
function addRadiusAttribute(array $data): array {
    $db = getPanelDB();
    try {
        $stmt = $db->prepare('INSERT INTO radius_attributes (vendor_id,name,attr_type,radius_table,radius_op,is_default,sort_order,description) VALUES (?,?,?,?,?,?,?,?)');
        $stmt->execute([$data['vendor_id']??null,$data['name'],$data['attr_type']??'string',$data['radius_table']??'radcheck',$data['radius_op']??':=',$data['is_default']??0,$data['sort_order']??999,$data['description']??null]);
        return ['success'=>true,'id'=>(int)$db->lastInsertId(),'message'=>'Attribute added.'];
    } catch (PDOException $e) {
        if ($e->getCode()==23000) return ['success'=>false,'message'=>'Attribute already exists.'];
        return ['success'=>false,'message'=>'Error: '.$e->getMessage()];
    }
}
function updateRadiusAttribute(int $id, array $data): array {
    $db = getPanelDB();
    $fields=[]; $params=[];
    foreach(['vendor_id','name','attr_type','radius_table','radius_op','is_default','sort_order','description'] as $f) {
        if(array_key_exists($f,$data)) { $fields[]="$f=?"; $params[]=$data[$f]; }
    }
    if(empty($fields)) return ['success'=>false,'message'=>'No fields to update.'];
    $params[]=$id;
    $db->prepare('UPDATE radius_attributes SET '.implode(', ',$fields).' WHERE id=?')->execute($params);
    return ['success'=>true,'message'=>'Attribute updated.'];
}
function deleteRadiusAttribute(int $id): array {
    $db = getPanelDB();
    $db->prepare('DELETE FROM radius_attributes WHERE id=?')->execute([$id]);
    return ['success'=>true,'message'=>'Attribute deleted.'];
}

// ═══════════════ ACCOUNT ATTRIBUTES ═══════════════
function getAccountAttributes(int $accountId): array {
    $db = getPanelDB();
    $stmt = $db->prepare('SELECT ara.id, ara.radius_op, ara.attr_value, ara.radius_table, ra.id AS attribute_id, ra.name AS attr_name, ra.attr_type, ra.description, rv.name AS vendor_name FROM account_radius_attrs ara JOIN radius_attributes ra ON ra.id=ara.attribute_id LEFT JOIN radius_vendors rv ON rv.id=ra.vendor_id WHERE ara.account_id=? ORDER BY ra.sort_order ASC');
    $stmt->execute([$accountId]);
    return $stmt->fetchAll();
}
function saveAccountAttributes(int $accountId, array $attrs): array {
    $db = getPanelDB();
    try {
        $db->beginTransaction();
        $db->prepare('DELETE FROM account_radius_attrs WHERE account_id=?')->execute([$accountId]);
        $inserted = 0;
        if(!empty($attrs)) {
            $raStmt = $db->prepare('SELECT radius_table, radius_op FROM radius_attributes WHERE id=?');
            $ins = $db->prepare('INSERT INTO account_radius_attrs (account_id,attribute_id,attr_value,radius_table,radius_op) VALUES (?,?,?,?,?)');
            foreach($attrs as $attr) {
                if(empty($attr['attr_value']) && $attr['attr_value']!=='0') continue;
                $raStmt->execute([$attr['attribute_id']]); $raRow=$raStmt->fetch();
                if(!$raRow) continue;
                $ins->execute([$accountId,$attr['attribute_id'],$attr['attr_value'],$raRow['radius_table'],$raRow['radius_op']]);
                $inserted++;
            }
        }
        $db->commit();
        $username = getAccountUsername($accountId);
        if($username) syncAccountRadiusAttrs($username);
        return ['success'=>true,'inserted'=>$inserted,'message'=>"{$inserted} attributes saved & synced."];
    } catch(Throwable $e) {
        $db->rollBack();
        return ['success'=>false,'message'=>'Error: '.$e->getMessage()];
    }
}
function syncAccountRadiusAttrs(string $username): void {
    $db = getPanelDB(); $radiusDb = getRadiusDB();
    // Keep the plan's concurrency limit available while syncing custom attributes.
    $stmt = $db->prepare(
        'SELECT a.id, COALESCE(p.simultaneous_use, 1) AS simultaneous_use
         FROM accounts a
         LEFT JOIN plans p ON p.id = a.plan_id
         WHERE a.username = ?'
    );
    $stmt->execute([$username]);
    $account = $stmt->fetch();
    if (!$account) return;

    $attrs = getAccountAttributes((int) $account['id']);
    $simultaneousUse = max(1, (int) $account['simultaneous_use']);

    $radiusDb->beginTransaction();
    try {
        // Simultaneous-Use is a system-managed radcheck attribute, not a custom attribute.
        $radiusDb->prepare(
            "DELETE FROM radcheck
             WHERE username = ?
               AND attribute NOT IN ('Cleartext-Password','Expiration','Auth-Type','Simultaneous-Use')"
        )->execute([$username]);
        $radiusDb->prepare('DELETE FROM radreply WHERE username=?')->execute([$username]);

        foreach ($attrs as $attr) {
            $table = $attr['radius_table'];
            $attributeName = $attr['attr_name'];

            // Prevent a user-defined attribute from overriding the plan-enforced limit.
            if ($table === 'radcheck' && $attributeName === 'Simultaneous-Use') {
                continue;
            }

            $radiusDb->prepare(
                "INSERT INTO {$table} (username,attribute,op,value) VALUES (?,?,?,?)"
            )->execute([$username, $attributeName, $attr['radius_op'], $attr['attr_value']]);
        }

        // Reconcile the stored value with the account's current plan on every full attribute sync.
        $radiusDb->prepare(
            "DELETE FROM radcheck WHERE username = ? AND attribute = 'Simultaneous-Use'"
        )->execute([$username]);
        $radiusDb->prepare(
            "INSERT INTO radcheck (username,attribute,op,value) VALUES (?, 'Simultaneous-Use', ':=', ?)"
        )->execute([$username, (string) $simultaneousUse]);

        $radiusDb->commit();
    } catch (Throwable $e) {
        if ($radiusDb->inTransaction()) $radiusDb->rollBack();
        error_log('syncAccountRadiusAttrs: ' . $e->getMessage());
    }
}
function getAccountUsername(int $accountId): ?string {
    $db = getPanelDB();
    $stmt = $db->prepare('SELECT username FROM accounts WHERE id=?');
    $stmt->execute([$accountId]); $row = $stmt->fetch();
    return $row ? $row['username'] : null;
}

// ═══════════════ VALIDATORS ═══════════════
function validateAttributeValue(string $type, string $value): ?string {
    return match($type) {
        'integer' => filter_var($value, FILTER_VALIDATE_INT)!==false ? null : 'Must be an integer.',
        'ipaddr' => filter_var($value, FILTER_VALIDATE_IP)!==false ? null : 'Invalid IP address.',
        'date' => strtotime($value)!==false ? null : 'Invalid date format.',
        default => null,
    };
}
function attrTypeToInputType(string $attrType): string {
    return match($attrType) {
        'integer' => 'number',
        'date' => 'datetime-local',
        default => 'text',
    };
}
