<?php
declare(strict_types=1);

const MAINTENANCE_TYPES = ['Preventive', 'Corrective', 'Hardware Upgrade', 'Software Patch', 'Inspection', 'Cleaning'];
const MAINTENANCE_STATES = ['Scheduled', 'Overdue', 'Rescheduled', 'In Progress', 'Completed', 'Cancelled'];

function maintenance_ready(PDO $pdo): bool
{
    $tables = helpdesk_schema_columns($pdo, ['maintenance_details', 'maintenance_history']);
    return isset($tables['maintenance_details'], $tables['maintenance_history']);
}

function maintenance_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
}

function maintenance_id(string $name, bool $optional = false): ?int
{
    $value = $_POST[$name] ?? '';
    if ($optional && $value === '') return null;
    $id = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]) : false;
    if (!$id) throw new DomainException('Select a valid record.');
    return $id;
}

function maintenance_date(string $value, bool $withTime = false): string
{
    $format = $withTime ? 'Y-m-d\\TH:i' : 'Y-m-d';
    $now = maintenance_now();
    $date = DateTimeImmutable::createFromFormat('!' . $format, $value, $now->getTimezone());
    if (!$date || $date->format($format) !== $value || (int)$date->format('Y') < 1000
        || ($withTime && $date <= $now)) {
        throw new DomainException($withTime ? 'Choose a valid future date and time in Philippine Time.' : 'Choose a valid date.');
    }
    return $date->format($withTime ? 'Y-m-d H:i' : 'Y-m-d');
}

function maintenance_actions(string $role, string $state): array
{
    if (in_array($state, ['Completed', 'Cancelled'], true)) return [];
    if ($role === 'admin') {
        $actions = ['assign'=>'Assign / reassign', 'link'=>'Related ticket', 'publish'=>'Announcement'];
        if ($state !== 'In Progress') $actions['reschedule'] = 'Reschedule';
        if ($state === 'Rescheduled') $actions['confirm'] = 'Confirm schedule';
        $actions['cancel'] = 'Cancel maintenance';
        return $actions;
    }
    if ($role !== 'it_staff') return [];
    return $state === 'In Progress'
        ? ['progress'=>'Add progress', 'complete'=>'Complete']
        : ['start'=>'Start maintenance'];
}

