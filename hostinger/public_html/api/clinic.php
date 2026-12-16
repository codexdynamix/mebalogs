<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

try {
    $cfg = meba_load_config();
    $db = meba_get_mysqli($cfg);
} catch (Throwable $e) {
    meba_json(['ok' => false, 'error' => 'Could not connect to clinic database.'], 500);
}

$authUser = meba_require_auth($db);
$workspaceId = meba_workspace_id($cfg ?? []);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    try {
        $stmt = $db->prepare(
            'SELECT state_json, profile_json, preferences_json, updated_by, updated_by_role, updated_at
             FROM clinic_workspace_state
             WHERE workspace_id = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $workspaceId);
        $stmt->execute();
        $row = meba_stmt_fetch_one($stmt);
        $stmt->close();

        if (!$row) {
            meba_json(['ok' => true, 'state' => null, 'profile' => null, 'preferences' => null]);
        }

        $state = json_decode((string)$row['state_json'], true);
        $profile = json_decode((string)$row['profile_json'], true);
        $preferences = json_decode((string)$row['preferences_json'], true);

        meba_json([
            'ok' => true,
            'state' => is_array($state) ? $state : null,
            'profile' => is_array($profile) && !empty($profile) ? $profile : null,
            'preferences' => is_array($preferences) && !empty($preferences) ? $preferences : null,
            'updatedBy' => (string)$row['updated_by'],
            'updatedByRole' => (string)$row['updated_by_role'],
            'updatedAt' => (string)$row['updated_at'],
        ]);
    } catch (Throwable $e) {
        meba_json(['ok' => false, 'error' => 'Could not load clinic workspace from database.'], 500);
    }
}

if ($method === 'POST') {
    meba_require_same_origin_and_csrf();
    $body = meba_read_json_body();

    $scope = trim((string)($body['scope'] ?? 'general'));
    if ($scope === '' || meba_str_len($scope) > 60) {
        $scope = 'general';
    }

    $actorName = trim((string)($body['actorName'] ?? $authUser['name']));
    $actorRole = (string)($body['actorRole'] ?? $authUser['role']);

    if ($actorName === '' || meba_str_len($actorName) > 120) {
        meba_json(['ok' => false, 'error' => 'Invalid actor name.'], 400);
    }
    if (!in_array($actorRole, MEBA_ALLOWED_ROLES, true)) {
        meba_json(['ok' => false, 'error' => 'Invalid operator role.'], 400);
    }
    if ($authUser['role'] !== 'Practice owner' && $actorRole === 'Practice owner') {
        meba_json(['ok' => false, 'error' => 'Practice owner privileges require an owner account.'], 403);
    }

    if (!isset($body['state']) || !is_array($body['state'])) {
        meba_json(['ok' => false, 'error' => 'Invalid clinic workspace payload.'], 400);
    }

    $requiredArrays = [
        'patients', 'appointments', 'invoices', 'payments', 'paymentReversals',
        'billingAudit', 'inventory', 'suppliers', 'purchases', 'inventoryHistory',
        'clinicalNotes', 'imaging', 'prescriptions', 'staff', 'treatmentPlans',
        'communications', 'accountingExpenses', 'accountingGoals',
        'accountingGoalEntries', 'accountingAudit',
    ];
    foreach ($requiredArrays as $key) {
        if (!isset($body['state'][$key]) || !is_array($body['state'][$key])) {
            meba_json(['ok' => false, 'error' => 'Invalid clinic workspace structure.'], 400);
        }
    }

    if (in_array($scope, MEBA_OWNER_ONLY_SCOPES, true) && $actorRole !== 'Practice owner') {
        meba_json([
            'ok' => false,
            'error' => 'Only a Practice owner can update team access, budgets, balances, or delete goals.',
        ], 403);
    }

    if (in_array($scope, MEBA_FINANCIAL_SCOPES, true) && !in_array($actorRole, MEBA_FINANCE_ROLES, true)) {
        meba_json([
            'ok' => false,
            'error' => $actorRole . ' access is read-only for financial and inventory changes.',
        ], 403);
    }

    $effectiveActor = $authUser['email']
        ? $actorName . ' (' . $authUser['email'] . ')'
        : $actorName;
    $truncatedActor = meba_str_sub($effectiveActor, 0, 160);

    $stateJson = json_encode($body['state'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($stateJson === false) {
        meba_json(['ok' => false, 'error' => 'Could not encode clinic workspace state.'], 400);
    }

    $hasProfile = isset($body['profile']) && is_array($body['profile']);
    $hasPrefs = isset($body['preferences']) && is_array($body['preferences']);

    try {
        $existingStmt = $db->prepare(
            'SELECT profile_json, preferences_json FROM clinic_workspace_state WHERE workspace_id = ? LIMIT 1'
        );
        $existingStmt->bind_param('s', $workspaceId);
        $existingStmt->execute();
        $existing = meba_stmt_fetch_one($existingStmt);
        $existingStmt->close();

        $profileJson = $hasProfile
            ? (string)json_encode($body['profile'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : (string)($existing['profile_json'] ?? '{}');
        $prefsJson = $hasPrefs
            ? (string)json_encode($body['preferences'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            : (string)($existing['preferences_json'] ?? '{}');

        $upsert = $db->prepare(
            'INSERT INTO clinic_workspace_state
               (workspace_id, state_json, profile_json, preferences_json, updated_by, updated_by_role, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
               state_json = VALUES(state_json),
               profile_json = VALUES(profile_json),
               preferences_json = VALUES(preferences_json),
               updated_by = VALUES(updated_by),
               updated_by_role = VALUES(updated_by_role),
               updated_at = NOW()'
        );
        $upsert->bind_param(
            'ssssss',
            $workspaceId,
            $stateJson,
            $profileJson,
            $prefsJson,
            $truncatedActor,
            $actorRole
        );
        $upsert->execute();
        $upsert->close();

        meba_json([
            'ok' => true,
            'updatedBy' => $effectiveActor,
            'updatedByRole' => $actorRole,
            'updatedAt' => gmdate('c'),
        ]);
    } catch (Throwable $e) {
        meba_json(['ok' => false, 'error' => 'Could not save clinic workspace to database.'], 500);
    }
}

meba_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
