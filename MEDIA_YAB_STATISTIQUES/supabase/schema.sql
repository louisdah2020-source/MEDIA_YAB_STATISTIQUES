-- Schéma PostgreSQL pour Supabase
-- Adapté du schéma MySQL original

CREATE EXTENSION IF NOT EXISTS "uuid-ossp";

CREATE TABLE IF NOT EXISTS users (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(190) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'agent' CHECK (role IN ('admin', 'supervisor', 'agent')),
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'inactive', 'suspended')),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS agents (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT UNIQUE REFERENCES users(id) ON DELETE SET NULL,
    matricule VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(190) NOT NULL,
    normalized_name VARCHAR(190) NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'inactive')),
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_agent_normalized_name ON agents(normalized_name);

CREATE TABLE IF NOT EXISTS campaigns (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    expected_filter VARCHAR(100),
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'inactive'))
);

INSERT INTO campaigns (code, name, expected_filter, status) VALUES
    ('C1_UNA_MED', 'Campagne C1_UNA_MED', 'C1_UNA_MED', 'active'),
    ('C1_PHY_MED', 'Campagne C1_PHY_MED', 'C1_PHY_MED', 'active')
ON CONFLICT (code) DO NOTHING;

CREATE TABLE IF NOT EXISTS agent_campaigns (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    agent_id BIGINT NOT NULL REFERENCES agents(id) ON DELETE CASCADE,
    campaign_id BIGINT NOT NULL REFERENCES campaigns(id) ON DELETE CASCADE,
    assigned_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    UNIQUE (agent_id, campaign_id)
);

CREATE TABLE IF NOT EXISTS imports (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    campaign_id BIGINT NOT NULL REFERENCES campaigns(id),
    uploaded_by BIGINT NOT NULL REFERENCES users(id),
    original_filename VARCHAR(255) NOT NULL,
    file_hash CHAR(64) NOT NULL,
    source_filter VARCHAR(255),
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    sheet_name VARCHAR(100) NOT NULL DEFAULT 'Recap Mois',
    status VARCHAR(20) NOT NULL DEFAULT 'validated',
    total_agents INT NOT NULL DEFAULT 0,
    imported_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    UNIQUE (campaign_id, file_hash)
);

CREATE INDEX IF NOT EXISTS idx_imports_campaign_period ON imports(campaign_id, period_start, period_end, status);

CREATE TABLE IF NOT EXISTS reporting_rows (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    import_id BIGINT NOT NULL REFERENCES imports(id) ON DELETE CASCADE,
    agent_id BIGINT NOT NULL REFERENCES agents(id),
    panne DECIMAL(14,3) NOT NULL DEFAULT 0,
    heures_briefs DECIMAL(14,3) NOT NULL DEFAULT 0,
    heures_prod DECIMAL(14,3) NOT NULL DEFAULT 0,
    cu DECIMAL(16,3) NOT NULL DEFAULT 0,
    cu_plus DECIMAL(16,3) NOT NULL DEFAULT 0,
    dp DECIMAL(16,3) NOT NULL DEFAULT 0,
    pa DECIMAL(16,3) NOT NULL DEFAULT 0,
    ind_dp DECIMAL(16,3) NOT NULL DEFAULT 0,
    don_en_ligne DECIMAL(16,3) NOT NULL DEFAULT 0,
    pa_en_ligne DECIMAL(16,3) NOT NULL DEFAULT 0,
    refus DECIMAL(16,3) NOT NULL DEFAULT 0,
    rac DECIMAL(16,3) NOT NULL DEFAULT 0,
    mt_don DECIMAL(18,3) NOT NULL DEFAULT 0,
    mt_pa DECIMAL(18,3) NOT NULL DEFAULT 0,
    cu_h DECIMAL(14,4),
    tx_promesse DECIMAL(14,4),
    tx_del DECIMAL(14,4),
    tx_courrier DECIMAL(14,4),
    tx_pa DECIMAL(14,4),
    tx_pa_en_ligne DECIMAL(14,4),
    rac_h DECIMAL(14,4),
    don_moyen DECIMAL(18,4),
    pa_moyen DECIMAL(18,4),
    source_agent_name VARCHAR(190) NOT NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    UNIQUE (import_id, agent_id)
);

CREATE INDEX IF NOT EXISTS idx_reporting_rows_agent ON reporting_rows(agent_id);

