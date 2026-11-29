<?php
/**
 * Audit trail (SRS 14.4): actor, action, target, timestamp, tenant and outcome.
 * Never log passwords, raw tokens, payment credentials or private message content.
 */

function audit(string $action, ?string $targetType = null, $targetId = null, string $outcome = 'success', $details = null, ?int $schoolId = null): void
{
    try {
        $kind = 'guest';
        $actor = null;
        if (!empty($_SESSION['sms_uid'])) { $kind = 'sms'; $actor = (int)$_SESSION['sms_uid']; }
        elseif (!empty($_SESSION['pu_id'])) { $kind = 'platform'; $actor = (int)$_SESSION['pu_id']; }
        if (PHP_SAPI === 'cli' && $actor === null) $kind = 'system';
        $sid = $schoolId ?? ($_SESSION['sms_school'] ?? null);
        if (is_array($details)) {
            foreach (['password', 'token', 'secret', 'code_verifier', 'pin'] as $bad) unset($details[$bad]);
            $details = json_encode($details, JSON_UNESCAPED_UNICODE);
        }
        insert('audit_logs', [
            'school_id' => $sid,
            'actor_kind' => $kind,
            'actor_id' => $actor,
            'action' => substr($action, 0, 80),
            'target_type' => $targetType,
            'target_id' => $targetId !== null ? (string)$targetId : null,
            'outcome' => $outcome,
            'details' => $details !== null ? mb_substr((string)$details, 0, 4000) : null,
            'ip' => PHP_SAPI === 'cli' ? 'cli' : client_ip(),
        ]);
    } catch (Throwable $e) {
        log_line('error.log', 'audit failure: ' . $e->getMessage());
    }
}
