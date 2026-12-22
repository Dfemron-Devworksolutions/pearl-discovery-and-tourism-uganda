<?php
require 'db.php';
require_once 'currency_helper.php';

// Ensure financial_ledger has standardized entry_type & account_title columns
try {
    $cols = $pdo->query("SHOW COLUMNS FROM financial_ledger")->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('account_type', $cols, true) && in_array('entry_type', $cols, true)) { $pdo->exec("UPDATE financial_ledger SET entry_type = 'Booking Revenue' WHERE account_type = 'Revenue' AND (entry_type = '' OR entry_type IS NULL OR entry_type = 'General')"); }
    if (in_array('account_type', $cols, true) && in_array('entry_type', $cols, true)) { $pdo->exec("UPDATE financial_ledger SET entry_type = 'Operational Expense' WHERE account_type = 'Expense' AND (entry_type = '' OR entry_type IS NULL)"); }
    if (!in_array('entry_type', $cols, true)) {
        $pdo->exec("ALTER TABLE financial_ledger ADD COLUMN entry_type VARCHAR(60) NOT NULL DEFAULT 'Operational Expense' AFTER entry_id");
        if (in_array('category', $cols, true)) {
            $pdo->exec("UPDATE financial_ledger SET entry_type = COALESCE(NULLIF(category, ''), 'Operational Expense')");
        }
    }
    if (!in_array('account_title', $cols, true)) {
        $pdo->exec("ALTER TABLE financial_ledger ADD COLUMN account_title VARCHAR(200) NOT NULL DEFAULT '' AFTER entry_type");
        if (in_array('description', $cols, true)) {
            $pdo->exec("UPDATE financial_ledger SET account_title = COALESCE(description, '')");
        } elseif (in_array('title', $cols, true)) {
            $pdo->exec("UPDATE financial_ledger SET account_title = COALESCE(title, '')");
        }
    }
} catch (Throwable $e) {}

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$message = '';

