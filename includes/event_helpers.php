<?php
/* ============================================================================
 * includes/event_helpers.php — shared event business rules
 *
 * One implementation of rules that were previously copy-pasted (and had
 * drifted apart) in admin_aprovals.php, organizer_event.php and
 * student_event.php.
 * ========================================================================== */

if (!function_exists('sems_auto_register_event')) {
    /**
     * Auto-register the students who are REQUIRED to attend an approved event.
     *
     *   • Club event              → active members of that club; if the organizer
     *                               selected departments, only members of those
     *                               departments (matches the creation preview).
     *   • Department-restricted   → active students of each linked department.
     *   • General event           → nothing (students register voluntarily).
     *
     * Safe to call repeatedly (INSERT IGNORE on the unique (event_id,user_id)).
     */
    function sems_auto_register_event(PDO $pdo, int $eventId): void
    {
        $evRow = $pdo->prepare("SELECT club_id, is_restricted FROM events WHERE event_id = ? AND status = 'approved' AND deleted_at IS NULL");
        $evRow->execute([$eventId]);
        $ev = $evRow->fetch(PDO::FETCH_ASSOC);
        if (!$ev) return;

        $deptStmt = $pdo->prepare("SELECT dept_id FROM event_departments WHERE event_id = ?");
        $deptStmt->execute([$eventId]);
        $deptIds = array_map('intval', $deptStmt->fetchAll(PDO::FETCH_COLUMN));

        if (!empty($ev['club_id'])) {
            $sql    = "INSERT IGNORE INTO registrations (event_id, user_id, registered_at)
                       SELECT ?, u.user_id, NOW()
                       FROM users u
                       WHERE u.club_id = ? AND u.role = 'student' AND u.deleted_at IS NULL";
            $params = [$eventId, (int) $ev['club_id']];
            if ($deptIds) {
                $sql   .= " AND u.dept_id IN (" . implode(',', array_fill(0, count($deptIds), '?')) . ")";
                $params = array_merge($params, $deptIds);
            }
            $pdo->prepare($sql)->execute($params);

        } elseif (!empty($ev['is_restricted']) && $deptIds) {
            $pdo->prepare("
                INSERT IGNORE INTO registrations (event_id, user_id, registered_at)
                SELECT ?, u.user_id, NOW()
                FROM users u
                WHERE u.role = 'student' AND u.deleted_at IS NULL
                  AND u.dept_id IN (" . implode(',', array_fill(0, count($deptIds), '?')) . ")
            ")->execute(array_merge([$eventId], $deptIds));
        }
    }
}

if (!function_exists('sems_student_event_access')) {
    /**
     * Decide whether a student may see / register for an event.
     *
     * $event needs: org_id, club_id, dept_id, org_scope, is_restricted,
     *               required_dept_ids (comma list or array).
     * Returns ['visible' => bool, 'required' => bool].
     */
    function sems_student_event_access(array $event, ?int $studentDept, ?int $studentOrg, ?int $studentClub): array
    {
        $evOrgId    = !empty($event['org_id'])  ? (int) $event['org_id']  : null;
        $evClubId   = !empty($event['club_id']) ? (int) $event['club_id'] : null;
        $evDeptId   = !empty($event['dept_id']) ? (int) $event['dept_id'] : null;
        $evOrgScope = $event['org_scope'] ?? null;

        $requiredDepts = $event['required_dept_ids'] ?? [];
        if (!is_array($requiredDepts)) {
            $requiredDepts = $requiredDepts !== '' && $requiredDepts !== null
                ? array_map('intval', explode(',', (string) $requiredDepts))
                : [];
        }

        $visible = false;
        if ($evOrgId !== null) {
            if ($evOrgScope === 'all') {
                $visible = true;
            } elseif ($evOrgScope === 'dept') {
                $visible = $studentDept !== null
                    && (($evDeptId !== null && $evDeptId === $studentDept)
                        || in_array($studentDept, $requiredDepts, true));
            } else {
                $visible = ($studentOrg !== null && $studentOrg === $evOrgId)
                    || ($evClubId !== null && $studentClub !== null && $studentClub === $evClubId);
            }
        } elseif ($evClubId !== null) {
            $visible = ($studentClub !== null && $studentClub === $evClubId);
        } elseif ($evDeptId !== null) {
            $visible = ($studentDept !== null && $studentDept === $evDeptId);
        } elseif (!empty($requiredDepts)) {
            $visible = ($studentDept !== null && in_array($studentDept, $requiredDepts, true));
        } else {
            $visible = true;
        }

        // A club event that targets specific departments only requires members
        // of those departments; otherwise any member of the club.
        $clubMatch = $studentClub !== null && $evClubId !== null && $studentClub === $evClubId;
        if ($clubMatch && !empty($requiredDepts)) {
            $clubMatch = $studentDept !== null && in_array($studentDept, $requiredDepts, true);
        }
        $required = ($evClubId === null && $studentDept !== null && in_array($studentDept, $requiredDepts, true))
                 || $clubMatch;

        // Restricted events are only visible to required members.
        if ($visible && !empty($event['is_restricted']) && (int) $event['is_restricted'] === 1 && !$required) {
            $visible = false;
        }

        return ['visible' => $visible, 'required' => $required && $visible];
    }
}
