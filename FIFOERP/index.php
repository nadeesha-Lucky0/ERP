<?php
require_once __DIR__ . '/app/config/config.php';

use App\Core\Auth;
use App\Helpers\Icon;

// Require authentication
Auth::requireLogin();
$currentUser = Auth::user();
if (($currentUser['role_name'] ?? '') === 'code_admin') {
  header('Location: admin/index.php');
  exit;
}
$isSuperAdmin = ($currentUser['role_name'] ?? '') === 'super_admin';
$isAdmin = $isSuperAdmin;

// =========================================================================
// MONTHLY CUMULATIVE TRANSACTION DATA (HOME REPORT & CHART)
// =========================================================================
$chartYear = (int) date('Y');
$monthNames = [
  1 => 'January',
  2 => 'February',
  3 => 'March',
  4 => 'April',
  5 => 'May',
  6 => 'June',
  7 => 'July',
  8 => 'August',
  9 => 'September',
  10 => 'October',
  11 => 'November',
  12 => 'December'
];
$monthColors = [
  1 => '#e8a238', // Golden yellow
  2 => '#1e40af', // Royal blue
  3 => '#a65b32', // Brownish red
  4 => '#3d85c6', // Sky blue
  5 => '#ffe599', // Pale yellow
  6 => '#1b2a4a', // Midnight navy
  7 => '#c5cad1', // Silver gray
  8 => '#1e5a8a', // Deep navy
  9 => '#c04a26', // Rust red
  10 => '#42a5f5', // Bright blue
  11 => '#4a86e8', // Light blue
  12 => '#10b981'  // Emerald green
];

// Real monthly transaction totals from database (0.00 when no transactions exist)
$benchmarkReceipts = [];
$benchmarkIssues = [];
try {
  $chartDb = \App\Config\Database::getConnection();
  $chartLocId = (int)($currentUser['location_id'] ?? 1);
  $stRxChart = $chartDb->prepare("SELECT MONTH(doc_date) AS m, COALESCE(SUM(invoice_total), 0) AS total FROM unposted_documents WHERE doc_type = 'receipt' AND status = 'Posted' AND YEAR(doc_date) = :yr AND location_id = :loc GROUP BY MONTH(doc_date)");
  $stRxChart->execute([':yr' => $chartYear, ':loc' => $chartLocId]);
  foreach ($stRxChart->fetchAll() as $row) {
    $benchmarkReceipts[(int)$row['m']] = (float)$row['total'];
  }
  $stIssChart = $chartDb->prepare("SELECT MONTH(doc_date) AS m, COALESCE(SUM(invoice_total), 0) AS total FROM unposted_documents WHERE doc_type = 'issue' AND status = 'Posted' AND YEAR(doc_date) = :yr AND location_id = :loc GROUP BY MONTH(doc_date)");
  $stIssChart->execute([':yr' => $chartYear, ':loc' => $chartLocId]);
  foreach ($stIssChart->fetchAll() as $row) {
    $benchmarkIssues[(int)$row['m']] = (float)$row['total'];
  }
} catch (\Throwable $e) {
}

$monthlyTransactionData = [];
$cumBalance = 0;
for ($m = 1; $m <= 11; $m++) {
  $rx = $benchmarkReceipts[$m] ?? 0.0;
  $iss = $benchmarkIssues[$m] ?? 0.0;
  $variance = $rx - $iss;
  $cumBalance += $variance;
  $monthlyTransactionData[$m] = [
    'month_index' => $m,
    'label' => $m . '-' . $chartYear,
    'month_name' => $monthNames[$m],
    'receipts' => $rx,
    'issues' => $iss,
    'variance' => $variance,
    'cumulative' => $cumBalance,
    'color' => $monthColors[$m] ?? '#64748b'
  ];
}

// =========================================================================
// ADMIN DATA MODELS INITIALIZATION
// =========================================================================
$isSuperAdmin = ($currentUser['role_name'] ?? '') === 'super_admin';
$isAdmin = $isSuperAdmin;
$locModel = new \App\Models\Location();
$deptModel = new \App\Models\Department();
$roleModel = new \App\Models\Role();
$userModel = new \App\Models\User();
$permModel = new \App\Models\Permission();

$locations = $locModel->getAll();
$departments = $deptModel->getAll();
$allRoles = $roleModel->all();
$allUsers = $userModel->getAll();
$permissionCategories = \App\Models\Permission::getAvailablePermissions();
$permissionsMatrix = $permModel->getMatrix();
$userPermissionsMatrix = $permModel->getUserMatrix();

// Group active operational users by Station / Location for Permissions Matrix
$rawMatrixUsers = array_values(array_filter($allUsers, fn($u) => $u['role_name'] !== 'super_admin' && (int) $u['role_id'] !== 1));
$locMapById = [];
$locMapByCode = [];
foreach ($locations as $loc) {
  $locMapById[(int) $loc['id']] = $loc;
  if (!empty($loc['code'])) {
    $locMapByCode[strtoupper(trim($loc['code']))] = $loc;
  }
}

$groupedUsersByStation = [];
foreach ($rawMatrixUsers as $u) {
  $stName = '';
  if (!empty($u['location_id']) && isset($locMapById[(int) $u['location_id']])) {
    $l = $locMapById[(int) $u['location_id']];
    $stName = $l['name'] . (!empty($l['code']) ? ' (' . $l['code'] . ')' : '');
  }
  if (empty($stName) && !empty($u['department'])) {
    $stName = $u['department'];
  }
  if (empty($stName)) {
    $stName = 'General / Headquarters';
  }
  if (!isset($groupedUsersByStation[$stName])) {
    $groupedUsersByStation[$stName] = [];
  }
  $groupedUsersByStation[$stName][] = $u;
}

// Include Header
require_once __DIR__ . '/views/layouts/header.php';
?>

