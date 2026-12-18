<?php
// ---------------------------------------------------------------
// Membership status, dues start, arrears, and "may have left" detection.
// Include this AFTER includes/auth.php (it needs dues_for_year and MONTH_NAMES).
//
// How it works
//  * Every month is a number: year * 12 + month (so Jan 2023 = 24277).
//  * A member owes dues from their "dues start" month up to the current month,
//    except for months they were marked inactive (a "pause").
//  * Marking someone inactive never deletes anything: payments and past months
//    stay on record, unpaid months up to the stop month stay as arrears, and only
//    months AFTER the stop month stop being charged.
// ---------------------------------------------------------------

const FIRST_DUES_YEAR = 2023;
const LAST_DUES_YEAR = 2050;
const DETECT_MONTHS_DEFAULT = 6;     // months in a row without dues before we suggest a review
const NEW_RECORD_GRACE_DAYS = 30;    // records added in the last 30 days are never flagged

function ym_idx($year, $month) { return ((int)$year) * 12 + (int)$month; }
function idx_year($idx) { return intdiv($idx - 1, 12); }
function idx_month($idx) { return (($idx - 1) % 12) + 1; }
function idx_label($idx) { return MONTH_NAMES[idx_month($idx)] . ' ' . idx_year($idx); }
function idx_to_date($idx) { return sprintf('%04d-%02d-01', idx_year($idx), idx_month($idx)); }
function date_to_idx($date) {
    if (!$date || strlen($date) < 7) return null;
    return ym_idx(substr($date, 0, 4), substr($date, 5, 2));
}
function current_idx() { return ym_idx(date('Y'), date('n')); }
function first_idx() { return ym_idx(FIRST_DUES_YEAR, 1); }
function rate_for_idx($idx) { return dues_for_year(idx_year($idx)); }

// Read a month+year pair from a form (fields NAME_month and NAME_year). Returns an idx or null.
function post_idx($prefix) {
    $y = (int)($_POST[$prefix . '_year'] ?? 0);
    $m = (int)($_POST[$prefix . '_month'] ?? 0);
    if ($y < FIRST_DUES_YEAR || $y > LAST_DUES_YEAR || $m < 1 || $m > 12) return null;
    return ym_idx($y, $m);
}

// Two drop-downs (month + year) for picking a month.
function month_year_select($prefix, $selectedIdx, $minYear, $maxYear) {
    $sm = idx_month($selectedIdx);
    $sy = idx_year($selectedIdx);
    $h = '<div style="display:flex; gap:8px;"><select name="' . $prefix . '_month" id="' . $prefix . '_month">';
    for ($m = 1; $m <= 12; $m++) {
        $h .= '<option value="' . $m . '"' . ($m === $sm ? ' selected' : '') . '>' . MONTH_NAMES[$m] . '</option>';
    }
    $h .= '</select><select name="' . $prefix . '_year" id="' . $prefix . '_year">';
    for ($y = $minYear; $y <= $maxYear; $y++) {
        $h .= '<option value="' . $y . '"' . ($y === $sy ? ' selected' : '') . '>' . $y . '</option>';
    }
    return $h . '</select></div>';
}

// Everything we need to know about one member's dues calendar.
function membership_ctx($m, $pauseRows) {
    $start = date_to_idx($m['dues_start'] ?? null);
    if ($start === null || $start < first_idx()) $start = first_idx();
    $pauses = [];
    $open = null;
    $lastClosedTo = null;
    foreach ($pauseRows as $p) {
        $f = date_to_idx($p['from_month']);
        $t = empty($p['to_month']) ? null : date_to_idx($p['to_month']);
        $pauses[] = [$f, $t];
        if ($t === null) {
            $open = $f;
        } elseif ($lastClosedTo === null || $t > $lastClosedTo) {
            $lastClosedTo = $t;
        }
    }
    return [
        'start' => $start, 'pauses' => $pauses, 'open' => $open, 'lastClosedTo' => $lastClosedTo,
        'reviewed' => date_to_idx($m['reviewed_on'] ?? null), 'rows' => $pauseRows,
    ];
}

