<?php
require 'includes/db.php';
require 'includes/auth.php';
require 'includes/membership.php';
require_login();
$active_nav = 'dashboard';

$MONTHS = ['','Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
$y = (int)date('Y');
$m = (int)date('n');

$cur = current_idx();
$entries = load_membership_all($pdo);
$totalMembers = count($entries);

$stmt = $pdo->prepare("SELECT COUNT(*) c FROM payments WHERE pay_year = ? AND pay_month = ?");
$stmt->execute([$y, $m]);
$paidThisMonth = (int)$stmt->fetch()['c'];

$allTime = total_collected($pdo);
$totalExpenses = total_expenses($pdo);
$balance = $allTime - $totalExpenses;

// Active vs left, arrears, and who is due this month (inactive members are not charged).
$activeCount = 0; $leftCount = 0;
$arrearsTotal = 0; $arrearsMembers = 0;
$chargedNow = 0; $paidCharged = 0; $owingRows = [];
foreach ($entries as $en) {
    if ($en['inactive']) $leftCount++; else $activeCount++;
    if ($en['sum']['arrears'] > 0) { $arrearsTotal += $en['sum']['arrears']; $arrearsMembers++; }
    if (ctx_charged($en['ctx'], $cur)) {
        $chargedNow++;
        if (!empty($en['paid'][$cur])) $paidCharged++; else $owingRows[] = $en;
    }
}
$owing = count($owingRows);
$suggestedCount = count(detect_left_candidates($entries, $cur, DETECT_MONTHS_DEFAULT));

$bars = [];
for ($i = 5; $i >= 0; $i--) {
    $ts = mktime(0,0,0, $m - $i, 1, $y);
    $yy = (int)date('Y', $ts);
    $mm = (int)date('n', $ts);
    $stmt = $pdo->prepare("SELECT COUNT(*) c FROM payments WHERE pay_year = ? AND pay_month = ?");
    $stmt->execute([$yy, $mm]);
    $count = (int)$stmt->fetch()['c'];
    $bars[] = ['label' => $MONTHS[$mm], 'value' => $count * dues_for_year($yy)];
}
$max = max(array_column($bars, 'value'));
if ($max < 10) $max = 10;


require 'includes/header.php';
?>
<div class="page-head">
  <div class="eyebrow">Overview</div>
  <h1>Dashboard</h1>
  <p>A running picture of membership and monthly dues collection for the association.</p>
</div>

<div class="stat-grid">
  <div class="stat-card">
    <div class="label">Total Members</div>
    <div class="value"><?= $totalMembers ?></div>
    <div class="hint"><?= $activeCount ?> active<?= $leftCount ? ' · ' . $leftCount . ' left the group' : '' ?></div>
  </div>
  <div class="stat-card">
    <div class="label">Collected — <?= $MONTHS[$m] . ' ' . $y ?></div>
    <div class="value"><?= money($paidThisMonth * dues_for_year($y)) ?></div>
    <div class="hint"><?= $paidCharged ?> of <?= $chargedNow ?> due members paid</div>
  </div>
  <div class="stat-card alert">
    <div class="label">In Arrears This Month</div>
    <div class="value"><?= $owing ?></div>
    <div class="hint">active members yet to pay</div>
  </div>
  <div class="stat-card">
    <div class="label">All-Time Collected</div>
    <div class="value"><?= money($allTime) ?></div>
    <div class="hint">since records began</div>
  </div>
</div>

<div class="stat-grid">
  <div class="stat-card">
    <div class="label">Total Expenses</div>
    <div class="value"><?= money($totalExpenses) ?></div>
    <div class="hint"><a href="expenses.php" style="text-decoration:underline;">record or view expenses</a></div>
  </div>
  <div class="stat-card <?= $balance < 0 ? 'alert' : 'good' ?>">
    <div class="label">Actual Balance</div>
    <div class="value"><?= $balance < 0 ? '−' : '' ?><?= money(abs($balance)) ?></div>
    <div class="hint">dues collected minus expenses</div>
  </div>
  <div class="stat-card <?= $arrearsTotal > 0 ? 'alert' : 'good' ?>">
    <div class="label">Outstanding Arrears</div>
    <div class="value"><?= money($arrearsTotal) ?></div>
    <div class="hint">owed by <?= $arrearsMembers ?> member<?= $arrearsMembers === 1 ? '' : 's' ?> &middot; includes those who left</div>
  </div>
  <div class="stat-card <?= $suggestedCount ? 'alert' : '' ?>">
    <div class="label">Left the Group</div>
    <div class="value"><?= $leftCount ?></div>
    <div class="hint"><?= $suggestedCount ?> to review &middot; <a href="inactive.php" style="text-decoration:underline;">open list</a></div>
  </div>
</div>

<div class="panel">
  <div class="panel-head"><h3>Collections — last 6 months</h3></div>
  <div class="bars">
    <?php foreach ($bars as $b): $h = round(($b['value'] / $max) * 90) + 6; ?>
      <div class="bar-col">
        <div class="v"><?= $b['value'] ? 'GH₵' . $b['value'] : '' ?></div>
        <div class="bar" style="height:<?= $h ?>px;"></div>
        <div class="m"><?= $b['label'] ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="panel">
  <div class="panel-head"><h3>Members yet to pay this month</h3></div>
  <?php if ($chargedNow === 0): ?>
    <div class="empty"><div class="big">No active members yet</div>Add members to start tracking dues.</div>
  <?php elseif (count($owingRows) === 0): ?>
    <div class="empty"><div class="big">Everyone is paid up</div>All active members have paid dues for <?= $MONTHS[$m] . ' ' . $y ?>.</div>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table>
      <thead><tr><th>Name</th><th>Class / Year</th><th>Phone</th><th>Total Arrears</th></tr></thead>
      <tbody>
      <?php foreach ($owingRows as $en): $mem = $en['m']; ?>
        <tr>
          <td><a href="member.php?id=<?= (int)$mem['id'] ?>" style="font-weight:600;"><?= htmlspecialchars($mem['fullname']) ?></a></td>
          <td><?= htmlspecialchars($mem['klass'] ?: '—') ?></td>
          <td><?= htmlspecialchars($mem['phone'] ?: '—') ?></td>
          <td class="amount" style="color:var(--maroon);"><?= money($en['sum']['arrears']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<?php require 'includes/footer.php'; ?>
