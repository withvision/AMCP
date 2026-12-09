-- Audisto MCP Server schema (MariaDB 10.4+, utf8mb4, InnoDB). Datetimes are UTC.

CREATE TABLE IF NOT EXISTS amcp_settings (
  k VARCHAR(100) NOT NULL PRIMARY KEY,
  v MEDIUMTEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  display_name VARCHAR(120) NOT NULL DEFAULT '',
  pass_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','operator','user') NOT NULL DEFAULT 'user',
  lang VARCHAR(5) NOT NULL DEFAULT 'en',
  hide_docs_teaser TINYINT(1) NOT NULL DEFAULT 0,
  see_all_stats TINYINT(1) NOT NULL DEFAULT 0,
  own_audisto_key TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  audisto_user VARCHAR(190) NULL,
  audisto_pass_enc TEXT NULL,
  created_at DATETIME NOT NULL,
  last_login_at DATETIME NULL,
  UNIQUE KEY uq_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  token_enc TEXT NULL,              -- encrypted plaintext so admins can re-show the token
  prefix VARCHAR(16) NOT NULL,
  output_format ENUM('toon','json') NULL,
  created_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  expires_at DATETIME NULL,
  revoked_at DATETIME NULL,
  UNIQUE KEY uq_hash (token_hash),
  KEY ix_user (user_id),
  CONSTRAINT fk_tok_user FOREIGN KEY (user_id) REFERENCES amcp_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_oauth_clients (
  client_id VARCHAR(64) NOT NULL PRIMARY KEY,
  client_name VARCHAR(190) NOT NULL DEFAULT '',
  redirect_uris TEXT NOT NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_oauth_grants (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  client_id VARCHAR(64) NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  resource VARCHAR(255) NULL,
  output_format ENUM('toon','json') NULL,
  created_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  KEY ix_user (user_id),
  KEY ix_client (client_id),
  CONSTRAINT fk_gr_user FOREIGN KEY (user_id) REFERENCES amcp_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_gr_client FOREIGN KEY (client_id) REFERENCES amcp_oauth_clients(client_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_oauth_codes (
  code_hash CHAR(64) NOT NULL PRIMARY KEY,
  grant_id INT UNSIGNED NOT NULL,
  redirect_uri VARCHAR(500) NOT NULL,
  code_challenge VARCHAR(128) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  CONSTRAINT fk_code_grant FOREIGN KEY (grant_id) REFERENCES amcp_oauth_grants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_oauth_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  grant_id INT UNSIGNED NOT NULL,
  type ENUM('access','refresh') NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  revoked_at DATETIME NULL,
  UNIQUE KEY uq_hash (token_hash),
  KEY ix_grant (grant_id),
  CONSTRAINT fk_ot_grant FOREIGN KEY (grant_id) REFERENCES amcp_oauth_grants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_request_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  created_at DATETIME NOT NULL,
  kind VARCHAR(12) NOT NULL,          -- mcp | audisto | auth
  user_id INT UNSIGNED NULL,
  token_id INT UNSIGNED NULL,
  grant_id INT UNSIGNED NULL,
  method VARCHAR(60) NULL,            -- JSON-RPC method or HTTP verb
  tool VARCHAR(80) NULL,
  status SMALLINT NOT NULL DEFAULT 0,
  duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
  bytes_out INT UNSIGNED NOT NULL DEFAULT 0,
  tokens_est INT UNSIGNED NOT NULL DEFAULT 0,
  format VARCHAR(8) NULL,
  error VARCHAR(500) NULL,
  detail MEDIUMTEXT NULL,
  user_agent VARCHAR(255) NULL,       -- HTTP User-Agent of the MCP/API client
  client_info VARCHAR(190) NULL,      -- MCP clientInfo name/version when provided (e.g. on initialize)
  KEY ix_created (created_at),
  KEY ix_kind (kind, created_at),
  KEY ix_tool (tool)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_cache (
  k CHAR(64) NOT NULL PRIMARY KEY,
  v MEDIUMBLOB NOT NULL,
  expires_at DATETIME NOT NULL,
  KEY ix_exp (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_rate (
  k VARCHAR(100) NOT NULL,
  window_start INT UNSIGNED NOT NULL,
  hits INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (k, window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(190) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_ip (ip, created_at),
  KEY ix_email (email, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_remember_tokens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  selector CHAR(24) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  UNIQUE KEY uq_selector (selector),
  KEY ix_user (user_id),
  KEY ix_exp (expires_at),
  CONSTRAINT fk_rm_user FOREIGN KEY (user_id) REFERENCES amcp_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_invites (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  display_name VARCHAR(120) NOT NULL DEFAULT '',
  role ENUM('admin','operator','user') NOT NULL DEFAULT 'user',
  see_all_stats TINYINT(1) NOT NULL DEFAULT 0,
  own_audisto_key TINYINT(1) NOT NULL DEFAULT 0,
  token_hash CHAR(64) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  UNIQUE KEY uq_token (token_hash),
  KEY ix_email (email),
  KEY ix_exp (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS amcp_audit_log (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id INT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  target_type VARCHAR(40) NULL,
  target_id INT UNSIGNED NULL,
  detail VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  KEY ix_created (created_at),
  KEY ix_actor (actor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
