<?php
require 'includes/db.php';
require 'includes/auth.php';
require 'includes/membership.php';
require_login();
$active_nav = 'ledger';
$MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

$curY = (int)date('Y');
$curM = (int)date('n');

// toggle a stamp
if (isset($_GET['toggle'])) {
    $memberId = (int)$_GET['toggle'];
    $year = (int)($_GET['year'] ?? 0);
    $month = (int)($_GET['month'] ?? 0);

    $okMember = $pdo->prepare("SELECT id FROM members WHERE id = ?");
    $okMember->execute([$memberId]);
    if (!$okMember->fetch() || $year < 2023 || $year > 2050 || $month < 1 || $month > 12) {
        header('Location: ledger.php');
        exit;
    }

    $check = $pdo->prepare("SELECT id FROM payments WHERE member_id=? AND pay_year=? AND pay_month=?");
    $check->execute([$memberId, $year, $month]);
    $existing = $check->fetch();

    if ($existing) {
        $pdo->prepare("DELETE FROM payments WHERE id = ?")->execute([$existing['id']]);
    } else {
        // Dues can only be recorded for months the member is actually charged.
        $entry = load_membership_one($pdo, $memberId);
        $idx = ym_idx($year, $month);
        if ($idx > current_idx()) {
            toast_flash('Dues cannot be recorded for a future month.', true);
            header('Location: ledger.php?year=' . $year);
            exit;
        }
        if (!$entry || !ctx_charged($entry['ctx'], $idx)) {
            toast_flash(($entry ? $entry['m']['fullname'] : 'This member') . ' is not charged for ' . idx_label($idx) . ' (inactive or before their dues start). Reactivate them or change their dues start first.', true);
            header('Location: ledger.php?year=' . $year);
            exit;
        }
        $pdo->prepare("INSERT INTO payments (member_id, pay_year, pay_month, amount) VALUES (?,?,?,?)")
            ->execute([$memberId, $year, $month, dues_for_year($year)]);
    }
    header('Location: ledger.php?year=' . $year);
    exit;
}

// year options: 2 years back to 1 year forward, plus any year with existing data
$years = [];
for ($y = 2023; $y <= 2050; $y++) $years[$y] = true;
$existingYears = $pdo->query("SELECT DISTINCT pay_year FROM payments")->fetchAll();
foreach ($existingYears as $r) $years[(int)$r['pay_year']] = true;
krsort($years);
$years = array_keys($years);

$year = isset($_GET['year']) ? (int)$_GET['year'] : $curY;
if (!in_array($year, $years)) $years[] = $year;

$entries = load_membership_all($pdo);
$members = [];
foreach ($entries as $en) $members[] = $en['m'];

// payments for this year, keyed by member -> month
$paymentsByMember = [];
$stmt = $pdo->prepare("SELECT member_id, pay_month FROM payments WHERE pay_year = ?");
$stmt->execute([$year]);
foreach ($stmt->fetchAll() as $r) {
    $paymentsByMember[$r['member_id']][(int)$r['pay_month']] = true;
}

$rate = dues_for_year($year);
$yearTotal = 0;
foreach ($paymentsByMember as $months) $yearTotal += count($months) * $rate;

require 'includes/header.php';
?>
<div class="page-head">
  <div class="eyebrow">Passbook</div>
  <h1>Dues Ledger</h1>
  <p>Click a month to stamp it as paid. Dues are GH₵5 a month for 2023–2025 and GH₵10 a month from 2026 onward.</p>
</div>

<div class="panel">
  <div class="ledger-controls">
    <label style="font-size:12px; font-weight:700; color:var(--ink-soft);">Year</label>
    <select onchange="window.location='ledger.php?year='+this.value">
      <?php foreach ($years as $yy): ?>
        <option value="<?= $yy ?>" <?= $yy === $year ? 'selected' : '' ?>><?= $yy ?></option>
      <?php endforeach; ?>
    </select>
    <span class="ledger-total">Year total: GH₵<?= $yearTotal ?> &nbsp;·&nbsp; GH₵<?= $rate ?> per month in <?= $year ?></span>
  </div>

  <?php if (count($members) === 0): ?>
    <div class="empty"><div class="big">No members yet</div>Add members first, then stamp their dues here.</div>
  <?php else: ?>
    <div class="ledger-wrap">
      <table class="ledger">
        <thead><tr>
          <th>Member</th>
          <?php foreach ($MONTHS as $mo): ?><th class="mo"><?= $mo ?></th><?php endforeach; ?>
          <th class="mo">Total</th>
        </tr></thead>
        <tbody>
        <?php foreach ($members as $mem):
          $paidMonths = $paymentsByMember[$mem['id']] ?? [];
          $rowTotal = count($paidMonths) * $rate;
        ?>
          <tr>
            <?php $ctxRow = $entries[(int)$mem['id']]['ctx']; $isOff = $entries[(int)$mem['id']]['inactive']; ?>
            <td class="name-cell"><a href="member.php?id=<?= (int)$mem['id'] ?>" style="font-weight:600;"><?= htmlspecialchars($mem['fullname']) ?></a><?= $isOff ? ' <span class="pill off">Inactive</span>' : '' ?><div class="cls"><?= htmlspecialchars($mem['klass'] ?: '') ?></div></td>
            <?php for ($mo = 1; $mo <= 12; $mo++):
              $paid = isset($paidMonths[$mo]);
              $isFuture = ($year > $curY) || ($year === $curY && $mo > $curM);
              $cls = 'stamp' . ($paid ? ' paid' : '') . ($isFuture && !$paid ? ' future' : '');
            ?>
              <td class="stamp-cell">
                <?php if ($isFuture && !$paid): ?>
                  <span class="<?= $cls ?>"></span>
                <?php elseif (!$paid && !ctx_charged($ctxRow, ym_idx($year, $mo))): ?>
                  <span class="stamp off" title="<?= $MONTHS[$mo-1] . ' ' . $year ?> — not charged (inactive or before dues start)">–</span>
                <?php else: ?>
                  <a class="<?= $cls ?>" href="ledger.php?toggle=<?= $mem['id'] ?>&year=<?= $year ?>&month=<?= $mo ?>" title="<?= $MONTHS[$mo-1] . ' ' . $year . ($paid ? ' — paid' : '') ?>"><?= $paid ? '✓' : '' ?></a>
                <?php endif; ?>
              </td>
            <?php endfor; ?>
            <td class="stamp-cell ledger-total">GH₵<?= $rowTotal ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
