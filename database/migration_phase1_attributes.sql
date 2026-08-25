-- =====================================================
-- Phase 1: Dynamic RADIUS Attribute Builder
-- HD Radius v5 — Enterprise Upgrade
-- =====================================================

CREATE TABLE IF NOT EXISTS radius_vendors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(64) NOT NULL UNIQUE,
    vendor_id INT NULL COMMENT 'IANA Vendor ID',
    description TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS radius_attributes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vendor_id INT NULL,
    name VARCHAR(128) NOT NULL,
    attr_type ENUM('string','integer','ipaddr','octets','date','ipv6addr','ipv6prefix','ifid') NOT NULL DEFAULT 'string',
    radius_table ENUM('radcheck','radreply') NOT NULL DEFAULT 'radcheck',
    radius_op VARCHAR(8) NOT NULL DEFAULT ':=',
    description TEXT NULL,
    is_default TINYINT(1) DEFAULT 0,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES radius_vendors(id) ON DELETE SET NULL,
    UNIQUE KEY idx_vendor_attr (vendor_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS account_radius_attrs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_id INT NOT NULL,
    attribute_id INT NOT NULL,
    attr_value VARCHAR(512) NOT NULL DEFAULT '',
    radius_table ENUM('radcheck','radreply') NOT NULL DEFAULT 'radcheck',
    radius_op VARCHAR(8) NOT NULL DEFAULT ':=',
    FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
    FOREIGN KEY (attribute_id) REFERENCES radius_attributes(id) ON DELETE CASCADE,
    UNIQUE KEY idx_account_attr (account_id, attribute_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- IETF
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (1, 'IETF', NULL, 'Standard RADIUS attributes');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(1,'Cleartext-Password','string','radcheck',':=',1,1,'Clear-text password'),
(1,'Framed-IP-Address','ipaddr','radreply',':=',1,2,'Static IP assigned to user'),
(1,'Framed-IPv6-Prefix','string','radreply',':=',0,3,'IPv6 prefix'),
(1,'Framed-Route','string','radreply',':=',0,4,'Static route'),
(1,'Simultaneous-Use','integer','radcheck',':=',1,5,'Max concurrent sessions'),
(1,'Session-Timeout','integer','radreply',':=',1,6,'Max session duration (seconds)'),
(1,'Idle-Timeout','integer','radreply',':=',1,7,'Idle timeout (seconds)'),
(1,'Fall-Through','string','radcheck',':=',0,8,'Fall through (Yes/No)'),
(1,'Calling-Station-Id','string','radcheck','==',1,9,'MAC address'),
(1,'Called-Station-Id','string','radcheck','==',0,10,'Called station'),
(1,'Reply-Message','string','radreply',':=',0,11,'Reply message'),
(1,'Filter-Id','string','radreply',':=',0,12,'Filter name'),
(1,'Framed-Protocol','string','radreply',':=',0,13,'PPP/SLIP'),
(1,'Framed-MTU','integer','radreply',':=',0,14,'MTU'),
(1,'Port-Limit','integer','radcheck',':=',0,15,'Max ports'),
(1,'Login-Time','string','radcheck',':=',0,16,'Time-of-day restriction'),
(1,'Acct-Interim-Interval','integer','radreply',':=',0,17,'Interim interval (seconds)'),
(1,'Class','string','radreply',':=',0,18,'CoA tracking');

-- MikroTik
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (2, 'MikroTik', 14988, 'MikroTik RouterOS');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(2,'Mikrotik-Rate-Limit','string','radreply',':=',1,101,'Rate limit: rx/tx [rx-burst/tx-burst ...]'),
(2,'Mikrotik-Group','string','radreply',':=',0,102,'MikroTik group'),
(2,'Mikrotik-Address-List','string','radreply',':=',0,103,'Firewall address list'),
(2,'Mikrotik-Wireless-Forward','string','radreply',':=',0,104,'Wireless forwarding'),
(2,'Mikrotik-Wireless-Skip-Dot1x','string','radreply',':=',0,105,'Skip 802.1X'),
(2,'Mikrotik-Wireless-Enc-Algo','string','radreply',':=',0,106,'Wireless encryption'),
(2,'Mikrotik-Delegated-IPv6-Pool','string','radreply',':=',0,107,'DHCPv6 pool');

-- Cisco
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (3, 'Cisco', 9, 'Cisco IOS/IOS-XE');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(3,'Cisco-AVPair','string','radreply',':=',1,201,'Cisco attribute pairs: ip:addr-pool=X, etc.');

-- Huawei
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (4, 'Huawei', 2011, 'Huawei VRP');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(4,'Huawei-Input-Committed-Information-Rate','integer','radreply',':=',0,301,'Committed uplink (bps)'),
(4,'Huawei-Output-Committed-Information-Rate','integer','radreply',':=',0,302,'Committed downlink (bps)'),
(4,'Huawei-Input-Peak-Information-Rate','integer','radreply',':=',0,303,'Peak uplink (bps)'),
(4,'Huawei-Output-Peak-Information-Rate','integer','radreply',':=',0,304,'Peak downlink (bps)'),
(4,'Huawei-Qos-Profile-Name','string','radreply',':=',0,305,'QoS profile name');

-- Juniper
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (5, 'Juniper', 2636, 'Juniper JunOS');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(5,'Juniper-Local-User-Name','string','radreply',':=',0,401,'Local username'),
(5,'Juniper-Virtual-Router','string','radreply',':=',0,402,'Virtual router'),
(5,'Juniper-Allow-Commands','string','radreply',':=',0,403,'Allowed commands');

-- Ubiquiti
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (6, 'Ubiquiti', 41112, 'Ubiquiti UniFi/EdgeMAX');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(6,'Ubiquiti-VLAN-ID','integer','radreply',':=',0,501,'VLAN ID'),
(6,'Ubiquiti-WLAN-ID','integer','radreply',':=',0,502,'WLAN ID');

-- Aruba
INSERT IGNORE INTO radius_vendors (id, name, vendor_id, description) VALUES (7, 'Aruba', 14823, 'Aruba (HPE)');
INSERT IGNORE INTO radius_attributes (vendor_id, name, attr_type, radius_table, radius_op, is_default, sort_order, description) VALUES
(7,'Aruba-User-Role','string','radreply',':=',0,601,'User role'),
(7,'Aruba-User-Vlan','integer','radreply',':=',0,602,'VLAN'),
(7,'Aruba-AP-Group','string','radreply',':=',0,603,'AP group');

