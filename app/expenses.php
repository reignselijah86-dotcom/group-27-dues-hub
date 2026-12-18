<?php
require 'includes/db.php';
require 'includes/auth.php';
require_login();
$active_nav = 'expenses';

$CATS = ['Meeting', 'Welfare', 'Event / Programme', 'Transport', 'Refreshments', 'Printing & Stationery', 'Donation', 'Other'];

$form = ['id' => '', 'expense_date' => date('Y-m-d'), 'category' => 'Other', 'description' => '', 'amount' => ''];
$formError = '';
$yearSel = $_GET['year'] ?? 'all';

// ---- delete (POST only) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
    toast_flash('Expense deleted.');
    header('Location: expenses.php' . (isset($_POST['year']) && $_POST['year'] !== 'all' ? '?year=' . (int)$_POST['year'] : ''));
    exit;
}

// ---- load one for editing ----
if (isset($_GET['edit'])) {
    $st = $pdo->prepare("SELECT * FROM expenses WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    if ($row = $st->fetch()) {
        $form = [
            'id' => (int)$row['id'], 'expense_date' => $row['expense_date'], 'category' => $row['category'],
            'description' => $row['description'], 'amount' => rtrim(rtrim(number_format((float)$row['amount'], 2, '.', ''), '0'), '.'),
        ];
    }
}

// ---- save (add or update) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $form = [
        'id'           => (int)($_POST['id'] ?? 0),
        'expense_date' => trim($_POST['expense_date'] ?? ''),
        'category'     => trim($_POST['category'] ?? 'Other'),
        'description'  => trim(preg_replace('/\s+/u', ' ', (string)($_POST['description'] ?? ''))),
        'amount'       => trim($_POST['amount'] ?? ''),
    ];
    if (!in_array($form['category'], $CATS, true)) $form['category'] = 'Other';

    $dt = DateTime::createFromFormat('Y-m-d', $form['expense_date']);
    $amountClean = str_replace(',', '', $form['amount']);

    if (!$dt || $dt->format('Y-m-d') !== $form['expense_date']) {
        $formError = 'Please pick a valid date.';
    } elseif ($form['description'] === '') {
        $formError = 'Please say what the money was spent on.';
    } elseif ((function_exists('mb_strlen') ? mb_strlen($form['description']) : strlen($form['description'])) > 255) {
        $formError = 'The description is too long (255 characters at most).';
    } elseif (!is_numeric($amountClean) || (float)$amountClean <= 0 || (float)$amountClean > 99999999) {
        $formError = 'Please enter an amount greater than zero.';
    } else {
        $amount = round((float)$amountClean, 2);
        if ($form['id'] > 0) {
            $pdo->prepare("UPDATE expenses SET expense_date=?, category=?, description=?, amount=? WHERE id=?")
                ->execute([$form['expense_date'], $form['category'], $form['description'], $amount, $form['id']]);
            toast_flash('Expense updated.');
        } else {
            $pdo->prepare("INSERT INTO expenses (expense_date, category, description, amount) VALUES (?,?,?,?)")
                ->execute([$form['expense_date'], $form['category'], $form['description'], $amount]);
            toast_flash('Expense recorded.');
        }
        header('Location: expenses.php');
        exit;
    }
}

// ---- data for display ----
$all = $pdo->query("SELECT * FROM expenses ORDER BY expense_date DESC, id DESC")->fetchAll();

$years = [];
foreach ($all as $r) $years[substr($r['expense_date'], 0, 4)] = true;
krsort($years);
$years = array_keys($years);
if ($yearSel !== 'all' && !in_array((string)$yearSel, array_map('strval', $years), true)) $yearSel = 'all';

$shown = [];
$shownTotal = 0.0;
$byCat = [];
foreach ($all as $r) {
    if ($yearSel !== 'all' && substr($r['expense_date'], 0, 4) !== (string)$yearSel) continue;
    $shown[] = $r;
    $shownTotal += (float)$r['amount'];
    $byCat[$r['category']] = ($byCat[$r['category']] ?? 0) + (float)$r['amount'];
}
arsort($byCat);

$collected = total_collected($pdo);
$spent = total_expenses($pdo);
$balance = $collected - $spent;

$periodCollected = null;
if ($yearSel !== 'all') {
    $st = $pdo->prepare("SELECT COALESCE(SUM(" . DUES_SQL . "), 0) s FROM payments WHERE pay_year = ?");
    $st->execute([(int)$yearSel]);
    $periodCollected = (float)$st->fetch()['s'];
}

$isEdit = ((int)$form['id']) > 0;
require 'includes/header.php';
?>
<div class="page-head">
  <div class="eyebrow">Money out</div>
  <h1>Expenses</h1>
  <p>Record everything the association spends. The balance below is the actual amount in hand: dues collected minus expenses.</p>
</div>

<div class="stat-grid three">
  <div class="stat-card">
    <div class="label">Dues Collected</div>
    <div class="value"><?= money($collected) ?></div>
    <div class="hint">all-time, from the ledger</div>
  </div>
  <div class="stat-card">
    <div class="label">Total Expenses</div>
    <div class="value"><?= money($spent) ?></div>
    <div class="hint"><?= count($all) ?> record<?= count($all) === 1 ? '' : 's' ?></div>
  </div>
  <div class="stat-card <?= $balance < 0 ? 'alert' : 'good' ?>">
    <div class="label">Actual Balance</div>
    <div class="value"><?= $balance < 0 ? '−' : '' ?><?= money(abs($balance)) ?></div>
    <div class="hint"><?= $balance < 0 ? 'spending is more than dues collected' : 'amount available now' ?></div>
  </div>