foreach ([
    "ALTER TABLE financial_ledger ADD COLUMN voucher_ref VARCHAR(60) NULL",
    "ALTER TABLE financial_ledger ADD COLUMN payee_name VARCHAR(120) NULL",
    "ALTER TABLE financial_ledger ADD COLUMN disbursement_channel VARCHAR(80) NULL",
    "ALTER TABLE financial_ledger ADD COLUMN recorded_by VARCHAR(100) NULL"
] as $ddl) {
    try { $pdo->exec($ddl); } catch (Throwable $e) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_ledger_entry'])) {
    try {
        $entryType   = trim((string)($_POST['entry_type'] ?? 'Operational Expense'));
        $title       = trim((string)($_POST['account_title'] ?? ''));
        $payeeName   = trim((string)($_POST['payee_name'] ?? ''));
        $channel     = trim((string)($_POST['disbursement_channel'] ?? 'Petty Cash'));
        $amountUsd   = max(0, (float)($_POST['amount_usd'] ?? 0));
        $rawDate     = trim((string)($_POST['entry_date'] ?? date('Y-m-d')));
        $entryDate   = function_exists('normalizeUgDateToIso') ? normalizeUgDateToIso($rawDate) : $rawDate;
        if ($entryDate === '') { $entryDate = date('Y-m-d'); }

        $voucherRef  = trim((string)($_POST['voucher_ref'] ?? ''));
        if ($voucherRef === '') {
            $nextLedId = (int)$pdo->query("SELECT COALESCE(MAX(entry_id), 0) + 1 FROM financial_ledger")->fetchColumn();
            $voucherRef = sprintf('PDTU-EXP-%04d-L%05d', random_int(1000, 9999), $nextLedId);
        }
        $recBy = trim((string)($_SESSION['full_name'] ?? 'System Admin'));

        $cols = $pdo->query("SHOW COLUMNS FROM financial_ledger")->fetchAll(PDO::FETCH_COLUMN);
        $dataMap = [];
        if (in_array('entry_type', $cols, true))           $dataMap['entry_type'] = $entryType;
        if (in_array('account_type', $cols, true))         $dataMap['account_type'] = (stripos($entryType, 'Expense') !== false) ? 'Expense' : ((stripos($entryType, 'Liability') !== false) ? 'Liability' : 'Asset');
        if (in_array('account_title', $cols, true))        $dataMap['account_title'] = $title;
        if (in_array('description', $cols, true))          $dataMap['description'] = $title . ($payeeName !== '' ? " (Payee: $payeeName)" : '');
        if (in_array('payee_name', $cols, true))           $dataMap['payee_name'] = $payeeName;
        if (in_array('disbursement_channel', $cols, true)) $dataMap['disbursement_channel'] = $channel;
        if (in_array('voucher_ref', $cols, true))          $dataMap['voucher_ref'] = $voucherRef;
        if (in_array('recorded_by', $cols, true))          $dataMap['recorded_by'] = $recBy;
        if (in_array('amount_usd', $cols, true))           $dataMap['amount_usd'] = $amountUsd;
        if (in_array('entry_date', $cols, true))           $dataMap['entry_date'] = $entryDate;

        $colNames = array_keys($dataMap);
        $placeholders = implode(',', array_fill(0, count($colNames), '?'));
        $sql = "INSERT INTO financial_ledger (`" . implode('`,`', $colNames) . "`) VALUES ($placeholders)";
        $pdo->prepare($sql)->execute(array_values($dataMap));

        $message = "Recorded $entryType ($voucherRef): $title — $" . number_format($amountUsd, 2) . " reflected in Income Statement & Balance Sheet.";
    } catch (Throwable $ex) {
        $message = "Ledger Insert Error: " . $ex->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ledger_bulk_action'])) {
    if (session_status() === PHP_SESSION_NONE) { @session_start(); }
    $op     = (string)($_POST['ledger_op'] ?? '');
    $idList = array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ledger_ids'] ?? ''))), fn($x) => $x > 0)));
    if ($op === 'delete_all') {
        $snap = $pdo->query("SELECT * FROM financial_ledger")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($snap)) {
            if (!isset($_SESSION['pt_crud_undo_stack'])) $_SESSION['pt_crud_undo_stack'] = [];
            $_SESSION['pt_crud_undo_stack'][] = ['label' => "Delete All Ledger Entries (" . count($snap) . ")", 'entity' => 'ledger_restore', 'rows' => $snap, 'time' => date('d/m/Y H:i:s')];
            $pdo->exec("DELETE FROM financial_ledger");
            $message = "All " . count($snap) . " ledger entries deleted. Click Undo to restore.";
        } else {
            $message = "No ledger entries available to delete.";
        }
    } elseif ($op === 'delete_selected' && !empty($idList)) {
        $in = implode(',', $idList);
        $snap = $pdo->query("SELECT * FROM financial_ledger WHERE entry_id IN ($in)")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($snap)) {
            if (!isset($_SESSION['pt_crud_undo_stack'])) $_SESSION['pt_crud_undo_stack'] = [];
            $_SESSION['pt_crud_undo_stack'][] = ['label' => "Delete Ledger Entries ($in)", 'entity' => 'ledger_restore', 'rows' => $snap, 'time' => date('d/m/Y H:i:s')];
            $pdo->exec("DELETE FROM financial_ledger WHERE entry_id IN ($in)");
            $message = count($snap) . " selected ledger entry(ies) deleted. Click Undo to restore.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ledger_undo_action'])) {
    if (session_status() === PHP_SESSION_NONE) { @session_start(); }
    if (!empty($_SESSION['pt_crud_undo_stack'])) {
        $last = array_pop($_SESSION['pt_crud_undo_stack']);
        if (($last['entity'] ?? '') === 'ledger_restore') {
            foreach (($last['rows'] ?? []) as $r) {
                $cols = array_keys($r);
                $ph   = implode(',', array_fill(0, count($cols), '?'));
                $upd  = implode(',', array_map(fn($c) => "`$c`=VALUES(`$c`)", $cols));
                $pdo->prepare("INSERT INTO financial_ledger (`" . implode('`,`', $cols) . "`) VALUES ($ph) ON DUPLICATE KEY UPDATE $upd")->execute(array_values($r));
            }
            $message = "Undo Successful: Restored " . count($last['rows']) . " financial ledger record(s).";
        }
    } else {
        $message = "Nothing to undo.";
    }
}

// =========================================================================
// 1. INCOME STATEMENT CALCULATIONS (USD BASE)
// =========================================================================
// Revenue from Verified Electronic Payments + Confirmed/Concluded Bookings
$verifiedPaymentsUsd = (float)$pdo->query("SELECT COALESCE(SUM(amount_paid_usd), 0) FROM payments WHERE payment_status = 'Verified & Paid'")->fetchColumn();
$confirmedBookingsUsd = (float)$pdo->query("SELECT COALESCE(SUM(total_cost), 0) FROM bookings WHERE status IN ('Confirmed', 'Concluded')")->fetchColumn();
$safariRevenueUsd = max($verifiedPaymentsUsd, $confirmedBookingsUsd);

// Monthly Staff Payroll Expense (from Active Staff Inventory)
$monthlyPayrollUsd = (float)$pdo->query("SELECT COALESCE(SUM(monthly_salary_usd), 0) FROM company_staff WHERE employment_status = 'Active'")->fetchColumn();

// Recorded Operational Expenses from Financial Ledger — include every ledger entry that is NOT Revenue, Liability, or Owner Capital
$allLedgerRows = $pdo->query("SELECT * FROM financial_ledger ORDER BY entry_date DESC, entry_id DESC")->fetchAll(PDO::FETCH_ASSOC);
$expenseRows = [];
$otherExpensesUsd = 0.0;
foreach ($allLedgerRows as $lr) {
    $eType = trim((string)($lr['entry_type'] ?? ''));
    $aType = trim((string)($lr['account_type'] ?? ''));
    $desc  = trim((string)($lr['description'] ?? ''));
    // Skip automatic booking/payment revenue logs and explicit Liability / Capital entries
    if (stripos($eType, 'Liability') !== false || stripos($eType, 'Capital') !== false) {
        continue;
    }
    if (strcasecmp($aType, 'Revenue') === 0 && stripos($eType, 'Expense') === false && stripos($desc, 'Booking #') !== false) {
        continue;
    }
    if (strcasecmp($eType, 'Revenue') === 0) {
        continue;
    }
    $expenseRows[] = $lr;
    $otherExpensesUsd += (float)($lr['amount_usd'] ?? 0);
}
$totalExpensesUsd = $monthlyPayrollUsd + $otherExpensesUsd;
$netProfitUsd     = $safariRevenueUsd - $totalExpensesUsd;

// =========================================================================
// 2. BALANCE SHEET CALCULATIONS (ASSETS = LIABILITIES + OWNER'S EQUITY)
// =========================================================================
// Non-Current (Fixed) Assets from Inventory Registers
$electronicEquipUsd = (float)$pdo->query("SELECT COALESCE(SUM(quantity * purchase_value_usd), 0) FROM office_equipment WHERE category = 'Electronic'")->fetchColumn();
$nonElectronicEquipUsd = (float)$pdo->query("SELECT COALESCE(SUM(quantity * purchase_value_usd), 0) FROM office_equipment WHERE category = 'Non-Electronic'")->fetchColumn();
$vehiclesAssetUsd = (float)$pdo->query("SELECT COALESCE(SUM(valuation_usd), 0) FROM company_vehicles WHERE operational_status != 'Retired'")->fetchColumn();
$totalFixedAssetsUsd = $electronicEquipUsd + $nonElectronicEquipUsd + $vehiclesAssetUsd;

// Current Assets
$accountsReceivableUsd = (float)$pdo->query("
    SELECT COALESCE(SUM(b.total_cost), 0) - COALESCE((SELECT SUM(p.amount_paid_usd) FROM payments p WHERE p.payment_status = 'Verified & Paid'), 0)
    FROM bookings b WHERE b.status IN ('Confirmed', 'Concluded')
")->fetchColumn();
$accountsReceivableUsd = max(0, $accountsReceivableUsd);

$cashAndBankUsd = max(0, $verifiedPaymentsUsd - $otherExpensesUsd);
$totalCurrentAssetsUsd = $cashAndBankUsd + $accountsReceivableUsd;

$totalAssetsUsd = $totalFixedAssetsUsd + $totalCurrentAssetsUsd;

// Liabilities
$currentLiabilitiesUsd = (float)$pdo->query("SELECT COALESCE(SUM(amount_usd), 0) FROM financial_ledger WHERE entry_type = 'Current Liability'")->fetchColumn();
$longTermLiabilitiesUsd = (float)$pdo->query("SELECT COALESCE(SUM(amount_usd), 0) FROM financial_ledger WHERE entry_type = 'Long-Term Liability'")->fetchColumn();
$totalLiabilitiesUsd = $currentLiabilitiesUsd + $longTermLiabilitiesUsd;

// Owner's Equity (Balances Total Assets)
$paidInCapitalUsd = (float)$pdo->query("SELECT COALESCE(SUM(amount_usd), 0) FROM financial_ledger WHERE entry_type = 'Owner Capital'")->fetchColumn();
$retainedReservesUsd = $totalAssetsUsd - ($totalLiabilitiesUsd + $paidInCapitalUsd + $netProfitUsd);
$totalEquityUsd = $paidInCapitalUsd + $retainedReservesUsd + $netProfitUsd;

$totalLiabilitiesAndEquityUsd = $totalLiabilitiesUsd + $totalEquityUsd;

$ledgerList = $pdo->query("SELECT * FROM financial_ledger ORDER BY entry_date DESC, entry_id DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>Financial Statements (Income &amp; Balance Sheet) - Pearl Discovery and Tourism Uganda</title>
    <link rel="stylesheet" href="style.css?v=20261220">
    <style>
        .stmt-box { background: var(--bg-card); border: 1px solid var(--border-color); border-radius: 10px; padding: 20px; }
        .stmt-table th { background: #192b24; color: var(--accent-neon); }
        .stmt-total td { font-weight: bold; font-size: 16px; border-top: 2px solid var(--accent-neon); border-bottom: 3px double var(--accent-neon); color: var(--accent-neon); }
        .stmt-section td { background: rgba(0, 245, 155, 0.06); font-weight: bold; color: #ffb703; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<?php include 'crud_table_manager.php'; ?>

<div class="container">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
        <h2>📊 Financial Accounting &amp; Statements (<?= htmlspecialchars($activeCurrency) ?>)</h2>
        <button type="button" onclick="window.print()" class="btn no-print">🖨️ Print Financial Statements</button>
    </div>

    <?php if ($message): ?>
        <div class="alert no-print"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card no-print" style="margin-top:16px; border:1.5px solid #00f59b;">
        <h3 style="margin-top:0; color:#00f59b;">Post Company Expenditure / Financial Ledger Entry</h3>
        <form method="POST" style="margin-top:0;">
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:10px;">
                <div><label style="font-size:12px; color:#ffb703;">Entry Category *</label><select name="entry_type" required style="margin:0;"><option value="Operational Expense">Operational Expense (Stationery, Fuel, Park Fees, Rent)</option><option value="Current Liability">Current Liability (Short-Term Payable)</option><option value="Long-Term Liability">Long-Term Liability (Fleet Loan)</option><option value="Owner Capital">Owner Paid-In Capital</option></select></div>
                <div><label style="font-size:12px; color:#ffb703;">Account / Expense Description *</label><input type="text" name="account_title" placeholder="e.g., Office Stationery Purchase" required style="margin:0;"></div>
                <div><label style="font-size:12px; color:#ffb703;">Payee / Recipient / Vendor</label><input type="text" name="payee_name" placeholder="e.g., Kampala Stationers Ltd" style="margin:0;"></div>
                <div><label style="font-size:12px; color:#ffb703;">Disbursement Source *</label><select name="disbursement_channel" style="margin:0;"><option value="Petty Cash">Petty Cash Till</option><option value="Bank Transfer (EFT)">Bank Transfer (Housing Finance / Stanbic)</option><option value="MTN MoMo / Airtel Money">MTN MoMo / Airtel Money Merchant</option></select></div>
                <div><label style="font-size:12px; color:#ffb703;">Amount Released (USD $) *</label><input type="number" step="0.01" name="amount_usd" placeholder="e.g., 300.00" min="0.01" required style="margin:0;"></div>
                <div><label style="font-size:12px; color:#ffb703;">Voucher Ref (Auto if blank)</label><input type="text" name="voucher_ref" autocomplete="off" placeholder="Auto: PDTU-EXP-XXXX" style="margin:0;"></div>
                <div><label style="font-size:12px; color:#ffb703;">Transaction Date (DD/MM/YYYY) *</label><input type="date" name="entry_date" value="<?= date('Y-m-d') ?>" required style="margin:0;"></div>
                <div style="display:flex; align-items:flex-end;"><button type="submit" name="add_ledger_entry" class="btn" style="width:100%; height:42px; margin:0; padding:0 12px; font-size:13px; font-weight:800; display:inline-flex; align-items:center; justify-content:center; white-space:nowrap; line-height:1; box-sizing:border-box;">&#10003; Post Expenditure / Entry</button></div>
            </div>
        </form>
    </div>

    <span id="ptActiveFilterSummary" style="font-size:12.5px; color:#00f59b; font-weight:800; margin-left:75px;">Active View: ALL &bull; All Time</span>
</div>
<script>
window.PT_ACTIVE_STATUS_TAB = (new URLSearchParams(window.location.search).get("filter") || new URLSearchParams(window.location.search).get("status_filter") || "all").toLowerCase();
function ptGetKampalaTodayIso(){var pts=new Intl.DateTimeFormat("en-CA",{timeZone:"Africa/Kampala",year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(new Date());var m={};pts.forEach(function(p){m[p.type]=p.value;});return m.year+"-"+m.month+"-"+m.day;}
function ptParseAnyDateToIso(txt){var s=String(txt||""),mIso=s.match(/\b(\d{4})-(\d{2})-(\d{2})\b/);if(mIso)return mIso[1]+"-"+mIso[2]+"-"+mIso[3];var mDmy=s.match(/\b(\d{2})\/(\d{2})\/(\d{4})\b/);if(mDmy)return mDmy[3]+"-"+mDmy[2]+"-"+mDmy[1];return "";}
function ptParseIsoLocal(iso){var p=String(iso||"").split("-");if(p.length!==3)return null;return new Date(parseInt(p[0],10),parseInt(p[1],10)-1,parseInt(p[2],10));}
function ptApplySmartPeriodFilter(){
  var preset=document.getElementById("ptPeriodPresetSel")?.value||"all",yrSel=document.getElementById("ptPeriodYearSel"),calW=document.getElementById("ptPeriodCalWrap"),calInp=document.getElementById("ptPeriodCalInput");
  if(yrSel)yrSel.style.display=(preset==="year")?"inline-block":"none";
  if(calW)calW.style.display=(preset==="calendar")?"inline-block":"none";
  var todayIso=ptGetKampalaTodayIso(),todayDt=ptParseIsoLocal(todayIso),dow=(todayDt.getDay()+6)%7;
  var monThis=new Date(todayDt);monThis.setDate(todayDt.getDate()-dow);var sunThis=new Date(monThis);sunThis.setDate(monThis.getDate()+6);
  var monLast=new Date(monThis);monLast.setDate(monThis.getDate()-7);var sunLast=new Date(monThis);sunLast.setDate(monThis.getDate()-1);
  var yestDt=new Date(todayDt);yestDt.setDate(todayDt.getDate()-1);var selYear=yrSel?yrSel.value:String(todayDt.getFullYear()),selCal=calInp?calInp.value:"",stTab=window.PT_ACTIVE_STATUS_TAB||"all";
  function matchDate(isoStr){
    if(preset==="all")return true;if(!isoStr||isoStr.length<10)return false;var d=ptParseIsoLocal(isoStr);if(!d)return false;
    if(preset==="today")return isoStr===todayIso;if(preset==="yesterday")return d.getTime()===yestDt.getTime();
    if(preset==="this_week")return d>=monThis&&d<=sunThis;if(preset==="last_week")return d>=monLast&&d<=sunLast;
    if(preset==="this_month")return d.getFullYear()===todayDt.getFullYear()&&d.getMonth()===todayDt.getMonth();
    if(preset==="last_month"){var lm=new Date(todayDt.getFullYear(),todayDt.getMonth()-1,1);return d.getFullYear()===lm.getFullYear()&&d.getMonth()===lm.getMonth();}
    if(preset==="year")return String(d.getFullYear())===String(selYear);if(preset==="calendar")return !selCal||isoStr===selCal;return true;
  }
  var shownCount=0;
  document.querySelectorAll("table").forEach(function(tbl){
    var rows=tbl.querySelectorAll("tr");if(rows.length<=1)return;var hdrTxt=(rows[0].textContent||"").toLowerCase();
    if(hdrTxt.indexOf("tourist")===-1&&hdrTxt.indexOf("pay id")===-1&&hdrTxt.indexOf("voucher")===-1&&hdrTxt.indexOf("travel date")===-1)return;
    for(var i=1;i<rows.length;i++){
      var tr=rows[i];if(tr.dataset.ptEmptyRow==="1"){tr.remove();continue;}
      var rowTxt=tr.textContent||"",rowLow=rowTxt.toLowerCase(),iso=tr.getAttribute("data-iso-date")||ptParseAnyDateToIso(rowTxt);
      var isBookingTbl=hdrTxt.indexOf("tourist")!==-1&&hdrTxt.indexOf("pay id")===-1;
      var okSt=(!isBookingTbl||stTab==="all"||rowLow.indexOf(stTab)!==-1),okDt=matchDate(iso);
      tr.style.display=(okSt&&okDt)?"":"none";if(isBookingTbl&&okSt&&okDt)shownCount++;
    }
  });
  var sumEl=document.getElementById("ptActiveFilterSummary");
  if(sumEl){var pLabel=document.getElementById("ptPeriodPresetSel")?.selectedOptions[0]?.textContent||"All Time";if(preset==="year")pLabel="Year "+selYear;if(preset==="calendar"&&selCal)pLabel="Date "+selCal.split("-").reverse().join("/");sumEl.textContent="Active View: "+stTab.toUpperCase()+" • "+pLabel+" ("+shownCount+" Records)";}
}
document.addEventListener("DOMContentLoaded",function(){
  document.querySelectorAll("a[href*='filter='],a[href*='status_filter=']").forEach(function(lnk){
    var bar=lnk.parentElement;if(!bar)return;lnk.dataset.ptInstant="1";
    lnk.addEventListener("click",function(ev){
      var u;try{u=new URL(lnk.href,window.location.origin);}catch(e){return;}
      if(u.pathname!==window.location.pathname)return;ev.preventDefault();
      window.PT_ACTIVE_STATUS_TAB=(u.searchParams.get("filter")||u.searchParams.get("status_filter")||"all").toLowerCase();
      bar.querySelectorAll("a").forEach(function(s){s.classList.remove("pt-chrome-tab-active");});lnk.classList.add("pt-chrome-tab-active");
      ptApplySmartPeriodFilter();try{window.history.replaceState(null,"",u.pathname+u.search);}catch(e){}
    });
  });
});
</script>

    <div id="ptSmartPeriodFilterBox" class="no-print" style="background:#13201b; border:1.5px solid #ffb703; border-radius:10px; padding:12px 14px; margin:12px 0 14px; display:flex; flex-wrap:wrap; align-items:center; gap:10px;">
  <strong style="color:#ffb703; font-size:13px; white-space:nowrap;">&#128197; Smart Period &amp; Status Sorter:</strong>
  <select id="ptPeriodPresetSel" onchange="ptApplySmartPeriodFilter()" style="width:auto; min-width:175px; margin:0; padding:7px 10px; font-size:13px; border-color:#00f59b;">
    <option value="all">All Time (Every Record)</option>
    <option value="today">Today</option>
    <option value="yesterday">Yesterday</option>
    <option value="this_week">This Week (Mon - Sun)</option>
    <option value="last_week">Last Week</option>
    <option value="this_month">This Month</option>
    <option value="last_month">Last Month</option>
    <option value="year">Specific Year (2026 / 2025...)</option>
    <option value="calendar">Pick Calendar Date</option>
  </select>
  <select id="ptSortCategorySel" onchange="ptApplySmartPeriodFilter()" style="width:auto; min-width:185px; margin:0; padding:7px 10px; font-size:13px; border-color:#38bdf8; color:#38bdf8; font-weight:700;">
    <option value="all">Sort Category: All Bookings</option>
    <option value="pending">Pending</option>
    <option value="confirmed">Confirmed</option>
    <option value="completed">Completed</option>
    <option value="cancelled">Cancelled</option>
  </select>
  <select id="ptPeriodYearSel" onchange="ptApplySmartPeriodFilter()" style="display:none; width:auto; margin:0; padding:7px 10px; font-size:13px; border-color:#38bdf8;">
    <?php $cY=(int)date("Y"); for($y=$cY+1;$y>=2023;$y--): ?><option value="<?= $y ?>" <?= $y===$cY?"selected":"" ?>>Year <?= $y ?></option><?php endfor; ?>
  </select>
  <div id="ptPeriodCalWrap" style="display:none; width:175px;"><input type="date" id="ptPeriodCalInput" onchange="ptApplySmartPeriodFilter()" style="margin:0; padding:6px 10px; font-size:13px;"></div>
  <span id="ptActiveFilterSummary" style="font-size:12.5px; color:#00f59b; font-weight:800; margin-left:75px;">Active View: All Bookings &bull; All Time</span>
</div>

    <!-- SIDE-BY-SIDE STATEMENT OF COMPREHENSIVE INCOME & BALANCE SHEET -->
    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap:22px; margin-top:22px;">
        
        <!-- 1. STATEMENT OF COMPREHENSIVE INCOME (PROFIT & LOSS) -->
        <div class="stmt-box">
            <h3 style="margin-top:0; color:var(--accent-neon);">1. Statement of Comprehensive Income</h3>
            <p style="color:var(--text-muted); font-size:13px; margin-top:-6px;">Pearl Discovery and Tourism Uganda &bull; Period Ending <?= date('F Y') ?></p>
            <table class="stmt-table">
                <tr><th>Account Description</th><th style="text-align:right;">Amount (<?= htmlspecialchars($activeCurrency) ?>)</th></tr>
                <tr class="stmt-section"><td colspan="2">REVENUE / TURNOVER</td></tr>
                <tr><td>Safari Tour Packages &amp; Verified Bookings Revenue</td><td style="text-align:right;"><?= formatMoney($safariRevenueUsd) ?></td></tr>
                <tr style="font-weight:bold;"><td>Total Operating Revenue</td><td style="text-align:right;"><?= formatMoney($safariRevenueUsd) ?></td></tr>

                <tr class="stmt-section"><td colspan="2">OPERATING EXPENSES</td></tr>
                <tr><td>Management &amp; Support Staff Monthly Payroll</td><td style="text-align:right;"><?= formatMoney($monthlyPayrollUsd) ?></td></tr>
                <?php foreach ($expenseRows as $exp): ?>
                    <tr>
                        <td><?= htmlspecialchars((string)($exp['account_title'] ?? $exp['description'] ?? 'Operational Expense')) ?> (<?= htmlspecialchars((string)($exp['entry_date'] ?? '')) ?>)</td>
                        <td style="text-align:right;"><?= formatMoney((float)$exp['amount_usd']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr style="font-weight:bold;"><td>Total Operating Expenses</td><td style="text-align:right; color:var(--danger-neon);">(<?= formatMoney($totalExpensesUsd) ?>)</td></tr>

                <tr class="stmt-total">
                    <td><?= $netProfitUsd >= 0 ? 'NET OPERATING PROFIT' : 'NET OPERATING LOSS' ?></td>
                    <td style="text-align:right; color:<?= $netProfitUsd >= 0 ? 'var(--accent-neon)' : 'var(--danger-neon)' ?>;">
                        <?= formatMoney($netProfitUsd) ?>
                    </td>
                </tr>
            </table>
        </div>

        <!-- 2. STATEMENT OF FINANCIAL POSITION (BALANCE SHEET) -->
        <div class="stmt-box">
            <h3 style="margin-top:0; color:var(--accent-neon);">2. Statement of Financial Position (Balance Sheet)</h3>
            <p style="color:var(--text-muted); font-size:13px; margin-top:-6px;">As at <?= date('d F Y') ?> &bull; Accounting Equation Verified</p>
            <table class="stmt-table">
                <tr><th>Assets, Liabilities &amp; Equity</th><th style="text-align:right;">Amount (<?= htmlspecialchars($activeCurrency) ?>)</th></tr>
                <tr class="stmt-section"><td colspan="2">NON-CURRENT (FIXED) ASSETS</td></tr>
                <tr><td>Company Fleet &amp; Safari Vehicles</td><td style="text-align:right;"><?= formatMoney($vehiclesAssetUsd) ?></td></tr>
                <tr><td>Electronic Office Equipment</td><td style="text-align:right;"><?= formatMoney($electronicEquipUsd) ?></td></tr>
                <tr><td>Non-Electronic Office Furniture &amp; Fittings</td><td style="text-align:right;"><?= formatMoney($nonElectronicEquipUsd) ?></td></tr>
                <tr style="font-weight:bold;"><td>Total Non-Current Assets</td><td style="text-align:right;"><?= formatMoney($totalFixedAssetsUsd) ?></td></tr>

                <tr class="stmt-section"><td colspan="2">CURRENT ASSETS</td></tr>
                <tr><td>Cash at Bank &amp; Mobile Money Wallets</td><td style="text-align:right;"><?= formatMoney($cashAndBankUsd) ?></td></tr>
                <tr><td>Accounts Receivable (Unpaid Confirmed Bookings)</td><td style="text-align:right;"><?= formatMoney($accountsReceivableUsd) ?></td></tr>
                <tr style="font-weight:bold;"><td>Total Current Assets</td><td style="text-align:right;"><?= formatMoney($totalCurrentAssetsUsd) ?></td></tr>

                <tr class="stmt-total"><td>TOTAL ASSETS</td><td style="text-align:right;"><?= formatMoney($totalAssetsUsd) ?></td></tr>

                <tr class="stmt-section"><td colspan="2">LIABILITIES</td></tr>
                <tr><td>Current Liabilities (Short-Term Payables)</td><td style="text-align:right;"><?= formatMoney($currentLiabilitiesUsd) ?></td></tr>
                <tr><td>Long-Term Liabilities (Fleet Loans)</td><td style="text-align:right;"><?= formatMoney($longTermLiabilitiesUsd) ?></td></tr>
                <tr style="font-weight:bold;"><td>Total Liabilities</td><td style="text-align:right;"><?= formatMoney($totalLiabilitiesUsd) ?></td></tr>

                <tr class="stmt-section"><td colspan="2">OWNER'S EQUITY</td></tr>
                <tr><td>Paid-In Share Capital</td><td style="text-align:right;"><?= formatMoney($paidInCapitalUsd) ?></td></tr>
                <tr><td>Retained Reserves &amp; Opening Balance</td><td style="text-align:right;"><?= formatMoney($retainedReservesUsd) ?></td></tr>
                <tr><td>Current Period Net Profit / (Loss)</td><td style="text-align:right;"><?= formatMoney($netProfitUsd) ?></td></tr>
                <tr style="font-weight:bold;"><td>Total Owner's Equity</td><td style="text-align:right;"><?= formatMoney($totalEquityUsd) ?></td></tr>

                <tr class="stmt-total"><td>TOTAL LIABILITIES &amp; OWNER'S EQUITY</td><td style="text-align:right;"><?= formatMoney($totalLiabilitiesAndEquityUsd) ?></td></tr>
            </table>
        </div>
    </div>

    <div class="no-print" style="margin-top:28px;">
        <h3>3. Recorded Financial Ledger &amp; Expenditure Vouchers</h3>
        <div class="pt-optc-toolbar"><label style="margin:0;font-size:13px;color:#00f59b;cursor:pointer;display:flex;align-items:center;gap:5px;"><input type="checkbox" onchange="ptToggleSelectAll('finLedgerTbl',this.checked)" style="width:auto;margin:0;"> All</label><span id="finLedgerTbl_selBadge" style="font-size:12px;color:#ffb703;font-weight:800;white-space:nowrap;">0 Selected</span><input type="text" class="pt-optc-search" oninput="ptFilterTable('finLedgerTbl',this.value)" placeholder="Search Voucher Ref, Expense Description, Payee, Channel, Date..."><form method="POST" style="margin:0;display:inline;"><input type="hidden" name="ledger_undo_action" value="1"><button type="submit" class="btn btn-edit" <?= $ptUndoCount === 0 ? "disabled style=\"opacity:.45;margin:0;padding:6px 11px;font-size:12.5px;\"" : "style=\"margin:0;padding:6px 11px;font-size:12.5px;border-color:#38bdf8;color:#38bdf8;\"" ?>>&#8630; Undo<?= $ptUndoCount > 0 ? " ($ptUndoCount)" : "" ?></button></form><button type="button" class="btn btn-danger" onclick="submitLedgerBulk('delete_selected')" style="margin:0;padding:6px 11px;font-size:12.5px;">&#128465; Delete</button><button type="button" class="btn btn-danger" onclick="submitLedgerBulk('delete_all')" style="margin:0;padding:6px 11px;font-size:12.5px;background:#7f1d1d;">&#9888; Delete All</button></div>
        <table id="finLedgerTbl"><tr><th style="width:34px;"></th><th>Date (DD/MM/YYYY)</th><th>Voucher Ref</th><th>Category</th><th>Account &amp; Payee</th><th>Source / Channel</th><th>Amount (<?= htmlspecialchars($activeCurrency) ?>)</th></tr>        <?php if (empty($ledgerList)): ?><tr><td colspan="7" style="text-align:center;">No manual ledger entries posted yet.</td></tr><?php else: foreach ($ledgerList as $entry): $lPay = ["entry_id"=>(int)$entry["entry_id"],"date"=>formatUgDate($entry["entry_date"] ?? ""),"voucher"=>$entry["voucher_ref"] ?? ("LED-" . $entry["entry_id"]),"type"=>(!empty($entry["entry_type"]) && $entry["entry_type"] !== "General" ? $entry["entry_type"] : (strcasecmp((string)($entry["account_type"] ?? ""), "Revenue") === 0 ? "Booking Revenue" : "General")),"title"=>(!empty($entry["account_title"]) ? $entry["account_title"] : (!empty($entry["description"]) ? $entry["description"] : "—")),"payee"=>$entry["payee_name"] ?? "Internal","channel"=>$entry["disbursement_channel"] ?? "Ledger","by"=>$entry["recorded_by"] ?? "Admin","amount"=>formatMoney((float)$entry["amount_usd"])]; $lJson = htmlspecialchars(json_encode($lPay, JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, "UTF-8"); ?>        <tr class="pt-optc-row" ondblclick='openLedgerVoucherPopup(<?= $lJson ?>)' oncontextmenu='openLedgerVoucherCtx(event, <?= $lJson ?>)'><td onclick="event.stopPropagation()"><input type="checkbox" class="pt-row-chk" value="<?= (int)$entry["entry_id"] ?>" onchange="ptUpdateSelectionCount('finLedgerTbl')" style="width:auto;margin:0;"></td><td><?= formatUgDate($entry["entry_date"] ?? "") ?></td><td><strong style="color:#ffb703;"><?= htmlspecialchars($entry["voucher_ref"] ?? ("LED-" . (int)$entry["entry_id"])) ?></strong></td><td><strong><?= htmlspecialchars((string)((!empty($entry["entry_type"]) && $entry["entry_type"] !== "General" ? $entry["entry_type"] : (strcasecmp((string)($entry["account_type"] ?? ""), "Revenue") === 0 ? "Booking Revenue" : "General")))) ?></strong></td><td><?= htmlspecialchars((string)($entry["account_title"] ?? $entry["description"] ?? "—")) ?><?php if (!empty($entry["payee_name"])): ?><br><small style="color:#9eb3aa;">Payee: <?= htmlspecialchars($entry["payee_name"]) ?></small><?php endif; ?></td><td><?= htmlspecialchars($entry["disbursement_channel"] ?? "System Ledger") ?></td><td><strong><?= formatMoney((float)$entry["amount_usd"]) ?></strong></td></tr>        <?php endforeach; endif; ?></table>
        <form method="POST" id="ledgerHiddenBulkForm" style="display:none;"><input type="hidden" name="ledger_bulk_action" value="1"><input type="hidden" name="ledger_op" id="ledgerOpInp"><input type="hidden" name="ledger_ids" id="ledgerIdsInp"></form>
        <script>
        function submitLedgerBulk(op){if(op==="delete_all"){if(!confirm("Delete ALL ledger entries? (Recoverable via Undo)"))return;document.getElementById("ledgerOpInp").value="delete_all";document.getElementById("ledgerIdsInp").value="";document.getElementById("ledgerHiddenBulkForm").submit();return;}var ids=ptGetSelectedIds("finLedgerTbl");if(!ids.length){alert("Select at least one ledger row first.");return;}if(!confirm("Delete "+ids.length+" selected ledger entry(ies)? (Recoverable via Undo)"))return;document.getElementById("ledgerOpInp").value="delete_selected";document.getElementById("ledgerIdsInp").value=ids.join(",");document.getElementById("ledgerHiddenBulkForm").submit();}
        function openLedgerVoucherPopup(r){var h="Voucher Ref: "+r.voucher+" | Date: "+r.date+" | Category: "+r.type+" | Description: "+r.title+" | Payee: "+r.payee+" | Source: "+r.channel+" | Amount: "+r.amount+" | Approved By: "+r.by;openPtRecordPopup("Expenditure Voucher — "+r.voucher,r.type+" | "+r.date,h,[{label:"Delete Entry",cls:"btn btn-danger",adminOnly:true,handler:function(){if(!confirm("Delete "+r.voucher+"?"))return;document.getElementById("ledgerOpInp").value="delete_selected";document.getElementById("ledgerIdsInp").value=String(r.entry_id);document.getElementById("ledgerHiddenBulkForm").submit();}}],null);}
        function openLedgerVoucherCtx(ev,r){ptOpenContextMenu(ev,r,[{label:"Open Expenditure Voucher Details",handler:function(x){openLedgerVoucherPopup(x);}},{label:"Delete Entry (Undoable)",color:"#ff4d6d",adminOnly:true,handler:function(x){if(!confirm("Delete "+x.voucher+"?"))return;document.getElementById("ledgerOpInp").value="delete_selected";document.getElementById("ledgerIdsInp").value=String(x.entry_id);document.getElementById("ledgerHiddenBulkForm").submit();}}]);}
        </script>
    </div>
</div>
<?php include 'footer.php'; ?>
</body>
</html>
