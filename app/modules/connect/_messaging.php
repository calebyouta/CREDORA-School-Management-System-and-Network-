<?php
/** Shared messaging helpers for Connect (direct, message requests, recruitment context). */

/** Find or create a 1:1 conversation. Non-connections start as a message request (EC-FR-071). */
function dm_conversation(int $from, int $to, string $context = 'direct', ?int $applicationId = null): int
{
    if (is_blocked_between($from, $to)) abort(403, t('You cannot message this account.'));
    $cid = val("SELECT c.id FROM p_conversations c JOIN p_conversation_members a ON a.conversation_id=c.id AND a.user_id=? JOIN p_conversation_members b ON b.conversation_id=c.id AND b.user_id=? WHERE c.is_group=0 AND c.context=? LIMIT 1", [$from, $to, $context]);
    if ($cid) return (int)$cid;
    $request = $context === 'direct' && !is_connected($from, $to);
    $cid = insert('p_conversations', ['is_group' => 0, 'context' => $context, 'application_id' => $applicationId, 'created_by' => $from]);
    insert('p_conversation_members', ['conversation_id' => $cid, 'user_id' => $from, 'last_read_at' => date('Y-m-d H:i:s')]);
    insert('p_conversation_members', ['conversation_id' => $cid, 'user_id' => $to, 'status' => $request ? 'request' : 'active']);
    return $cid;
}