<div class="desk-layout">
  <!-- Left Sidebar -->
  <?php require_once __DIR__ . '/views/layouts/sidebar.php'; ?>

  <!-- Main Desk Content -->
  <main class="desk-content">

    <?php if (!$isAdmin): ?>
      <!-- ============================================================
         PANE 1: Home Dashboard Workspace (Operational Power Stations Only)
         ============================================================ -->
      <div id="tab-dashboard" class="tab-pane">
        <div class="workspace-header" style="margin-bottom: 16px;">
          <div class="workspace-title-box">
            <h1>Home Desk</h1>
            <div class="workspace-subtitle">Cumulative Transaction Values &amp; Financial Ledger Overview</div>
          </div>
        </div>

        <!-- ============================================================
           MAIN CUMULATIVE TRANSACTION VALUES CHART (MATCHING SCREENSHOT)
           ============================================================ -->
        <div class="chart-card">
          <div class="chart-card-header">
            <h2 class="chart-italic-title">
              Below Chart Displays the Cumulative Transaction Values for Each Month on the Current Year
            </h2>
            <div class="chart-sub-meta">
              Financial Year <?= $chartYear ?> &bull; Electricity Generation Lanka (Pvt) Ltd Operational Ledger &bull;
              Victoria Hydro Power Station (831)
            </div>
          </div>

          <div class="chart-layout-grid">
            <!-- Interactive SVG Bar Chart -->
            <div class="chart-svg-container" id="svgChartWrapper">
              <div id="chartTooltip" class="chart-tooltip"></div>
              <svg viewBox="0 0 740 380" width="100%" height="380"
                style="overflow: visible; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
                <!-- Grid lines -->
                <g class="chart-grid" stroke="#d1d5db" stroke-dasharray="2,3" stroke-width="0.8">
                  <line x1="120" y1="40" x2="680" y2="40" />
                  <line x1="120" y1="105" x2="680" y2="105" />
                  <line x1="120" y1="170" x2="680" y2="170" />
                  <line x1="120" y1="235" x2="680" y2="235" />
                  <line x1="120" y1="300" x2="680" y2="300" stroke="#475569" stroke-dasharray="0" stroke-width="1.5" />
                </g>
                <line x1="120" y1="35" x2="120" y2="305" stroke="#475569" stroke-width="1.5" />

                <!-- Y-Axis Ticks & Labels -->
                <g font-size="12" fill="#1e293b" text-anchor="end" font-weight="500">
                  <text x="112" y="44">$20,000,000.00</text>
                  <line x1="115" y1="40" x2="120" y2="40" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="109">$15,000,000.00</text>
                  <line x1="115" y1="105" x2="120" y2="105" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="174">$10,000,000.00</text>
                  <line x1="115" y1="170" x2="120" y2="170" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="239">$5,000,000.00</text>
                  <line x1="115" y1="235" x2="120" y2="235" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="304">$0.00</text>
                  <line x1="115" y1="300" x2="120" y2="300" stroke="#475569" stroke-width="1.5" />
                </g>

                <!-- Y-Axis Title -->
                <text transform="rotate(-90)" x="-170" y="20" font-size="12" font-weight="600" fill="#334155"
                  text-anchor="middle">
                  Transaction Value in LKR
                </text>

                <!-- Cluster 1: Receipts Bars -->
                <g id="receiptsBarsGroup">
                  <?php
                  $barWidth = 14;
                  $barGap = 3;
                  $step = $barWidth + $barGap;
                  $numBars = count($monthlyTransactionData);
                  $groupWidth = ($numBars * $step) - $barGap;
                  $receiptsBaseX = 282 - ($groupWidth / 2);
                  $maxVal = 20000000.00;
                  $chartHeightPixels = 260;

                  $posIdx = 0;
                  foreach ($monthlyTransactionData as $m):
                    $val = $m['receipts'];
                    $barHeight = ($val / $maxVal) * $chartHeightPixels;
                    if ($barHeight < 2 && $val > 0)
                      $barHeight = 2;
                    $xPos = $receiptsBaseX + ($posIdx * $step);
                    $yPos = 300 - $barHeight;
                    $posIdx++;
                    ?>
                    <rect x="<?= round($xPos, 1) ?>" y="<?= round($yPos, 1) ?>" width="<?= $barWidth ?>"
                      height="<?= round($barHeight, 1) ?>" fill="<?= $m['color'] ?>" class="chart-bar-rect"
                      data-category="Receipts" data-month="<?= htmlspecialchars($m['label']) ?>"
                      data-month-name="<?= htmlspecialchars($m['month_name']) ?>" data-val="<?= number_format($val, 2) ?>"
                      style="cursor: pointer; transition: opacity 0.15s ease;">
                      <title>Receipts (<?= $m['label'] ?>): Rs. <?= number_format($val, 2) ?></title>
                    </rect>
                  <?php endforeach; ?>
                </g>

                <!-- Cluster 2: Issues Bars -->
                <g id="issuesBarsGroup">
                  <?php
                  $issuesBaseX = 502 - ($groupWidth / 2);
                  $posIdx = 0;
                  foreach ($monthlyTransactionData as $m):
                    $val = $m['issues'];
                    $barHeight = ($val / $maxVal) * $chartHeightPixels;
                    if ($barHeight < 2 && $val > 0)
                      $barHeight = 2;
                    $xPos = $issuesBaseX + ($posIdx * $step);
                    $yPos = 300 - $barHeight;
                    $posIdx++;
                    ?>
                    <rect x="<?= round($xPos, 1) ?>" y="<?= round($yPos, 1) ?>" width="<?= $barWidth ?>"
                      height="<?= round($barHeight, 1) ?>" fill="<?= $m['color'] ?>" class="chart-bar-rect"
                      data-category="Issues" data-month="<?= htmlspecialchars($m['label']) ?>"
                      data-month-name="<?= htmlspecialchars($m['month_name']) ?>" data-val="<?= number_format($val, 2) ?>"
                      style="cursor: pointer; transition: opacity 0.15s ease;">
                      <title>Issues (<?= $m['label'] ?>): Rs. <?= number_format($val, 2) ?></title>
                    </rect>
                  <?php endforeach; ?>
                </g>

                <!-- X-Axis Major Labels -->
                <text x="282" y="324" font-size="14" font-weight="600" fill="#1e293b" text-anchor="middle">
                  Receipts
                </text>
                <text x="502" y="324" font-size="14" font-weight="600" fill="#1e293b" text-anchor="middle">
                  Issues
                </text>
                <text x="392" y="354" font-size="13" font-weight="600" fill="#334155" text-anchor="middle">
                  Transaction Type
                </text>
              </svg>
            </div>

            <!-- Color-Coded Right Legend (11-2026 to 1-2026) -->
            <div class="chart-legend-box">
              <?php
              $reversedMonths = array_reverse($monthlyTransactionData);
              foreach ($reversedMonths as $rm):
                ?>
                <div class="legend-item" title="<?= htmlspecialchars($rm['month_name']) ?> <?= $chartYear ?>">
                  <span class="legend-color-box" style="background-color: <?= $rm['color'] ?>;"></span>
                  <span><?= htmlspecialchars($rm['label']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- ============================================================
             REAL FINANCIAL REPORT BREAKDOWN TABLE
             ============================================================ -->
          <div style="margin-top: 28px; border-top: 1px solid #e2e8f0; padding-top: 20px;">
            <div
              style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
              <div>
                <div
                  style="font-weight: 700; font-size: 15px; color: var(--text-dark); display: flex; align-items: center; gap: 8px;">
                  <?= Icon::get('file-text', 16) ?>
                  <span>Monthly Cumulative Transaction Values Ledger</span>
                </div>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                  Audited Inward Receipts (GRN), Outward Issues (FIFO) and Net Stock Movement for Financial Year
                  <?= $chartYear ?>
                </div>
              </div>
              <div style="display: flex; gap: 8px;">
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="window.print()">
                  <?= Icon::get('printer', 13) ?> Print Report
                </button>
              </div>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Period (Month)</th>
                    <th style="text-align: right;">GRN Receipts (LKR)</th>
                    <th style="text-align: right;">Material Issues (LKR)</th>
                    <th style="text-align: right;">Net Monthly Variance (LKR)</th>
                    <th style="text-align: right;">Cumulative Stock Retention (LKR)</th>
                    <th style="text-align: center;">Audit Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $totRx = 0;
                  $totIss = 0;
                  foreach ($monthlyTransactionData as $m):
                    $totRx += $m['receipts'];
                    $totIss += $m['issues'];
                    ?>
                    <tr>
                      <td>
                        <span class="legend-color-box"
                          style="display: inline-block; vertical-align: middle; margin-right: 6px; width: 10px; height: 10px; background-color: <?= $m['color'] ?>;"></span>
                        <strong><?= htmlspecialchars($m['month_name']) ?>     <?= $chartYear ?></strong>
                        (<?= htmlspecialchars($m['label']) ?>)
                      </td>
                      <td style="text-align: right; color: #0d9488; font-weight: 600;">Rs.
                        <?= number_format($m['receipts'], 2) ?></td>
                      <td style="text-align: right; color: #e11d48; font-weight: 600;">Rs.
                        <?= number_format($m['issues'], 2) ?></td>
                      <td
                        style="text-align: right; font-weight: 600; color: <?= ($m['variance'] >= 0) ? '#0284c7' : '#d97706' ?>;">
                        Rs. <?= number_format($m['variance'], 2) ?>
                      </td>
                      <td style="text-align: right; font-weight: 700; color: #0f172a;">Rs.
                        <?= number_format($m['cumulative'], 2) ?></td>
                      <td style="text-align: center;">
                        <?php if ($m['month_index'] <= 10): ?>
                          <span class="badge badge-success" style="font-size: 11px;">Audit Closed</span>
                        <?php else: ?>
                          <span class="badge badge-warning" style="font-size: 11px;">Current Period</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
                <tfoot>
                  <tr style="background: #f8fafc; font-weight: 700; border-top: 2px solid #cbd5e1;">
                    <td>Year-to-Date (YTD) Total</td>
                    <td style="text-align: right; color: #0d9488;">Rs. <?= number_format($totRx, 2) ?></td>
                    <td style="text-align: right; color: #e11d48;">Rs. <?= number_format($totIss, 2) ?></td>
                    <td style="text-align: right; color: #0284c7;">Rs. <?= number_format($totRx - $totIss, 2) ?></td>
                    <td style="text-align: right; color: #0f172a;">Rs. <?= number_format($totRx - $totIss, 2) ?></td>
                    <td style="text-align: center;"><span class="badge badge-info"
                        style="font-size: 11px;">Verified</span></td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>
      </div>

      <!-- ============================================================
         PANE: Quantity On Hand (QOH) - Batch Wise & Material Wise
         ============================================================ -->
      <div id="tab-qoh" class="tab-pane" style="display: none;">
        <div class="workspace-header">
          <div class="workspace-title-box">
            <h1>Quantity On Hand (QOH)</h1>
            <div class="workspace-subtitle">Store Batch-wise &amp; Material-wise Physical Stock Balance Reports</div>
          </div>
          <div class="header-action-btns">
            <button class="desk-btn desk-btn-default" onclick="Desk.refreshCurrentQoh()">
              <?= Icon::get('refresh', 13) ?> Refresh
            </button>
          </div>
        </div>

        <!-- Sub-tabs Strip (Fixed, Clean Wrap, Zero Side Scroll) -->
        <div class="desk-card"
          style="padding: 10px 14px; margin-bottom: 20px; border-radius: 8px; background: #ffffff; border: 1px solid #e2e8f0;">
          <div id="qohPills" class="pv-pills-wrap">
            <button type="button" class="pv-pill-btn active" data-qoh-btn="qoh-sub-batch"
              onclick="Desk.switchQohSubTab('qoh-sub-batch')">
              <?= Icon::get('package', 12) ?> Batch wise report
            </button>
            <button type="button" class="pv-pill-btn" data-qoh-btn="qoh-sub-material"
              onclick="Desk.switchQohSubTab('qoh-sub-material')">
              <?= Icon::get('layers', 12) ?> Material wise report
            </button>
          </div>
        </div>

        <!-- SUB-PANE 1: BATCH WISE REPORT -->
        <div id="qoh-sub-batch" class="qoh-sub-pane active">
          <div class="desk-card">
            <div class="desk-card-header">
              <div class="desk-card-title">Batch-wise Quantity On Hand &amp; Valuations</div>
              <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openModal('modalNewGrn')">
                <?= Icon::get('plus', 13) ?> Receive New Batch (GRN)
              </button>
            </div>
            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Batch Number</th>
                    <th>SKU</th>
                    <th>Material Description</th>
                    <th>Remaining / Initial Qty</th>
                    <th>Unit Cost</th>
                    <th>Total Valuation</th>
                    <th>Storage Bin</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody id="batchesTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 2: MATERIAL WISE REPORT -->
        <div id="qoh-sub-material" class="qoh-sub-pane" style="display: none;">
          <div class="desk-card">
            <div class="desk-card-header">
              <div class="desk-card-title">Material-wise Consolidated Balance Grouped by SKU</div>
            </div>
            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>SKU</th>
                    <th>Material Description</th>
                    <th>Category</th>
                    <th>Physical On-Hand</th>
                    <th>Pending Reserved</th>
                    <th>Available to Issue</th>
                    <th>Avg Unit Cost</th>
                    <th>Total Valuation</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody id="qohMaterialTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <!-- ============================================================
         PANE 3A: Receipts (GRN) Management
         ============================================================ -->
    <div id="tab-receipts" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Receipts (GRN) Management</h1>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadReceipts()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>



      <!-- In-Body Receipts Entry Form (Modern Frappe/ERPNext Desk Design System) -->
      <style>
        .grn-card {
          margin-bottom: 24px;
          padding: 24px 28px;
          border: 1px solid var(--border);
          border-radius: var(--radius-md);
          background: #ffffff;
          box-shadow: var(--shadow-sm);
        }

        .grn-field-label {
          display: block;
          font-size: 12.5px;
          font-weight: 600;
          color: #475569;
          margin-bottom: 6px;
        }

        .grn-input {
          height: 36px;
          padding: 0 12px;
          font-size: 13px;
          color: var(--text-main);
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          background: #ffffff;
          outline: none;
          box-sizing: border-box;
          transition: border-color 0.15s, box-shadow 0.15s;
          width: 100%;
        }

        .grn-input:focus {
          border-color: var(--primary);
          box-shadow: 0 0 0 3px var(--primary-focus);
        }

        .grn-input[readonly] {
          background: #f8fafc;
          color: #64748b;
          border-color: #e2e8f0;
          cursor: not-allowed;
        }

        .grn-checkbox-label {
          display: inline-flex;
          align-items: center;
          gap: 7px;
          font-size: 12.5px;
          font-weight: 600;
          color: #475569;
          cursor: pointer;
          user-select: none;
        }

        .grn-checkbox-label input[type="checkbox"] {
          width: 16px;
          height: 16px;
          accent-color: var(--primary);
          cursor: pointer;
        }

        .grn-accordion-card {
          margin-bottom: 14px;
          border: 1px solid var(--border);
          border-radius: 8px;
          overflow: hidden;
          background: #ffffff;
          box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        }

        .grn-accordion-header {
          background: #f8fafc;
          color: var(--text-main);
          padding: 11px 16px;
          font-weight: 600;
          font-size: 13px;
          display: flex;
          justify-content: space-between;
          align-items: center;
          cursor: pointer;
          user-select: none;
          transition: background 0.15s;
        }

        .grn-accordion-header:hover {
          background: #f1f5f9;
        }

        .grn-toggle-icon {
          display: inline-flex;
          align-items: center;
          justify-content: center;
          width: 22px;
          height: 22px;
          border-radius: 4px;
          background: #e2e8f0;
          color: #475569;
          font-size: 12px;
          font-weight: 700;
        }

        .grn-accordion-body {
          padding: 16px 20px;
          background: #ffffff;
          border-top: 1px solid var(--border);
        }
      </style>

      <!-- In-Body Real Frappe / ERPNext Stock Entry Form (Replaces legacy card) -->
      <div id="bodyGrnEntryCard" class="frappe-form-page" style="display: none; margin-bottom: 24px;">
        <form id="formStockEntry_grn" onsubmit="event.preventDefault(); Desk.submitStockEntryForm('grn');">

          <!-- TOP BREADCRUMB & HEADER BAR -->
          <div class="frappe-top-bar">
            <div class="frappe-breadcrumbs">
              <span style="font-size: 15px; color: #6c7680; margin-right: 4px;">&#8962;</span>
              <span>/</span>
              <a href="javascript:void(0)" onclick="Desk.setTab('stock')">Stock</a>
              <span>/</span>
              <a href="javascript:void(0)" onclick="Desk.setTab('receipts')">Stock Entry</a>
              <span>/</span>
              <span class="current-doc" id="grnDocTitle">New Stock Entry</span>
            </div>
          </div>

          <!-- TABS -->
          <div class="frappe-tabs">
            <button type="button" class="frappe-tab-btn active" id="tabBtn-grn-details"
              onclick="Desk.switchStockEntryTab('grn', 'details')">Details</button>
          </div>

          <!-- TAB CONTENT: DETAILS -->
          <div id="tabContent-grn-details" class="frappe-tab-content">

            <input type="hidden" name="series" id="grnSeries" value="GRN-.YYYY.-">
            <input type="hidden" name="stock_entry_type" id="grnStockEntryType" value="Material Receipt">

            <!-- Document Profile, Receipt From, Warehouse, Delivery Date & Acc Date -->
            <div
              style="background: #ffffff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 14px 18px; margin-bottom: 18px;">
              <div style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 12px;">
                GRN Header Details
              </div>
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 14px;">
                <div>
                  <label class="frappe-label">1. Document Profile <span style="color: #e02424;">*</span></label>
                  <select id="grnDocTypeSelect" class="frappe-control frappe-select" style="font-weight: 600;"
                    onchange="if(this.value) Desk.createDocType('grn', this.value); else Desk.setSelectedCreateDoc('grn', '');">
                    <option value="">-- Select Document Profile --</option>
                    <option value="GRN">GRN</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label">2. Receipt From</label>
                  <select id="grnGetItemsSelect" class="frappe-control frappe-select" style="font-weight: 600;"
                    onchange="Desk.onGrnGetItemsSelectChange(this.value)">
                    <option value="">-- Select Receipt From --</option>
                    <option value="Purchase Order">Purchase Order</option>
                    <option value="Cost Center">Cost Center</option>
                    <option value="Section">Section</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label">3. Warehouse <span style="color: #e02424;">*</span></label>
                  <div id="grnWhSection" style="display: block;">
                    <div id="grnSourceWhGroup" style="display: none;">
                      <select name="default_source_warehouse" id="grnDefSourceWh" class="frappe-control frappe-select"
                        onchange="Desk.applyDefaultWarehouse('grn')" style="width: 100%; height: 38px;">
                        <option value="" selected>-- Select Warehouse --</option>
                      </select>
                    </div>
                    <div id="grnTargetWhGroup" style="display: block;">
                      <select name="default_target_warehouse" id="grnDefTargetWh" class="frappe-control frappe-select"
                        onchange="Desk.applyDefaultWarehouse('grn')" style="width: 100%; height: 38px;">
                        <option value="" selected>-- Select Warehouse --</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                <div>
                  <label class="frappe-label">4. Delivery Date <span style="color: #e02424;">*</span></label>
                  <input type="date" name="delivery_date" id="grnDeliveryDate" class="frappe-control"
                    value="<?= date('Y-m-d') ?>">
                </div>
                <div>
                  <label class="frappe-label">5. Acc Date <span style="color: #e02424;">*</span></label>
                  <input type="date" name="acc_date" id="grnAccDate" class="frappe-control"
                    value="<?= date('Y-m-d') ?>">
                </div>
                <div>
                  <label for="grnBaseOnSelect" class="frappe-label">Base on</label>
                  <select name="base_on" id="grnBaseOnSelect" class="frappe-control frappe-select" style="width: 100%; height: 38px;">
                    <option value="" selected>-Select Type-</option>
                    <option value="Invoice">Invoice</option>
                    <option value="Measurement Report">Measurement Report</option>
                  </select>
                </div>
              </div>

              <!-- Purchase Order & Supplier Information (Inside GRN Header Details) -->
              <div id="grnPurchaseSection"
                style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-top: 16px;">
                <div
                  style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                  <span>Purchase &amp; Predefined Supplier Selection</span>
                  <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="frappe-table-btn"
                      style="font-size: 13px; height: 26px; padding: 0 8px; color: #64748b;" title="Clear Selection"
                      onclick="Desk.clearSourceSelection('grn')">
                      &times;
                    </button>
                  </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                  <div>
                    <label class="frappe-label">Purchase Order Ref</label>
                    <input type="text" name="po_reference_input" id="grnPoRefInput" class="frappe-control"
                      placeholder="Enter PO Number (e.g. PO-831-2026)" oninput="Desk.syncPoRefInput('grn', this.value)">
                  </div>
                  <div>
                    <label class="frappe-label">Supplier</label>
                    <select name="supplier_selection" id="grnSupplierSelect" class="frappe-control frappe-select"
                      onchange="Desk.onSupplierSelectChange('grn', this.value)">
                      <option value="">-- Select Supplier --</option>
                    </select>
                  </div>
                </div>
              </div>

              <!-- Cost Center / Section Selection (Inside GRN Header Details) -->
              <div id="grnCostCenterSection"
                style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-top: 16px;">
                <div
                  style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                  <span id="grnCostCenterSectionTitle">Receipt From Details</span>
                  <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="frappe-table-btn"
                      style="font-size: 13px; height: 26px; padding: 0 8px; color: #64748b;" title="Clear Selection"
                      onclick="Desk.clearSourceSelection('grn')">
                      &times;
                    </button>
                  </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px;">
                  <div id="grnGrp_costCenter">
                    <label class="frappe-label">Receipt Dept <span style="color: #e02424;">*</span></label>
                    <select name="cost_center" id="grnCostCenterSelect" class="frappe-control frappe-select"
                      onchange="Desk.onCostCenterSelectChange('grn', this.value)">
                      <option value="">-- Select Receipt Dept --</option>
                    </select>
                  </div>
                  <div id="grnGrp_adminCostCenter">
                    <label class="frappe-label">Cost Center</label>
                    <select name="admin_cost_center" id="grnAdminCostCenterSelect" class="frappe-control frappe-select">
                      <option value="">-- Select Cost Center --</option>
                    </select>
                  </div>
                  <div id="grnGrp_section">
                    <label class="frappe-label">Section <span style="color: #e02424;">*</span></label>
                    <select name="section_code" id="grnSectionSelect" class="frappe-control frappe-select"
                      onchange="Desk.onSectionSelectChange('grn', this.value)">
                      <option value="">-- Select Section --</option>
                    </select>
                  </div>
                  <div id="grnGrp_project" style="display: none;">
                    <label class="frappe-label">Project / Work Order</label>
                    <select name="project_select" id="grnProjectSelect" class="frappe-control frappe-select">
                      <option value="">-- Select Project / Section --</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>



            <!-- Items Section -->
            <div style="margin-bottom: 18px;">
              <div style="font-size: 14px; font-weight: 700; color: #1f272e; margin-bottom: 4px;">Items</div>
              <label class="frappe-label" style="margin-bottom: 8px;">Items</label>

              <!-- Child Table -->
              <div style="overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 10px;">
                <table class="frappe-table" id="grnItemsTable">
                  <thead>
                    <tr>
                      <th style="width: 38px; text-align: center;"><input type="checkbox" id="grnCheckAll"
                          onchange="Desk.toggleSelectAllRows('grn', this.checked)"></th>
                      <th style="width: 44px; text-align: center;">No.</th>
                      <th>Item Code <span style="color: #e02424;">*</span></th>
                      <th style="width: 130px; text-align: right;">Qty <span style="color: #e02424;">*</span></th>
                      <th style="width: 150px; text-align: right;">Basic Rate (as per ...)</th>
                      <th style="width: 44px; text-align: center; color: #8d99a6;">&#9881;</th>
                    </tr>
                  </thead>
                  <tbody id="grnItemsBody">
                    <!-- Populated dynamically via Desk.renderStockEntryRows('grn') -->
                  </tbody>
                </table>
              </div>

              <!-- Buttons Under Table -->
              <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 24px;">
                <button type="button" class="frappe-table-btn" onclick="Desk.addStockEntryRow('grn')">Add row</button>
                <button type="button" class="frappe-table-btn" onclick="Desk.openAddMultipleModal('grn')">Add
                  multiple</button>
              </div>
            </div>

            <!-- SECTION 1: Values To Consider for Material Unit Price -->
            <div class="frappe-card-section" id="grnUnitPriceValuesSection"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; overflow: hidden;">
              <div class="frappe-section-header" onclick="Desk.toggleStockEntrySection('grnUnitPriceValuesBody', this)"
                style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none;">
                <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Values To Consider for Material Unit
                  Price</span>
                <span class="frappe-sec-toggle-icon"
                  style="font-size: 14px; font-weight: 700; color: #64748b; line-height: 1;">&minus;</span>
              </div>
              <div id="grnUnitPriceValuesBody" style="padding: 16px 20px;">
                <div style="display: flex; flex-direction: column; gap: 10px; max-width: 660px;">

                  <!-- NBT -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">NBT</label>
                    <input type="number" step="0.01" min="0" name="val_nbt" id="grnValNbt" class="frappe-control"
                      placeholder="0.00" style="text-align: right;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="nbt_exclude" id="grnNbtExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                  <!-- VAT -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">VAT</label>
                    <input type="number" step="0.01" min="0" name="val_vat" id="grnValVat" class="frappe-control"
                      placeholder="0.00" style="text-align: right;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="vat_exclude" id="grnVatExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                  <!-- Transport -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">Transport</label>
                    <input type="number" step="0.01" min="0" name="val_transport" id="grnValTransport"
                      class="frappe-control" placeholder="0.00" style="text-align: right;"
                      oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="transport_exclude" id="grnTransportExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                  <!-- Other -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">Other</label>
                    <input type="number" step="0.01" min="0" name="val_other" id="grnValOther" class="frappe-control"
                      placeholder="0.00" style="text-align: right;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="other_exclude" id="grnOtherExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                </div>
              </div>
            </div>

            <!-- SECTION 2: Reference Data -->
            <div class="frappe-card-section"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; overflow: hidden;">
              <div class="frappe-section-header" onclick="Desk.toggleStockEntrySection('grnReferenceDataBody', this)"
                style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none;">
                <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Expand to Add,Edit Or view Reference
                  Data</span>
                <span class="frappe-sec-toggle-icon"
                  style="font-size: 14px; font-weight: 700; color: #64748b; line-height: 1;">&minus;</span>
              </div>
              <div id="grnReferenceDataBody" style="padding: 16px 20px;">
                <div
                  style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; max-width: 780px;">
                  <div>
                    <label class="frappe-label" id="grnRefLabel1">INVOICE DATE :</label>
                    <input type="text" name="invoice_date" id="grnInvoiceDate" class="frappe-control"
                      placeholder="YYYY-MM-DD or delivery date">
                  </div>
                  <div>
                    <label class="frappe-label" id="grnRefLabel2">PURCHASE ORDER NO :</label>
                    <input type="text" name="po_reference" id="grnPoRef" class="frappe-control"
                      placeholder="e.g. PO-2026-081">
                  </div>
                  <div>
                    <label class="frappe-label" id="grnRefLabel3">INVOICE NO / DELIVERY NOTE :</label>
                    <input type="text" name="invoice_no" id="grnInvoiceNo" class="frappe-control"
                      placeholder="e.g. INV-2026-992">
                  </div>
                  <div>
                    <label class="frappe-label" id="grnRefLabel4">SUPPLIER CONSIGNMENT REF :</label>
                    <input type="text" name="supplier_ref" id="grnSupplierRef" class="frappe-control"
                      placeholder="e.g. CON-2026-081">
                  </div>
                </div>
              </div>
            </div>

            <!-- SECTION 3: Remarks -->
            <div class="frappe-card-section"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; overflow: hidden;">
              <div class="frappe-section-header" onclick="Desk.toggleStockEntrySection('grnRemarksBody', this)"
                style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none;">
                <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Expand to Add,Edit Or view
                  Remarks</span>
                <span class="frappe-sec-toggle-icon"
                  style="font-size: 14px; font-weight: 700; color: #64748b; line-height: 1;">&minus;</span>
              </div>
              <div id="grnRemarksBody" style="padding: 16px 20px;">
                <div style="max-width: 780px;">
                  <label class="frappe-label">Remarks</label>
                  <textarea name="remarks" id="grnRemarks" class="frappe-control"
                    style="height: 75px; padding: 8px 12px; resize: vertical;"
                    placeholder="Add internal remarks or consignment notes..."></textarea>
                </div>
              </div>
            </div>

            <!-- SECTION 4: Invoice Total (Without Tax) & Discount Controls -->
            <div class="frappe-card-section" id="grnInvoiceTotalsSection"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; padding: 18px 20px;">
              <div
                style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; max-width: 820px; align-items: flex-end;">

                <!-- Invoice Total (Without Tax) -->
                <div>
                  <label class="frappe-label">Invoice Total (Without Tax) <span style="color: #e02424;">*</span></label>
                  <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="position: relative; flex: 1;">
                      <span
                        style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-size: 11.5px; color: #64748b; font-weight: 600;">Rs</span>
                      <input type="number" step="0.01" min="0" name="invoice_total_without_tax"
                        id="grnInvoiceTotalWithoutTax" class="frappe-control" placeholder="0.00"
                        style="padding-left: 30px; font-weight: 600;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    </div>
                    <label
                      style="display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12px; color: #475569; white-space: nowrap; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="single_material" id="grnSingleMaterial"
                        style="accent-color: #18181b; cursor: pointer;">
                      Single Material
                    </label>
                  </div>
                </div>

                <!-- Discount For All -->
                <div>
                  <label class="frappe-label">Discount For All</label>
                  <div style="display: flex; align-items: center; gap: 10px;">
                    <input type="number" step="0.01" min="0" name="discount_for_all" id="grnDiscountForAll"
                      class="frappe-control" placeholder="0.00" style="flex: 1;"
                      oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12px; color: #475569; white-space: nowrap; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="is_discount_percentage" id="grnDiscountPercentage"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Precentage
                    </label>
                  </div>
                </div>

                <!-- Select Discount Type -->
                <div>
                  <label class="frappe-label">Discount Type</label>
                  <select name="discount_type" id="grnDiscountType" class="frappe-control frappe-select"
                    onchange="Desk.recalcGrnUnitPriceFactors()">
                    <option value="">-Select Discount Type-</option>
                    <option value="For Quantity">For Quantity</option>
                    <option value="For Cost">For Cost</option>
                  </select>
                </div>

              </div>
            </div>

            <!-- BOTTOM APPLICATION ACTIONS (SAVE AT END OF FORM) -->
            <div
              style="margin-top: 24px; padding: 16px 20px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
              <div id="grnEntrySecondaryActions" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <button type="button" class="frappe-table-btn" onclick="Desk.submitStockEntryForm('grn', true)"
                  style="background: #f8fafc; color: #1e293b; border: 1px solid #cbd5e1; font-weight: 600; padding: 8px 16px; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z" />
                    <polyline points="17 21 17 13 7 13 7 21" />
                    <polyline points="7 3 7 8 15 8" />
                  </svg>
                  Save Draft
                </button>
              </div>
              <div style="display: flex; gap: 10px; align-items: center;">
                <button type="button" class="frappe-table-btn" onclick="Desk.cancelStockEntryForm('grn')"
                  style="background: #ffffff; color: #64748b; border: 1px solid #e2e8f0; padding: 8px 18px; border-radius: 6px; cursor: pointer;">
                  Cancel
                </button>
                <button type="submit" class="frappe-btn frappe-btn-primary"
                  style="background: #18181b; color: #ffffff; font-weight: 600; padding: 9px 24px; border-radius: 6px; font-size: 13.5px; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <polyline points="20 6 9 17 4 12" />
                  </svg>
                  Save
                </button>
              </div>
            </div>

          </div><!-- /tabContent-grn-details -->

        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header"
          style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
          <div>
            <div class="desk-card-title" id="receiptsCardTitle">Goods Received Documents (GRN)</div>
            <div id="receiptsCardSubtitle" style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
              Manage goods receipt notes through technical inspection, audit validation and FIFO ledger entry
            </div>
          </div>
          <div id="receiptsHeaderAction"></div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>GRN Number</th>
                <th>Receipt Date</th>
                <th>Supplier / Source</th>
                <th>Warehouse Bay</th>
                <th>Invoice Total</th>
                <th>Status</th>
                <th>Workflow Actions</th>
              </tr>
            </thead>
            <tbody id="receiptsTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 3B: Material Issues (FIFO Queue)
         ============================================================ -->
    <div id="tab-issues" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Material Issues (FIFO Queue)</h1>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadIssues()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>



      <!-- In-Body Material Issue Entry Form (Modern Frappe/ERPNext Desk Design System) -->
      <!-- In-Body Real Frappe / ERPNext Stock Entry Form (Replaces legacy card) -->
      <div id="bodyIssueEntryCard" class="frappe-form-page" style="display: none; margin-bottom: 24px;">
        <form id="formStockEntry_issue" onsubmit="event.preventDefault(); Desk.submitStockEntryForm('issue');">

          <!-- TOP BREADCRUMB & HEADER BAR -->
          <div class="frappe-top-bar">
            <div class="frappe-breadcrumbs">
              <span style="font-size: 15px; color: #6c7680; margin-right: 4px;">&#8962;</span>
              <span>/</span>
              <a href="javascript:void(0)" onclick="Desk.setTab('stock')">Stock</a>
              <span>/</span>
              <a href="javascript:void(0)" onclick="Desk.setTab('issues')">Stock Entry</a>
              <span>/</span>
              <span class="current-doc" id="issueDocTitle">New Stock Entry</span>
            </div>
          </div>

          <!-- TABS -->
          <div class="frappe-tabs">
            <button type="button" class="frappe-tab-btn active" id="tabBtn-issue-details"
              onclick="Desk.switchStockEntryTab('issue', 'details')">Details</button>
          </div>

          <!-- TAB CONTENT: DETAILS -->
          <div id="tabContent-issue-details" class="frappe-tab-content">

            <input type="hidden" name="series" id="issueSeries" value="MRA-.YYYY.-">
            <input type="hidden" name="stock_entry_type" id="issueStockEntryType" value="Material Issue">

            <!-- Document Profile, Request Document & Issue To (Top of Details Body) -->
            <div
              style="background: #ffffff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 14px 18px; margin-bottom: 18px;">
              <div style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 12px;">
                Document Profile, Request Document &amp; Issue Destination
              </div>
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                <div>
                  <label class="frappe-label">Document Profile <span style="color: #e02424;">*</span></label>
                  <select id="issueDocProfileSelect" class="frappe-control frappe-select" style="font-weight: 600;"
                    onchange="Desk.createDocType('issue', this.value)">
                    <option value="">-- Select Document Profile --</option>
                    <option value="MAT-REQ">MAT-REQ</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label" style="color: #1e40af; font-weight: 700;">Approved Material Requisition <span style="color: #e02424;">*</span></label>
                  <select id="issueRequisitionSelect" class="frappe-control" onchange="Desk.onIssueRequisitionChange(this.value)" style="font-weight: 600; background: #fff;">
                    <option value="">-- Select Approved Requisition (Mandatory) --</option>
                  </select>
                </div>
                <div id="issueToDestinationGroup" style="display: none;">
                  <label class="frappe-label">Issue To <span style="color: #e02424;">*</span></label>
                  <select id="issueToDestinationSelect" class="frappe-control frappe-select" style="font-weight: 600;"
                    onchange="if(this.value) Desk.selectIssueToDestination(this.value)">
                    <option value="">-- Select Issue To --</option>
                    <option value="Project">Project</option>
                    <option value="Cost Center">Cost Center</option>
                    <option value="Warehouse">Warehouse</option>
                    <option value="My Project">My Project</option>
                    <option value="Section">Section</option>
                  </select>
                </div>
              </div>
            </div>

            <div id="issueRequisitionDetailsBody" style="display: none;">
            <!-- Delivery Date & Acc Date Section -->
            <div
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 18px; margin-bottom: 18px;">
              <div style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 12px;">
                Delivery &amp; Accounting Dates
              </div>
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px;">
                <div>
                  <label class="frappe-label">Delivery Date <span style="color: #e02424;">*</span></label>
                  <input type="date" name="delivery_date" id="issueDeliveryDate" class="frappe-control"
                    value="<?= date('Y-m-d') ?>">
                </div>
                <div>
                  <label class="frappe-label">Acc Date <span style="color: #e02424;">*</span></label>
                  <input type="date" name="acc_date" id="issueAccDate" class="frappe-control"
                    value="<?= date('Y-m-d') ?>">
                </div>
              </div>
            </div>

            <!-- Cost Center Selection (Displayed only when selected from Get Items From) -->
            <div id="issueCostCenterSection"
              style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 18px;">
              <div
                style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                <span>Cost Center &amp; Purpose Selection</span>
                <div style="display: flex; gap: 8px; align-items: center;">
                  <button type="button" class="frappe-table-btn" style="font-size: 11px; height: 26px;"
                    onclick="Desk.openCostCenterSelectionModal('issue')">
                    Select Cost Center &rarr;
                  </button>
                  <button type="button" class="frappe-table-btn"
                    style="font-size: 13px; height: 26px; padding: 0 8px; color: #64748b;" title="Clear Selection"
                    onclick="Desk.clearSourceSelection('issue')">
                    &times;
                  </button>
                </div>
              </div>
              <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;">
                <div>
                  <label class="frappe-label">Cost Center</label>
                  <select name="cost_center" id="issueCostCenterSelect" class="frappe-control frappe-select"
                    onchange="Desk.onCostCenterSelectChange('issue', this.value)">
                    <option value="">-- Select Cost Center --</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label">Section (Destination Code)</label>
                  <select name="section_code" id="issueSectionSelect" class="frappe-control frappe-select"
                    onchange="Desk.onSectionSelectChange('issue', this.value)">
                    <option value="">-- Select Section Code --</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label">Project / Work Order</label>
                  <select name="project_select" id="issueProjectSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Project / Section --</option>
                  </select>
                </div>
              </div>
            </div>

            <!-- Purchase Order & Supplier Information (Displayed only when selected from Get Items From) -->
            <div id="issuePurchaseSection"
              style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 18px;">
              <div
                style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                <span>Purchase &amp; Predefined Supplier Selection</span>
                <div style="display: flex; gap: 8px; align-items: center;">
                  <button type="button" class="frappe-table-btn" style="font-size: 11px; height: 26px;"
                    onclick="Desk.openPoSelectionModal('issue')">
                    Select Purchase Order &rarr;
                  </button>
                  <button type="button" class="frappe-table-btn"
                    style="font-size: 13px; height: 26px; padding: 0 8px; color: #64748b;" title="Clear Selection"
                    onclick="Desk.clearSourceSelection('issue')">
                    &times;
                  </button>
                </div>
              </div>
              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                <div>
                  <label class="frappe-label">Purchase Order Ref</label>
                  <input type="text" name="po_reference_input" id="issuePoRefInput" class="frappe-control"
                    placeholder="Enter PO Number (e.g. PO-831-2026)" oninput="Desk.syncPoRefInput('issue', this.value)">
                </div>
                <div>
                  <label class="frappe-label">Supplier</label>
                  <select name="supplier_selection" id="issueSupplierSelect" class="frappe-control frappe-select"
                    onchange="Desk.onSupplierSelectChange('issue', this.value)">
                    <option value="">-- Select Supplier --</option>
                  </select>
                </div>
              </div>
            </div>



            <!-- Dynamic Issue To Details (Shown between Delivery & Accounting Dates and Select Warehouse) -->
            <div id="issueToDynamicSection" style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 18px;">
              <div id="issueToDynamicTitle" style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px;">Issue To Details</div>
              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div id="issueToGrp_destDept" class="issue-to-grp" style="display: none;">
                  <label class="frappe-label" id="issueToLbl_destDept">Project Dest Dept</label>
                  <select id="issueToCostCenterSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Cost Center --</option>
                  </select>
                </div>
                <div id="issueToGrp_warehouse" class="issue-to-grp" style="display: none;">
                  <label class="frappe-label">Warehouse to Issue</label>
                  <select id="issueToWarehouseSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Issue To Warehouse --</option>
                  </select>
                </div>
                <div id="issueToGrp_myProject" class="issue-to-grp" style="display: none;">
                  <label class="frappe-label">My Project</label>
                  <select id="issueToMyProjectSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Your Project --</option>
                  </select>
                </div>
                <div id="issueToGrp_section" class="issue-to-grp" style="display: none;">
                  <label class="frappe-label">Section</label>
                  <select id="issueToSectionSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Section --</option>
                  </select>
                </div>
                <div id="issueToGrp_costCode" class="issue-to-grp" style="display: none;">
                  <label class="frappe-label">Cost Code</label>
                  <select id="issueToCostCodeSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Cost Cd --</option>
                  </select>
                </div>
                <div id="issueToGrp_issuingType" class="issue-to-grp" style="display: none;">
                  <label class="frappe-label">Issuing Type</label>
                  <select id="issueToIssuingTypeSelect" class="frappe-control frappe-select">
                    <option value="">-- Select Issuing Type --</option>
                  </select>
                </div>
              </div>
            </div>

            <!-- Select Warehouse (Direct Dropdown, No Down Arrow / Accordion) -->
            <div style="border-top: 1px solid #f1f3f5; padding-top: 14px; margin-bottom: 20px;">
              <div style="max-width: 720px;">
                <label class="frappe-label" style="font-weight: 600; color: #1e293b; margin-bottom: 6px; display: block;">Select Warehouse <span style="color: #e02424;">*</span></label>
                <div id="issueWhSection" style="display: block;">
                  <div id="issueSourceWhGroup" style="display: block;">
                    <select name="default_source_warehouse" id="issueDefSourceWh" class="frappe-control frappe-select"
                      onchange="Desk.applyDefaultWarehouse('issue')" style="width: 100%; height: 38px;">
                      <option value="" selected>-- Select Warehouse --</option>
                    </select>
                  </div>
                  <div id="issueTargetWhGroup" style="display: none;">
                    <select name="default_target_warehouse" id="issueDefTargetWh" class="frappe-control frappe-select"
                      onchange="Desk.applyDefaultWarehouse('issue')" style="width: 100%; height: 38px;">
                      <option value="" selected>-- Select Warehouse --</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>

            <!-- Reference Data (Dynamic per Document Profile: ISSUE, MAT-REQ, TV-ISSUE) -->
            <div id="issueReferenceDataSection" style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 18px;">
              <div style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 12px;">Reference Data</div>
              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                <div>
                  <label class="frappe-label" id="issueRefLabel1">REF 1 :</label>
                  <input type="text" name="ref_1" id="issueRef1" class="frappe-control" placeholder="">
                </div>
                <div>
                  <label class="frappe-label" id="issueRefLabel2">REF 2 :</label>
                  <input type="text" name="ref_2" id="issueRef2" class="frappe-control" placeholder="">
                </div>
                <div>
                  <label class="frappe-label" id="issueRefLabel3">REF 3 :</label>
                  <input type="text" name="ref_3" id="issueRef3" class="frappe-control" placeholder="">
                </div>
                <div id="issueRefGroup4">
                  <label class="frappe-label" id="issueRefLabel4">REF 4 :</label>
                  <input type="text" name="ref_4" id="issueRef4" class="frappe-control" placeholder="">
                </div>
              </div>
            </div>

            <!-- Requisition Fulfillment Checklist (Live QR Verification & Actions) -->
            <div id="issueReqChecklistPanel" style="display: none; margin-bottom: 18px; border: 1px solid #cbd5e1; border-radius: 8px; background: #ffffff; overflow: hidden;">
              <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                  <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Requested Items Checklist</span>
                  <div id="issueReqChecklistSummary" style="display: flex; gap: 6px; flex-wrap: wrap; font-size: 11px;"></div>
                </div>
                <div style="display: flex; gap: 8px; align-items: center;">
                  <button type="button" id="btnGrnAllShortages" class="desk-btn desk-btn-default desk-btn-sm" style="display: none; border-color: #2563eb; color: #1d4ed8; font-weight: 600;" onclick="Desk.openGrnForAllReqShortages()">
                    + GRN All Shortages
                  </button>
                  <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.refreshIssueReqChecklist()" title="Refresh Stock &amp; Requisition Balances">
                    Refresh
                  </button>
                </div>
              </div>
              <div style="overflow-x: auto; max-height: 290px; overflow-y: auto;">
                <table class="frappe-table" style="margin: 0; font-size: 12px;">
                  <thead style="position: sticky; top: 0; z-index: 2; background: #f1f5f9;">
                    <tr>
                      <th style="width: 38px; text-align: center;">#</th>
                      <th>Item Code &amp; Name</th>
                      <th style="width: 68px; text-align: right;">Req</th>
                      <th style="width: 68px; text-align: right;">Issued</th>
                      <th style="width: 78px; text-align: right;">Remaining</th>
                      <th style="width: 82px; text-align: right;">Store Stock</th>
                      <th style="width: 76px; text-align: right;">Scanned</th>
                      <th style="width: 175px; text-align: right;">Status / Action</th>
                    </tr>
                  </thead>
                  <tbody id="issueReqChecklistBody"></tbody>
                </table>
              </div>
            </div>

            <!-- Items Section -->
            <div style="margin-bottom: 18px;">
              <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                <div style="font-size: 14px; font-weight: 700; color: #1f272e;">Issue Items (QR Verified)</div>
                <span id="issueQrStrictBadge" style="font-size: 11px; font-weight: 600; color: #166534; background: #dcfce7; padding: 2px 8px; border-radius: 999px;">Scan QR to Add Items</span>
              </div>

              <!-- QR / Barcode Scanner Gun Bar -->
              <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 10px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 6px; padding: 8px 12px;">
                <span style="font-size: 13px; font-weight: 700; color: #166534; white-space: nowrap;">QR / Barcode Scan:</span>
                <input type="text" id="issueQrScanInput" class="frappe-control"
                  placeholder="Focus here &amp; scan QR / Barcode (or type SKU + Enter)..."
                  onkeydown="if(event.key==='Enter'){event.preventDefault(); Desk.handleIssueQrScan(this.value); this.value='';}"
                  style="flex: 1; min-width: 240px; height: 32px; font-size: 12.5px; font-weight: 600; background: #ffffff; border-color: #86efac;">
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openCameraQrModal()" style="white-space: nowrap;">
                  Camera Scan
                </button>
                <span style="font-size: 11.5px; color: #15803d;">Each scan verifies against the selected Requisition &amp; marks the checklist ✓</span>
              </div>

              <!-- Child Table -->
              <div style="overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 10px;">
                <table class="frappe-table" id="issueItemsTable">
                  <thead>
                    <tr>
                      <th style="width: 44px; text-align: center;">No.</th>
                      <th>Item Code <span style="color: #e02424;">*</span></th>
                      <th style="width: 78px; text-align: center;">UOM</th>
                      <th style="width: 105px; text-align: right;">Avail Quantity</th>
                      <th style="width: 100px; text-align: right;">Pending Qty</th>
                      <th style="width: 130px; text-align: right;">Required Quantity <span style="color: #e02424;">*</span></th>
                      <th style="width: 150px; text-align: right;">Basic Rate (as per ...)</th>
                      <th style="width: 44px; text-align: center; color: #8d99a6;">&#9881;</th>
                    </tr>
                  </thead>
                  <tbody id="issueItemsBody">
                    <!-- Populated dynamically via Desk.renderStockEntryRows('issue') -->
                  </tbody>
                </table>
              </div>

              <!-- Buttons Under Table -->
              <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 24px;">
                <button type="button" class="frappe-table-btn" onclick="Desk.addStockEntryRow('issue')">Add row</button>
                <button type="button" class="frappe-table-btn" onclick="Desk.openAddMultipleModal('issue')">Add
                  multiple</button>
              </div>
            </div>

            <!-- Reference and Remarks -->
            <div
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px 20px; margin-bottom: 18px;">
              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 32px;">
                <div>
                  <div style="margin-bottom: 16px;">
                    <label class="frappe-label">Destination / Cost Center</label>
                    <input type="text" name="party_name" id="issuePartyName" class="frappe-control"
                      placeholder="Select or type Destination / Cost Center...">
                  </div>
                  <div style="margin-bottom: 16px;">
                    <label class="frappe-label">Requisition / Work Order Ref</label>
                    <input type="text" name="po_reference" id="issuePoRef" class="frappe-control"
                      placeholder="REQ-XXXXX">
                  </div>
                  <div style="margin-bottom: 16px;">
                    <label class="frappe-label">Department / Section</label>
                    <input type="text" name="invoice_no" id="issueInvoiceNo" class="frappe-control"
                      placeholder="Department Code">
                  </div>
                </div>
                <div>
                  <div style="margin-bottom: 16px;">
                    <label class="frappe-label">Issued To / Employee</label>
                    <input type="text" name="transporter_info" id="issueTransporterInfo" class="frappe-control"
                      placeholder="Receiver Name / Staff ID">
                  </div>
                  <div style="margin-bottom: 16px;">
                    <label class="frappe-label">Remarks / Note</label>
                    <textarea name="remarks" id="issueRemarks" class="frappe-control"
                      style="height: 72px; padding: 6px 10px; resize: vertical;"
                      placeholder="Add internal remarks..."></textarea>
                  </div>
                </div>
              </div>
            </div>

            <!-- BOTTOM APPLICATION ACTIONS (SAVE AT END OF FORM) -->
            <div
              style="margin-top: 24px; padding: 16px 20px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
              <div id="grnEntrySecondaryActions" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <button type="button" class="frappe-table-btn" onclick="Desk.submitStockEntryForm('issue', true)"
                  style="background: #f8fafc; color: #1e293b; border: 1px solid #cbd5e1; font-weight: 600; padding: 8px 16px; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z" />
                    <polyline points="17 21 17 13 7 13 7 21" />
                    <polyline points="7 3 7 8 15 8" />
                  </svg>
                  Save Draft
                </button>
                <button type="button" class="frappe-table-btn" onclick="Desk.openRequestItemCodeModal('issue')"
                  style="background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; font-weight: 600; padding: 8px 16px; border-radius: 6px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="12" y1="5" x2="12" y2="19" />
                    <line x1="5" y1="12" x2="19" y2="12" />
                  </svg>
                  Request &amp; Add Code
                </button>
              </div>
              <div style="display: flex; gap: 10px; align-items: center;">
                <button type="button" class="frappe-table-btn" onclick="Desk.cancelStockEntryForm('issue')"
                  style="background: #ffffff; color: #64748b; border: 1px solid #e2e8f0; padding: 8px 18px; border-radius: 6px; cursor: pointer;">
                  Cancel
                </button>
                <button type="submit" class="frappe-btn frappe-btn-primary"
                  style="background: #18181b; color: #ffffff; font-weight: 600; padding: 9px 24px; border-radius: 6px; font-size: 13.5px; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                    <polyline points="20 6 9 17 4 12" />
                  </svg>
                  Save
                </button>
              </div>
            </div>
            </div><!-- /issueRequisitionDetailsBody -->

          </div><!-- /tabContent-issue-details -->

        </form>
      </div>

      <!-- Pending Requisitions for Validation / Approval / Close -->
      <div id="issueRequisitionApprovalCard" class="desk-card" style="display: none; margin-bottom: 20px;">
        <div class="desk-card-header">
          <div>
            <h3 class="desk-card-title" id="issueReqApprovalTitle">Material Requisitions — Validation &amp; Approval</h3>
            <p class="desk-card-subtitle">Validate, Approve, or Close Material Requisitions here. Once Approved, items can be issued directly without extra Issue approval.</p>
          </div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Req No</th>
                <th>Date</th>
                <th>Dept / Cost Center</th>
                <th>Section</th>
                <th style="text-align:right;">Issued / Requested</th>
                <th>Status</th>
                <th style="text-align:right;">Workflow Actions</th>
              </tr>
            </thead>
            <tbody id="issueReqApprovalBody"></tbody>
          </table>
        </div>
      </div>

      <div id="issuesQueueCard" class="desk-card">
        <div class="desk-card-header"
          style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
          <div>
            <div class="desk-card-title" id="issuesCardTitle">Material Issue Requisitions (FIFO Queue)</div>
            <div id="issuesCardSubtitle" style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
              Material requisitions queue from staff draft to storekeeper validation, authorization and FIFO batch
              consumption
            </div>
          </div>
          <div id="issuesHeaderAction"></div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Issue No</th>
                <th>Issue Date</th>
                <th>Destination / Job Area</th>
                <th>Requesting Department</th>
                <th>Items &amp; Qty</th>
                <th>Estimated Cost</th>
                <th>Status</th>
                <th>Workflow Actions</th>
              </tr>
            </thead>
            <tbody id="issuesTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: TRANSACTION POSTING (MAIN TAB)
         ============================================================ -->
    <div id="tab-posting" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>FIFO Transaction Posting</h1>
          <div class="workspace-subtitle">Commit approved Goods Received Notes (GRN) and Material Issues into active FIFO inventory ledger</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadPostingTab()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <div class="desk-card" style="margin-top: 16px;">
        <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center; padding: 16px 20px;">
          <div>
            <h3 style="font-size: 15px; font-weight: 600; color: #1e293b; margin: 0;">Approved Documents Ready for Posting</h3>
            <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
              Documents with Chief Engineer / Authorized Officer electronic approval ready to commit into the active FIFO queue
            </div>
          </div>
          <div id="postingHeaderBadge"></div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Type</th>
                <th>Document No</th>
                <th>Doc Date</th>
                <th>Party / Department</th>
                <th>Destination / Warehouse</th>
                <th>Items &amp; Total Value</th>
                <th>Workflow Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="postingTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: PHYSICAL VERIFICATION (WORKFLOW DESK)
         ============================================================ -->
    <div id="tab-pv-workflow" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Verification Workflow</h1>
          <div class="workspace-subtitle">Store Batch Freezing, Count Entry, Audit Validation &amp; Reconciliation</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.switchTab('tab-pv-reports')">
            <?= Icon::get('file-check', 13) ?> View PHV Reports
          </button>
        </div>
      </div>


      <!-- SUB-PANE 1: FREEZE BATCHES -->
      <div id="pv-sub-freeze" class="pv-sub-pane active">
        <div class="desk-card" style="margin-bottom: 20px;">
          <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; flex-wrap: wrap; gap: 12px;">
            <div>
              <div style="font-weight: 700; font-size: 14px; color: var(--text-dark);">Warehouse / Branch Freeze Control</div>
              <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Select warehouses/departments below and freeze them before Physical Verification. Frozen warehouses cannot perform GRN or Material Issue transactions.</div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
              <select id="freezeStationFilter" class="desk-form-control" style="display: none; width: auto; min-width: 220px; height: 32px; font-size: 12px; font-weight: 600;" onchange="Desk.loadWarehouseFreezeTables()">
                <option value="all">All Power Stations</option>
              </select>
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadWarehouseFreezeTables()">
                <?= Icon::get('refresh', 13) ?> Refresh
              </button>
              <button class="desk-btn desk-btn-primary" onclick="Desk.freezeSelectedWarehouses(true)">
                <?= Icon::get('lock', 13) ?> Freeze Selected Warehouses
              </button>
            </div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th style="width: 40px; text-align: center;">
                    <input type="checkbox" id="freezeSelectAll" onchange="document.querySelectorAll('.freeze-wh-chk').forEach(c => { if(!c.disabled) c.checked = this.checked; })">
                  </th>
                  <th>Power Station</th>
                  <th>Code</th>
                  <th>Department / Warehouse Name</th>
                  <th>Status</th>
                  <th>Frozen At</th>
                  <th>Frozen By</th>
                </tr>
              </thead>
              <tbody id="freezeWarehousesTableBody">
                <tr><td colspan="7" style="text-align: center; color: #94a3b8; padding: 20px;">Loading warehouses...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 2: GENERATE SHEET -->
      <div id="pv-sub-generate" class="pv-sub-pane">
        <?php
        $pvActiveWarehouses = [];
        try {
          $pvDb = \App\Config\Database::getConnection();
          $pvLocId = $_SESSION['user']['location_id'] ?? null;
          if (!empty($pvLocId)) {
            $stPvWh = $pvDb->prepare("SELECT code, name FROM departments WHERE status = 'active' AND location_id = ? ORDER BY name ASC");
            $stPvWh->execute([(int)$pvLocId]);
            $pvActiveWarehouses = $stPvWh->fetchAll();
          } else {
            $pvActiveWarehouses = $pvDb->query("SELECT DISTINCT code, name FROM departments WHERE status = 'active' ORDER BY name ASC")->fetchAll();
          }
        } catch (\Throwable $e) {}
        ?>
        <!-- Filter and Generate Parameters -->
        <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
          <form id="formGenerateSheet" onsubmit="event.preventDefault();">
            <input type="hidden" id="sheetStation" value="<?= htmlspecialchars($_SESSION['user']['location_name'] ?? 'Victoria Hydro Power Station') ?>">
            <input type="hidden" id="sheetCostCenter" value="Mechanical">
            <input type="hidden" id="sheetYear" value="<?= date('Y') ?>">

            <div style="display: flex; gap: 16px; align-items: flex-end; max-width: 520px;">
              <div class="desk-form-group" style="margin: 0; flex: 1;">
                <label class="desk-form-label" style="font-weight: 700; color: #1e293b; margin-bottom: 6px;">Choose Warehouse / Store</label>
                <select id="sheetWarehouse" class="desk-form-control" style="height: 38px; font-weight: 600;" onchange="Desk.onSheetWarehouseChange()">
                  <?php if (!empty($pvActiveWarehouses)): ?>
                    <?php foreach ($pvActiveWarehouses as $wh): ?>
                      <?php 
                        $whLabel = trim(($wh['code'] ? $wh['code'] . ' -- ' : '') . $wh['name']);
                      ?>
                      <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="CS -- Consumer Store">CS -- Consumer Store</option>
                    <option value="SS -- Spare Store">SS -- Spare Store</option>
                  <?php endif; ?>
                </select>
              </div>
            </div>
          </form>
        </div>

        <div id="pvSheetFreezeWarning" class="desk-card" style="display: none; padding: 20px 24px; margin-bottom: 20px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
          <div style="font-size: 14px; font-weight: 700; margin-bottom: 4px;">Warehouse Not Frozen</div>
          <div style="font-size: 13px;">Please freeze the selected warehouse in the <strong>Freeze</strong> tab first. ZIP &amp; PDF sheet downloads are locked until the warehouse is frozen.</div>
        </div>

        <div id="pvSheetContentContainer" style="display: none;">
        <!-- Sheet Management and Action Toolbar -->
        <div class="desk-card" style="margin-bottom: 20px; padding: 18px 24px;">
          <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
            <div>
              <div
                style="font-size: 15px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                <span>Statutory Stock Count Sheets</span>
                <span class="badge"
                  style="background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 11px; padding: 3px 8px; border-radius: 4px;">21
                  Items / Sheet Standard</span>
              </div>
              <div
                style="font-size: 12px; color: #64748b; margin-top: 4px; display: flex; align-items: center; gap: 14px;">
                <span>Total Items: <strong id="genSheetTotalItemsBadge" style="color: #0f172a;">-</strong></span>
                <span>•</span>
                <span>Total Sheets: <strong id="genSheetTotalSheetsBadge" style="color: #0f172a;">-</strong> PDFs</span>
                <span>•</span>
                <span id="genSheetItemRange" style="color: #0284c7; font-weight: 600;">Loading items...</span>
              </div>
            </div>

            <!-- Download Action Buttons -->
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
              <div style="display: flex; align-items: center; gap: 6px;">
                <label for="sheetItemsPerPage" style="font-size: 12px; font-weight: 600; color: #475569; margin: 0;">Items / Sheet:</label>
                <input type="number" id="sheetItemsPerPage" class="desk-form-control" value="21" min="1" max="100"
                  style="width: 68px; padding: 5px 8px; font-size: 13px; font-weight: 600; text-align: center;">
              </div>
              <button type="button" class="desk-btn desk-btn-primary"
                style="background: #0284c7; border-color: #0284c7; font-weight: 600;"
                onclick="Desk.downloadAllSheetsZip()">
                <?= Icon::get('archive', 13) ?> Download All Sheets as ZIP
              </button>
              <button type="button" class="desk-btn desk-btn-default" onclick="Desk.downloadCurrentSheetPdf()">
                <?= Icon::get('file-text', 13) ?> Download Current Sheet (PDF)
              </button>
            </div>
          </div>

          <!-- Pagination & Sheet Switcher -->
          <div
            style="margin-top: 16px; padding-top: 14px; border-top: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 8px;">
              <span style="font-size: 12px; font-weight: 600; color: #475569;">Select Sheet:</span>
              <select id="genSheetPageSelect" class="desk-form-control"
                style="width: auto; height: 32px; font-size: 12px; font-weight: 600; padding: 2px 8px;"
                onchange="Desk.loadGeneratedSheet(this.value)">
                <option value="1">Sheet 1</option>
              </select>
            </div>
            <div style="display: flex; align-items: center; gap: 6px;">
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.prevSheetPage()">
                &larr; Prev Sheet
              </button>
              <span id="genSheetCurrentBadge"
                style="font-size: 12px; font-weight: 700; padding: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; color: #334155;">
                Sheet 1
              </span>
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.nextSheetPage()">
                Next Sheet &rarr;
              </button>
            </div>
          </div>
        </div>

        <!-- The 21-Row Official Physical Verification Sheet View -->
        <div id="printSheetSection" class="desk-card" style="padding: 28px 32px; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif;">
          <!-- Top Centered Company & Sheet Title -->
          <div style="text-align: center; margin-bottom: 6px;">
            <div style="font-size: 16px; font-weight: 700; color: #000;">Electricity Generation Lanka (Pvt) Ltd</div>
            <div style="font-size: 12px; color: #000; margin-top: 2px;">Physical Verification Sheet</div>
          </div>

          <!-- Report Meta Row -->
          <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px; margin-bottom: 6px; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Report ID</div><div id="pvSheetReportId">INPHVRPT01</div>
              <div>Generated By</div><div id="pvSheetGenBy">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 65px 150px; row-gap: 4px;">
              <div>Date</div><div id="pvSheetDate"><?= date('F d, Y') ?></div>
              <div>Time</div><div id="pvSheetTime"><?= date('h:i:s A') ?></div>
              <div>Page</div><div id="pvSheetPageTop">Page 1 of 1</div>
            </div>
          </div>

          <!-- Double Line -->
          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0;"></div>

          <!-- Profile & Sheet Info Row -->
          <div style="display: flex; justify-content: space-between; font-size: 12px; margin: 6px 0; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Document Profile</div><div id="pvSheetDocProfile">PHYSICAL VERIFICATION</div>
              <div>Department ID</div><div id="pvSheetDeptId">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 80px 160px; row-gap: 4px;">
              <div>Sheet No</div><div id="pvSheetNo">-</div>
              <div>Warehouse</div><div id="pvSheetWarehouse">-</div>
            </div>
          </div>

          <!-- Double Line -->
          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0 12px 0;"></div>

          <!-- Official 8-Column Item Table -->
          <div class="desk-table-wrapper" style="border: 1.5px solid #000; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 11px; color: #000;">
              <thead>
                <tr style="border-bottom: 1px solid #000; background: #fff;">
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 2px solid #000; min-width: 260px;">Mat Code &amp; Name</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 125px;">Batch</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px; font-size: 10px;">Current Gr</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 55px;">UOM</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 75px;">UP</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 70px;">Counted</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px;">Damages</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; width: 80px;">Remarks</th>
                </tr>
              </thead>
              <tbody id="generateSheetTableBody"></tbody>
            </table>
          </div>

          <!-- Official Footer: Verifiers + Total Quantity + Agreed + Notes -->
          <div style="display: flex; gap: 10px; margin-top: 12px; align-items: stretch; flex-wrap: wrap;">
            <!-- Left Box: Verifiers & CEB Observation Team -->
            <div style="flex: 1.65; min-width: 340px; border: 1.2px solid #000; padding: 10px 12px;">
              <div style="font-size: 11px; margin-bottom: 8px;">We do hereby clarify the stocks were physically counted as per the given statement</div>
              <div style="font-size: 10.5px; margin-bottom: 4px;">Verifires</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px;">
                <thead>
                  <tr>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 34%;">Name</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Designation</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Signature</th>
                  </tr>
                </thead>
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>

              <div style="font-size: 10.5px; margin-bottom: 4px;">CEB Observation Team</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px; width: 34%;"></td><td style="border: 1px solid #000; width: 33%;"></td><td style="border: 1px solid #000; width: 33%;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>
            </div>

            <!-- Right Column: Total Quantity + Agreed Box + Notes -->
            <div style="flex: 1; min-width: 240px; display: flex; flex-direction: column;">
              <div style="margin-bottom: 8px; font-size: 12px;">
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                <div>Total Quantity</div>
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
              </div>

              <div style="border: 1.2px solid #000; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                <div style="padding: 8px 10px; font-size: 10.5px;">
                  <div style="margin-bottom: 6px;">Agreed for Above Physical Count</div>
                  <div style="margin-bottom: 4px;">SK / ES</div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Name</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Signature</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between;"><span>Approved Date</span><span>............................................</span></div>
                </div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; width: 78px; vertical-align: top;">Notes for Remarks</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;"><strong>S:</strong> slow moving | <strong>N:</strong> non moving | <strong>D:</strong> Damage</td>
                  </tr>
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; vertical-align: top;">Notes to Stock Category</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;">1.Electrical items 2. Consumables 3.Fuel 4.Spare Parts 5. Goods in transit</td>
                  </tr>
                </table>
              </div>
            </div>
          </div>

          <div style="text-align: right; font-size: 11.5px; margin-top: 10px; padding-right: 24px;" id="pvSheetPageBot">Page 1 of 1</div>
        </div>
        </div>
      </div>

      <!-- SUB-PANE 3: VERIFICATION ENTRY (Official Annual Verification of Stores AV/1/A - 21 items/sheet) -->
      <div id="pv-sub-entry" class="pv-sub-pane">
        <!-- Toolbar & Sheet Switcher -->
        <div class="desk-card"
          style="margin-bottom: 16px; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
          <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div style="font-weight: 700; font-size: 14px;">Count Entry (AV/1/A)</div>
            <select id="pvEntryPageSelect" class="desk-form-control"
              style="width: auto; height: 32px; font-size: 12px; font-weight: 600; padding: 2px 8px;"
              onchange="Desk.loadPvEntry(this.value)">
              <option value="1">Sheet 1</option>
            </select>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.prevPvEntryPage()">&larr; Prev</button>
            <span id="pvEntryPageBadge" style="font-size: 12px; font-weight: 700; padding: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; color: #334155;">Sheet 1</span>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.nextPvEntryPage()">Next &rarr;</button>
          </div>
          <div style="display: flex; align-items: center; gap: 8px;">
            <span id="pvEntrySubmittedBadge" style="display: none; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 5px 12px; border-radius: 4px; font-size: 12px; font-weight: 700;">
              &#10003; Submitted
            </span>
            <button type="button" id="btnSubmitPvPage" class="desk-btn desk-btn-primary" onclick="Desk.submitPvPage()" style="display: inline-flex; align-items: center; gap: 5px;">
              Submit
            </button>
            <button type="button" id="btnSubmitPvEntry" class="desk-btn desk-btn-primary" onclick="Desk.submitPvCountEntry()" style="display: none; background: #0f766e; border-color: #0f766e;">
              <?= Icon::get('check-circle', 13) ?> Submit All
            </button>
          </div>
        </div>

        <!-- Official Physical Verification Sheet (100% same as Generate Sheet, with Counted/Damages/Remarks inputs) -->
        <div class="desk-card" style="padding: 28px 32px; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif;">
          <div style="text-align: center; margin-bottom: 6px;">
            <div style="font-size: 16px; font-weight: 700; color: #000;">Electricity Generation Lanka (Pvt) Ltd</div>
            <div style="font-size: 12px; color: #000; margin-top: 2px;">Physical Verification Sheet</div>
          </div>

          <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px; margin-bottom: 6px; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Report ID</div><div id="pvEntryReportId">INPHVRPT01</div>
              <div>Generated By</div><div id="pvEntryGenBy">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 65px 150px; row-gap: 4px;">
              <div>Date</div><div id="pvEntryDate"><?= date('F d, Y') ?></div>
              <div>Time</div><div id="pvEntryTime"><?= date('h:i:s A') ?></div>
              <div>Page</div><div id="pvEntryPageTop">Page 1 of 1</div>
            </div>
          </div>

          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0;"></div>

          <div style="display: flex; justify-content: space-between; font-size: 12px; margin: 6px 0; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Document Profile</div><div id="pvEntryDocProfile">PHYSICAL VERIFICATION</div>
              <div>Department ID</div><div id="pvEntryCostCenter">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 80px 160px; row-gap: 4px;">
              <div>Sheet No</div><div id="pvEntrySheetNo">-</div>
              <div>Warehouse</div><div id="pvEntryWarehouse">-</div>
            </div>
          </div>

          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0 12px 0;"></div>

          <div class="desk-table-wrapper" style="border: 1.5px solid #000; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 11px; color: #000;">
              <thead>
                <tr style="border-bottom: 1px solid #000; background: #fff;">
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 2px solid #000; min-width: 260px;">Mat Code &amp; Name</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 125px;">Batch</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px; font-size: 10px;">Current Gr</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 55px;">UOM</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 75px;">UP</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 90px;">Counted</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 85px;">Damages</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; min-width: 120px;">Remarks</th>
                </tr>
              </thead>
              <tbody id="pvEntryTableBody"></tbody>
            </table>
          </div>

          <div style="display: flex; gap: 10px; margin-top: 12px; align-items: stretch; flex-wrap: wrap;">
            <div style="flex: 1.65; min-width: 340px; border: 1.2px solid #000; padding: 10px 12px;">
              <div style="font-size: 11px; margin-bottom: 8px;">We do hereby clarify the stocks were physically counted as per the given statement</div>
              <div style="font-size: 10.5px; margin-bottom: 4px;">Verifires</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px;">
                <thead>
                  <tr>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 34%;">Name</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Designation</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Signature</th>
                  </tr>
                </thead>
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>

              <div style="font-size: 10.5px; margin-bottom: 4px;">CEB Observation Team</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px; width: 34%;"></td><td style="border: 1px solid #000; width: 33%;"></td><td style="border: 1px solid #000; width: 33%;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>
            </div>

            <div style="flex: 1; min-width: 240px; display: flex; flex-direction: column;">
              <div style="margin-bottom: 8px; font-size: 12px;">
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                <div style="display: flex; justify-content: space-between;"><span>Total Quantity</span><strong id="pvEntryTotalQty">0</strong></div>
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
              </div>

              <div style="border: 1.2px solid #000; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                <div style="padding: 8px 10px; font-size: 10.5px;">
                  <div style="margin-bottom: 6px;">Agreed for Above Physical Count</div>
                  <div style="margin-bottom: 4px;">SK / ES</div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Name</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Signature</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between;"><span>Approved Date</span><span>............................................</span></div>
                </div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; width: 78px; vertical-align: top;">Notes for Remarks</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;"><strong>S:</strong> slow moving | <strong>N:</strong> non moving | <strong>D:</strong> Damage</td>
                  </tr>
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; vertical-align: top;">Notes to Stock Category</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;">1.Electrical items 2. Consumables 3.Fuel 4.Spare Parts 5. Goods in transit</td>
                  </tr>
                </table>
              </div>
            </div>
          </div>

          <div style="text-align: right; font-size: 11.5px; margin-top: 10px; padding-right: 24px;" id="pvEntryPageBot">Page 1 of 1</div>
        </div>
      </div>

      <!-- SUB-PANE 4: VERIFICATION EDIT (Same Official AV/1/A Layout - 21 items/sheet, shown only after Count Entry Submit) -->
      <div id="pv-sub-edit" class="pv-sub-pane">
        <div id="pvEditEmptyNotice" class="desk-card" style="padding: 40px 24px; text-align: center; color: #64748b;">
          <div style="font-size: 15px; font-weight: 700; color: #1e293b; margin-bottom: 6px;">No Submitted Counts Yet</div>
          <div style="font-size: 12.5px;">Complete all sheets in the <strong>Count Entry</strong> tab and click <strong>Submit</strong> to view and edit verification counts here.</div>
        </div>

        <div id="pvEditContentWrapper" style="display: none;">
          <div class="desk-card"
          style="margin-bottom: 16px; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
          <div style="font-weight: 700; font-size: 14px;">Verification Edit (AV/1/A)</div>
          <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <select id="pvEditPageSelect" class="desk-form-control"
              style="width: auto; height: 32px; font-size: 12px; font-weight: 600; padding: 2px 8px;"
              onchange="Desk.loadPvEdit(this.value)">
              <option value="1">Sheet 1</option>
            </select>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.prevPvEditPage()">&larr; Prev</button>
            <span id="pvEditPageBadge" style="font-size: 12px; font-weight: 700; padding: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; color: #334155;">Sheet 1</span>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.nextPvEditPage()">Next &rarr;</button>
            <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.saveVerificationCounts('#pvEditTableBody')">
              <?= Icon::get('edit-3', 13) ?> Update All Changes
            </button>
          </div>
        </div>

          <!-- Official Physical Verification Sheet (Same 8-column INPHVRPT01 layout as Count Entry) -->
          <div class="desk-card" style="padding: 28px 32px; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif;">
            <div style="text-align: center; margin-bottom: 6px;">
              <div style="font-size: 16px; font-weight: 700; color: #000;">Electricity Generation Lanka (Pvt) Ltd</div>
              <div style="font-size: 12px; color: #000; margin-top: 2px;">Physical Verification Sheet</div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px; margin-bottom: 6px; gap: 16px; flex-wrap: wrap;">
              <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
                <div>Report ID</div><div id="pvEditReportId">INPHVRPT01</div>
                <div>Generated By</div><div id="pvEditGenBy">-</div>
              </div>
              <div style="display: grid; grid-template-columns: 65px 150px; row-gap: 4px;">
                <div>Date</div><div id="pvEditDate"><?= date('F d, Y') ?></div>
                <div>Time</div><div id="pvEditTime"><?= date('h:i:s A') ?></div>
                <div>Page</div><div id="pvEditPageTop">Page 1 of 1</div>
              </div>
            </div>

            <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0;"></div>

            <div style="display: flex; justify-content: space-between; font-size: 12px; margin: 6px 0; gap: 16px; flex-wrap: wrap;">
              <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
                <div>Document Profile</div><div id="pvEditDocProfile">PHYSICAL VERIFICATION</div>
                <div>Department ID</div><div id="pvEditCostCenter">-</div>
              </div>
              <div style="display: grid; grid-template-columns: 80px 160px; row-gap: 4px;">
                <div>Sheet No</div><div id="pvEditSheetNo">-</div>
                <div>Warehouse</div><div id="pvEditWarehouse">-</div>
              </div>
            </div>

            <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0 12px 0;"></div>

            <div class="desk-table-wrapper" style="border: 1.5px solid #000; overflow-x: auto;">
              <table style="width: 100%; border-collapse: collapse; font-size: 11px; color: #000;">
                <thead>
                  <tr style="border-bottom: 1px solid #000; background: #fff;">
                    <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 2px solid #000; min-width: 260px;">Mat Code &amp; Name</th>
                    <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 125px;">Batch</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px; font-size: 10px;">Current Gr</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 55px;">UOM</th>
                    <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 75px;">UP</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 90px;">Counted</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 85px;">Damages</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; min-width: 120px;">Remarks</th>
                  </tr>
                </thead>
                <tbody id="pvEditTableBody"></tbody>
              </table>
            </div>

            <div style="display: flex; gap: 10px; margin-top: 12px; align-items: stretch; flex-wrap: wrap;">
              <div style="flex: 1.65; min-width: 340px; border: 1.2px solid #000; padding: 10px 12px;">
                <div style="font-size: 11px; margin-bottom: 8px;">We do hereby clarify the stocks were physically counted as per the given statement</div>
                <div style="font-size: 10.5px; margin-bottom: 4px;">Verifires</div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px;">
                  <thead>
                    <tr>
                      <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 34%;">Name</th>
                      <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Designation</th>
                      <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Signature</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  </tbody>
                </table>

                <div style="font-size: 10.5px; margin-bottom: 4px;">CEB Observation Team</div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                  <tbody>
                    <tr><td style="border: 1px solid #000; height: 19px; width: 34%;"></td><td style="border: 1px solid #000; width: 33%;"></td><td style="border: 1px solid #000; width: 33%;"></td></tr>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  </tbody>
                </table>
              </div>

              <div style="flex: 1; min-width: 240px; display: flex; flex-direction: column;">
                <div style="margin-bottom: 8px; font-size: 12px;">
                  <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                  <div style="display: flex; justify-content: space-between;"><span>Total Quantity</span><strong id="pvEditTotalQty">0</strong></div>
                  <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                </div>

                <div style="border: 1.2px solid #000; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                  <div style="padding: 8px 10px; font-size: 10.5px;">
                    <div style="margin-bottom: 6px;">Agreed for Above Physical Count</div>
                    <div style="margin-bottom: 4px;">SK / ES</div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Name</span><span>............................................</span></div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Signature</span><span>............................................</span></div>
                    <div style="display: flex; justify-content: space-between;"><span>Approved Date</span><span>............................................</span></div>
                  </div>
                  <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                    <tr>
                      <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; width: 78px; vertical-align: top;">Notes for Remarks</td>
                      <td style="border-top: 1px solid #000; padding: 4px 6px;"><strong>S:</strong> slow moving | <strong>N:</strong> non moving | <strong>D:</strong> Damage</td>
                    </tr>
                    <tr>
                      <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; vertical-align: top;">Notes to Stock Category</td>
                      <td style="border-top: 1px solid #000; padding: 4px 6px;">1.Electrical items 2. Consumables 3.Fuel 4.Spare Parts 5. Goods in transit</td>
                    </tr>
                  </table>
                </div>
              </div>
            </div>

            <div style="text-align: right; font-size: 11.5px; margin-top: 10px; padding-right: 24px;" id="pvEditPageBot">Page 1 of 1</div>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 5: VERIFICATION VALIDATION -->
      <div id="pv-sub-validation" class="pv-sub-pane">
        <div class="desk-card"
          style="padding: 20px 24px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
          <div>
            <h4 style="font-size: 1.05rem; font-weight: 700; color: var(--text-dark); margin: 0 0 6px 0;">
              Following Documents are pending for your validation
            </h4>
            <div style="font-size: 13px; color: var(--text-muted);">
              Please review discrepancy thresholds prior to signing audit validation.
            </div>
          </div>
          <button class="desk-btn desk-btn-primary" onclick="Desk.validatePvSession()">
            <?= Icon::get('check-circle', 13) ?> Validate Verification Sheet
          </button>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Verification Batches Pending Validation</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Session Code</th>
                  <th>Cost Center</th>
                  <th>Date of Survey</th>
                  <th>Counted Items</th>
                  <th>Surplus Total</th>
                  <th>Deficit Total</th>
                  <th>Current Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody id="pvValidationTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 6: VERIFICATION APPROVAL -->
      <div id="pv-sub-approval" class="pv-sub-pane">
        <div class="workspace-cards-grid"
          style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); margin-bottom: 20px;">
          <div class="desk-stat-card">
            <div class="stat-card-title">Validation Sign-off</div>
            <div class="stat-card-value" style="color: #059669; font-size: 1.2rem;">VALIDATED</div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Verified by Internal Audit Unit
            </div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Discrepancy Items Count</div>
            <div class="stat-card-value" id="pvApprovalDiscrepanciesCount">0 Items</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Net Financial Impact</div>
            <div class="stat-card-value" id="pvApprovalNetImpact">Rs. 0.00</div>
          </div>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Approved Session Authorization Register</div>
            <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.approvePvSession()">
              <?= Icon::get('award', 13) ?> Approve for GL Posting
            </button>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Session Code</th>
                  <th>Title</th>
                  <th>Survey Date</th>
                  <th>Authorized Storekeeper</th>
                  <th>Lead Auditor</th>
                  <th>Approval Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="pvApprovalTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 7: VERIFICATION POSTING -->
      <div id="pv-sub-posting" class="pv-sub-pane">
        <div class="desk-card"
          style="padding: 20px 24px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
          <div>
            <div style="font-weight: 700; font-size: 1.05rem; color: var(--text-dark); margin-bottom: 4px;">
              Pending Inventory Adjustments Ready for Posting
            </div>
            <div style="font-size: 13px; color: var(--text-muted);">
              Updates live FIFO batch remaining quantities to match audited counts and writes reconciliation ledger
              entries.
            </div>
          </div>
          <button class="desk-btn desk-btn-primary" onclick="Desk.postVerification()">
            <?= Icon::get('send', 13) ?> Post Verification to Inventory
          </button>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Stock Ledger Adjustments Preview</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>SKU</th>
                  <th>Description</th>
                  <th>Bin</th>
                  <th>Book Qty</th>
                  <th>Audited Count</th>
                  <th>Adjustment</th>
                  <th>Unit Price</th>
                  <th>Total Value (LKR)</th>
                  <th>Adjustment Type</th>
                </tr>
              </thead>
              <tbody id="pvPostingTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 8: VERIFICATION GL POSTING -->
      <div id="pv-sub-gl" class="pv-sub-pane">
        <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
          <form id="pvGlPostingForm" onsubmit="event.preventDefault(); Desk.loadGlPreview();">
            <div
              style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
              <div style="display: flex; align-items: center; gap: 14px;">
                <label style="font-weight: 700; font-size: 14px; white-space: nowrap;">Warehouse:</label>
                <select id="glWarehouse" class="desk-form-control" style="width: 280px;">
                  <option value="Central Main Store" selected>Central Main Store</option>
                  <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                  <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
                  <option value="Turbine & Heavy Equipment Yard">Turbine & Heavy Equipment Yard</option>
                  <option value="Fuel & Lubricant Depot">Fuel & Lubricant Depot</option>
                </select>
                <button type="submit" class="desk-btn desk-btn-default">
                  Get Details
                </button>
              </div>
              <button type="button" class="desk-btn desk-btn-primary" onclick="Desk.transferToGL()">
                <?= Icon::get('database', 13) ?> Transfer Values to GL
              </button>
            </div>
          </form>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">General Ledger (GL) Journal Voucher Entry Preview</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Account Code</th>
                  <th>Account Name</th>
                  <th>Debit (Rs.)</th>
                  <th>Credit (Rs.)</th>
                  <th>Narration</th>
                </tr>
              </thead>
              <tbody id="pvGlTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 9: UNFREEZE BATCHES -->
      <div id="pv-sub-unfreeze" class="pv-sub-pane">
        <div class="desk-card" style="margin-bottom: 20px;">
          <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; flex-wrap: wrap; gap: 12px;">
            <div>
              <div style="font-weight: 700; font-size: 14px; color: var(--text-dark);">Unfreeze Warehouses / Branches</div>
              <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Select frozen warehouses below to re-open them for normal GRN and Material Issue operations.</div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadWarehouseFreezeTables()">
                <?= Icon::get('refresh', 13) ?> Refresh
              </button>
              <button class="desk-btn desk-btn-primary" onclick="Desk.freezeSelectedWarehouses(false)">
                <?= Icon::get('unlock', 13) ?> Unfreeze Selected Warehouses
              </button>
            </div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th style="width: 40px; text-align: center;">
                    <input type="checkbox" id="unfreezeSelectAll" onchange="document.querySelectorAll('.unfreeze-wh-chk').forEach(c => { if(!c.disabled) c.checked = this.checked; })">
                  </th>
                  <th>Code</th>
                  <th>Department / Warehouse Name</th>
                  <th>Status</th>
                  <th>Frozen At</th>
                  <th>Frozen By</th>
                </tr>
              </thead>
              <tbody id="unfreezeWarehousesTableBody">
                <tr><td colspan="6" style="text-align: center; color: #94a3b8; padding: 20px;">Loading frozen warehouses...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div> <!-- Close #tab-pv-workflow -->

    <!-- ============================================================
         PANE: PHV REPORTS (AV 7 & AUDIT DESK)
         ============================================================ -->
    <div id="tab-pv-reports" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>PHV Reports &amp; Form AV 7</h1>
          <div class="workspace-subtitle">Board of Survey Official Reports, Consumption Trends &amp; Valuations</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Current Report
          </button>
        </div>
      </div>


      <!-- SUB-PANE 10: AVG CONSUMPTION REPORT -->
      <div id="pv-sub-avg" class="pv-sub-pane active">
        <div class="desk-card" style="padding: 24px; margin-bottom: 20px;">
          <form id="pvAvgConsumptionForm" onsubmit="event.preventDefault(); Desk.loadAvgConsumption();">
            <div
              style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 160px; gap: 16px; align-items: flex-end;">
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">Cost Center</label>
                <select id="avgCostCenter" class="desk-form-control">
                  <option value="">-Select Department-</option>
                  <option value="Mechanical">Mechanical</option>
                  <option value="Electrical">Electrical</option>
                  <option value="Civil">Civil</option>
                  <option value="Operations">Operations</option>
                  <option value="Administration">Administration</option>
                </select>
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">Warehouse</label>
                <select id="avgWarehouse" class="desk-form-control">
                  <option value="Central Main Store" selected>Central Main Store</option>
                  <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                  <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
                  <option value="Turbine & Heavy Equipment Yard">Turbine & Heavy Equipment Yard</option>
                  <option value="Fuel & Lubricant Depot">Fuel & Lubricant Depot</option>
                </select>
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">From Date (YYYY-MM-DD)</label>
                <input type="date" id="avgFromDate" class="desk-form-control" value="<?= date('Y-01-01') ?>">
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">To Date (YYYY-MM-DD)</label>
                <input type="date" id="avgToDate" class="desk-form-control" value="<?= date('Y-m-d') ?>">
              </div>
              <button type="submit" class="desk-btn desk-btn-primary" style="height: 38px; justify-content: center;">
                <?= Icon::get('trending-up', 13) ?> Generate Report
              </button>
            </div>
          </form>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Consumption Analysis &amp; Safety Stock Recommendations</div>
            <button class="desk-btn desk-btn-default desk-btn-sm" onclick="window.print()">
              <?= Icon::get('printer', 13) ?> Print Report
            </button>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>SKU</th>
                  <th>Material Description</th>
                  <th>UOM</th>
                  <th>Current QOH</th>
                  <th>Total Issues (Period)</th>
                  <th>Monthly Avg Consumption</th>
                  <th>Safety Stock</th>
                  <th>Reorder Point</th>
                  <th>Stock Health</th>
                </tr>
              </thead>
              <tbody id="avgConsumptionTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 11: FINAL REPORT -->
      <div id="pv-sub-final" class="pv-sub-pane">
        <div class="workspace-cards-grid"
          style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-bottom: 20px;">
          <div class="desk-stat-card">
            <div class="stat-card-title">Total Verified Lines</div>
            <div class="stat-card-value" id="finalTotalLines">0</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Total Surplus Items</div>
            <div class="stat-card-value" id="finalSurplusLines" style="color: #059669;">0</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Total Deficit Items</div>
            <div class="stat-card-value" id="finalDeficitLines" style="color: #dc2626;">0</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Net Financial Discrepancy</div>
            <div class="stat-card-value" id="finalNetVal">Rs. 0.00</div>
          </div>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Reconciliation Schedule of Stores</div>
            <div style="display: flex; gap: 8px;">
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadFinalReport()">
                <?= Icon::get('refresh', 13) ?> Reload
              </button>
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="window.print()">
                <?= Icon::get('printer', 13) ?> Print
              </button>
            </div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Bin</th>
                  <th>SKU</th>
                  <th>Material Description</th>
                  <th>Book Balance</th>
                  <th>Counted Physical</th>
                  <th>Discrepancy (Qty)</th>
                  <th>Unit Cost</th>
                  <th>Discrepancy Value (LKR)</th>
                  <th>Certification</th>
                </tr>
              </thead>
              <tbody id="finalReportTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 12: OTHER REPORTS -->
      <div id="pv-sub-other" class="pv-sub-pane">
        <div class="desk-card" style="padding: 24px; margin-bottom: 20px;">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)) 160px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Select Warehouse</label>
              <select id="otherWarehouse" class="desk-form-control">
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
                <option value="Turbine & Heavy Equipment Yard">Turbine & Heavy Equipment Yard</option>
                <option value="Fuel & Lubricant Depot">Fuel & Lubricant Depot</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Report Category</label>
              <select id="otherReportType" class="desk-form-control">
                <option value="slow_moving">Slow-Moving &amp; Dormant Spares</option>
                <option value="obsolete">Obsolete &amp; Unserviceable Items</option>
                <option value="high_value">High-Value Critical Hydro Parts</option>
              </select>
            </div>
            <button class="desk-btn desk-btn-primary" style="height: 38px; justify-content: center;"
              onclick="Desk.loadOtherReport()">
              <?= Icon::get('layers', 13) ?> View Report
            </button>
          </div>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Store Analytical Ledger</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Material Code</th>
                  <th>Description</th>
                  <th>Category</th>
                  <th>Available QOH</th>
                  <th>Unit Valuation (LKR)</th>
                  <th>Total Value (LKR)</th>
                  <th>Last Movement Date</th>
                  <th>Stock Status</th>
                </tr>
              </thead>
              <tbody id="otherReportTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 13: PHV SHEET SUMMARY -->
      <div id="pv-sub-summary" class="pv-sub-pane">
        <div class="desk-card" style="padding: 24px; margin-bottom: 20px;">
          <form id="pvSheetSummaryForm" onsubmit="event.preventDefault(); Desk.loadSheetSummary();">
            <div
              style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 160px; gap: 16px; align-items: flex-end;">
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">Select Cost Center</label>
                <select id="summaryCostCenter" class="desk-form-control">
                  <option value="">Select Department</option>
                  <option value="Mechanical" selected>Mechanical</option>
                  <option value="Electrical">Electrical</option>
                  <option value="Civil">Civil</option>
                  <option value="Operations">Operations</option>
                  <option value="Administration">Administration</option>
                </select>
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">Select Warehouse</label>
                <select id="summaryWarehouse" class="desk-form-control">
                  <option value="Central Main Store" selected>Central Main Store</option>
                  <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                  <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
                  <option value="Turbine & Heavy Equipment Yard">Turbine & Heavy Equipment Yard</option>
                  <option value="Fuel & Lubricant Depot">Fuel & Lubricant Depot</option>
                </select>
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label">Select PHV Year</label>
                <select id="summaryPhvYear" class="desk-form-control">
                  <option value="2023">2023</option>
                  <option value="2024">2024</option>
                  <option value="2025">2025</option>
                  <option value="2026" selected>2026</option>
                </select>
              </div>
              <button type="submit" class="desk-btn desk-btn-primary" style="height: 38px; justify-content: center;">
                <?= Icon::get('clipboard', 13) ?> Create Report
              </button>
            </div>
          </form>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Count Sheet Batch Summary</div>
            <button class="desk-btn desk-btn-default desk-btn-sm" onclick="window.print()">
              <?= Icon::get('printer', 13) ?> Print Summary
            </button>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Session Code</th>
                  <th>Title</th>
                  <th>Survey Date</th>
                  <th>Total Sheets Counted</th>
                  <th>Book Qty Sum</th>
                  <th>Physical Qty Sum</th>
                  <th>Net Variance Qty</th>
                  <th>Net Discrepancy Value (LKR)</th>
                  <th>Session Status</th>
                </tr>
              </thead>
              <tbody id="sheetSummaryTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 14: AV 7 SUMMARY REPORT -->
      <div id="pv-sub-av7" class="pv-sub-pane">
        <div class="workspace-cards-grid" style="grid-template-columns: 1fr 1fr 1fr; margin-bottom: 20px;">
          <div class="desk-stat-card">
            <div class="stat-card-title">Total Surplus Value (+)</div>
            <div class="stat-card-value" id="av7Surplus" style="color: #16a34a;">Rs. 0.00</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Total Deficit Value (-)</div>
            <div class="stat-card-value" id="av7Deficit" style="color: #dc2626;">Rs. 0.00</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Net Valuation Discrepancy</div>
            <div class="stat-card-value" id="av7Net">Rs. 0.00</div>
          </div>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Board of Survey Items Verification Table (Form AV 7)</div>
            <div style="display: flex; gap: 8px;">
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadAV7Report()">
                <?= Icon::get('refresh', 13) ?> Refresh
              </button>
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="window.print()">
                <?= Icon::get('printer', 13) ?> Print Form AV 7
              </button>
            </div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>#</th>
                  <th>SKU</th>
                  <th>Item Description</th>
                  <th>Bin</th>
                  <th>Book Qty</th>
                  <th>Physical Qty</th>
                  <th>Variance Qty</th>
                  <th>Unit Cost</th>
                  <th>Variance Value</th>
                  <th>Audit Remarks</th>
                </tr>
              </thead>
              <tbody id="av7TableBody"></tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 6: Cash Book
         ============================================================ -->
    <div id="tab-cashbook" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Cash Book Vouchers</h1>
          <div class="workspace-subtitle">Receipts, Emergency Handling & Petty Cash</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadCashBook()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Cash Book Voucher Entry Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('dollar-sign', 16) ?> Enter Cash Book Voucher
        </h3>
        <form id="bodyCashVoucherForm" onsubmit="event.preventDefault(); Desk.submitBodyCashVoucher(this);">
          <div
            style="display: grid; grid-template-columns: 180px 1fr 1fr 180px; gap: 14px; margin-bottom: 14px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Voucher Type *</label>
              <select name="entry_type" class="desk-form-control"
                style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="Payment">Payment Voucher</option>
                <option value="Receipt">Receipt Voucher</option>
                <option value="Petty Cash">Petty Cash Voucher</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Account Title *</label>
              <input type="text" name="account_title" class="desk-form-control"
                placeholder="e.g. Fuel Emergency / Spares Petty Cash" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Payee / Source *</label>
              <input type="text" name="payee_or_source" class="desk-form-control"
                placeholder="e.g. CEB / CPC / Station Cashier" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Amount (Rs.) *</label>
              <input type="number" name="amount" class="desk-form-control" step="0.01" min="1" placeholder="0.00"
                required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">Description / Remarks</label>
            <input type="text" name="description" class="desk-form-control"
              placeholder="Details and authorization reference..."
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('plus', 13) ?> Record Cash Voucher
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Voucher Entries</div>
          <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadCashBook()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Voucher No</th>
                <th>Date</th>
                <th>Type</th>
                <th>Account Title</th>
                <th>Payee / Source</th>
                <th>Amount</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="cashBookTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 7: Payslip Cancellations
         ============================================================ -->
    <div id="tab-payslips" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Payslip Cancellations Workflow</h1>
          <div class="workspace-subtitle">Review, Approval, and Reversals for Station Payroll</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadPayslipCancellations()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Payslip Cancellation Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1px solid #e2e8f0; border-radius: 6px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('alert-triangle', 16) ?> Payslip Cancellation Entry
        </h3>
        <form id="bodyPayslipCancelForm" onsubmit="event.preventDefault(); Desk.submitBodyPayslipCancel(this);">
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Document Profile</label>
              <select name="doc_profile" class="desk-form-control">
                <option value="">-Select DOC PF-</option>
                <option value="PAY-CANCEL">PAY-CANCEL</option>
                <option value="PS-REV">PS-REV</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Profile Description</label>
              <input type="text" name="profile_desc" class="desk-form-control" placeholder="Document Profile Description" readonly style="background: #f8fafc;">
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Document Number *</label>
              <input type="text" name="payslip_no" class="desk-form-control" placeholder="e.g. PS-2026-11-831-042" required>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Document Date</label>
              <input type="date" name="doc_date" class="desk-form-control" value="<?= date('Y-m-d') ?>">
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Source Doc Profile</label>
              <select name="src_doc_profile" class="desk-form-control">
                <option value="">-Select Src DOC PF-</option>
                <option value="PAYSLIP">PAYSLIP</option>
                <option value="PV-PAY">PV-PAY</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Accounting Date</label>
              <input type="date" name="acc_date" class="desk-form-control" value="<?= date('Y-m-d') ?>">
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Source Doc Number</label>
              <select name="src_doc_no" class="desk-form-control">
                <option value="">-Select Src DOC NO-</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Pay Period *</label>
              <input type="text" name="pay_period" class="desk-form-control" value="<?= date('F Y') ?>" required>
            </div>
          </div>

          <div class="desk-form-group" style="margin-bottom: 14px;">
            <label class="desk-form-label" style="font-weight: 600;">Cancellation Reason *</label>
            <textarea name="reason" class="desk-form-control" rows="3" placeholder="Enter reason for cancellation..." required></textarea>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Non Taxable Amount</label>
              <input type="number" name="non_taxable_amount" class="desk-form-control" step="0.01" min="0" placeholder="0.00">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Total Payable to Supplier (Rs.) *</label>
              <input type="number" name="amount" class="desk-form-control" step="0.01" min="1" placeholder="0.00" required>
            </div>
          </div>

          <!-- Expand to View Payee Details -->
          <div style="border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 16px; overflow: hidden;">
            <div style="background: #f1f5f9; padding: 10px 14px; font-weight: 600; font-size: 0.88rem; color: #1e293b; cursor: pointer; display: flex; justify-content: space-between; align-items: center;"
              onclick="const b = document.getElementById('payeeDetailsBody'); b.style.display = b.style.display === 'none' ? 'block' : 'none';">
              <span>Expand to View Payee Details</span>
              <span style="font-size: 12px;">&#9662;</span>
            </div>
            <div id="payeeDetailsBody" style="padding: 14px; background: #eff6ff; border-top: 1px solid #cbd5e1;">
              <div class="desk-form-group" style="margin-bottom: 12px;">
                <label class="desk-form-label" style="font-weight: 600;">Payee Name *</label>
                <input type="text" name="employee_name" class="desk-form-control" placeholder="Enter Payee Name" required>
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label" style="font-weight: 600;">Payee Address</label>
                <textarea name="payee_address" class="desk-form-control" rows="2" placeholder="Enter Payee Address"></textarea>
              </div>
            </div>
          </div>

          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 10px; font-weight: 600; font-size: 0.88rem; color: #334155;">
            Project Costing Details
          </div>
          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 16px; font-weight: 600; font-size: 0.88rem; color: #334155;">
            Cash Book Payment Details
          </div>

          <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" class="desk-btn desk-btn-default" style="padding: 7px 20px;" onclick="document.getElementById('bodyPayslipCancelForm').reset();">
              Clear
            </button>
            <button type="submit" class="desk-btn desk-btn-danger" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('send', 13) ?> Cancel Pay Slip
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Payslip Cancellation Requests</div>
          <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadPayslipCancellations()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Cancellation Ref</th>
                <th>Payslip No</th>
                <th>Employee (EPF)</th>
                <th>Department</th>
                <th>Period</th>
                <th>Amount</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="payslipsTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>


    <!-- ============================================================
         PANE 9: CPC Fuel Procurements
         ============================================================ -->
    <div id="tab-report-cpc" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>CPC Fuel Procurements</h1>
          <div class="workspace-subtitle">Ceylon Petroleum Corporation Bulk Diesel Consignments</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadCpcProcurements()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body CPC Fuel Consignment Entry Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('droplet', 16) ?> Enter CPC Fuel Procurement Order
        </h3>
        <form id="bodyCpcOrderForm" onsubmit="event.preventDefault(); Desk.submitBodyCpcOrder(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">CPC Order / Bowzer No *</label>
              <input type="text" name="order_no" class="desk-form-control" placeholder="e.g. CPC-BWZ-2026-88" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Fuel Type *</label>
              <select name="fuel_type" class="desk-form-control" style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="Auto Diesel">Auto Diesel (Standard)</option>
                <option value="Super Diesel">Super Diesel (10ppm)</option>
                <option value="Heavy Fuel Oil">Heavy Fuel Oil (Furnace Oil)</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Storage Tank ID *</label>
              <input type="text" name="tank_id" class="desk-form-control" value="Main Tank T-01" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Quantity (Litres) *</label>
              <input type="number" name="quantity_litres" class="desk-form-control" min="1" placeholder="e.g. 13200"
                required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Unit Price LKR / Litre *</label>
              <input type="number" name="unit_price_lkr" class="desk-form-control" step="0.01" min="1"
                placeholder="e.g. 348.00" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Consignment Date *</label>
              <input type="date" name="consignment_date" class="desk-form-control" value="<?= date('Y-m-d') ?>" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">CPC Invoice / Delivery Note
              Ref</label>
            <input type="text" name="delivery_ref" class="desk-form-control" placeholder="e.g. CPC-INV-KOLONNAWA-4412"
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Record CPC Consignment
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Order No</th>
                <th>Date</th>
                <th>Fuel Grade</th>
                <th>Tank ID</th>
                <th>Volume (Litres)</th>
                <th>Unit Rate (LKR)</th>
                <th>Total Amount</th>
                <th>Delivery Ref (Bowser)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="cpcTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 10: Average Diesel Price
         ============================================================ -->
    <div id="tab-report-diesel" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Average Diesel Price Log</h1>
          <div class="workspace-subtitle">Monthly Fuel Price Indices and Expenditure Trends</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadDieselPriceLogs()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Diesel Price Log Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('trending-up', 16) ?> Enter Monthly Diesel Price Log
        </h3>
        <form id="bodyDieselPriceForm" onsubmit="event.preventDefault(); Desk.submitBodyDieselPrice(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Effective Month *</label>
              <input type="month" name="effective_month" class="desk-form-control" value="<?= date('Y-m') ?>" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Fuel Type *</label>
              <select name="fuel_type" class="desk-form-control" style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="Auto Diesel">Auto Diesel (Standard)</option>
                <option value="Super Diesel">Super Diesel (10ppm)</option>
                <option value="Heavy Fuel Oil">Heavy Fuel Oil (Furnace Oil)</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Average Price / Litre (LKR)
                *</label>
              <input type="number" name="avg_price_per_litre" class="desk-form-control" step="0.01" min="1"
                placeholder="e.g. 348.00" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Total Procured Litres</label>
              <input type="number" name="total_procured_litres" class="desk-form-control" min="0"
                placeholder="e.g. 45000" style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Save Price Log
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Effective Month</th>
                <th>Fuel Type</th>
                <th>Average Price / Litre</th>
                <th>Procured Volume</th>
                <th>Total Cost</th>
                <th>Price Trend</th>
              </tr>
            </thead>
            <tbody id="dieselTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 11: Monthly Transfers
         ============================================================ -->
    <div id="tab-report-transfers" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Monthly Stock Transfers</h1>
          <div class="workspace-subtitle">Transfers between Central Stores and Station Maintenance Bays</div>
        </div>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Transfer Ref</th>
                <th>Date</th>
                <th>From Bay</th>
                <th>To Department</th>
                <th>Material</th>
                <th>Quantity</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="transfersTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 12: Job-Wise Issues
         ============================================================ -->
    <div id="tab-report-jobs" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Job-Wise Material Issues</h1>
          <div class="workspace-subtitle">Spares and Consumables Apportioned by Destination Work Orders</div>
        </div>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Document No</th>
                <th>Date</th>
                <th>Destination Code</th>
                <th>Job Destination Area</th>
                <th>Material</th>
                <th>Quantity</th>
                <th>Total Cost</th>
              </tr>
            </thead>
            <tbody id="jobIssuesTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Inventory Inquiry Report
         ============================================================ -->
    <div id="tab-report-inventory-inquiry" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Inventory Inquiry Report</h1>
          <div class="workspace-subtitle">Comprehensive Stock Ledger Balance with Cumulative Receipts &amp; Issues</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadInventoryInquiry()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Report
          </button>
        </div>
      </div>

      <!-- Filter Form -->
      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formInventoryInquiry" onsubmit="event.preventDefault(); Desk.loadInventoryInquiry();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Search SKU / Item Name</label>
              <input type="text" id="inquirySku" class="desk-form-control" placeholder="e.g. 01-01-01 or Turbine">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Cost Center / Department</label>
              <select id="inquiryCostCenter" class="desk-form-control">
                <option value="">All Cost Centers</option>
                <option value="Mechanical">Mechanical Maintenance</option>
                <option value="Electrical">Electrical Maintenance</option>
                <option value="Civil">Civil Works</option>
                <option value="Operations">Hydraulic Operations</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">From Date</label>
              <input type="date" id="inquiryFromDate" class="desk-form-control">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">To Date</label>
              <input type="date" id="inquiryToDate" class="desk-form-control">
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('search', 13) ?> Filter Inquiry
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Live Stock Ledger Balance &amp; Valuation</div>
          <span id="inquiryCountBadge" style="font-size: 12px; color: var(--text-muted); font-weight: 600;"></span>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Bin</th>
                <th>SKU</th>
                <th>Material Description</th>
                <th>Category</th>
                <th style="text-align: right;">Initial Receipts</th>
                <th style="text-align: right;">Total Dispatched (Issues)</th>
                <th style="text-align: right;">Current QOH</th>
                <th style="text-align: right;">Unit Cost (LKR)</th>
                <th style="text-align: right;">Total Valuation (LKR)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="inventoryInquiryTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Monthly Transaction Report
         ============================================================ -->
    <div id="tab-report-monthly-tx" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Monthly Transactions Report</h1>
          <div class="workspace-subtitle">Detailed Audit Log of Receipts (GRN), Issues (GIN), Transfers &amp;
            Adjustments</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadMonthlyTx()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Report
          </button>
        </div>
      </div>

      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formMonthlyTx" onsubmit="event.preventDefault(); Desk.loadMonthlyTx();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Document Type</label>
              <select id="monthlyTxDocType" class="desk-form-control">
                <option value="ALL">All Document Types</option>
                <option value="GRN">Goods Received Note (GRN)</option>
                <option value="GIN">Goods Issue Note (GIN)</option>
                <option value="MTN">Material Transfer Note (MTN)</option>
                <option value="ADJ">Audit Reconciliations</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Year</label>
              <input type="number" id="monthlyTxYear" class="desk-form-control" value="<?= date('Y') ?>">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Month</label>
              <select id="monthlyTxMonth" class="desk-form-control">
                <option value="">All Months</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                  <option value="<?= $m ?>" <?= ($m == date('n')) ? 'selected' : '' ?>>
                    <?= date('F', mktime(0, 0, 0, $m, 10)) ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Warehouse</label>
              <select id="monthlyTxWarehouse" class="desk-form-control">
                <option value="">All Store Locations</option>
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Bay">Mechanical Spares Bay</option>
                <option value="Electrical Spares Bay">Electrical Spares Bay</option>
              </select>
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('file-text', 13) ?> Filter Logs
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Transaction Audit Register</div>
          <span id="monthlyTxCountBadge" style="font-size: 12px; color: var(--text-muted); font-weight: 600;"></span>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Tx Date</th>
                <th>Document No</th>
                <th>Type</th>
                <th>SKU</th>
                <th>Material Description</th>
                <th style="text-align: right;">Quantity</th>
                <th style="text-align: right;">Unit Rate (LKR)</th>
                <th style="text-align: right;">Total Value (LKR)</th>
                <th>Reference / Job</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="monthlyTxTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: GRN - Issue Summary Report
         ============================================================ -->
    <div id="tab-report-grn-issue-summary" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>GRN - Issue Summary Report</h1>
          <div class="workspace-subtitle">Comparison Analysis between Total Receipts (GRN) and Issues</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadGrnIssueSummary()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Summary
          </button>
        </div>
      </div>

      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formGrnIssueSummary" onsubmit="event.preventDefault(); Desk.loadGrnIssueSummary();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Cost Center / Department</label>
              <select id="grnSumCostCenter" class="desk-form-control">
                <option value="">All Departments</option>
                <option value="Mechanical">Mechanical Maintenance</option>
                <option value="Electrical">Electrical Maintenance</option>
                <option value="Civil">Civil Works</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Store / Warehouse</label>
              <select id="grnSumWarehouse" class="desk-form-control">
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
              </select>
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('clipboard', 13) ?> Generate Summary
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Cumulative Receipts vs Dispatches Summary</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Item Code</th>
                <th>Material Description</th>
                <th>UOM</th>
                <th style="text-align: right;">GRN Qty</th>
                <th style="text-align: right;">GRN Value (LKR)</th>
                <th style="text-align: right;">Issue Qty</th>
                <th style="text-align: right;">Issue Value (LKR)</th>
                <th style="text-align: right;">Net Balance Qty</th>
                <th style="text-align: right;">Net Balance Value (LKR)</th>
              </tr>
            </thead>
            <tbody id="grnIssueSummaryTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Material Flow Report
         ============================================================ -->
    <div id="tab-report-material-flow" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Material Flow Report</h1>
          <div class="workspace-subtitle">Stock Movement Cycle: Opening Balance + Receipts - Issues = Closing Balance
          </div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadMaterialFlow()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Report
          </button>
        </div>
      </div>

      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formMaterialFlow" onsubmit="event.preventDefault(); Desk.loadMaterialFlow();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Material SKU Filter</label>
              <input type="text" id="matFlowSku" class="desk-form-control" placeholder="All materials or enter code">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Warehouse</label>
              <select id="matFlowWarehouse" class="desk-form-control">
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Bay">Mechanical Spares Bay</option>
                <option value="Electrical Spares Bay">Electrical Spares Bay</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">From Date</label>
              <input type="date" id="matFlowFromDate" class="desk-form-control" value="<?= date('Y-01-01') ?>">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">To Date</label>
              <input type="date" id="matFlowToDate" class="desk-form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('repeat', 13) ?> View Flow
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Material Movement &amp; Velocity Ledger</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Item Code</th>
                <th>Material Description</th>
                <th style="text-align: right;">Opening Balance</th>
                <th style="text-align: right;">Receipts (+)</th>
                <th style="text-align: right;">Issues (-)</th>
                <th style="text-align: right;">Closing Balance</th>
                <th style="text-align: right;">Unit Cost (LKR)</th>
                <th style="text-align: right;">Closing Valuation (LKR)</th>
              </tr>
            </thead>
            <tbody id="materialFlowTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 13: Cost Adjustments
         ============================================================ -->
    <div id="tab-cost-adjust" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Cost & Valuation Adjustments</h1>
          <div class="workspace-subtitle">Freight, Customs Cess & Valuation Surcharges</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadCostAdjustments(); Desk.populateTaskBatches();">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Cost Adjustment Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('sliders', 16) ?> Enter Cost &amp; Valuation Adjustment
        </h3>
        <form id="bodyCostAdjustForm" onsubmit="event.preventDefault(); Desk.submitBodyCostAdjust(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Select FIFO Batch to Adjust
                *</label>
              <select name="batch_id" id="bodyCostAdjustBatch" class="desk-form-control"
                onchange="Desk.onCostAdjustBatchChange(this)" required
                style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="">-- Loading active inventory batches... --</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Current Unit Cost</label>
              <input type="text" id="bodyCostAdjustCurrentCost" class="desk-form-control" readonly
                placeholder="Select a batch..."
                style="background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">New Unit Cost (Rs.) *</label>
              <input type="number" name="new_unit_cost" id="bodyCostAdjustNewCost" class="desk-form-control" step="0.01"
                min="0" placeholder="e.g. 95000.00" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">Reason / Valuation Adjustment
              Justification *</label>
            <input type="text" name="reason" class="desk-form-control"
              placeholder="e.g. Additional freight/customs cess surcharge allocation" required
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Apply Valuation Adjustment
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Valuation Adjustments History &amp; Audit Log</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Adjustment Ref</th>
                <th>SKU</th>
                <th>Material</th>
                <th>Old Unit Cost</th>
                <th>New Unit Cost</th>
                <th>Valuation Delta</th>
                <th>Reason</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="costAdjustTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 14: Allocated Qty Correction
         ============================================================ -->
    <div id="tab-qty-correct" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Allocated Quantity Corrections</h1>
          <div class="workspace-subtitle">Unlock Stuck Allocations & Restore Available Stock</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadQtyCorrections(); Desk.populateTaskBatches();">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Allocated Qty Correction Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('check-square', 16) ?> Enter Allocated Quantity Correction &amp; Stock Release
        </h3>
        <form id="bodyQtyCorrectForm" onsubmit="event.preventDefault(); Desk.submitBodyQtyCorrect(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Select FIFO Batch *</label>
              <select name="batch_id" id="bodyQtyCorrectBatch" class="desk-form-control"
                onchange="Desk.onQtyCorrectBatchChange(this)" required
                style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="">-- Loading active inventory batches... --</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Allocated Qty Before</label>
              <input type="number" name="allocated_qty_before" id="bodyQtyAllocBefore" class="desk-form-control" min="0"
                value="0" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Corrected Allocated Qty</label>
              <input type="number" name="corrected_allocated_qty" id="bodyQtyAllocAfter" class="desk-form-control"
                min="0" value="0" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Work Order / Task Ref</label>
              <input type="text" name="work_order_ref" class="desk-form-control" placeholder="e.g. WO-2026-TURB-01"
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">Reason for Correction *</label>
            <input type="text" name="reason" class="desk-form-control"
              placeholder="e.g. Released stuck reservation from cancelled maintenance work order" required
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Apply Quantity Correction
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Allocation Corrections History &amp; Stock Release Log</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Correction Ref</th>
                <th>SKU</th>
                <th>Material</th>
                <th>Allocated Before</th>
                <th>Corrected Allocated</th>
                <th>Restored to Free Stock</th>
                <th>Reason</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="qtyCorrectTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 15: Destination Codes
         ============================================================ -->
    <div id="tab-dest-codes" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Issue Categories & Destination Codes</h1>
          <div class="workspace-subtitle">Power Generation Units, Penstocks, and Cost Centers</div>
        </div>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Category Code</th>
                <th>Category Name</th>
                <th>Destination Code</th>
                <th>Destination Description</th>
                <th>Scope Details</th>
              </tr>
            </thead>
            <tbody id="destCodesTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Item & Material Codes (Code Main Tab)
         ============================================================ -->
    <div id="tab-codes" class="tab-pane" style="display: none;">
      <div id="codeTabReqItemBanner" style="display: none; margin-bottom: 14px; padding: 12px 16px; background: #fefce8; border: 1px solid #fde047; border-radius: 6px; align-items: center; justify-content: space-between; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
          <span style="font-size: 12px; font-weight: 700; color: #854d0e; text-transform: uppercase; letter-spacing: 0.4px;">Requested Item Name:</span>
          <strong id="codeTabReqItemName" style="font-size: 15px; color: #713f12;"></strong>
        </div>
        <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.clearPendingReqCodeBanner()" title="Clear requested item banner">&times; Clear</button>
      </div>
      <?php
        $allTiersGrouped = $allTiersGrouped ?? (new \App\Models\MasterItem())->getAllTiersGrouped();
        $searchPrefix = 'user';
        include __DIR__ . '/views/components/item_search_module.php';
      ?>

      <!-- My Station's Submitted Code Creation Requests Card -->
      <div class="card" id="myStationRequestsCard" style="padding: 0; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin: 24px 0 0 0; overflow: hidden;">
        <div style="padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="font-size: 0.95rem; font-weight: 700; color: #0f172a; margin: 0;">My Station's Code Creation Requests</h4>
            <span style="font-size: 0.75rem; color: #64748b;">
              Track approval status of requested item codes submitted by <strong><?= htmlspecialchars($currentUser['location_name'] ?? 'Power Station') ?></strong>
            </span>
          </div>
          <button type="button" class="btn btn-secondary btn-sm" onclick="if(typeof loadStationRequests==='function') loadStationRequests();"
            style="font-size: 0.75rem; font-weight: 600; padding: 3px 10px; height: 28px; border-radius: 3px; border: 1px solid #cbd5e1; background: #ffffff; cursor: pointer;" title="Refresh Requests List">
            Refresh Requests
          </button>
        </div>

        <div style="overflow-x: auto; max-height: 480px; overflow-y: auto;">
          <table style="width: 100%; border-collapse: collapse; font-size: 0.8125rem; margin-bottom: 0;">
            <thead style="position: sticky; top: 0; background: #f1f5f9; z-index: 2; border-bottom: 1px solid #cbd5e1;">
              <tr>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 140px;">ITEM CODE</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px;">ITEM DESCRIPTION &amp; SPECS</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 70px;">UOM</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 130px;">REQUESTED AT</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 150px;">STATUS</th>
                <th style="padding: 6px 10px; text-align: right; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 140px;">ACTION</th>
              </tr>
            </thead>
            <tbody id="stationRequestsTableBody">
              <tr>
                <td colspan="6" style="text-align: center; padding: 20px; color: #64748b; font-size: 0.8125rem;">
                  No code creation requests found. Use the <strong>Request Code</strong> button above to request new codes.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <div style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Item &amp; Material Codes Directory</h1>
          <div class="workspace-subtitle">Master CEB Inventory Items, Technical Specifications &amp; Stock SKU Registry</div>
        </div>
        <div class="workspace-actions">
          <button type="button" class="desk-btn desk-btn-primary" onclick="Desk.openRequestItemCodeModal('grn')">
            <span class="desk-btn-icon"><?= Icon::get('plus', 14) ?></span>
            <span>+ Request &amp; Add New Code</span>
          </button>
        </div>
      </div>

      <!-- Search, Filter & Quick Stats Bar -->
      <div class="desk-card" style="margin-bottom: 16px; padding: 14px 18px;">
        <div style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap; justify-content: space-between;">
          <!-- Multi-format Search Input -->
          <div style="position: relative; flex: 1; min-width: 320px; max-width: 540px;">
            <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 13px;">🔍</span>
            <input type="text" 
                   id="masterCodesSearchInput" 
                   class="frappe-control" 
                   style="height: 36px; padding-left: 36px; padding-right: 30px; font-size: 12.5px; border-radius: 6px; width: 100%;"
                   placeholder="Search code or name (e.g. 10101000, 01-01-01-000, 1-01, Bearing...)"
                   oninput="Desk.filterCodesTab(this.value)">
            <span id="codesSearchClearBtn" 
                  onclick="document.getElementById('masterCodesSearchInput').value=''; Desk.filterCodesTab('');"
                  style="display: none; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #94a3b8; font-size: 16px;">&times;</span>
          </div>

          <!-- Category Filter Pills -->
          <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;" id="codesCategoryPills">
            <button type="button" class="desk-tab-pill active" onclick="Desk.setCodesCategoryFilter('', this)">All Categories</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Mechanical', this)">Mechanical</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Electrical', this)">Electrical</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Civil', this)">Civil</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Consumable', this)">Consumables</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Lubricant', this)">Lubricants</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Instrumentation', this)">Instrumentation</button>
          </div>
        </div>
      </div>

      <!-- Master Codes Table Card -->
      <div class="desk-card">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 18px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
          <div style="font-size: 13px; font-weight: 600; color: #1e293b;" id="codesCountBadge">
            Loading item codes...
          </div>
          <div style="font-size: 11.5px; color: #64748b;">
            Intelligent format search active (hyphens, raw digits, leading zeros)
          </div>
        </div>
        <div class="desk-table-wrapper" style="max-height: 560px; overflow-y: auto;">
          <table class="desk-table">
            <thead>
              <tr>
                <th style="width: 50px; text-align: center;">#</th>
                <th style="width: 170px;">Item Code (SKU)</th>
                <th>Item Description / Name</th>
                <th style="width: 140px;">Category</th>
                <th style="width: 90px; text-align: center;">UOM</th>
                <th style="width: 140px; text-align: right;">Std Unit Rate</th>
                <th style="width: 100px; text-align: center;">Status</th>
                <th style="width: 120px; text-align: center;">Actions</th>
              </tr>
            </thead>
            <tbody id="codesTableBody">
              <tr>
                <td colspan="8" style="text-align: center; padding: 30px; color: #64748b;">Loading codes directory...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      </div>
    </div>

    <?php if ($isAdmin): ?>
      <!-- ============================================================
         PANE 16: Administration & Governance
         ============================================================ -->
      <div id="tab-admin" class="tab-pane" style="display: block;">
        <div class="workspace-header">
          <div class="workspace-title-box">
            <h1>Administration &amp; Governance Console</h1>
            <div class="workspace-subtitle">Power Stations, Operational Departments, User Accounts, Roles &amp;
              Permissions Matrix</div>
          </div>
        </div>

        <!-- SUB-PANE 1: POWER STATIONS & LOCATIONS -->
        <div id="admin-sub-locations" class="admin-sub-pane active">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Power Stations &amp; Operational
                  Locations</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Hydroelectric &amp; Thermal Power
                  Generation Complex Stations</div>
              </div>
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                onclick="Desk.openModal('createLocationModal')">
                + Add Location
              </button>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Station / Location Name</th>
                    <th>Code</th>
                    <th>Assigned Depts</th>
                    <th>Staff</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                  </tr>
                </thead>
                <tbody id="locationsTableBody">
                  <?php if (empty($locations)): ?>
                    <tr>
                      <td colspan="6" style="text-align: center; color: #94a3b8; padding: 20px;">No power stations found.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($locations as $loc): ?>
                      <tr id="loc-row-<?= $loc['id'] ?>">
                        <td><strong style="color: #0f172a;"><?= htmlspecialchars($loc['name']) ?></strong></td>
                        <td><span class="desk-badge badge-draft"
                            style="font-family: monospace; font-weight: 700;"><?= htmlspecialchars($loc['code']) ?></span>
                        </td>
                        <td><strong style="color: #650b2b;"><?= (int) ($loc['department_count'] ?? 0) ?></strong> Depts</td>
                        <td><span><?= (int) ($loc['staff_count'] ?? 0) ?></span> Users</td>
                        <td>
                          <span class="desk-badge <?= ($loc['status'] === 'active') ? 'badge-approved' : 'badge-danger' ?>">
                            <?= ucfirst(htmlspecialchars($loc['status'])) ?>
                          </span>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                          <button class="desk-btn desk-btn-default desk-btn-sm"
                            onclick="Desk.openEditLocationModal(<?= $loc['id'] ?>, '<?= addslashes(htmlspecialchars($loc['name'])) ?>', '<?= addslashes(htmlspecialchars($loc['code'])) ?>', '<?= htmlspecialchars($loc['status']) ?>')">
                            Edit
                          </button>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteLocation(<?= $loc['id'] ?>, '<?= addslashes(htmlspecialchars($loc['name'])) ?>')">
                            Delete
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 2: DEPARTMENTS & STORES -->
        <div id="admin-sub-departments" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header"
              style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Operational Departments &amp;
                  Warehouses</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Station divisions, mechanical, electrical
                  &amp; central stores</div>
              </div>
              <div style="display: flex; gap: 10px; align-items: center;">
                <select id="filterDeptLocation" class="desk-form-control"
                  style="width: auto; padding: 5px 10px; font-size: 0.82rem;"
                  onchange="Desk.filterDepartmentsByLocation(this.value)">
                  <option value="">All Stations &amp; Locations</option>
                  <?php foreach ($locations as $loc): ?>
                    <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                  onclick="Desk.openModal('createDepartmentModal')">
                  + Add Department
                </button>
              </div>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Power Station / Location</th>
                    <th>Department Name</th>
                    <th>Assigned Staff</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                  </tr>
                </thead>
                <tbody id="departmentsTableBody">
                  <?php if (empty($departments)): ?>
                    <tr>
                      <td colspan="5" style="text-align: center; color: #94a3b8; padding: 20px;">No departments found.</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($departments as $dept):
                      $isDeptAct = (($dept['status'] ?? 'active') === 'active');
                      $nextDeptSt = $isDeptAct ? 'inactive' : 'active';
                    ?>
                      <tr id="dept-row-<?= $dept['id'] ?>" data-location-id="<?= $dept['location_id'] ?>" style="<?= !$isDeptAct ? 'background:#fef2f2;' : '' ?>">
                        <td>
                          <span class="desk-badge badge-draft" style="font-size: 0.75rem; font-weight: 700;">
                            <?= htmlspecialchars($dept['location_name'] ?? 'General') ?>
                          </span>
                        </td>
                        <td><strong style="color: #0f172a;"><?= htmlspecialchars($dept['name']) ?></strong></td>
                        <td style="font-weight: 600; color: #650b2b;"><?= (int) ($dept['user_count'] ?? 0) ?> Members</td>
                        <td>
                          <span id="dept-status-badge-<?= $dept['id'] ?>" class="desk-badge <?= $isDeptAct ? 'badge-approved' : 'badge-danger' ?>">
                            <?= ucfirst(htmlspecialchars($dept['status'])) ?>
                          </span>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                          <button type="button" id="dept-toggle-btn-<?= $dept['id'] ?>" class="desk-btn desk-btn-default desk-btn-sm"
                            style="color: <?= $isDeptAct ? '#b91c1c' : '#15803d' ?>; font-weight: 600;"
                            onclick="Desk.toggleDepartmentStatus(<?= $dept['id'] ?>, '<?= $nextDeptSt ?>')">
                            <?= $isDeptAct ? 'Set Inactive' : 'Set Active' ?>
                          </button>
                          <button class="desk-btn desk-btn-default desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.openEditDepartmentModal(<?= $dept['id'] ?>, <?= (int) $dept['location_id'] ?>, '<?= addslashes(htmlspecialchars($dept['name'])) ?>', '<?= addslashes(htmlspecialchars($dept['code'])) ?>', '<?= htmlspecialchars($dept['status']) ?>')">
                            Edit
                          </button>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteDepartment(<?= $dept['id'] ?>, '<?= addslashes(htmlspecialchars($dept['name'])) ?>')">
                            Delete
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 3: USER ACCOUNTS -->
        <div id="admin-sub-users" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">User Accounts &amp; Operational
                  Access</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Station engineers, storekeepers,
                  accountants &amp; operators</div>
              </div>
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                onclick="Desk.openModal('createUserModal')">
                + Add User
              </button>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Username</th>
                    <th>Assigned Station &amp; Dept</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created Date</th>
                    <th style="text-align: right;">Action</th>
                  </tr>
                </thead>
                <tbody id="usersTableBody">
                  <?php
                    $mainRoleOrder = ['super_admin' => 1, 'code_admin' => 2, 'technical_officer' => 3];
                    $sortedUsers = $allUsers;
                    usort($sortedUsers, function ($a, $b) use ($mainRoleOrder) {
                      $pa = $mainRoleOrder[$a['role_name'] ?? ''] ?? 99;
                      $pb = $mainRoleOrder[$b['role_name'] ?? ''] ?? 99;
                      return $pa <=> $pb;
                    });
                    foreach ($sortedUsers as $u):
                  ?>
                    <tr id="user-row-<?= $u['id'] ?>">
                      <td>
                        <div style="display: flex; align-items: center; gap: 10px;">
                          <div
                            style="width: 32px; height: 32px; border-radius: 50%; background: <?= htmlspecialchars($u['avatar_color'] ?? '#650b2b') ?>; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.82rem;">
                            <?= strtoupper(substr($u['username'], 0, 1)) ?>
                          </div>
                          <div>
                            <div style="font-weight: 700; color: #0f172a; font-size: 0.88rem;">
                              <?= htmlspecialchars($u['username']) ?></div>
                          </div>
                        </div>
                      </td>
                      <td>
                        <div style="font-size: 0.84rem; font-weight: 600; color: #1e293b;">
                          <?= htmlspecialchars(!empty($u['location_name']) ? $u['location_name'] : 'All Stations') ?></div>
                        <div style="font-size: 0.74rem; color: #64748b;">
                          <?= htmlspecialchars(!empty($u['location_name']) ? ($u['department'] ?? 'General') : 'All') ?></div>
                      </td>
                      <td>
                        <?php if ($u['role_name'] === 'super_admin'): ?>
                          <span class="badge-super-admin"
                            style="font-size: 0.72rem; padding: 2px 8px; border-radius: 4px; font-weight: 700;"><?= htmlspecialchars($u['role_display_name']) ?></span>
                        <?php else: ?>
                          <span class="desk-badge badge-draft"
                            style="font-size: 0.72rem; font-weight: 700;"><?= htmlspecialchars($u['role_display_name']) ?></span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="desk-badge <?= ($u['status'] === 'active') ? 'badge-approved' : 'badge-danger' ?>">
                          <?= ucfirst(htmlspecialchars($u['status'])) ?>
                        </span>
                      </td>
                      <td style="color: #64748b; font-size: 0.82rem;"><?= substr($u['created_at'], 0, 10) ?></td>
                      <td style="text-align: right; white-space: nowrap;">
                        <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.openEditUserModal(<?= htmlspecialchars(json_encode([
                          'id' => $u['id'],
                          'full_name' => $u['full_name'],
                          'username' => $u['username'],
                          'email' => $u['email'],
                          'role_id' => $u['role_id'],
                          'location_id' => $u['location_id'] ?? '',
                          'department' => $u['department'] ?? '',
                          'status' => $u['status']
                        ])) ?>)">
                          Edit
                        </button>
                        <?php if ((int) $u['id'] !== (int) Auth::id() && !in_array($u['role_name'] ?? '', ['super_admin', 'code_admin', 'technical_officer'], true)): ?>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteUser(<?= $u['id'] ?>, '<?= addslashes(htmlspecialchars($u['full_name'])) ?>')">
                            Delete
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 4: USER ROLES & CODES -->
        <div id="admin-sub-roles" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Defined User Roles &amp;
                  Operational Designations</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Manage designations, role codes, tab
                  access scopes and assigned staff</div>
              </div>
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                onclick="Desk.openModal('createRoleModal')">
                + Add Role
              </button>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Role Title / Name</th>
                    <th>Role Code</th>
                    <th>Role Identifier</th>
                    <th>Assigned Station / Dept</th>
                    <th>Tab Access</th>
                    <th>Assigned Staff</th>
                    <th style="text-align: right;">Actions</th>
                  </tr>
                </thead>
                <tbody id="rolesTableBody">
                  <?php
                  $allPermKeys = \App\Models\Permission::getAllPermissionKeys();
                  $totalPerms = count($allPermKeys);
                  foreach ($allRoles as $r):
                    $roleId = (int) $r['id'];
                    $enabledCount = 0;
                    foreach ($allPermKeys as $k) {
                      if (isset($permissionsMatrix[$k][$roleId])) {
                        if ((int) $permissionsMatrix[$k][$roleId] === 1)
                          $enabledCount++;
                      } else {
                        $enabledCount++;
                      }
                    }
                    $roleCodeVal = !empty($r['code']) ? $r['code'] : strtoupper($r['name']);
                    ?>
                    <tr id="role-row-<?= $r['id'] ?>">
                      <td>
                        <strong
                          style="color: #0f172a; font-size: 0.92rem;"><?= htmlspecialchars($r['display_name']) ?></strong>
                        <?php if (!empty($r['description'])): ?>
                          <div style="font-size: 0.76rem; color: #64748b; margin-top: 2px;">
                            <?= htmlspecialchars($r['description']) ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="desk-badge"
                          style="font-family: monospace; font-size: 0.82rem; font-weight: 700; background: #650b2b; color: #ffffff; padding: 3px 8px; border-radius: 4px;">
                          <?= htmlspecialchars($roleCodeVal) ?>
                        </span>
                      </td>
                      <td><code><?= htmlspecialchars($r['name']) ?></code></td>
                      <td><span
                          style="font-size: 0.82rem; color: #475569;"><?= htmlspecialchars($r['location_name'] ?? 'All Stations (Global)') ?></span>
                      </td>
                      <td>
                        <button type="button" class="desk-btn desk-btn-default desk-btn-sm"
                          style="font-size: 0.76rem; font-weight: 600;" onclick="Desk.openEditRoleModal(<?= htmlspecialchars(json_encode([
                            'id' => $r['id'],
                            'name' => $r['name'],
                            'code' => $roleCodeVal,
                            'display_name' => $r['display_name'],
                            'description' => $r['description'] ?? '',
                            'location_id' => $r['location_id'] ?? '',
                            'department_id' => $r['department_id'] ?? ''
                          ])) ?>)">
                          <span style="color: #650b2b; font-weight: 700;"><?= $enabledCount ?>/<?= $totalPerms ?></span>
                          Tabs &bull; Configure
                        </button>
                      </td>
                      <td><strong style="color: #650b2b;"><?= (int) ($r['user_count'] ?? 0) ?></strong> Members</td>
                      <td style="text-align: right; white-space: nowrap;">
                        <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.openEditRoleModal(<?= htmlspecialchars(json_encode([
                          'id' => $r['id'],
                          'name' => $r['name'],
                          'code' => $roleCodeVal,
                          'display_name' => $r['display_name'],
                          'description' => $r['description'] ?? '',
                          'location_id' => $r['location_id'] ?? '',
                          'department_id' => $r['department_id'] ?? ''
                        ])) ?>)">
                          Edit
                        </button>
                        <?php if ((int)$r['id'] !== 1): ?>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteRole(<?= $r['id'] ?>, '<?= addslashes(htmlspecialchars($r['display_name'])) ?>')">
                            Delete
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 5: PERMISSIONS MATRIX -->
        <div id="admin-sub-matrix" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header"
              style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">User Permissions &amp; Access
                  Matrix</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Interactive ON/OFF access control across
                  all ERP workspaces, workflow tabs and reports</div>
              </div>
              <div style="display: flex; gap: 8px; align-items: center;">
                <span style="font-size: 0.8rem; color: #64748b; font-weight: 600;">Horizontal Scroll:</span>
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" id="btnScrollMatrixLeft"
                  title="Scroll Matrix Left">
                  &larr; Left
                </button>
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" id="btnScrollMatrixRight"
                  title="Scroll Matrix Right">
                  Right &rarr;
                </button>
              </div>
            </div>

            <!-- Permissions Matrix Table -->
            <div id="usersMatrixWrap" class="matrix-table-wrap">
              <table class="matrix-table">
                <thead>
                  <!-- Tier 1: Station / Location Colspan Headers -->
                  <tr>
                    <th rowspan="2" class="matrix-nav-col"
                      style="vertical-align: middle; background: #f8fafc; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #e2e8f0; font-weight: 700; color: #1e293b;">
                      System Navigation Tab / Sub-Tab
                    </th>
                    <?php if (empty($groupedUsersByStation)): ?>
                      <th
                        style="text-align: center; color: #94a3b8; padding: 16px 20px; font-weight: normal; font-size: 0.82rem;">
                        No operational user accounts created yet. Use the <strong>User Accounts</strong> tab above to create
                        users and configure their tab access matrix.
                      </th>
                    <?php else: ?>
                      <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                        <th colspan="<?= count($stUsers) ?>"
                          style="text-align: center; background: #f1f5f9; color: #334155; font-weight: 700; font-size: 0.74rem; letter-spacing: 0.5px; border-bottom: 1px solid #cbd5e1; border-left: 2px solid #cbd5e1; padding: 6px 8px; white-space: nowrap;">
                          <?= htmlspecialchars($stationName ?: 'All Stations (Global)') ?>
                        </th>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tr>
                  <!-- Tier 2: User Account Headers -->
                  <tr>
                    <?php if (empty($groupedUsersByStation)): ?>
                      <th style="display: none;"></th>
                    <?php else: ?>
                      <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                        <?php foreach ($stUsers as $idx => $u): ?>
                          <th class="matrix-user-col"
                            style="text-align: center; background: #ffffff; padding: 6px 4px; white-space: nowrap; border-bottom: 1px solid #cbd5e1; <?= ($idx === 0) ? 'border-left: 2px solid #cbd5e1;' : '' ?>">
                            <div
                              style="font-size: 0.82rem; font-weight: 700; color: #0f172a; margin-bottom: 2px; text-transform: uppercase;">
                              <?= htmlspecialchars($u['username']) ?>
                            </div>
                            <div>
                              <span class="desk-badge badge-draft" style="font-size: 0.62rem; padding: 1px 4px;">
                                <?= htmlspecialchars($u['role_display_name'] ?? 'User') ?>
                              </span>
                            </div>
                          </th>
                        <?php endforeach; ?>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($permissionCategories as $categoryName => $perms): ?>
                    <tr class="matrix-category-row">
                      <td class="matrix-nav-col"
                        style="background: #fdf2f5 !important; border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;">
                        <strong style="color: #650b2b;"><?= htmlspecialchars($categoryName) ?></strong>
                      </td>
                      <?php if (empty($groupedUsersByStation)): ?>
                        <td style="background: #fdf2f5 !important; border-bottom: 1px solid #e2e8f0;"></td>
                      <?php else: ?>
                        <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                          <?php foreach ($stUsers as $idx => $u): ?>
                            <td class="matrix-user-col"
                              style="background: #fdf2f5 !important; border-bottom: 1px solid #e2e8f0; <?= ($idx === 0) ? 'border-left: 2px solid #cbd5e1;' : 'border-left: 1px solid #f1f5f9;' ?>">
                            </td>
                          <?php endforeach; ?>
                        <?php endforeach; ?>
                      <?php endif; ?>
                    </tr>

                    <?php foreach ($perms as $permKey => $permMeta):
                      $level = $permMeta['level'] ?? 1;
                      $levelClass = 'matrix-level-' . $level;
                      ?>
                      <tr>
                        <td class="<?= $levelClass ?> matrix-nav-col" style="border-right: 1px solid #e2e8f0;">
                          <span class="matrix-perm-title"><?= htmlspecialchars($permMeta['label']) ?></span>
                        </td>
                        <?php if (empty($groupedUsersByStation)): ?>
                          <td style="text-align: center; color: #cbd5e1; font-size: 0.8rem; padding: 4px;">—</td>
                        <?php else: ?>
                          <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                            <?php foreach ($stUsers as $idx => $u):
                              if (isset($userPermissionsMatrix[$permKey][$u['id']])) {
                                $isGranted = ((int) $userPermissionsMatrix[$permKey][$u['id']] === 1);
                              } elseif (isset($permissionsMatrix[$permKey][$u['role_id']])) {
                                $isGranted = ((int) $permissionsMatrix[$permKey][$u['role_id']] === 1);
                              } else {
                                $isGranted = true;
                              }
                              ?>
                              <td class="matrix-user-col"
                                style="text-align: center; padding: 4px 3px; <?= ($idx === 0) ? 'border-left: 2px solid #f1f5f9;' : '' ?>">
                                <label class="matrix-switch"
                                  title="Toggle <?= htmlspecialchars($permMeta['label']) ?> for <?= htmlspecialchars($u['username']) ?>">
                                  <input type="checkbox" class="matrix-perm-toggle" data-user-id="<?= $u['id'] ?>"
                                    data-permission-key="<?= htmlspecialchars($permKey) ?>"
                                    data-target-name="<?= htmlspecialchars($u['username']) ?>"
                                    data-perm-label="<?= htmlspecialchars($permMeta['label']) ?>" <?= $isGranted ? 'checked' : '' ?>>
                                  <span class="matrix-slider"></span>
                                </label>
                              </td>
                            <?php endforeach; ?>
                          <?php endforeach; ?>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 6: SECTIONS, SUPPLIERS & COST CENTERS -->
        <div id="admin-sub-lookups" class="admin-sub-pane">
          <div style="margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
              <div style="display: flex; align-items: center; gap: 8px;">
                <label style="font-size: 0.85rem; font-weight: 600; color: #334155; margin: 0;">Power Station:</label>
                <select id="adminLookupsLocationSelect" class="desk-form-control" style="width: auto; min-width: 210px; padding: 6px 12px; font-weight: 600;" onchange="Desk.loadAdminLookups()">
                  <?php foreach (($locations ?? []) as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>" <?= ((int) $loc['id'] === (int) ($currentUser['location_id'] ?? 1)) ? 'selected' : '' ?>>
                      <?= htmlspecialchars(($loc['code'] ?? '') . ' - ' . ($loc['name'] ?? '')) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div style="display: flex; align-items: center; gap: 8px;">
                <label style="font-size: 0.85rem; font-weight: 600; color: #334155; margin: 0;">Select Category:</label>
                <select id="adminLookupsSubSelect" class="desk-form-control" style="width: auto; min-width: 220px; padding: 6px 12px; font-weight: 600;" onchange="Desk.switchAdminLookupSub(this.value)">
                  <option value="section">Cost Codes</option>
                  <option value="supplier">Predefined Suppliers</option>
                  <option value="dept_id">Cost Center</option>
                  <option value="my_prj_dest_dept">My Project</option>
                  <option value="issue_section">Sections</option>
                </select>
              </div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex: 1; max-width: 380px;">
              <input type="text" id="adminLookupsSearchInput" class="desk-form-control" placeholder="Search added items (code, name, status)..."
                oninput="Desk.filterAdminLookups(this.value)" style="width: 100%; padding: 6px 12px;">
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="const el=document.getElementById('adminLookupsSearchInput'); if(el){el.value=''; Desk.filterAdminLookups('');}" title="Clear search">Clear</button>
            </div>
          </div>

          <div>
            <!-- 1. Cost Codes -->
            <div id="admin-lookup-pane-section" class="desk-card admin-lookup-pane" style="display: block;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Cost Codes</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Material Issues &rarr; Issue To: Section &rarr; Cost Code</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('section')">+ Add Cost Code</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Cost Code Title</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminSectionsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 2. Predefined Suppliers -->
            <div id="admin-lookup-pane-supplier" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Predefined Suppliers</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Get Items From -> Purchase Order</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('supplier')">+ Add Supplier</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Supplier Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminSuppliersTableBody">
                    <tr><td colspan="3" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 3. Cost Centers -->
            <div id="admin-lookup-pane-cost_center" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Cost Centers</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Get Items From -> Cost Center</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('cost_center')">+ Add Cost Center</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminCostCentersTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 4. Dept IDs (Issue To -> Cost Center) -->
            <div id="admin-lookup-pane-dept_id" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Cost Center</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in GRN &rarr; Receipt From: Cost Center &amp; Material Issues &rarr; Issue To: Cost Center (Active items only)</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('dept_id')">+ Add Cost Center</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Cost Center Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminDeptIdsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 5. My Prj Dest Dept (Issue To -> My Project) -->
            <div id="admin-lookup-pane-my_prj_dest_dept" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">My Project</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Material Issues &rarr; Issue To: My Project dropdown (Active items only)</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('my_prj_dest_dept')">+ Add My Project</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>My Project Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminMyPrjDestDeptsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 6. Sections (Issue To -> Section) -->
            <div id="admin-lookup-pane-issue_section" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Sections (Issue To &rarr; Section)</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Material Issues &rarr; Issue To: Section &rarr; Section dropdown (Active items only)</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('issue_section')">+ Add Section</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Section Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminIssueSectionsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <!-- TEMPORARY DEMO TAB: FIFO PROCESS MONITOR -->
    <div id="tab-fifo-monitor" class="tab-pane" style="display: none;">
      <div class="desk-page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <div>
          <h1>FIFO Process Monitor <span class="desk-badge badge-draft" style="font-size:0.72rem; vertical-align:middle;">Live Demo View</span></h1>
          <p>Visual demonstration of GRN &amp; Issue workflows, FIFO batch layers, and exact batch restoration on cancellation.</p>
        </div>
        <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
          <select id="fifoMonitorSkuFilter" class="desk-form-control" style="min-width:220px; height:36px;" onchange="Desk.loadFifoMonitor()">
            <option value="">All Items (SKUs)</option>
          </select>
          <label style="display:flex; align-items:center; gap:6px; font-size:0.84rem; font-weight:600; color:#334155; cursor:pointer;">
            <input type="checkbox" id="fifoMonitorAutoRefresh" onchange="Desk.toggleFifoMonitorAuto(this.checked)">
            Auto-Refresh (5s)
          </label>
          <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.loadFifoMonitor()">Refresh Now</button>
        </div>
      </div>

      <!-- GRN & Issue All Sub-parts Flowcards -->
      <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(420px, 1fr)); gap:16px; margin-bottom:20px;">
        <div class="desk-card" style="padding:18px;">
          <h3 style="margin:0 0 10px 0; font-size:1rem; color:#0f172a;">1. GRN (Goods Receipt) — All Sub-parts Flow</h3>
          <div id="monitorGrnPipeline" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; font-size:0.82rem;"></div>
          <div style="margin-top:10px; font-size:0.78rem; color:#64748b;">
            Side Flows: <strong>Unposted Document Edit</strong> &bull; <strong>Unposted Cancellation</strong> &bull; <strong>Posted Cancellation</strong>
          </div>
        </div>
        <div class="desk-card" style="padding:18px;">
          <h3 style="margin:0 0 10px 0; font-size:1rem; color:#0f172a;">2. Material Issue — All Sub-parts Flow</h3>
          <div id="monitorIssuePipeline" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; font-size:0.82rem;"></div>
          <div style="margin-top:10px; font-size:0.78rem; color:#64748b;">
            Side Flows: <strong>Issue Edit</strong> &bull; <strong>Unposted Cancellation</strong> &bull; <strong>Posted Cancellation (Exact Batch Restore)</strong>
          </div>
        </div>
      </div>

      <!-- Live GRN Batch Layers -->
      <div class="desk-card" style="margin-bottom:20px;">
        <div class="desk-card-header">
          <div>
            <h3 class="desk-card-title">Live GRN FIFO Batch Queue (Oldest First &rarr; Issued First)</h3>
            <p class="desk-card-subtitle">Original Received Qty never changes. Free/Remaining Qty updates on Issue and restores to exact batch on Cancel.</p>
          </div>
        </div>
        <div class="desk-table-wrap">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Batch No</th>
                <th>Received Date</th>
                <th>SKU / Item</th>
                <th style="text-align:right;">Original GRN Qty</th>
                <th style="text-align:right;">Free / Remaining Qty</th>
                <th style="text-align:right;">Unit Cost</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="monitorBatchesBody">
              <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:16px;">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Live Issue -> GRN Batch Allocation Trace -->
      <div class="desk-card">
        <div class="desk-card-header">
          <div>
            <h3 class="desk-card-title">Live Issue &rarr; GRN Batch Allocation &amp; Cancellation Trace</h3>
            <p class="desk-card-subtitle">Shows exact GRN batch deductions per Issue. Cancelled Issues restore quantities back to those exact batches.</p>
          </div>
        </div>
        <div class="desk-table-wrap">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Issue Doc No</th>
                <th>SKU / Item</th>
                <th>From GRN Batch (Date)</th>
                <th style="text-align:right;">Qty Taken</th>
                <th>Status</th>
                <th>Created At</th>
                <th>Cancelled At</th>
              </tr>
            </thead>
            <tbody id="monitorAllocationsBody">
              <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:16px;">Loading...</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <!-- POWER STATION ADDED ITEMS QR CODES TAB -->
  <div id="tab-station-qr" class="tab-pane" style="display: none;">
    <div class="desk-page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
      <div>
        <h1>Station Item QR Codes</h1>
        <p>QR codes for items added to this Power Station only (encoded with raw item code for scanner gun).</p>
      </div>
      <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
        <input type="text" id="stationQrSearchInput" class="desk-form-control" placeholder="Search code or name..." style="min-width:220px; height:36px;" oninput="Desk.renderStationQrGrid()">
        <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadStationQrTab()">Refresh</button>
        <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.printAllStationQrs()">Print All QR Labels</button>
      </div>
    </div>

    <div class="desk-card" style="padding:18px;">
      <div id="stationQrCountBadge" style="font-size:12.5px; color:#475569; margin-bottom:12px;">Loading...</div>
      <div class="desk-table-wrap">
        <table class="desk-table">
          <thead>
            <tr>
              <th style="width:50px; text-align:center;">#</th>
              <th style="width:150px;">Item Code</th>
              <th style="width:140px;">Raw Code (QR)</th>
              <th>Item Name</th>
              <th style="width:80px;">UOM</th>
              <th style="width:190px; text-align:right;">QR Actions</th>
            </tr>
          </thead>
          <tbody id="stationQrGrid">
            <tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:24px;">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Built-in QR Code Label Modal -->
  <div id="modalQrLabel" class="desk-modal-backdrop" style="display: none;">
    <div class="desk-modal" style="max-width: 360px;">
      <div class="desk-modal-header">
        <h3 style="margin: 0;">Item QR Code Label</h3>
        <button type="button" class="desk-modal-close" onclick="Desk.closeModal('modalQrLabel')">&times;</button>
      </div>
      <div class="desk-modal-body" style="text-align: center; padding: 20px;">
        <div id="qrLabelPrintArea" style="display: inline-flex; align-items: center; gap: 3mm; border: 1px dashed #94a3b8; border-radius: 4px; padding: 2.5mm 3mm; background: #fff; text-align: left;">
          <div id="qrCodeCanvasBox" style="width: 12mm; height: 12mm; flex-shrink: 0; display: flex; align-items: center; justify-content: center;"></div>
          <div style="line-height: 1.25;">
            <div id="qrLabelFormattedCode" style="font-family: monospace; font-weight: 800; font-size: 9pt; color: #0f172a;"></div>
            <div id="qrLabelRawCode" style="font-family: monospace; font-size: 7.5pt; color: #475569;"></div>
            <div id="qrLabelItemName" style="font-size: 7.5pt; font-weight: 600; color: #1e293b; margin-top: 1px; max-width: 45mm; word-break: break-word;"></div>
          </div>
        </div>
      </div>
      <div class="desk-modal-footer">
        <button type="button" class="desk-btn desk-btn-default" onclick="Desk.closeModal('modalQrLabel')">Close</button>
        <button type="button" class="desk-btn desk-btn-primary" onclick="Desk.printQrLabel()">Print QR Label</button>
      </div>
    </div>
  </div>

  <!-- Camera QR Scanner Modal -->
  <div id="modalCameraQr" class="desk-modal-backdrop" style="display: none;">
    <div class="desk-modal" style="max-width: 420px;">
      <div class="desk-modal-header">
        <h3 style="margin: 0;">Camera QR Code Scanner</h3>
        <button type="button" class="desk-modal-close" onclick="Desk.closeCameraQrModal()">&times;</button>
      </div>
      <div class="desk-modal-body" style="text-align: center; padding: 16px;">
        <div id="cameraQrReader" style="width: 100%; max-width: 360px; margin: 0 auto; border-radius: 8px; overflow: hidden;"></div>
        <div id="cameraQrStatus" style="font-size: 12px; color: #64748b; margin-top: 10px;">Point a QR code at your camera...</div>
      </div>
      <div class="desk-modal-footer">
        <button type="button" class="desk-btn desk-btn-default" onclick="Desk.closeCameraQrModal()">Close</button>
      </div>
    </div>
  </div>

  <!-- TAB 1: REQUEST MATERIALS (MATERIAL REQUISITION ENTRY) -->
  <div id="tab-request-materials" class="tab-pane" style="display: none;">
    <div class="desk-page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
      <div>
        <h1>Request Materials</h1>
        <p>Plan and request all required materials for a job regardless of current store stock. Validation &amp; Approval happen on this Requisition.</p>
      </div>
    </div>

    <div class="desk-card" style="padding: 20px;">
      <form id="formMaterialRequisition" onsubmit="event.preventDefault(); Desk.submitRequisition(false);">
        <div id="reqEditBanner" style="display: none; align-items: center; justify-content: space-between; gap: 12px; background: #eff6ff; border: 1px solid #93c5fd; color: #1e40af; border-radius: 6px; padding: 10px 14px; margin-bottom: 14px;">
          <div style="font-size: 13px;">Editing Requisition <strong id="reqEditBannerNo"></strong> (Unverified — changes will update this request)</div>
          <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.cancelEditRequisition()">Cancel Edit</button>
        </div>
        <!-- Current Date & Required Date -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 18px; margin-bottom: 16px;">
          <div style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 12px;">Dates</div>
          <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px;">
            <div>
              <label class="frappe-label">Current Date <span style="color:#e02424;">*</span> <span style="font-size:11px; color:#64748b; font-weight:400;">(System Date)</span></label>
              <input type="date" id="reqDeliveryDate" class="frappe-control" value="<?= date('Y-m-d') ?>" readonly tabindex="-1"
                style="background: #f1f5f9; color: #334155; font-weight: 600; cursor: not-allowed;">
            </div>
            <div>
              <label class="frappe-label">Required Date <span style="color:#e02424;">*</span></label>
              <input type="date" id="reqDateInput" class="frappe-control" value="<?= date('Y-m-d') ?>" required>
            </div>
          </div>
        </div>

        <!-- Issue To & Select Warehouse -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px;">
          <div>
            <label class="frappe-label">Request To <span style="color:#e02424;">*</span></label>
            <select id="reqIssueToSelect" class="frappe-control frappe-select" required onchange="Desk.onReqIssueToChange(this.value)">
              <option value="">-- Select Request To --</option>
              <option value="Cost Center">Cost Center</option>
              <option value="Warehouse">Warehouse</option>
              <option value="My Project">My Project</option>
              <option value="Section">Section</option>
            </select>
          </div>
          <div>
            <label class="frappe-label">Select Warehouse <span style="color:#e02424;">*</span></label>
            <select id="reqWarehouseSelect" class="frappe-control" required>
              <option value="">-- Select Warehouse --</option>
            </select>
          </div>
        </div>

        <!-- Dynamic Issue To Details (Request Materials) -->
        <div id="reqIssueToDynamicSection" style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 16px;">
          <div id="reqIssueToDynamicTitle" style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px;">Request To Details</div>
          <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
            <div id="reqIssueToGrp_costCenter" class="req-issue-to-grp" style="display: none;">
              <label class="frappe-label">Dept Id</label>
              <select id="reqIssueToCostCenterSelect" class="frappe-control frappe-select">
                <option value="">-- Select Dept Id --</option>
              </select>
            </div>
            <div id="reqIssueToGrp_myProject" class="req-issue-to-grp" style="display: none;">
              <label class="frappe-label">My Project</label>
              <select id="reqIssueToMyProjectSelect" class="frappe-control frappe-select">
                <option value="">-- Select My Project --</option>
              </select>
            </div>
            <div id="reqIssueToGrp_section" class="req-issue-to-grp" style="display: none;">
              <label class="frappe-label">Section</label>
              <select id="reqIssueToSectionSelect" class="frappe-control frappe-select">
                <option value="">-- Select Section --</option>
              </select>
            </div>
            <div id="reqIssueToGrp_costCode" class="req-issue-to-grp" style="display: none;">
              <label class="frappe-label">Cost Code</label>
              <select id="reqIssueToCostCodeSelect" class="frappe-control frappe-select">
                <option value="">-- Select Cost Code --</option>
              </select>
            </div>
          </div>
        </div>

        <!-- Reference Data (REF 1 - REF 4) -->
        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-bottom: 18px;">
          <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 12px; flex-wrap: wrap;">
            <div style="font-size: 13px; font-weight: 600; color: #1f272e;">Reference Data</div>
            <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: #2563eb; cursor: pointer; user-select: none;">
              <input type="checkbox" id="reqExtraRefToggle" onchange="Desk.toggleReqExtraRefs(this.checked)">
              Add REF 3 &amp; REF 4
            </label>
          </div>
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
            <div>
              <label class="frappe-label">REF 1 :</label>
              <input type="text" id="reqRef1" class="frappe-control" placeholder="">
            </div>
            <div>
              <label class="frappe-label">REF 2 :</label>
              <input type="text" id="reqRef2" class="frappe-control" placeholder="">
            </div>
            <div id="reqExtraRefGroup" style="display: none; grid-column: 1 / -1; grid-template-columns: 1fr 1fr; gap: 14px;">
              <div>
                <label class="frappe-label">REF 3 :</label>
                <input type="text" id="reqRef3" class="frappe-control" placeholder="">
              </div>
              <div>
                <label class="frappe-label">REF 4 :</label>
                <input type="text" id="reqRef4" class="frappe-control" placeholder="">
              </div>
            </div>
          </div>
        </div>

        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
          <label class="frappe-label" style="margin:0; font-weight:700;">Requested Items (0 Store Stock Allowed)</label>
        </div>
        <div class="desk-table-wrap" style="border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 10px;">
          <table class="desk-table">
            <thead>
              <tr>
                <th style="width:45px; text-align:center;">#</th>
                <th>Item Code &amp; Name <span style="color:#e02424;">*</span></th>
                <th style="width:90px;">UOM</th>
                <th style="width:110px; text-align:right;">Avail Qty</th>
                <th style="width:110px; text-align:right;">Pending Qty</th>
                <th style="width:150px; text-align:right;">Requested Qty <span style="color:#e02424;">*</span></th>
                <th style="width:55px; text-align:center;">Remove</th>
              </tr>
            </thead>
            <tbody id="reqItemsBody"></tbody>
          </table>
        </div>
        <div style="margin-bottom: 18px;">
          <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.addReqRow()">+ Add Item Row</button>
        </div>

        <!-- Reference and Remarks (matches Issue Entry bottom section) -->
        <div style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 18px 20px; margin-bottom: 18px;">
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 32px;">
            <div>
              <div style="margin-bottom: 0;">
                <label class="frappe-label">Designation</label>
                <input type="text" id="reqPartyName" class="frappe-control" placeholder="Enter Designation...">
              </div>
            </div>
            <div>
              <div style="margin-bottom: 0;">
                <label class="frappe-label">Remarks / Note</label>
                <textarea id="reqRemarksInput" class="frappe-control" style="height: 72px; padding: 6px 10px; resize: vertical;" placeholder="Add internal remarks..."></textarea>
              </div>
            </div>
          </div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:10px;">
          <button type="button" class="desk-btn desk-btn-default" onclick="Desk.submitRequisition(true)">Save Draft</button>
          <button type="submit" id="reqSubmitBtn" class="desk-btn desk-btn-primary">Send Request (Submit for Validation)</button>
        </div>
      </form>
    </div>
  </div>

  <!-- TAB 2: SENT MATERIAL REQUESTS (READ-ONLY SHOW TAB) -->
  <div id="tab-sent-requests" class="tab-pane" style="display: none;">
    <div class="desk-page-header" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
      <div>
        <h1>Sent Material Requests</h1>
        <p>View all sent Material Requisitions, their current approval status, and issued quantities.</p>
      </div>
      <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
        <select id="sentReqStatusFilter" class="desk-form-control" style="min-width:190px; height:36px;" onchange="Desk.loadSentRequests()">
          <option value="All">All Statuses</option>
          <option value="Pending Validation">Pending Validation</option>
          <option value="Validated">Validated</option>
          <option value="Approved">Approved</option>
          <option value="Partially Issued">Partially Issued</option>
          <option value="Completed">Completed</option>
          <option value="Closed">Closed</option>
          <option value="Draft">Draft</option>
        </select>
        <button type="button" class="desk-btn desk-btn-default btn-sm" onclick="Desk.loadSentRequests()">Refresh</button>
      </div>
    </div>

    <div class="desk-card">
      <div class="desk-table-wrap">
        <table class="desk-table">
          <thead>
            <tr>
              <th>Req No</th>
              <th>Date</th>
              <th>Dept / Cost Center</th>
              <th>Warehouse</th>
              <th style="text-align:center;">Issued / Requested</th>
              <th>Status</th>
              <th style="text-align:right;">View</th>
            </tr>
          </thead>
          <tbody id="sentRequestsTableBody">
            <tr><td colspan="7" style="text-align:center; color:#94a3b8; padding:24px;">Loading...</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  </main>
