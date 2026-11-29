<?php
/**
 * One-time migration: school groups (multi-campus schools with separate administrations).
 * Each campus stays a separate school (own admin, data, documents); campuses of the same group are linked.
 * Usage: php database/migrate_campuses_2026.php   (safe to run more than once)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
q("CREATE TABLE IF NOT EXISTS school_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(160) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$cols = array_column(all("SHOW COLUMNS FROM schools"), 'Field');
if (!in_array('group_id', $cols, true)) q('ALTER TABLE schools ADD COLUMN group_id INT NULL AFTER code, ADD KEY ix_group (group_id)');
if (!in_array('campus_name', $cols, true)) q('ALTER TABLE schools ADD COLUMN campus_name VARCHAR(120) NULL AFTER group_id');
echo "School groups ready.\n";