CREATE TABLE IF NOT EXISTS reporting_deltas (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    campaign_id BIGINT NOT NULL REFERENCES campaigns(id),
    agent_id BIGINT NOT NULL REFERENCES agents(id),
    date_debut DATE NOT NULL,
    date_fin DATE NOT NULL,
    import_source_id BIGINT NOT NULL REFERENCES imports(id),
    import_previous_id BIGINT REFERENCES imports(id),
    cu DECIMAL(16,3) NOT NULL DEFAULT 0,
    heures_prod DECIMAL(14,3) NOT NULL DEFAULT 0,
    heures_briefs DECIMAL(14,3) NOT NULL DEFAULT 0,
    panne DECIMAL(14,3) NOT NULL DEFAULT 0,
    cu_plus DECIMAL(16,3) NOT NULL DEFAULT 0,
    dp DECIMAL(16,3) NOT NULL DEFAULT 0,
    pa DECIMAL(16,3) NOT NULL DEFAULT 0,
    ind_dp DECIMAL(16,3) NOT NULL DEFAULT 0,
    don_en_ligne DECIMAL(16,3) NOT NULL DEFAULT 0,
    pa_en_ligne DECIMAL(16,3) NOT NULL DEFAULT 0,
    refus DECIMAL(16,3) NOT NULL DEFAULT 0,
    rac DECIMAL(16,3) NOT NULL DEFAULT 0,
    mt_don DECIMAL(18,3) NOT NULL DEFAULT 0,
    mt_pa DECIMAL(18,3) NOT NULL DEFAULT 0,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW(),
    UNIQUE (campaign_id, agent_id, date_debut, date_fin, import_source_id)
);

CREATE TABLE IF NOT EXISTS import_errors (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    import_id BIGINT NOT NULL REFERENCES imports(id) ON DELETE CASCADE,
    row_number INT,
    agent_name VARCHAR(190),
    error_message TEXT NOT NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
    action VARCHAR(100) NOT NULL,
    entity_type VARCHAR(100),
    entity_id BIGINT,
    details JSONB,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS login_attempts (
    id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    identifier VARCHAR(255) NOT NULL,
    success BOOLEAN NOT NULL DEFAULT FALSE,
    attempted_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS app_sessions (
    session_id VARCHAR(128) PRIMARY KEY,
    payload TEXT NOT NULL,
    expires_at BIGINT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_app_sessions_expiry ON app_sessions(expires_at);

CREATE TABLE IF NOT EXISTS temp_imports (
    token CHAR(64) PRIMARY KEY,
    payload JSONB NOT NULL,
    signature CHAR(64) NOT NULL,
    xlsx_data BYTEA NOT NULL,
    expires_at BIGINT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_temp_imports_expiry ON temp_imports(expires_at);

CREATE INDEX IF NOT EXISTS idx_login_attempts_identifier ON login_attempts(identifier, attempted_at);
CREATE INDEX IF NOT EXISTS idx_login_attempts_success ON login_attempts(success, attempted_at);

ALTER TABLE users ENABLE ROW LEVEL SECURITY;
ALTER TABLE agents ENABLE ROW LEVEL SECURITY;
ALTER TABLE campaigns ENABLE ROW LEVEL SECURITY;
ALTER TABLE agent_campaigns ENABLE ROW LEVEL SECURITY;
ALTER TABLE imports ENABLE ROW LEVEL SECURITY;
ALTER TABLE reporting_rows ENABLE ROW LEVEL SECURITY;
ALTER TABLE reporting_deltas ENABLE ROW LEVEL SECURITY;
ALTER TABLE import_errors ENABLE ROW LEVEL SECURITY;
ALTER TABLE audit_logs ENABLE ROW LEVEL SECURITY;
ALTER TABLE login_attempts ENABLE ROW LEVEL SECURITY;
ALTER TABLE app_sessions ENABLE ROW LEVEL SECURITY;
ALTER TABLE temp_imports ENABLE ROW LEVEL SECURITY;

CREATE POLICY "Campagnes lisibles par tous" ON campaigns
    FOR SELECT USING (status = 'active');

CREATE POLICY "Agents actifs lisibles par tous" ON agents
    FOR SELECT USING (status = 'active');

CREATE POLICY "Utilisateurs lisent leur propre profil" ON users
    FOR SELECT USING (auth.uid()::text = id::text OR auth.jwt() ->> 'role' = 'admin');

CREATE POLICY "Admin accès complet aux utilisateurs" ON users
    FOR ALL USING (auth.jwt() ->> 'role' = 'admin');

CREATE POLICY "Admin accès complet aux agents" ON agents FOR ALL USING (auth.jwt() ->> 'role' = 'admin');
CREATE POLICY "Admin accès complet aux imports" ON imports FOR ALL USING (auth.jwt() ->> 'role' = 'admin');
CREATE POLICY "Admin accès complet aux reporting_rows" ON reporting_rows FOR ALL USING (auth.jwt() ->> 'role' = 'admin');
CREATE POLICY "Admin accès complet aux reporting_deltas" ON reporting_deltas FOR ALL USING (auth.jwt() ->> 'role' = 'admin');
CREATE POLICY "Admin accès complet aux import_errors" ON import_errors FOR ALL USING (auth.jwt() ->> 'role' = 'admin');
CREATE POLICY "Admin accès complet aux audit_logs" ON audit_logs FOR ALL USING (auth.jwt() ->> 'role' = 'admin');
CREATE POLICY "Admin accès complet aux login_attempts" ON login_attempts FOR ALL USING (auth.jwt() ->> 'role' = 'admin');