</div>


<!-- Admin Lookup Add/Edit Modal (Section, Supplier, Cost Center) -->
<div id="adminLookupModal" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal" style="max-width: 440px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header" style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 id="adminLookupModalTitle" style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Add Item</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeModal('adminLookupModal')">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 20px 24px;">
      <input type="hidden" id="adminLookupType" value="">
      <input type="hidden" id="adminLookupId" value="0">
      <div id="adminLookupCodeGroup" style="margin-bottom: 14px;">
        <label class="frappe-label">Code <span style="color: #e02424;">*</span></label>
        <input type="text" id="adminLookupCode" class="frappe-control" placeholder="e.g. 831.10 or SEC-01">
      </div>
      <div style="margin-bottom: 14px;">
        <label class="frappe-label" id="adminLookupNameLabel">Name / Title <span style="color: #e02424;">*</span></label>
        <input type="text" id="adminLookupName" class="frappe-control" placeholder="Enter name or title">
      </div>
      <div>
        <label class="frappe-label">Status</label>
        <select id="adminLookupStatus" class="frappe-control frappe-select">
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
    </div>
    <div class="desk-modal-footer" style="border-top: 1px solid #e2e8f0; padding: 14px 24px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeModal('adminLookupModal')">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.saveAdminLookup()">Save</button>
    </div>
  </div>
