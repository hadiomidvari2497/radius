-- Audit log enrichment. Existing activity_log rows remain untouched.
ALTER TABLE activity_log
    ADD COLUMN IF NOT EXISTS actor_role VARCHAR(30) NULL AFTER actor_username,
    ADD COLUMN IF NOT EXISTS request_method VARCHAR(10) NULL AFTER ip_address,
    ADD COLUMN IF NOT EXISTS request_uri VARCHAR(255) NULL AFTER request_method,
    ADD COLUMN IF NOT EXISTS user_agent VARCHAR(255) NULL AFTER request_uri,
    ADD COLUMN IF NOT EXISTS severity VARCHAR(20) NOT NULL DEFAULT 'info' AFTER user_agent,
    ADD COLUMN IF NOT EXISTS outcome VARCHAR(20) NOT NULL DEFAULT 'success' AFTER severity,
    ADD COLUMN IF NOT EXISTS metadata_json LONGTEXT NULL AFTER details,
    ADD COLUMN IF NOT EXISTS request_id CHAR(32) NULL AFTER metadata_json;

CREATE INDEX IF NOT EXISTS idx_activity_log_created_action
    ON activity_log (created_at, action);
CREATE INDEX IF NOT EXISTS idx_activity_log_outcome_severity
    ON activity_log (outcome, severity, created_at);
CREATE INDEX IF NOT EXISTS idx_activity_log_request_id
    ON activity_log (request_id);