// Use the same visibility rules for list, detail and ticket sidebar.
function maintenance_rows(PDO $pdo, array $user, ?int $id = null, ?int $ticket = null, array $filters = []): array
{
    $role = normalized_role($user);
    $uid = (int)$user['id'];
    $state = 'COALESCE(d.workflow_status, m.status, \'Scheduled\')';
    $fields = "m.id, m.scheduled_date, d.scheduled_time, $state AS state, d.announcement";
    $where = ['1=1'];
    $args = [];
    $join = '';
    if ($role === 'user') {
        $where[] = "(d.audience='All' OR (d.audience='Requester' AND t.requester_id=?))";
        $args[] = $uid;
        if ($ticket) {
            $where[] = 't.requester_id=?';
            $args[] = $uid;
        }
    } elseif (in_array($role, ['admin','it_staff'], true)) {
        $fields .= ", COALESCE(d.title,m.maintenance_type,'Maintenance') AS title, m.maintenance_type,
            m.description, m.cost, m.completed_date, m.performed_by, d.audience, COALESCE(d.version,0) AS version,
            CONCAT_WS(' ',u.first_name,u.last_name) AS staff_name, a.name AS asset_name, a.asset_id AS asset_code,
            t.id AS ticket_id, t.ticket_number";
        $join = ' LEFT JOIN assets a ON a.id=m.asset_id LEFT JOIN users u ON u.id=m.performed_by';
        if ($role === 'it_staff') {
            $where[] = 'm.performed_by=?';
            $args[] = $uid;
        }
    } else {
        return [];
    }
    $ticketAccess = '';
    if ($role === 'it_staff') {
        $ticketAccess = " AND (t.assigned_to=? OR (t.assigned_to IS NULL AND t.status NOT IN ('Resolved','Closed')))";
        array_unshift($args, $uid);
    }
    foreach (['m.id'=>$id, 't.id'=>$ticket, $state=>$filters['status'] ?? null,
              'm.performed_by'=>$filters['staff'] ?? null, 'm.scheduled_date'=>$filters['date'] ?? null] as $column=>$value) {
        if ($value !== null && $value !== '') {
            $where[] = "$column = ?";
            $args[] = $value;
        }
    }
    $stmt = $pdo->prepare("SELECT $fields FROM maintenance_records m
        LEFT JOIN maintenance_details d ON d.maintenance_id=m.id
        LEFT JOIN tickets t ON t.id=d.ticket_id $ticketAccess $join WHERE " . implode(' AND ', $where) .
        " ORDER BY state IN ('Completed','Cancelled'), m.scheduled_date, d.scheduled_time, m.id");
    $stmt->execute($args);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function maintenance_when(array $row): string
{
    return ($row['scheduled_date'] ?? 'Unscheduled') . ($row['scheduled_time'] ? ' ' . substr($row['scheduled_time'],0,5) . ' PHT' : '');
}

function maintenance_apply(PDO $pdo, array $user): int
{
    $role = normalized_role($user);
    $actor = (int)$user['id'];
    $action = post_text('action');
    $creating = $action === 'create';
    if (!in_array($role, ['admin','it_staff'], true) || ($creating && $role !== 'admin')) {
        throw new DomainException('Access denied.', 403);
    }
    $now = maintenance_now();
    $pdo->beginTransaction();
    try {
        $old = null;
        $originalStaff = null;
        $notes = $findings = $work = '';
        if ($creating) {
            $key = post_text('submission_key');
            if (!preg_match('/^[a-f0-9]{32}$/D', $key)) throw new DomainException('Reload the scheduling form.');
            $title = post_text('title');
            $description = post_text('description');
            $type = post_text('maintenance_type');
            $cost = post_text('cost');
            $asset = maintenance_id('asset_id', true);
            if ($title === '' || strlen($title)>150 || $description === '' || strlen($description)>5000
                || !in_array($type, MAINTENANCE_TYPES, true)
                || ($cost !== '' && !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $cost))) {
                throw new DomainException('Check the title, description, type and estimated cost.');
            }
            if ($asset) {
                $check = $pdo->prepare('SELECT id FROM assets WHERE id=? FOR UPDATE');
                $check->execute([$asset]);
                if (!$check->fetchColumn()) throw new DomainException('Choose an existing asset.');
            }
            $state = 'Scheduled';
            $version = 0;
        } else {
            $id = maintenance_id('id');
            $stmt = $pdo->prepare('SELECT m.*, d.title, d.version, d.workflow_status, d.scheduled_time,
                d.ticket_id, d.audience, d.announcement FROM maintenance_records m
                LEFT JOIN maintenance_details d ON d.maintenance_id=m.id WHERE m.id=? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row || ($role === 'it_staff' && (int)$row['performed_by'] !== $actor)) {
                throw new DomainException('Maintenance record unavailable.', 403);
            }
            $version = (int)$row['version'];
            $state = $old = $row['workflow_status'] ?? $row['status'] ?? 'Scheduled';
            if (post_text('version') !== (string)$version || !isset(maintenance_actions($role,$state)[$action])) {
                throw new DomainException('Action unavailable. Refresh the schedule and check its status.', 409);
            }
            $title = $row['title'] ?? $row['maintenance_type'] ?? 'Maintenance';
            $staff = $originalStaff = $row['performed_by'] ? (int)$row['performed_by'] : null;
            $ticket = $row['ticket_id'];
            $day = $row['scheduled_date'];
            $time = $row['scheduled_time'];
            $audience = $row['audience'] ?? 'Private';
            $announcement = $row['announcement'];
        }

        if ($creating || $action === 'assign') {
            $staff = maintenance_id('performed_by', $creating);
            if ($staff) {
                $check = $pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id
                    WHERE u.id=? AND u.is_active=1 AND LOWER(REPLACE(REPLACE(TRIM(r.name),' ','_'),'-','_'))='it_staff' FOR UPDATE");
                $check->execute([$staff]);
                if (!$check->fetchColumn()) throw new DomainException('Choose an active IT Staff member.');
            }
            if (!$creating && $staff === $originalStaff) throw new DomainException('Choose a different staff member.');
            $notes = $staff ? "Assigned to staff #$staff" : 'Awaiting assignment';
        }
        if ($creating || $action === 'link') {
            $ticket = maintenance_id('ticket_id', true);
            if ($ticket) {
                $check = $pdo->prepare('SELECT id FROM tickets WHERE id=? FOR UPDATE');
                $check->execute([$ticket]);
                if (!$check->fetchColumn()) throw new DomainException('Choose an existing ticket.');
            }
            if (!$creating) {
                if ((int)$ticket === (int)$row['ticket_id']) throw new DomainException('Select a different ticket.');
                $notes = $ticket ? 'Related ticket updated' : 'Related ticket removed';
                if ($audience === 'Requester') $audience = 'Private';
            }
        }
        if ($creating || $action === 'publish') {
            $audience = post_text('audience') ?: 'Private';
            $announcement = post_text('announcement');
            if (!in_array($audience, ['All','Requester','Private'],true) || ($audience === 'Requester' && !$ticket)
                || ($audience !== 'Private' && $announcement === '') || strlen($announcement)>1000) {
                throw new DomainException('Check the audience and announcement. Requester notices require a related ticket.');
            }
            if (!$creating) $notes = 'Audience: ' . $audience;
        }
        if ($creating || $action === 'reschedule') {
            [$day,$time] = explode(' ', maintenance_date(post_text('scheduled_at'),true));
            if (!$creating && $day === $row['scheduled_date'] && $time === substr((string)$row['scheduled_time'],0,5)) {
                throw new DomainException('Choose a different schedule.');
            }
        }
        if (in_array($action,['reschedule','cancel','progress','complete'],true)) {
            $notes = post_text('notes');
            if ($notes === '' || strlen($notes)>5000) throw new DomainException('Provide a reason or notes up to 5,000 bytes.');
            if ($action === 'reschedule') $notes .= "\nPrevious schedule: " . maintenance_when($row);
        }
        if (in_array($action,['progress','complete'],true)) {
            $findings = post_text('findings');
            $work = post_text('work_performed');
            if (strlen($findings)>5000 || strlen($work)>5000) throw new DomainException('Limit each work field to 5,000 bytes.');
        }
        $state = match ($action) {
            'start'=>'In Progress', 'complete'=>'Completed', 'cancel'=>'Cancelled',
            'reschedule'=>'Rescheduled', 'confirm'=>'Scheduled', default=>$state,
        };
        $base = in_array($state,['Scheduled','Overdue','Completed'],true) ? $state : null;
        if ($creating) {
            $pdo->prepare("INSERT INTO maintenance_records
                (asset_id, maintenance_type, description, scheduled_date, cost, performed_by, status)
                VALUES (?,?,?,?,?,?,'Scheduled')")->execute([$asset,$type,$description,$day,$cost === '' ? null : $cost,$staff]);
            $id = (int)$pdo->lastInsertId();
        } else {
            $pdo->prepare('UPDATE maintenance_records SET performed_by=?, scheduled_date=?, status=?, completed_date=? WHERE id=?')
                ->execute([$staff,$day,$base,$state === 'Completed' ? $now->format('Y-m-d') : null,$id]);
        }
        $values = [$time,$ticket,$base === null ? $state : null,$audience,$announcement,$id];
        if (!$version) {
            $pdo->prepare('INSERT INTO maintenance_details
                (scheduled_time,ticket_id,workflow_status,audience,announcement,maintenance_id,title,submission_key)
                VALUES (?,?,?,?,?,?,?,?)')->execute([...$values,$title,$creating ? hash('sha256', "$actor:$key") : null]);
        } else {
            $pdo->prepare('UPDATE maintenance_details SET scheduled_time=?,ticket_id=?,workflow_status=?,audience=?,
                announcement=?,version=version+1 WHERE maintenance_id=?')->execute($values);
        }
        if ($creating || $action === 'reschedule') $notes .= "\nScheduled: $day $time PHT";
        $pdo->prepare('INSERT INTO maintenance_history
            (maintenance_id,actor_id,action,previous_status,new_status,notes,findings,work_performed,created_at)
            VALUES (?,?,?,?,?,?,?,?,?)')->execute([$id,$actor,$action,$old,$state,$notes,$findings,$work,$now->format('Y-m-d H:i:s')]);
        log_audit($pdo,$actor,'Maintenance ' . $action,"Record #$id: $state");
        $message = "Maintenance #$id: $state. Open the schedule for details.";
        if ($role === 'admin') {
            if ($staff) notify_user($pdo,$staff,'Maintenance update',$message);
            if ($originalStaff && $originalStaff !== $staff) {
                notify_user($pdo,$originalStaff,'Maintenance reassigned',"Maintenance #$id has been reassigned.");
            }
        } else {
            notify_admins($pdo,'Maintenance ' . $action,$message,$actor);
        }
        if ($audience !== 'Private' && in_array($action,['create','publish','reschedule','cancel','complete'],true)) {
            $recipients = $pdo->prepare("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id
                WHERE u.is_active=1 AND LOWER(TRIM(r.name))='user'
                AND (?='All' OR u.id=(SELECT requester_id FROM tickets WHERE id=?))");
            $recipients->execute([$audience,$ticket]);
            foreach ($recipients->fetchAll(PDO::FETCH_COLUMN) as $recipient) {
                notify_user($pdo,(int)$recipient,'Maintenance announcement',$message);
            }
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
