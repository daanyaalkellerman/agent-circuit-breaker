-- TiDB-compatible MySQL 8.0 schema for Agent Circuit Breaker (R0 MVP)

CREATE TABLE IF NOT EXISTS workspaces (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(128) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'USD',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS breaker_rules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workspace_id BIGINT UNSIGNED NOT NULL,
    rules_json JSON NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_breaker_rules_workspace (workspace_id),
    CONSTRAINT fk_breaker_rules_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS request_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workspace_id BIGINT UNSIGNED NOT NULL,
    model_id VARCHAR(128) NOT NULL,
    prompt_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    completion_tokens INT UNSIGNED NOT NULL DEFAULT 0,
    cost_usd DECIMAL(12, 6) NOT NULL DEFAULT 0.000000,
    tool_hash VARCHAR(64) NULL,
    status_code SMALLINT UNSIGNED NOT NULL,
    latency_ms INT UNSIGNED NOT NULL DEFAULT 0,
    upstream_mode VARCHAR(32) NOT NULL DEFAULT 'mock',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_request_logs_ws_created (workspace_id, created_at),
    INDEX idx_request_logs_tool_hash (workspace_id, tool_hash),
    CONSTRAINT fk_request_logs_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS trip_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    workspace_id BIGINT UNSIGNED NOT NULL,
    rule_name VARCHAR(64) NOT NULL,
    reason VARCHAR(512) NOT NULL,
    saved_usd_est DECIMAL(12, 6) NOT NULL DEFAULT 0.000000,
    payload_json JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_trip_events_ws_created (workspace_id, created_at),
    CONSTRAINT fk_trip_events_workspace FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE
);

-- Seed demo workspace + default breaker rules
INSERT INTO workspaces (id, name, currency)
VALUES (1, 'Demo Workspace', 'USD')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO breaker_rules (workspace_id, rules_json)
VALUES (
    1,
    JSON_OBJECT(
        'max_cost_per_request_usd', 0.50,
        'max_daily_spend_usd', 10.00,
        'max_tokens_per_request', 32000,
        'loop_detection_window_sec', 60,
        'loop_detection_max_repeats', 3
    )
)
ON DUPLICATE KEY UPDATE rules_json = VALUES(rules_json);
