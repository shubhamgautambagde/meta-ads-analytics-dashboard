-- Meta Ads Analytics Dashboard — MySQL 8 schema (InnoDB, utf8mb4)
-- Money: integer minor units. Conversions: integer milli-units (x1000).
CREATE TABLE IF NOT EXISTS settings (k VARCHAR(100) PRIMARY KEY, v TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','manager','viewer') NOT NULL DEFAULT 'manager',
  is_active TINYINT(1) NOT NULL DEFAULT 1, created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ad_accounts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, owner_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL, external_id VARCHAR(100) DEFAULT '',
  currency CHAR(3) NOT NULL DEFAULT 'INR', timezone VARCHAR(60) NOT NULL DEFAULT 'Asia/Kolkata',
  monthly_budget_minor BIGINT NOT NULL DEFAULT 0,
  status ENUM('active','paused','archived') NOT NULL DEFAULT 'active',
  notes VARCHAR(500) DEFAULT '', is_sample TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
  INDEX idx_acct_owner (owner_id), FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS campaigns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, account_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL, objective VARCHAR(100) DEFAULT '',
  status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL,
  UNIQUE KEY uq_camp (account_id,name), FOREIGN KEY (account_id) REFERENCES ad_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ad_sets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, campaign_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL,
  UNIQUE KEY uq_adset (campaign_id,name), FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ads (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ad_set_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(255) NOT NULL, creative_name VARCHAR(255) DEFAULT '', format VARCHAR(60) DEFAULT '',
  status VARCHAR(30) NOT NULL DEFAULT 'active', created_at DATETIME NOT NULL,
  UNIQUE KEY uq_ad (ad_set_id,name), FOREIGN KEY (ad_set_id) REFERENCES ad_sets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS metric_snapshots (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, account_id BIGINT UNSIGNED NOT NULL,
  campaign_id BIGINT UNSIGNED NULL, ad_set_id BIGINT UNSIGNED NULL, ad_id BIGINT UNSIGNED NULL,
  metric_date DATE NOT NULL, breakdown_type VARCHAR(60) NOT NULL DEFAULT 'none',
  placement VARCHAR(120) DEFAULT '', age_band VARCHAR(40) DEFAULT '',
  gender VARCHAR(40) DEFAULT '', device VARCHAR(60) DEFAULT '',
  impressions BIGINT NOT NULL DEFAULT 0, reach BIGINT NOT NULL DEFAULT 0, clicks BIGINT NOT NULL DEFAULT 0,
  spend_minor BIGINT NOT NULL DEFAULT 0, conversions_milli BIGINT NOT NULL DEFAULT 0, value_minor BIGINT NOT NULL DEFAULT 0,
  source VARCHAR(30) NOT NULL DEFAULT 'manual', batch_id VARCHAR(40) DEFAULT '',
  is_sample TINYINT(1) NOT NULL DEFAULT 0, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL,
  UNIQUE KEY uq_slice (account_id,campaign_id,ad_set_id,ad_id,metric_date,breakdown_type,placement,age_band,gender,device),
  INDEX idx_snap_acct_date (account_id,metric_date),
  FOREIGN KEY (account_id) REFERENCES ad_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS reports (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, account_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL, name VARCHAR(255) NOT NULL,
  period_from DATE NOT NULL, period_to DATE NOT NULL, summary TEXT NOT NULL, created_at DATETIME NOT NULL,
  FOREIGN KEY (account_id) REFERENCES ad_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor VARCHAR(190) DEFAULT '',
  action VARCHAR(100) NOT NULL, detail VARCHAR(500) DEFAULT '', created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rate_limits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, bucket VARCHAR(60) NOT NULL,
  ip_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, INDEX idx_rate (bucket,ip_hash,created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT INTO settings (k,v) VALUES ('app_name','AdLens Analytics'),('freq_threshold','3')
  ON DUPLICATE KEY UPDATE v=VALUES(v);
