<?php
/** Platform console helpers: profile ranking and platform document header. */

/**
 * Rank CREDORA Connect teacher profiles (0–100):
 * profile completeness 35 · verified experience/qualifications 18 · connections 14 · followers 8 · engagement on posts (90 d) 15 · activity 10.
 */
function platform_profile_scores(array $f = [], int $limit = 50): array
{
    require_once EDV_ROOT . '/app/modules/connect/_lib.php';
    $w = "u.type='teacher' AND u.status='active'"; $args = [];
    if (!empty($f['subject'])) { $w .= ' AND tp.subjects LIKE ?'; $args[] = '%' . $f['subject'] . '%'; }
    if (!empty($f['city'])) { $w .= ' AND tp.city LIKE ?'; $args[] = '%' . $f['city'] . '%'; }
    if (!empty($f['open'])) $w .= ' AND tp.open_to_work=1';
    $rows = all("SELECT u.id, u.name, u.email, u.created_at, tp.headline, tp.city, tp.subjects, tp.experience_years, tp.open_to_work, tp.photo,
        (SELECT COUNT(*) FROM profile_items pi WHERE pi.user_id=u.id AND pi.verified=1) verified,
        (SELECT COUNT(*) FROM connection_requests cr WHERE (cr.from_id=u.id OR cr.to_id=u.id) AND cr.status='accepted') connections,
        (SELECT COUNT(*) FROM follows fo WHERE fo.followee_id=u.id) followers,
        (SELECT COUNT(*) FROM posts p WHERE p.user_id=u.id AND p.status='active' AND p.created_at > NOW() - INTERVAL 90 DAY) posts,
        (SELECT COUNT(*) FROM reactions r JOIN posts p ON p.id=r.post_id WHERE p.user_id=u.id AND p.created_at > NOW() - INTERVAL 90 DAY) + (SELECT COUNT(*) FROM comments c JOIN posts p ON p.id=c.post_id WHERE p.user_id=u.id AND p.created_at > NOW() - INTERVAL 90 DAY) engagement
        FROM platform_users u JOIN teacher_profiles tp ON tp.user_id=u.id WHERE $w LIMIT 800", $args);
    foreach ($rows as &$r) {
        $r['complete'] = (int) (profile_completeness((int)$r['id'])['percent'] ?? 0);
        $parts = ['Profile' => round($r['complete'] * .35), 'Verified' => min((int)$r['verified'] * 6, 18), 'Network' => min((int)$r['connections'] * 2, 14),
            'Followers' => min((int)$r['followers'], 8), 'Engagement' => min((int)$r['engagement'] * 2, 15), 'Activity' => min((int)$r['posts'] * 3 + min((int)$r['experience_years'], 4), 10)];
        $r['parts'] = $parts;
        $r['score'] = (int) min(100, array_sum($parts));
    }
    unset($r);
    usort($rows, fn($a, $b) => [$b['score'], $b['complete']] <=> [$a['score'], $a['complete']]);
    return array_slice($rows, 0, $limit);
}

/** Header for platform-level PDF reports (CREDORA, not a school). */
function platform_doc_header(string $title, string $subtitle = ''): string
{
    return '<header class="pf-doc-head"><img src="assets/img/logo.png" alt="" height="64"><div><div class="pf-doc-name">CREDORA</div><div class="pf-doc-tag">' . e(t('Smarter Schools. Better Management')) . ' · ' . e(t('Platform administration')) . '</div><div class="pf-doc-meta">CodeRoot Technologies · Yaoundé, Cameroon</div></div></header><div class="doc-rule"></div>'
        . '<div class="doc-title"><h1>' . e($title) . '</h1>' . ($subtitle !== '' ? '<div class="doc-subtitle">' . e($subtitle) . '</div>' : '') . '</div>';
}