</div>

<!-- ==============================================================
     FRAPPE STOCK ENTRY SELECTION MODALS
     ============================================================== -->

<!-- Modal 1: Add Multiple Items -->
<div id="modalStockEntryAddMultiple" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal" style="max-width: 680px; width: 90%; border-radius: 8px; background: #fff;">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Add Multiple Items</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeAddMultipleModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 16px 20px;">
      <div style="margin-bottom: 12px;">
        <input type="text" id="seAddMultipleSearch" class="frappe-control"
          placeholder="Filter items by SKU, Part No, Description..." oninput="Desk.filterAddMultipleList(this.value)">
      </div>
      <div style="max-height: 320px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px;">
        <table class="frappe-table" id="seAddMultipleTable">
          <thead>
            <tr>
              <th style="width: 36px; text-align: center;"><input type="checkbox" id="seAddMultipleCheckAll"
                  onchange="Desk.toggleAddMultipleAll(this.checked)"></th>
              <th>Item Code / Description</th>
              <th style="width: 80px; text-align: center;">UOM</th>
              <th style="width: 110px; text-align: right;">Unit Rate</th>
            </tr>
          </thead>
          <tbody id="seAddMultipleBody"></tbody>
        </table>
      </div>
    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 12px 20px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeAddMultipleModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmAddMultiple()">Add Selected
        Items</button>
    </div>
  </div>