function ctx_paused($ctx, $idx) {
    foreach ($ctx['pauses'] as $p) {
        if ($idx >= $p[0] && ($p[1] === null || $idx <= $p[1])) return true;
    }
    return false;
}
// Is dues charged for this member in this month?
function ctx_charged($ctx, $idx) { return $idx >= $ctx['start'] && !ctx_paused($ctx, $idx); }

function member_summary($ctx, $paidSet, $cur) {
    $owed = 0; $charged = 0; $arrM = []; $arr = 0;
    for ($i = $ctx['start']; $i <= $cur; $i++) {
        if (ctx_paused($ctx, $i)) continue;
        $r = rate_for_idx($i);
        $charged++;
        $owed += $r;
        if (empty($paidSet[$i])) { $arrM[] = $i; $arr += $r; }
    }
    $paidTotal = 0; $last = null; $first = null;
    foreach ($paidSet as $i => $unused) {
        $paidTotal += rate_for_idx($i);
        if ($last === null || $i > $last) $last = $i;
        if ($first === null || $i < $first) $first = $i;
    }
    return [
        'charged_months' => $charged, 'owed' => $owed, 'paid_total' => $paidTotal, 'paid_count' => count($paidSet),
        'arrears' => $arr, 'arrears_months' => $arrM, 'last_paid' => $last, 'first_paid' => $first,
    ];
}

// Load every member with their payments, inactive periods and summary.
function load_membership_all($pdo) {
    $paid = [];
    foreach ($pdo->query("SELECT member_id, pay_year, pay_month FROM payments")->fetchAll() as $r) {
        $paid[(int)$r['member_id']][ym_idx($r['pay_year'], $r['pay_month'])] = true;
    }
    $pauses = [];
    foreach ($pdo->query("SELECT * FROM member_pauses ORDER BY from_month")->fetchAll() as $r) {
        $pauses[(int)$r['member_id']][] = $r;
    }
    $cur = current_idx();
    $out = [];
    foreach ($pdo->query("SELECT * FROM members ORDER BY fullname")->fetchAll() as $m) {
        $id = (int)$m['id'];
        $ctx = membership_ctx($m, $pauses[$id] ?? []);
        $ps = $paid[$id] ?? [];
        $out[$id] = [
            'm' => $m, 'ctx' => $ctx, 'paid' => $ps,
            'sum' => member_summary($ctx, $ps, $cur), 'inactive' => $ctx['open'] !== null,
        ];
    }
    return $out;
}
function load_membership_one($pdo, $id) {
    $all = load_membership_all($pdo);
    return $all[(int)$id] ?? null;
}

// Active members who have not paid in the last $months months (or never paid): a follow-up list.
function silent_members($entries, $cur, $months) {
    $out = [];
    foreach ($entries as $e) {
        if ($e['inactive']) continue;
        $last = $e['sum']['last_paid'];
        if ($last === null || ($cur - $last) >= $months) {
            $e['months_since'] = $last === null ? null : $cur - $last;
            $out[] = $e;
        }
    }
    usort($out, function ($a, $b) {
        $x = $a['months_since'] === null ? PHP_INT_MAX : $a['months_since'];
        $y = $b['months_since'] === null ? PHP_INT_MAX : $b['months_since'];
        if ($x !== $y) return $y > $x ? 1 : -1;
        return strcasecmp($a['m']['fullname'], $b['m']['fullname']);
    });
    return $out;
}

// Members who PAID BEFORE and then went quiet for $months full months in a row.
// Guards against false flags:
//  - only a pattern of "paid, then stopped" counts (never-paid members are not guessed at)
//  - the current, unfinished month is not counted
//  - records added in the last 30 days are skipped
//  - members already marked inactive are skipped
//  - "Keep active" restarts the clock, and so does re-activating a member
//  - months before a member's dues start are never counted
// Nothing is changed automatically: the admin confirms each one.
function detect_left_candidates($entries, $cur, $months) {
    $out = [];
    foreach ($entries as $e) {
        if ($e['inactive'] || empty($e['paid'])) continue;
        $created = strtotime($e['m']['created_at'] ?? '');
        if ($created && $created > time() - NEW_RECORD_GRACE_DAYS * 86400) continue;
        $anchor = max(
            (int)$e['sum']['last_paid'],
            (int)($e['ctx']['reviewed'] ?? 0),
            (int)($e['ctx']['lastClosedTo'] ?? 0),
            $e['ctx']['start'] - 1
        );
        $silent = ($cur - 1) - $anchor;      // finished months with no dues since the anchor
        if ($silent >= $months) {
            $e['silent'] = $silent;
            $out[] = $e;
        }
    }
    usort($out, function ($a, $b) {
        if ($a['silent'] !== $b['silent']) return $b['silent'] <=> $a['silent'];
        return strcasecmp($a['m']['fullname'], $b['m']['fullname']);
    });
    return $out;
}

