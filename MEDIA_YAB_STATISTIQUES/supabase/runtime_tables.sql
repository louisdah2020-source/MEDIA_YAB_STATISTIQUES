CREATE TABLE IF NOT EXISTS app_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    payload TEXT NOT NULL,
    expires_at BIGINT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_app_sessions_expiry ON app_sessions(expires_at);
ALTER TABLE app_sessions ENABLE ROW LEVEL SECURITY;

CREATE TABLE IF NOT EXISTS temp_imports (
    token CHAR(64) PRIMARY KEY,
    payload JSONB NOT NULL,
    signature CHAR(64) NOT NULL,
    xlsx_data BYTEA NOT NULL,
    expires_at BIGINT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_temp_imports_expiry ON temp_imports(expires_at);
ALTER TABLE temp_imports ENABLE ROW LEVEL SECURITY;