</div>

<!-- Modal 2: Get Items From Cost Center -->

<!-- Modal: Select Purchase Order with Predefined Suppliers -->
<div id="modalGetItemsFromPO" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal"
    style="max-width: 660px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Select Purchase Order &amp; Supplier
      </h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closePoSelectionModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 22px 26px;">

      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Predefined Supplier <span style="color: #e02424;">*</span></label>
        <select id="modalPoSupplierSelect" class="frappe-control frappe-select" style="font-weight: 500;"
          onchange="Desk.onModalSupplierChanged(this.value)">
          <option value="">-- Select Predefined Supplier --</option>
        </select>
      </div>

      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Target Warehouse</label>
        <select id="modalPoWarehouseSelect" class="frappe-control frappe-select" style="width: 100%; max-width: 100%;">
          <option value="" selected>-- Select Warehouse --</option>
          <?php if (!empty($departments)): foreach ($departments as $dept): if (($dept['status'] ?? '') === 'active'):
            $whLabel = trim(($dept['code'] ?? '') . ' -- ' . ($dept['name'] ?? ''), ' -');
          ?>
            <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
          <?php endif; endforeach; endif; ?>
        </select>
      </div>

      <div style="margin-bottom: 8px;">
        <label class="frappe-label">Purchase Order Ref <span style="color: #e02424;">*</span></label>
        <input type="text" id="modalPoRefInput" class="frappe-control" placeholder="e.g. PO-2026-081"
          value="PO-2026-081">
      </div>

    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closePoSelectionModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmGetItemsFromPO()">Apply to Stock
        Entry</button>
    </div>
  </div>
