<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

try {
    $cfg = meba_load_config();
    $db = meba_get_mysqli($cfg);
} catch (Throwable $e) {
    meba_json(['ok' => false, 'error' => 'Could not connect to accounting database.'], 500);
}

$authUser = meba_require_auth($db);
$workspaceId = meba_workspace_id($cfg ?? []);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    try {
        $stmt = $db->prepare(
            'SELECT state_json, updated_by, updated_by_role, updated_at
             FROM clinic_accounting_state
             WHERE workspace_id = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $workspaceId);
        $stmt->execute();
        $row = meba_stmt_fetch_one($stmt);
        $stmt->close();

        if (!$row) {
            meba_json(['ok' => true, 'state' => null]);
        }

        $state = json_decode((string)$row['state_json'], true);
        meba_json([
            'ok' => true,
            'state' => is_array($state) ? $state : null,
            'updatedBy' => (string)$row['updated_by'],
            'updatedByRole' => (string)$row['updated_by_role'],
            'updatedAt' => (string)$row['updated_at'],
        ]);
    } catch (Throwable $e) {
        meba_json(['ok' => false, 'error' => 'Could not load accounting data from database.'], 500);
    }
}

if ($method === 'POST') {
    meba_require_same_origin_and_csrf();
    $body = meba_read_json_body();

    $scope = trim((string)($body['scope'] ?? 'general'));
    $actorName = trim((string)($body['actorName'] ?? $authUser['name']));
    $actorRole = (string)($body['actorRole'] ?? $authUser['role']);

    if ($actorName === '' || !in_array($actorRole, MEBA_ALLOWED_ROLES, true)) {
        meba_json(['ok' => false, 'error' => 'Invalid accounting actor payload.'], 400);
    }
    if ($authUser['role'] !== 'Practice owner' && $actorRole === 'Practice owner') {
        meba_json(['ok' => false, 'error' => 'Practice owner privileges require an owner account.'], 403);
    }

    if (!in_array($actorRole, MEBA_FINANCE_ROLES, true)) {
        meba_json(['ok' => false, 'error' => $actorRole . ' access is read-only for accounting changes.'], 403);
    }

    if (in_array($scope, ['settings', 'budgets', 'delete-goal'], true) && $actorRole !== 'Practice owner') {
        meba_json([
            'ok' => false,
            'error' => 'Only a Practice owner can update budgets, balances, or delete goals.',
        ], 403);
    }

    $state = $body['state'] ?? null;
    if (
        !is_array($state)
        || !isset($state['accountingExpenses'], $state['accountingGoals'], $state['accountingGoalEntries'], $state['accountingBudgets'], $state['accountingSettings'], $state['accountingAudit'])
        || !is_array($state['accountingExpenses'])
        || !is_array($state['accountingGoals'])
        || !is_array($state['accountingGoalEntries'])
        || !is_array($state['accountingBudgets'])
        || !is_array($state['accountingSettings'])
        || !is_array($state['accountingAudit'])
    ) {
        meba_json(['ok' => false, 'error' => 'Invalid accounting payload.'], 400);
    }

    $effectiveActor = $authUser['email']
        ? $actorName . ' (' . $authUser['email'] . ')'
        : $actorName;
    $truncatedActor = meba_str_sub($effectiveActor, 0, 160);

    $stateJson = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($stateJson === false) {
        meba_json(['ok' => false, 'error' => 'Could not encode accounting payload.'], 400);
    }

    $inTx = false;
    try {
        $db->begin_transaction();
        $inTx = true;

        $stmt = $db->prepare(
            'INSERT INTO clinic_accounting_state (workspace_id, state_json, updated_by, updated_by_role, updated_at)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
               state_json = VALUES(state_json),
               updated_by = VALUES(updated_by),
               updated_by_role = VALUES(updated_by_role),
               updated_at = NOW()'
        );
        $stmt->bind_param('ssss', $workspaceId, $stateJson, $truncatedActor, $actorRole);
        $stmt->execute();
        $stmt->close();

        $auditStmt = $db->prepare(
            'INSERT IGNORE INTO clinic_accounting_audit
               (id, workspace_id, occurred_on, action, record_type, record_id, details, actor_name, actor_role)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach (array_slice($state['accountingAudit'], 0, 15) as $entry) {
            if (!is_array($entry) || empty($entry['id']) || empty($entry['action'])) {
                continue;
            }
            $entryId = meba_str_sub((string)$entry['id'], 0, 120);
            $occurredOn = meba_str_sub((string)($entry['date'] ?? date('Y-m-d')), 0, 20);
            $action = meba_str_sub((string)$entry['action'], 0, 120);
            $recordType = meba_str_sub((string)($entry['recordType'] ?? 'general'), 0, 60);
            $recordId = meba_str_sub((string)($entry['recordId'] ?? ''), 0, 120);
            $details = meba_str_sub((string)($entry['details'] ?? ''), 0, 1000);
            $entryActor = meba_str_sub((string)($entry['actorName'] ?? $effectiveActor), 0, 120);
            $entryRole = meba_str_sub((string)($entry['actorRole'] ?? $actorRole), 0, 60);

            $auditStmt->bind_param(
                'sssssssss',
                $entryId,
                $workspaceId,
                $occurredOn,
                $action,
                $recordType,
                $recordId,
                $details,
                $entryActor,
                $entryRole
            );
            $auditStmt->execute();
        }
        $auditStmt->close();

        $db->commit();
        $inTx = false;

        meba_json([
            'ok' => true,
            'updatedBy' => $effectiveActor,
            'updatedByRole' => $actorRole,
            'updatedAt' => gmdate('c'),
        ]);
    } catch (Throwable $e) {
        if ($inTx) {
            $db->rollback();
        }
        meba_json(['ok' => false, 'error' => 'Could not save accounting data to database.'], 500);
    }
}

meba_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
