CREATE DATABASE IF NOT EXISTS mediayab_stats
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mediayab_stats;

CREATE TABLE users (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(100) NOT NULL UNIQUE,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('admin','supervisor','agent') NOT NULL,
 status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE agents (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL UNIQUE,
 matricule VARCHAR(50) NOT NULL UNIQUE,
 full_name VARCHAR(190) NOT NULL,
 normalized_name VARCHAR(190) NOT NULL,
 status ENUM('active','inactive') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_agent_name(normalized_name)
) ENGINE=InnoDB;

CREATE TABLE campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(50) NOT NULL UNIQUE,
 name VARCHAR(150) NOT NULL,
 expected_filter VARCHAR(100) NULL,
 status ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

INSERT INTO campaigns(code,name,expected_filter) VALUES
 ('C1_UNA_MED','Campagne C1_UNA_MED','C1_UNA_MED'),
 ('C1_PHY_MED','Campagne C1_PHY_MED','C1_PHY_MED');

CREATE TABLE agent_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 agent_id BIGINT UNSIGNED NOT NULL,
 campaign_id BIGINT UNSIGNED NOT NULL,
 assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_agent_campaign(agent_id,campaign_id),
 FOREIGN KEY (agent_id) REFERENCES agents(id),
 FOREIGN KEY (campaign_id) REFERENCES campaigns(id)
) ENGINE=InnoDB;

-- Un import représente un snapshot cumulatif de la campagne sur une période.
CREATE TABLE imports (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 campaign_id BIGINT UNSIGNED NOT NULL,
 uploaded_by BIGINT UNSIGNED NOT NULL,
 original_filename VARCHAR(255) NOT NULL,
 file_hash CHAR(64) NOT NULL,
 source_filter VARCHAR(255) NULL,
 period_start DATE NOT NULL,
 period_end DATE NOT NULL,
 sheet_name VARCHAR(100) NOT NULL DEFAULT 'Recap Mois',
 status ENUM('pending','validated','rejected','superseded') NOT NULL DEFAULT 'validated',
 total_agents INT NOT NULL DEFAULT 0,
 imported_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (campaign_id) REFERENCES campaigns(id),
 FOREIGN KEY (uploaded_by) REFERENCES users(id),
 UNIQUE KEY uq_campaign_file(campaign_id,file_hash),
 INDEX idx_campaign_period(campaign_id,period_start,period_end,status)
) ENGINE=InnoDB;

CREATE TABLE reporting_rows (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 import_id BIGINT UNSIGNED NOT NULL,
 agent_id BIGINT UNSIGNED NOT NULL,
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
 cu_h DECIMAL(14,4) NULL,
 tx_promesse DECIMAL(14,4) NULL,
 tx_del DECIMAL(14,4) NULL,
 tx_courrier DECIMAL(14,4) NULL,
 tx_pa DECIMAL(14,4) NULL,
 tx_pa_en_ligne DECIMAL(14,4) NULL,
 rac_h DECIMAL(14,4) NULL,
 don_moyen DECIMAL(18,4) NULL,
 pa_moyen DECIMAL(18,4) NULL,
 source_agent_name VARCHAR(190) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_import_agent(import_id,agent_id),
 FOREIGN KEY (import_id) REFERENCES imports(id) ON DELETE CASCADE,
 FOREIGN KEY (agent_id) REFERENCES agents(id),
 INDEX idx_reporting_agent(agent_id)
) ENGINE=InnoDB;

-- Résultats journaliers calculés à partir de deux snapshots compatibles.
-- Cette table sera alimentée par le service de comparaison des snapshots.
CREATE TABLE reporting_deltas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 campaign_id BIGINT UNSIGNED NOT NULL,
 agent_id BIGINT UNSIGNED NOT NULL,
 date_debut DATE NOT NULL,
 date_fin DATE NOT NULL,
 import_source_id BIGINT UNSIGNED NOT NULL,
 import_previous_id BIGINT UNSIGNED NULL,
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
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_delta(campaign_id,agent_id,date_debut,date_fin,import_source_id),
 FOREIGN KEY (campaign_id) REFERENCES campaigns(id),
 FOREIGN KEY (agent_id) REFERENCES agents(id),
 FOREIGN KEY (import_source_id) REFERENCES imports(id),
 FOREIGN KEY (import_previous_id) REFERENCES imports(id)
) ENGINE=InnoDB;

CREATE TABLE import_errors (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 import_id BIGINT UNSIGNED NOT NULL,
 row_number INT NULL,
 agent_name VARCHAR(190) NULL,
 error_message TEXT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (import_id) REFERENCES imports(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NULL,
 action VARCHAR(100) NOT NULL,
 entity_type VARCHAR(100) NULL,
 entity_id BIGINT UNSIGNED NULL,
 details JSON NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE app_sessions (
 session_id VARCHAR(128) PRIMARY KEY,
 payload TEXT NOT NULL,
 expires_at BIGINT NOT NULL,
 INDEX idx_app_sessions_expiry(expires_at)
) ENGINE=InnoDB;

CREATE TABLE temp_imports (
 token CHAR(64) PRIMARY KEY,
 payload JSON NOT NULL,
 signature CHAR(64) NOT NULL,
 xlsx_data LONGBLOB NOT NULL,
 expires_at BIGINT NOT NULL,
 INDEX idx_temp_imports_expiry(expires_at)
) ENGINE=InnoDB;