</div>

<div id="modalGetItemsFromCostCenter" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal"
    style="max-width: 540px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Select Receipt Dept</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeCostCenterSelectionModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 22px 26px;">
      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Receipt Dept <span style="color: #e02424;">*</span></label>
        <select id="modalCostCenterSelector" class="frappe-control frappe-select"
          style="font-weight: 500; width: 100%;">
          <option value="">-- Select Receipt Dept --</option>
        </select>
      </div>
      <div>
        <label class="frappe-label">Target Warehouse</label>
        <select id="modalCostCenterWarehouseSelect" class="frappe-control frappe-select"
          style="width: 100%; max-width: 100%;">
          <option value="" selected>-- Select Warehouse --</option>
          <?php if (!empty($departments)): foreach ($departments as $dept): if (($dept['status'] ?? '') === 'active'):
            $whLabel = trim(($dept['code'] ?? '') . ' -- ' . ($dept['name'] ?? ''), ' -');
          ?>
            <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
          <?php endif; endforeach; endif; ?>
        </select>
      </div>
    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeCostCenterSelectionModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmGetItemsFromCostCenter()">Apply
        Receipt Dept</button>
    </div>
  </div>
</div>

<!-- Modal 5: Search Station & Master Codebase for No-Code Requisition Item -->
<div id="issueNoCodeSearchModal" class="desk-modal-backdrop" style="display: none; position: fixed; inset: 0; align-items: center; justify-content: center; background: rgba(15, 23, 42, 0.45); z-index: 10050; padding: 16px;">
  <div class="desk-modal" style="max-width: 780px; width: 95%; max-height: 90vh; display: flex; flex-direction: column; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.22); overflow: hidden;">
    <div class="desk-modal-header" style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;">
      <div>
        <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a;">Search Codebase for Requested Item</h3>
        <div id="issueNoCodeSearchSubtitle" style="font-size: 12px; color: #64748b; margin-top: 2px;"></div>
      </div>
      <button type="button" class="desk-modal-close" onclick="Desk.closeNoCodeSearchModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 18px 22px; overflow-y: auto;">
      <div style="display: flex; gap: 8px; margin-bottom: 14px;">
        <input type="text" id="issueNoCodeSearchInput" class="frappe-control" placeholder="Search by item name or code..."
          oninput="Desk.onNoCodeSearchInput(this.value)" style="flex: 1;">
        <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.runNoCodeSearch(document.getElementById('issueNoCodeSearchInput').value)">Search</button>
      </div>

      <!-- 1. Power Station Codebase -->
      <div style="margin-bottom: 16px;">
        <div style="font-size: 12.5px; font-weight: 700; color: #0f766e; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center;">
          <span>1. Power Station Codebase (Already Added to This Station)</span>
          <span id="noCodeStationCount" class="desk-badge badge-draft">0</span>
        </div>
        <div id="noCodeStationResults" style="border: 1px solid #e2e8f0; border-radius: 6px; max-height: 180px; overflow-y: auto; background: #fff;"></div>
      </div>

      <!-- 2. Global Master Catalog & Requested Codes -->
      <div style="margin-bottom: 14px;">
        <div style="font-size: 12.5px; font-weight: 700; color: #1d4ed8; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center;">
          <span>2. Global Master Catalog &amp; Requested Codes (Not Yet in Station)</span>
          <span id="noCodeMasterCount" class="desk-badge badge-draft">0</span>
        </div>
        <div id="noCodeMasterResults" style="border: 1px solid #e2e8f0; border-radius: 6px; max-height: 180px; overflow-y: auto; background: #fff;"></div>
      </div>

      <!-- 3. Request New Code Fallback -->
      <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 12px; background: #fef9c3; border: 1px solid #fde047; border-radius: 6px; flex-wrap: wrap;">
        <div style="font-size: 12px; color: #854d0e;">
          Not found in Power Station Codebase or Global Master?
        </div>
        <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background: #b45309;" onclick="Desk.requestNewCodeFromNoCodeSearch()">
          + Request New Code
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 4: Get Items From Section -->
<div id="modalGetItemsFromSection" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal"
    style="max-width: 540px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Select Section</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeSectionSelectionModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 22px 26px;">
      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Section <span style="color: #e02424;">*</span></label>
        <select id="modalSectionSelector" class="frappe-control frappe-select" style="font-weight: 500; width: 100%;">
          <option value="">-- Select Section --</option>
        </select>
      </div>
      <div>
        <label class="frappe-label">Target Warehouse</label>
        <select id="modalSectionWarehouseSelect" class="frappe-control frappe-select"
          style="width: 100%; max-width: 100%;">
          <option value="" selected>-- Select Warehouse --</option>
          <?php if (!empty($departments)): foreach ($departments as $dept): if (($dept['status'] ?? '') === 'active'):
            $whLabel = trim(($dept['code'] ?? '') . ' -- ' . ($dept['name'] ?? ''), ' -');
          ?>
            <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
          <?php endif; endforeach; endif; ?>
        </select>
      </div>
    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeSectionSelectionModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmGetItemsFromSection()">Apply
        Section</button>
    </div>
  </div>
