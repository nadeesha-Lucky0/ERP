<?php
require_once __DIR__ . '/app/config/config.php';

use App\Core\Auth;
use App\Helpers\Icon;

// Require authentication
Auth::requireLogin();
\App\Core\AutoBackup::runDailyIfNeeded();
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
      <?php require __DIR__ . '/views/tabs/dashboard.php'; ?>
    <?php endif; ?>
      <?php require __DIR__ . '/views/tabs/receipts.php'; ?>
      <?php require __DIR__ . '/views/tabs/issues.php'; ?>
      <?php require __DIR__ . '/views/tabs/pv_workflow.php'; ?>
      <?php require __DIR__ . '/views/tabs/pv_reports.php'; ?>
      <?php require __DIR__ . '/views/tabs/finance_reports.php'; ?>
      <?php require __DIR__ . '/views/tabs/codes.php'; ?>

    <?php if ($isAdmin): ?>
      <!-- ============================================================
         PANE 16: Administration & Governance
         ============================================================ -->
      <?php require __DIR__ . '/views/tabs/admin.php'; ?>
    <?php endif; ?>

    <?php require __DIR__ . '/views/tabs/requisitions.php'; ?>
  </main>
</div>


<?php require __DIR__ . '/views/tabs/desk_modals.php'; ?>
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
<script src="<?= BASE_PATH ?>/assets/js/app.js?v=<?= @filemtime(__DIR__ . '/assets/js/app.js') ?: APP_VERSION ?>"></script>
<script src="<?= BASE_PATH ?>/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/assets/js/admin.js') ?: APP_VERSION ?>"></script>
<script src="<?= BASE_PATH ?>/assets/js/item_search.js?v=<?= @filemtime(__DIR__ . '/assets/js/item_search.js') ?: APP_VERSION ?>"></script>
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