<?php
/**
 * Database schema + safe migrations, run by setup.php.
 * Safe to run repeatedly (IF NOT EXISTS / column checks).
 */
if (!defined('SPH_APP')) { http_response_code(403); exit('Forbidden'); }

function column_exists(string $table, string $column): bool
{
    return (bool)q('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
        [$table, $column])->fetchColumn();
}

function run_migrations(): array
{
    $pdo = db();
    $log = [];
    $E = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $tables = [
        // ---------- Admin side ----------
        'admin_roles' => "CREATE TABLE IF NOT EXISTS admin_roles (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(60) NOT NULL UNIQUE,
            description VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $E",
        'admin_role_permissions' => "CREATE TABLE IF NOT EXISTS admin_role_permissions (
            role_id INT UNSIGNED NOT NULL,
            perm VARCHAR(60) NOT NULL,
            PRIMARY KEY (role_id, perm)
        ) $E",
        'admin_users' => "CREATE TABLE IF NOT EXISTS admin_users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_login_at DATETIME NULL,
            last_login_ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $E",
        'admin_user_permissions' => "CREATE TABLE IF NOT EXISTS admin_user_permissions (
            admin_id INT UNSIGNED NOT NULL,
            perm VARCHAR(60) NOT NULL,
            PRIMARY KEY (admin_id, perm)
        ) $E",
        'admin_ip_blocks' => "CREATE TABLE IF NOT EXISTS admin_ip_blocks (
            ip VARCHAR(45) NOT NULL PRIMARY KEY,
            fail_count INT UNSIGNED NOT NULL DEFAULT 0,
            last_fail_at DATETIME NOT NULL,
            blocked_until DATETIME NULL,
            INDEX idx_blocked_until (blocked_until)
        ) $E",
        'admin_login_log' => "CREATE TABLE IF NOT EXISTS admin_login_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            username VARCHAR(100) NOT NULL,
            success TINYINT(1) NOT NULL,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created (created_at),
            INDEX idx_ip (ip)
        ) $E",
        'admin_activity_log' => "CREATE TABLE IF NOT EXISTS admin_activity_log (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            admin_id INT UNSIGNED NULL,
            admin_username VARCHAR(50) NULL,
            action VARCHAR(60) NOT NULL,
            target_type VARCHAR(30) NULL,
            target_id VARCHAR(64) NULL,
            details VARCHAR(500) NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created (created_at),
            INDEX idx_admin (admin_id)
        ) $E",

        // ---------- Site users ----------
        'users' => "CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(190) NOT NULL UNIQUE,
            phone VARCHAR(20) NULL,
            password_hash VARCHAR(255) NOT NULL,
            status ENUM('active','blocked') NOT NULL DEFAULT 'active',
            marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0,
            reg_ip VARCHAR(45) NULL,
            reg_country VARCHAR(80) NULL,
            reg_country_code CHAR(2) NULL,
            reg_region VARCHAR(80) NULL,
            reg_city VARCHAR(80) NULL,
            reg_device VARCHAR(20) NULL,
            reg_browser VARCHAR(40) NULL,
            reg_os VARCHAR(40) NULL,
            reg_user_agent VARCHAR(255) NULL,
            reg_source VARCHAR(100) NULL,
            reg_medium VARCHAR(100) NULL,
            reg_campaign VARCHAR(150) NULL,
            reg_referrer VARCHAR(500) NULL,
            reg_landing_page VARCHAR(500) NULL,
            last_login_at DATETIME NULL,
            last_login_ip VARCHAR(45) NULL,
            last_seen_at DATETIME NULL,
            login_count INT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_created (created_at),
            INDEX idx_country (reg_country_code),
            INDEX idx_source (reg_source),
            INDEX idx_last_seen (last_seen_at)
        ) $E",
        'user_sessions' => "CREATE TABLE IF NOT EXISTS user_sessions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            login_at DATETIME NOT NULL,
            last_seen_at DATETIME NOT NULL,
            logout_at DATETIME NULL,
            logout_type ENUM('manual','expired','forced','admin_exit') NULL,
            expires_at DATETIME NOT NULL,
            ip VARCHAR(45) NULL,
            country VARCHAR(80) NULL,
            country_code CHAR(2) NULL,
            city VARCHAR(80) NULL,
            device VARCHAR(20) NULL,
            browser VARCHAR(40) NULL,
            os VARCHAR(40) NULL,
            user_agent VARCHAR(255) NULL,
            impersonated_by INT UNSIGNED NULL,
            INDEX idx_user (user_id),
            INDEX idx_login (login_at),
            INDEX idx_open (logout_at, last_seen_at)
        ) $E",
        'user_login_attempts' => "CREATE TABLE IF NOT EXISTS user_login_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ip VARCHAR(45) NOT NULL,
            email VARCHAR(190) NULL,
            success TINYINT(1) NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ip_time (ip, created_at)
        ) $E",
        'impersonation_tokens' => "CREATE TABLE IF NOT EXISTS impersonation_tokens (
            token_hash CHAR(64) NOT NULL PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            admin_id INT UNSIGNED NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME NULL
        ) $E",
        'ip_geo_cache' => "CREATE TABLE IF NOT EXISTS ip_geo_cache (
            ip VARCHAR(45) NOT NULL PRIMARY KEY,
            country VARCHAR(80) NULL,
            country_code CHAR(2) NULL,
            region VARCHAR(80) NULL,
            city VARCHAR(80) NULL,
            fetched_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $E",

        // ---------- CMS ----------
        'cms_categories' => "CREATE TABLE IF NOT EXISTS cms_categories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            type ENUM('blog','news') NOT NULL DEFAULT 'blog',
            name VARCHAR(100) NOT NULL,
            slug VARCHAR(120) NOT NULL,
            description VARCHAR(500) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            UNIQUE KEY uq_type_slug (type, slug)
        ) $E",
        'cms_posts' => "CREATE TABLE IF NOT EXISTS cms_posts (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            type ENUM('blog','news') NOT NULL DEFAULT 'blog',
            title VARCHAR(255) NOT NULL,
            slug VARCHAR(200) NOT NULL,
            excerpt TEXT NULL,
            content MEDIUMTEXT NULL,
            cover_image VARCHAR(500) NULL,
            cover_alt VARCHAR(255) NULL,
            category_id INT UNSIGNED NULL,
            tags VARCHAR(500) NULL,
            author_id INT UNSIGNED NULL,
            author_name VARCHAR(100) NULL,
            status ENUM('draft','pending','published') NOT NULL DEFAULT 'draft',
            featured TINYINT(1) NOT NULL DEFAULT 0,
            meta_title VARCHAR(255) NULL,
            meta_description VARCHAR(500) NULL,
            read_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            views INT UNSIGNED NOT NULL DEFAULT 0,
            published_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT UNSIGNED NULL,
            UNIQUE KEY uq_type_slug (type, slug),
            INDEX idx_list (type, status, published_at),
            INDEX idx_cat (category_id)
        ) $E",
        'cms_pages' => "CREATE TABLE IF NOT EXISTS cms_pages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(190) NOT NULL UNIQUE,
            kind ENUM('static','custom','dynamic') NOT NULL DEFAULT 'custom',
            title VARCHAR(255) NULL,
            content MEDIUMTEXT NULL,
            status ENUM('published','draft','hidden') NOT NULL DEFAULT 'published',
            use_chrome TINYINT(1) NOT NULL DEFAULT 1,
            meta_title VARCHAR(255) NULL,
            meta_description VARCHAR(500) NULL,
            og_image VARCHAR(500) NULL,
            noindex TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by INT UNSIGNED NULL
        ) $E",
        'cms_revisions' => "CREATE TABLE IF NOT EXISTS cms_revisions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            entity VARCHAR(20) NOT NULL,
            entity_id VARCHAR(190) NOT NULL,
            title VARCHAR(255) NULL,
            content MEDIUMTEXT NULL,
            admin_id INT UNSIGNED NULL,
            admin_username VARCHAR(50) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_entity (entity, entity_id, id)
        ) $E",
        'cms_media' => "CREATE TABLE IF NOT EXISTS cms_media (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            path VARCHAR(255) NOT NULL,
            original_name VARCHAR(255) NULL,
            mime VARCHAR(60) NOT NULL,
            size INT UNSIGNED NOT NULL DEFAULT 0,
            width INT UNSIGNED NULL,
            height INT UNSIGNED NULL,
            alt VARCHAR(255) NULL,
            uploaded_by INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $E",
        'cms_settings' => "CREATE TABLE IF NOT EXISTS cms_settings (
            k VARCHAR(80) NOT NULL PRIMARY KEY,
            v MEDIUMTEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $E",
        // ---------- User reviews of platforms (app/reviews.php) ----------
        'platform_reviews' => "CREATE TABLE IF NOT EXISTS platform_reviews (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            platform VARCHAR(40) NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            title VARCHAR(150) NULL,
            body TEXT NOT NULL,
            status ENUM('published','pending','revoked') NOT NULL DEFAULT 'published',
            revoke_reason VARCHAR(255) NULL,
            edited_by_admin INT UNSIGNED NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            published_at DATETIME NULL,
            UNIQUE KEY uq_user_platform (user_id, platform),
            INDEX idx_platform_status (platform, status, published_at),
            INDEX idx_status (status, created_at)
        ) $E",
        // ---------- Newsletter sign-ups (api/subscribe.php, admin/subscribers.php) ----------
        'newsletter_subscribers' => "CREATE TABLE IF NOT EXISTS newsletter_subscribers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(190) NOT NULL,
            status ENUM('active','unsubscribed') NOT NULL DEFAULT 'active',
            source VARCHAR(255) NULL,
            ip VARCHAR(45) NULL,
            country VARCHAR(80) NULL,
            user_id INT UNSIGNED NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_email (email),
            KEY idx_created (created_at)
        ) $E",
        // ---------- Visitor tracking (api/track.php, admin/analytics.php) ----------
        'site_visits' => "CREATE TABLE IF NOT EXISTS site_visits (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            visitor_id CHAR(22) NOT NULL,
            session_id CHAR(22) NOT NULL,
            user_id INT UNSIGNED NULL,
            is_new TINYINT(1) NOT NULL DEFAULT 0,
            is_entry TINYINT(1) NOT NULL DEFAULT 0,
            path VARCHAR(500) NOT NULL,
            title VARCHAR(255) NULL,
            referrer VARCHAR(500) NULL,
            ref_host VARCHAR(190) NULL,
            source VARCHAR(100) NULL,
            medium VARCHAR(60) NULL,
            campaign VARCHAR(150) NULL,
            term VARCHAR(150) NULL,
            ip VARCHAR(45) NULL,
            country VARCHAR(80) NULL,
            country_code CHAR(2) NULL,
            region VARCHAR(80) NULL,
            city VARCHAR(80) NULL,
            device VARCHAR(20) NULL,
            browser VARCHAR(40) NULL,
            os VARCHAR(40) NULL,
            screen VARCHAR(20) NULL,
            lang VARCHAR(20) NULL,
            user_agent VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_time (created_at),
            INDEX idx_visitor (visitor_id, created_at),
            INDEX idx_session (session_id),
            INDEX idx_ip (ip),
            INDEX idx_path (path(120)),
            INDEX idx_source (source, created_at),
            INDEX idx_country (country_code, created_at),
            INDEX idx_user (user_id)
        ) $E",
        // ---------- SPH Forum (app/forum.php, /forum, admin/forum.php) ----------
        'forum_categories' => "CREATE TABLE IF NOT EXISTS forum_categories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            slug VARCHAR(60) NOT NULL UNIQUE,
            name VARCHAR(80) NOT NULL,
            description VARCHAR(255) NULL,
            icon VARCHAR(40) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $E",
        'forum_threads' => "CREATE TABLE IF NOT EXISTS forum_threads (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            category_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            title VARCHAR(160) NOT NULL,
            slug VARCHAR(90) NOT NULL,
            body TEXT NOT NULL,
            status ENUM('published','pending','hidden') NOT NULL DEFAULT 'published',
            is_pinned TINYINT(1) NOT NULL DEFAULT 0,
            is_locked TINYINT(1) NOT NULL DEFAULT 0,
            comment_count INT UNSIGNED NOT NULL DEFAULT 0,
            view_count INT UNSIGNED NOT NULL DEFAULT 0,
            report_count INT UNSIGNED NOT NULL DEFAULT 0,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            last_activity_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_cat (category_id, status, last_activity_at),
            INDEX idx_status (status, last_activity_at),
            INDEX idx_user (user_id, created_at)
        ) $E",
        'forum_comments' => "CREATE TABLE IF NOT EXISTS forum_comments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            thread_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            body TEXT NOT NULL,
            gif_url VARCHAR(500) NULL,
            status ENUM('published','hidden') NOT NULL DEFAULT 'published',
            report_count INT UNSIGNED NOT NULL DEFAULT 0,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NULL,
            INDEX idx_thread (thread_id, status, id),
            INDEX idx_user (user_id, created_at),
            INDEX idx_status (status, created_at)
        ) $E",
        'forum_reports' => "CREATE TABLE IF NOT EXISTS forum_reports (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            target_type ENUM('thread','comment') NOT NULL,
            target_id INT UNSIGNED NOT NULL,
            user_id INT UNSIGNED NOT NULL,
            reason VARCHAR(255) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_report (target_type, target_id, user_id)
        ) $E",
        'platform_profiles' => "CREATE TABLE IF NOT EXISTS platform_profiles (
            slug VARCHAR(40) NOT NULL PRIMARY KEY,
            data MEDIUMTEXT NOT NULL,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NULL
        ) $E",
        // ---------- Platform directory settings (app/platforms.php, admin/platforms.php) ----------
        'platform_directory' => "CREATE TABLE IF NOT EXISTS platform_directory (
            pkey VARCHAR(80) NOT NULL PRIMARY KEY,
            name VARCHAR(120) NULL,
            logo VARCHAR(255) NULL,
            site_url VARCHAR(255) NULL,
            affiliate_url VARCHAR(500) NULL,
            geos VARCHAR(255) NULL,
            sph_score DECIMAL(3,1) NULL,
            review_slug VARCHAR(40) NULL,
            chains VARCHAR(255) NULL,
            description VARCHAR(255) NULL,
            is_manual TINYINT(1) NOT NULL DEFAULT 0,
            hidden TINYINT(1) NOT NULL DEFAULT 0,
            pinned TINYINT(1) NOT NULL DEFAULT 0,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NULL
        ) $E",
        'cms_redirects' => "CREATE TABLE IF NOT EXISTS cms_redirects (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            from_path VARCHAR(190) NOT NULL UNIQUE,
            to_url VARCHAR(500) NOT NULL,
            code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) $E",
        'cms_market_overrides' => "CREATE TABLE IF NOT EXISTS cms_market_overrides (
            event_id VARCHAR(200) NOT NULL PRIMARY KEY,
            hidden TINYINT(1) NOT NULL DEFAULT 0,
            pinned TINYINT(1) NOT NULL DEFAULT 0,
            title VARCHAR(255) NULL,
            category VARCHAR(40) NULL,
            updated_by INT UNSIGNED NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) $E",
    ];

    foreach ($tables as $name => $sql) {
        $pdo->exec($sql);
        $log[] = "Table ready: $name";
    }

    // v1 -> v2: new columns on admin_users
    $adminCols = [
        'name'       => "ALTER TABLE admin_users ADD COLUMN name VARCHAR(100) NULL AFTER id",
        'email'      => "ALTER TABLE admin_users ADD COLUMN email VARCHAR(190) NULL AFTER username",
        'is_super'   => "ALTER TABLE admin_users ADD COLUMN is_super TINYINT(1) NOT NULL DEFAULT 0 AFTER password_hash",
        'role_id'    => "ALTER TABLE admin_users ADD COLUMN role_id INT UNSIGNED NULL AFTER is_super",
        'perm_mode'  => "ALTER TABLE admin_users ADD COLUMN perm_mode ENUM('role','custom') NOT NULL DEFAULT 'role' AFTER role_id",
        'created_by' => "ALTER TABLE admin_users ADD COLUMN created_by INT UNSIGNED NULL",
        'session_version' => "ALTER TABLE admin_users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 0",
    ];
    foreach ($adminCols as $col => $sql) {
        if (!column_exists('admin_users', $col)) {
            $pdo->exec($sql);
            $log[] = "Column added: admin_users.$col";
        }
    }

    // Newer columns on users
    if (!column_exists('users', 'marketing_opt_in')) {
        $pdo->exec("ALTER TABLE users ADD COLUMN marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        $log[] = 'Column added: users.marketing_opt_in';
    }
    // Profile, email verification and Google sign-in (user/account.php, user/google.php)
    $userCols = [
        'email_verified_at' => 'DATETIME NULL',
        'verify_token_hash' => 'CHAR(64) NULL',
        'verify_sent_at'    => 'DATETIME NULL',
        'reset_token_hash'  => 'CHAR(64) NULL',
        'reset_sent_at'     => 'DATETIME NULL',
        'google_id'         => 'VARCHAR(64) NULL',
        'avatar_url'        => 'VARCHAR(500) NULL',
        'username'          => 'VARCHAR(40) NULL',
        'bio'               => 'VARCHAR(600) NULL',
        'location'          => 'VARCHAR(100) NULL',
        'website'           => 'VARCHAR(255) NULL',
        'socials'           => 'TEXT NULL',
        'trader_level'      => 'VARCHAR(30) NULL',
        'platforms_used'    => 'VARCHAR(255) NULL',
        'profile_public'    => 'TINYINT(1) NOT NULL DEFAULT 1',
        'has_password'      => 'TINYINT(1) NOT NULL DEFAULT 1',
    ];
    foreach ($userCols as $col => $def) {
        if (!column_exists('users', $col)) {
            $pdo->exec("ALTER TABLE users ADD COLUMN $col $def");
            $log[] = "Column added: users.$col";
        }
    }
    foreach (['uq_google' => 'UNIQUE INDEX uq_google (google_id)', 'uq_username' => 'UNIQUE INDEX uq_username (username)'] as $idx => $sql) {
        if (!q('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?', ['users', $idx])->fetchColumn()) {
            $pdo->exec("ALTER TABLE users ADD $sql");
        }
    }

    // Default roles (first run only)
    if ((int)q('SELECT COUNT(*) FROM admin_roles')->fetchColumn() === 0) {
        $defaults = [
            ['Manager', 'Users, logs and security — everything except managing admins',
                ['users.view', 'users.edit', 'users.delete', 'users.impersonate', 'users.export', 'sessions.view', 'audit.view', 'security.view', 'security.manage']],
            ['Support', 'View users and sign in to their accounts to help them',
                ['users.view', 'users.impersonate', 'sessions.view']],
            ['Viewer', 'Read-only access, no changes',
                ['users.view', 'sessions.view']],
        ];
        foreach ($defaults as [$n, $d, $perms]) {
            q('INSERT INTO admin_roles (name, description) VALUES (?, ?)', [$n, $d]);
            $rid = (int)$pdo->lastInsertId();
            foreach ($perms as $p) {
                q('INSERT INTO admin_role_permissions (role_id, perm) VALUES (?, ?)', [$rid, $p]);
            }
        }
        $log[] = 'Default roles created: Manager, Support, Viewer';
    }

    // Admins exist but no Super Admin (v1 upgrade) -> promote the oldest admin
    $supers = (int)q('SELECT COUNT(*) FROM admin_users WHERE is_super = 1')->fetchColumn();
    if ($supers === 0) {
        $first = q('SELECT id, username FROM admin_users ORDER BY id ASC LIMIT 1')->fetch();
        if ($first) {
            q('UPDATE admin_users SET is_super = 1 WHERE id = ?', [$first['id']]);
            $log[] = "Existing admin '{$first['username']}' promoted to Super Admin";
        }
    }

    // CMS: default roles, categories, first article, cache files (each step runs once)
    require_once __DIR__ . '/cms.php';
    $log = array_merge($log, cms_seed());
    // Reviews: give the ready-made Manager role the new review permissions (once)
    if (q("SELECT v FROM cms_settings WHERE k = 'reviews_v1'")->fetchColumn() !== '1') {
        $mid = q("SELECT id FROM admin_roles WHERE name = 'Manager'")->fetchColumn();
        if ($mid) {
            foreach (['reviews.view', 'reviews.manage', 'reviews.delete'] as $p) {
                q('INSERT IGNORE INTO admin_role_permissions (role_id, perm) VALUES (?, ?)', [$mid, $p]);
            }
            $log[] = 'Review permissions added to the Manager role';
        }
        q("INSERT INTO cms_settings (k, v) VALUES ('reviews_v1', '1') ON DUPLICATE KEY UPDATE v = '1'");
    }

    // One-time fix for menu links that pointed at placeholder pages (also inside admin-edited copies)
    $log = array_merge($log, cms_fix_menu_links_v1());
    $log = array_merge($log, cms_menu_cleanup_v1());
    $log = array_merge($log, cms_menu_rename_v1());

    // Platform directory: manual platforms (not on DefiLlama) + default geos, once
    require_once __DIR__ . '/platforms.php';
    $log = array_merge($log, pf_seed());

    // Forum: default categories, once
    require_once __DIR__ . '/forum.php';
    $log = array_merge($log, forum_seed());

    // Review content for every platform (review pages + platform pages), once
    require_once __DIR__ . '/profiles.php';
    $log = array_merge($log, profiles_seed());

    // Analytics permission for the Manager role, once
    if (q("SELECT v FROM cms_settings WHERE k = 'analytics_v1'")->fetchColumn() !== '1') {
        $mid = q("SELECT id FROM admin_roles WHERE name = 'Manager'")->fetchColumn();
        if ($mid) q("INSERT IGNORE INTO admin_role_permissions (role_id, perm) VALUES (?, 'analytics.view')", [$mid]);
        q("INSERT INTO cms_settings (k, v) VALUES ('analytics_v1', '1') ON DUPLICATE KEY UPDATE v = '1'");
    }
    // keep a year of visit data
    q('DELETE FROM site_visits WHERE created_at < NOW() - INTERVAL 400 DAY LIMIT 50000');

    return $log;
}