</div>

<!-- Modal 5: Request & Add New Item Code -->
<div id="modalRequestItemCode" class="desk-modal-backdrop"
  style="display: none; align-items: center; justify-content: center; z-index: 1050;">
  <div class="desk-modal"
    style="max-width: 600px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 16px 36px rgba(0,0,0,0.22); overflow: hidden;">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; background: #fafbfc;">
      <div style="display: flex; align-items: center; gap: 10px;">
        <span
          style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; background: #eef2ff; color: #4338ca; border-radius: 6px; font-weight: 700; font-size: 15px;">➕</span>
        <div>
          <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #0f172a;">Request &amp; Add New Item Code</h3>
          <div style="font-size: 12px; color: #64748b; margin-top: 2px;">Register an unlisted material so you can
            continue this Stock Entry immediately.</div>
        </div>
      </div>
      <button type="button" class="desk-modal-close" onclick="Desk.closeRequestItemCodeModal()"
        style="font-size: 20px; line-height: 1;">&times;</button>
    </div>
    <form id="formRequestItemCode" onsubmit="event.preventDefault(); Desk.submitRequestItemCode();">
      <div class="desk-modal-body" style="padding: 22px 26px; max-height: calc(85vh - 130px); overflow-y: auto;">

        <div style="margin-bottom: 16px;">
          <label class="frappe-label">Material / Item Name <span style="color: #e02424;">*</span></label>
          <input type="text" id="reqItemName" class="frappe-control" placeholder="e.g. Centrifugal Pump Impeller 125mm"
            required style="width: 100%;">
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
          <div>
            <label class="frappe-label">Suggested Code / SKU (Optional)</label>
            <input type="text" id="reqItemCode" class="frappe-control" placeholder="Auto-generated if empty"
              style="width: 100%;">
            <div style="font-size: 11px; color: #64748b; margin-top: 3px;">Leave blank to auto-generate CEB tier code.
            </div>
          </div>
          <div>
            <label class="frappe-label">Category / Classification <span style="color: #e02424;">*</span></label>
            <select id="reqItemCategory" class="frappe-control frappe-select" style="width: 100%;">
              <option value="Mechanical" selected>Mechanical Spares (Tier 1)</option>
              <option value="Electrical">Electrical Spares (Tier 2)</option>
              <option value="Civil">Civil Engineering (Tier 3)</option>
              <option value="Consumable">Consumables &amp; Hardware (Tier 4)</option>
              <option value="Lubricant">Chemical &amp; Lubricants (Tier 5)</option>
              <option value="Instrumentation">Instrumentation &amp; Control (Tier 6)</option>
            </select>
          </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
          <div>
            <label class="frappe-label">Unit of Measure (UOM) <span style="color: #e02424;">*</span></label>
            <select id="reqItemUom" class="frappe-control frappe-select" style="width: 100%;">
              <option value="Nos" selected>Nos (Each / Units)</option>
              <option value="Sets">Sets</option>
              <option value="Liters">Liters</option>
              <option value="Meters">Meters</option>
              <option value="Kg">Kg</option>
              <option value="Rolls">Rolls</option>
              <option value="Bottles">Bottles</option>
              <option value="Packs">Packs</option>
              <option value="Tins">Tins</option>
              <option value="Pairs">Pairs</option>
            </select>
          </div>
          <div>
            <label class="frappe-label">Estimated Unit Cost (LKR)</label>
            <input type="number" step="0.01" min="0" id="reqItemPrice" class="frappe-control" placeholder="0.00"
              style="width: 100%;">
          </div>
        </div>

        <div style="margin-bottom: 12px;">
          <label class="frappe-label">Technical Specification / Notes (Optional)</label>
          <textarea id="reqItemSpecs" class="frappe-control"
            style="width: 100%; height: 60px; padding: 6px 10px; resize: vertical;"
            placeholder="Part number, model, brand, or justification..."></textarea>
        </div>

        <div
          style="background: #f1f5f9; border-radius: 6px; padding: 10px 14px; font-size: 11.5px; color: #475569; display: flex; align-items: center; gap: 8px;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="16" x2="12" y2="12" />
            <line x1="12" y1="8" x2="12.01" y2="8" />
          </svg>
          <span>This code will be added to the material database and immediately inserted into your active items table
            row.</span>
        </div>

      </div>
      <div class="desk-modal-footer"
        style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 10px; background: #fafbfc;">
        <button type="button" class="frappe-btn" onclick="Desk.closeRequestItemCodeModal()">Cancel</button>
        <button type="submit" class="frappe-btn frappe-btn-primary" id="reqItemSubmitBtn"
          style="background: #18181b; color: #fff; font-weight: 600; padding: 8px 20px;">
          Save &amp; Add to Table
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Cancel Approved Material Requisition Modal (Reason Required) -->
<div id="cancelRequisitionReasonModal" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal" style="max-width: 480px; width: 92%;">
    <div class="desk-modal-header">
      <h3 class="desk-modal-title" style="color: #b91c1c;">Cancel Approved Material Requisition</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeModal('cancelRequisitionReasonModal')">&times;</button>
    </div>
    <form onsubmit="event.preventDefault(); Desk.submitCancelRequisitionWithReason();">
      <div class="desk-modal-body" style="padding: 18px 22px;">
        <input type="hidden" id="cancelReqReasonId" value="">
        <p style="margin: 0 0 12px 0; font-size: 13px; color: #334155;">
          You are about to cancel Approved Requisition <strong id="cancelReqReasonDocNo"></strong>. Please enter a reason for cancellation.
        </p>
        <label class="frappe-label">Cancel Reason <span style="color: #e02424;">*</span></label>
        <textarea id="cancelReqReasonInput" class="frappe-control" rows="3" required
          style="width: 100%; height: auto; padding: 8px 10px; resize: vertical;"
          placeholder="Enter reason for cancelling this approved request..."></textarea>
      </div>
      <div class="desk-modal-footer" style="padding: 12px 22px; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e2e8f0;">
        <button type="button" class="desk-btn desk-btn-default" onclick="Desk.closeModal('cancelRequisitionReasonModal')">Close</button>
        <button type="submit" class="desk-btn desk-btn-danger" style="font-weight: 600;">Confirm Cancel Request</button>
      </div>
    </form>
  </div>