// ---------- actions (each returns '' on success, or an error message) ----------

function clean_reason($s) { return trim(preg_replace('/\s+/u', ' ', (string)$s)); }

function mark_member_inactive($pdo, $e, $lastCharged, $reason, $cur) {
    if ($e['inactive']) return 'This member is already marked inactive.';
    if ($lastCharged === null) return 'Please choose the last month dues are owed.';
    if ($lastCharged > $cur) return 'The last month charged cannot be in the future.';
    $min = max($e['ctx']['start'], ((int)($e['ctx']['lastClosedTo'] ?? 0)) + 1);
    if ($lastCharged < $min) return 'Dues cannot stop before ' . idx_label($min) . ', the first month this member currently owes dues.';
    $lp = $e['sum']['last_paid'];
    if ($lp !== null && $lastCharged < $lp) return 'This member paid for ' . idx_label($lp) . ', so dues cannot stop before that month.';
    $reason = clean_reason($reason);
    if (strlen($reason) > 255) return 'The reason is too long (255 characters at most).';
    $pdo->prepare("INSERT INTO member_pauses (member_id, from_month, to_month, reason) VALUES (?,?,NULL,?)")
        ->execute([(int)$e['m']['id'], idx_to_date($lastCharged + 1), $reason]);
    return '';
}

function reactivate_member($pdo, $e, $resume, $cur) {
    if (!$e['inactive']) return 'This member is already active.';
    if ($resume === null) return 'Please choose the month dues resume.';
    $from = $e['ctx']['open'];
    if ($resume < $from) return 'Dues cannot resume before ' . idx_label($from) . ', when this member was marked inactive.';
    if ($resume > $cur && $resume !== $from) return 'Dues cannot resume in a future month.';
    $rowId = null;
    foreach ($e['ctx']['rows'] as $p) { if (empty($p['to_month'])) $rowId = (int)$p['id']; }
    if ($rowId === null) return 'Could not find the inactive period.';
    if ($resume === $from) {
        // Resuming from the very first unpaid-for month = undo the marking completely.
        $pdo->prepare("DELETE FROM member_pauses WHERE id = ?")->execute([$rowId]);
    } else {
        $pdo->prepare("UPDATE member_pauses SET to_month = ? WHERE id = ?")->execute([idx_to_date($resume - 1), $rowId]);
    }
    // Start the "has gone quiet" clock fresh from the return.
    $pdo->prepare("UPDATE members SET reviewed_on = ? WHERE id = ?")->execute([idx_to_date($cur), (int)$e['m']['id']]);
    return '';
}

function keep_member_active($pdo, $id, $cur) {
    $pdo->prepare("UPDATE members SET reviewed_on = ? WHERE id = ?")->execute([idx_to_date($cur), (int)$id]);
}

function set_member_dues_start($pdo, $e, $start, $cur) {
    if ($start === null) return 'Please choose the first month dues are owed.';
    if ($start < first_idx()) return 'Dues began in ' . idx_label(first_idx()) . '.';
    if ($start > $cur) return 'The dues start month cannot be in the future.';
    $earliest = null;
    if ($e['sum']['first_paid'] !== null) $earliest = $e['sum']['first_paid'];
    foreach ($e['ctx']['pauses'] as $p) { if ($earliest === null || $p[0] < $earliest) $earliest = $p[0]; }
    if ($earliest !== null && $start > $earliest) {
        return 'This member already has a record in ' . idx_label($earliest) . ', so dues cannot start after that month.';
    }
    $pdo->prepare("UPDATE members SET dues_start = ? WHERE id = ?")->execute([idx_to_date($start), (int)$e['m']['id']]);
    return '';
}