</div>

<div class="panel">
  <div class="panel-head"><h3><?= $isEdit ? 'Edit Expense' : 'Record an Expense' ?></h3></div>
  <?php if ($formError): ?><div class="flash error"><?= htmlspecialchars($formError) ?></div><?php endif; ?>
  <form method="post">
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $isEdit ? (int)$form['id'] : '' ?>">
    <div class="form-grid">
      <div class="fgroup">
        <label>Date</label>
        <input type="date" name="expense_date" required value="<?= htmlspecialchars($form['expense_date']) ?>">
      </div>
      <div class="fgroup">
        <label>Category</label>
        <select name="category">
          <?php foreach ($CATS as $c): ?>
            <option value="<?= htmlspecialchars($c) ?>" <?= $form['category'] === $c ? 'selected' : '' ?>><?= htmlspecialchars($c) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fgroup">
        <label>Amount (GH₵)</label>
        <input type="text" inputmode="decimal" name="amount" required placeholder="e.g. 150.00" value="<?= htmlspecialchars($form['amount']) ?>">
      </div>
      <div class="fgroup">
        <label>Spent On</label>
        <input type="text" name="description" required maxlength="255" placeholder="e.g. Hall rent for annual meeting" value="<?= htmlspecialchars($form['description']) ?>">
      </div>
    </div>
    <div style="margin-top:16px; display:flex; gap:10px;">
      <button type="submit" class="btn"><?= $isEdit ? 'Save Changes' : 'Add Expense' ?></button>
      <?php if ($isEdit): ?><a href="expenses.php" class="btn ghost">Cancel</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="panel">
  <div class="panel-head">
    <h3>All Expenses</h3>
    <form method="get" class="filter-row">
      <label style="font-size:12px; font-weight:700; color:var(--ink-soft);">Show</label>
      <select name="year" onchange="this.form.submit()">
        <option value="all" <?= $yearSel === 'all' ? 'selected' : '' ?>>All years</option>
        <?php foreach ($years as $y): ?>
          <option value="<?= $y ?>" <?= (string)$yearSel === (string)$y ? 'selected' : '' ?>><?= $y ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn small" type="submit">Go</button></noscript>
    </form>
  </div>

  <?php if ($yearSel !== 'all'): ?>
    <p style="font-size:13.5px; color:var(--ink-soft); margin-bottom:14px;">
      <strong><?= (int)$yearSel ?></strong>: collected <span class="amount"><?= money($periodCollected) ?></span>,
      spent <span class="amount"><?= money($shownTotal) ?></span>,
      net <span class="amount" style="color:<?= ($periodCollected - $shownTotal) < 0 ? 'var(--maroon)' : 'var(--success)' ?>;"><?= ($periodCollected - $shownTotal) < 0 ? '−' : '' ?><?= money(abs($periodCollected - $shownTotal)) ?></span>
    </p>
  <?php endif; ?>

  <?php if (count($shown) === 0): ?>
    <div class="empty"><div class="big">No expenses recorded</div>Use the form above to record the first one.</div>
  <?php else: ?>
    <div style="overflow-x:auto;">
    <table>
      <thead><tr><th>Date</th><th>Category</th><th>Spent On</th><th style="text-align:right;">Amount</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($shown as $r): ?>
        <tr>
          <td style="white-space:nowrap;"><?= htmlspecialchars(date('d M Y', strtotime($r['expense_date']))) ?></td>
          <td><span class="pill"><?= htmlspecialchars($r['category']) ?></span></td>
          <td><?= htmlspecialchars($r['description']) ?></td>
          <td class="amount" style="text-align:right;"><?= money($r['amount']) ?></td>
          <td style="white-space:nowrap;">
            <a href="expenses.php?edit=<?= (int)$r['id'] ?>" class="btn ghost small">Edit</a>
            <form method="post" class="inline-form" onsubmit="return confirm('Delete this expense? This cannot be undone.');">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input type="hidden" name="year" value="<?= htmlspecialchars((string)$yearSel) ?>">
              <button type="submit" class="btn danger small">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot>
        <tr>
          <td colspan="3" style="text-align:right; font-weight:700;">Total shown</td>
          <td class="amount" style="text-align:right;"><?= money($shownTotal) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
    </div>
  <?php endif; ?>
</div>

<?php if (count($byCat) > 0): ?>
<div class="panel">
  <div class="panel-head"><h3>Where the money went<?= $yearSel === 'all' ? '' : ' in ' . (int)$yearSel ?></h3></div>
  <table>
    <thead><tr><th>Category</th><th style="text-align:right;">Amount</th><th style="text-align:right;">Share</th></tr></thead>
    <tbody>
    <?php foreach ($byCat as $cat => $amt): ?>
      <tr>
        <td><?= htmlspecialchars($cat) ?></td>
        <td class="amount" style="text-align:right;"><?= money($amt) ?></td>
        <td style="text-align:right; color:var(--ink-soft);"><?= $shownTotal > 0 ? round($amt / $shownTotal * 100) : 0 ?>%</td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>