</div>

<!-- Include Modal Dialogs -->
<?php require_once __DIR__ . '/views/components/modals.php'; ?>

<?php include __DIR__ . '/views/components/request_new_code_modal.php'; ?>

<style>
.modal-backdrop {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.55);
  align-items: center;
  justify-content: center;
  z-index: 10050;
}
.modal-backdrop.active {
  display: flex !important;
}
#toast-container, .toast-container {
  position: fixed;
  top: 18px;
  right: 20px;
  z-index: 99999;
  display: flex;
  flex-direction: column;
  gap: 8px;
  pointer-events: none;
}
.toast {
  pointer-events: auto;
  min-width: 260px;
  max-width: 400px;
  padding: 10px 16px;
  border-radius: 8px;
  font-size: 0.85rem;
  font-weight: 600;
  color: #ffffff;
  background: #0f172a;
  box-shadow: 0 10px 25px rgba(15, 23, 42, 0.22);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
}
.toast.toast-success { background: #059669; }
.toast.toast-error { background: #dc2626; }
.toast.toast-warning { background: #d97706; }
.toast.toast-info { background: #0284c7; }
</style>

<!-- Item Search Module Script -->
<script>
window.APP_DATA = window.APP_DATA || {};
window.APP_DATA.userStationId = <?= (int)($currentUser['location_id'] ?? 1) ?>;
window.APP_DATA.currentUsername = <?= json_encode($currentUser['username'] ?? '') ?>;
window.APP_DATA.currentUserFullName = <?= json_encode($currentUser['full_name'] ?? '') ?>;
window.APP_DATA.tierHierarchy = <?= json_encode((new \App\Models\MasterItem())->getAllTiersGrouped(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
</script>
<script src="<?= BASE_PATH ?>/assets/js/app.js?v=<?= time() ?>"></script>
<script src="<?= BASE_PATH ?>/assets/js/admin.js?v=<?= time() ?>"></script>
<script src="<?= BASE_PATH ?>/assets/js/item_search.js?v=<?= time() ?>"></script>
<script>
if (typeof window.openModal !== 'function') {
  window.openModal = function(id) {
    const el = document.getElementById(id);
    if (el) { el.style.display = 'flex'; el.classList.add('active'); }
  };
}
if (typeof window.closeModal !== 'function') {
  window.closeModal = function(id) {
    const el = document.getElementById(id);
    if (el) { el.style.display = 'none'; el.classList.remove('active'); }
  };
}
document.addEventListener('click', function(e) {
  const closeBtn = e.target.closest('[data-close-modal]');
  if (closeBtn) {
    const backdrop = closeBtn.closest('.modal-backdrop');
    if (backdrop) { backdrop.style.display = 'none'; backdrop.classList.remove('active'); }
  }
});
document.addEventListener('DOMContentLoaded', function() {
  if (window.itemSearchController && window.itemSearchController['user']) {
    window.itemSearchController['user'].init();
  }
  if (typeof window.loadStationRequests === 'function') {
    window.loadStationRequests();
  }
});
</script>

<!-- Include Footer -->
<?php require_once __DIR__ . '/views/layouts/footer.php'; ?>