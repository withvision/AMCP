<?php
declare(strict_types=1);
namespace AudistoMcp\Core;

/**
 * One-shot schema upgrades for existing installs.
 * Fresh setups via setup.php + sql/schema.sql already match VERSION and skip the ALTERs.
 */
final class Schema
{
    /** Bump when adding migrations below. Seeded on install. */
    public const VERSION = 2;

    private static bool $done = false;

    public static function ensure(): void
    {
        if (self::$done) return;
        try {
            $v = (int)(Db::val('SELECT v FROM amcp_settings WHERE k = ?', ['schema_version']) ?? 0);
            if ($v < self::VERSION) {
                self::migrate($v);
                Db::exec(
                    'INSERT INTO amcp_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)',
                    ['schema_version', (string)self::VERSION]
                );
                Settings::reset();
            }
            self::$done = true;
        } catch (\Throwable) {
            self::$done = false;
        }
    }

    private static function migrate(int $from): void
    {
        $pdo = Db::pdo();

        // Users
        if (!Db::one("SHOW COLUMNS FROM amcp_users LIKE 'display_name'")) {
            $pdo->exec("ALTER TABLE amcp_users ADD COLUMN display_name VARCHAR(120) NOT NULL DEFAULT '' AFTER email");
        }
        if (!Db::one("SHOW COLUMNS FROM amcp_users LIKE 'hide_docs_teaser'")) {
            $pdo->exec("ALTER TABLE amcp_users ADD COLUMN hide_docs_teaser TINYINT(1) NOT NULL DEFAULT 0 AFTER lang");
        }
        if (!Db::one("SHOW COLUMNS FROM amcp_users LIKE 'see_all_stats'")) {
            $pdo->exec("ALTER TABLE amcp_users ADD COLUMN see_all_stats TINYINT(1) NOT NULL DEFAULT 0 AFTER hide_docs_teaser");
        }
        if (!Db::one("SHOW COLUMNS FROM amcp_users LIKE 'own_audisto_key'")) {
            $pdo->exec("ALTER TABLE amcp_users ADD COLUMN own_audisto_key TINYINT(1) NOT NULL DEFAULT 0 AFTER see_all_stats");
            $pdo->exec(
                "UPDATE amcp_users SET own_audisto_key = 1
                 WHERE role = 'user'
                   AND audisto_user IS NOT NULL AND audisto_user <> ''"
            );
        }
        $roleCol = Db::one("SHOW COLUMNS FROM amcp_users LIKE 'role'");
        if ($roleCol && is_string($roleCol['Type'] ?? null) && !str_contains(strtolower($roleCol['Type']), 'operator')) {
            $pdo->exec("ALTER TABLE amcp_users MODIFY COLUMN role ENUM('admin','operator','user') NOT NULL DEFAULT 'user'");
        }

        // Tokens
        if (!Db::one("SHOW COLUMNS FROM amcp_tokens LIKE 'token_enc'")) {
            $pdo->exec('ALTER TABLE amcp_tokens ADD COLUMN token_enc TEXT NULL AFTER token_hash');
        }

        // Request log
        foreach (['user_agent' => 'VARCHAR(255) NULL', 'client_info' => 'VARCHAR(190) NULL'] as $col => $def) {
            if (!Db::one("SHOW COLUMNS FROM amcp_request_log LIKE '$col'")) {
                $pdo->exec("ALTER TABLE amcp_request_log ADD COLUMN $col $def");
            }
        }

        // Remember-me
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS amcp_remember_tokens (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // Invites
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS amcp_invites (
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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        if (!Db::one("SHOW COLUMNS FROM amcp_invites LIKE 'own_audisto_key'")) {
            $pdo->exec("ALTER TABLE amcp_invites ADD COLUMN own_audisto_key TINYINT(1) NOT NULL DEFAULT 0 AFTER see_all_stats");
        }

        // Audit
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS amcp_audit_log (
              id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
              actor_id INT UNSIGNED NULL,
              action VARCHAR(80) NOT NULL,
              target_type VARCHAR(40) NULL,
              target_id INT UNSIGNED NULL,
              detail VARCHAR(500) NULL,
              created_at DATETIME NOT NULL,
              KEY ix_created (created_at),
              KEY ix_actor (actor_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // v2: raise stock output limits (skip keys the operator already customized).
        if ($from < 2) {
            $stock = [
                'max_string_chars' => ['1500', '3000'],
                'max_output_chars' => ['60000', '100000'],
                'default_chunk_size' => ['50', '20'],
                'max_chunk_size' => ['200', '100'],
            ];
            foreach ($stock as $key => [$was, $now]) {
                $cur = Db::val('SELECT v FROM amcp_settings WHERE k = ?', [$key]);
                if ($cur === null || $cur === $was) {
                    Db::exec(
                        'INSERT INTO amcp_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)',
                        [$key, $now]
                    );
                }
            }
            $defChunk = (int)(Db::val('SELECT v FROM amcp_settings WHERE k = ?', ['default_chunk_size']) ?? Settings::DEFAULTS['default_chunk_size']);
            $maxChunk = (int)(Db::val('SELECT v FROM amcp_settings WHERE k = ?', ['max_chunk_size']) ?? Settings::DEFAULTS['max_chunk_size']);
            if ($defChunk > $maxChunk) {
                Db::exec(
                    'INSERT INTO amcp_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)',
                    ['default_chunk_size', (string)$maxChunk]
                );
            }
        }
    }
}
