<?php
/**
 * One-time migration: Connect refresh (Nov 2026).
 * - remember_tokens: "Keep me signed in" for Connect and school accounts
 * - teacher_profiles.setup_completed_at: mandatory first-run profile setup
 * - communities.cover: group cover photos
 * - social pages (pages, page_followers); posts.page_id = posted as a page
 * - cv_documents.template: new "classic" template
 * Usage: php database/migrate_connect_2026.php   (safe to run more than once)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';

$cols = fn(string $t) => array_column(all("SHOW COLUMNS FROM $t"), 'Field');

q("CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    kind ENUM('pu','sms') NOT NULL,
    user_id INT NOT NULL,
    selector CHAR(24) NOT NULL UNIQUE,
    validator_hash CHAR(64) NOT NULL,
    epoch INT NOT NULL DEFAULT 0,
    user_agent VARCHAR(255) NULL,
    expires_at DATETIME NOT NULL,
    last_used_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_rt_user (kind, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

if (!in_array('setup_completed_at', $cols('teacher_profiles'), true)) {
    q('ALTER TABLE teacher_profiles ADD COLUMN setup_completed_at DATETIME NULL AFTER profile_views');
}
// Teachers who joined before the setup step and already filled the essentials are not sent through it
// (a missing photo alone does not lock an established member out; new sign-ups still need one)
q("UPDATE teacher_profiles tp JOIN platform_users u ON u.id=tp.user_id SET tp.setup_completed_at=NOW()
   WHERE tp.setup_completed_at IS NULL AND u.created_at < '2026-11-23 18:00:00' AND tp.headline<>'' AND tp.subjects<>'' AND tp.city<>''");

if (!in_array('cover', $cols('communities'), true)) q('ALTER TABLE communities ADD COLUMN cover VARCHAR(255) NULL AFTER tag');

q("CREATE TABLE IF NOT EXISTS pages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    name VARCHAR(160) NOT NULL,
    slug VARCHAR(160) NOT NULL UNIQUE,
    category VARCHAR(40) NOT NULL DEFAULT 'education',
    about TEXT NULL,
    avatar VARCHAR(255) NULL,
    cover VARCHAR(255) NULL,
    city VARCHAR(80) NULL,
    website VARCHAR(160) NULL,
    email VARCHAR(160) NULL,
    phone VARCHAR(40) NULL,
    status ENUM('active','hidden') NOT NULL DEFAULT 'active',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_pages_owner (owner_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
q("CREATE TABLE IF NOT EXISTS page_followers (
    page_id INT NOT NULL,
    user_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (page_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if (!array_filter(all('SHOW INDEX FROM posts'), fn($i) => $i['Key_name'] === 'idx_posts_page')) q('ALTER TABLE posts ADD KEY idx_posts_page (page_id)');

q("ALTER TABLE cv_documents MODIFY template ENUM('modern','classic','academic','ats','executive') NOT NULL DEFAULT 'modern'");

echo "Connect refresh ready.\n";
