<?php
require_once dirname(__DIR__) . '/app/config/config.php';

use App\Core\Auth;
use App\Core\Response;
use App\Core\FifoEngine;
use App\Core\Session;
use App\Config\Database;

header('Content-Type: application/json; charset=utf-8');

if (!Auth::check()) {
    Response::error('Authentication required. Please log in.', [], 401);
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrf = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    if (!Session::validateCsrf($csrf)) {
        Response::error('Invalid or expired security token. Please refresh the page.', [], 403);
    }
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$locationId = (int)($_SESSION['location_id'] ?? 1);

if (in_array($action, ['download_sheets_zip', 'download_sheet_pdf'])) {
    // Binary responses: do not emit application/json
    header_remove('Content-Type');
}

/**
 * Verify that the given warehouse (or any warehouse at location if empty) is frozen in erp_warehouse_freeze.
 */
function isWarehouseFrozenForPv(PDO $central, int $locationId, string $warehouse): bool {
    try {
        if ($warehouse !== '') {
            $st = $central->prepare("
                SELECT COUNT(*) FROM erp_warehouse_freeze
                WHERE location_id = :loc AND is_frozen = 1
                  AND (
                    department_name = :wh
                    OR department_code = :wh
                    OR CONCAT(department_code, ' -- ', department_name) = :wh
                  )
            ");
            $st->execute([':loc' => $locationId, ':wh' => $warehouse]);
            return (int)$st->fetchColumn() > 0;
        }
        $st = $central->prepare("SELECT COUNT(*) FROM erp_warehouse_freeze WHERE location_id = :loc AND is_frozen = 1");
        $st->execute([':loc' => $locationId]);
        return (int)$st->fetchColumn() > 0;
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * Build PHV sheet file name: PHV_SHEET_<StationCode>.00_PHV_<YY>_<NNNN>.pdf
 * e.g. PHV_SHEET_838.00_PHV_26_0001.pdf
 */
function phvSheetFileName(int $locationId, int $sheetNum): string {
    static $stationCode = null;
    if ($stationCode === null) {
        $stationCode = '000';
        try {
            $st = Database::getConnection()->prepare("SELECT code FROM locations WHERE id = :id LIMIT 1");
            $st->execute([':id' => $locationId]);
            $c = trim((string)($st->fetchColumn() ?: ''));
            if ($c !== '') $stationCode = $c;
        } catch (\Throwable $e) {}
    }
    $codePart = str_contains($stationCode, '.') ? $stationCode : $stationCode . '.00';
    return sprintf('PHV_SHEET_%s_PHV_%s_%04d.pdf', $codePart, date('y'), $sheetNum);
}

/** Station meta for the official PHV sheet header */
function phvSheetMeta(int $locationId, int $sheetNum): array {
    $code = '000'; $name = 'Power Station';
    try {
        $st = Database::getConnection()->prepare("SELECT code, name FROM locations WHERE id = :id LIMIT 1");
        $st->execute([':id' => $locationId]);
        if ($r = $st->fetch()) { $code = trim((string)$r['code']) ?: $code; $name = trim((string)$r['name']) ?: $name; }
    } catch (\Throwable $e) {}
    $codePart = str_contains($code, '.') ? $code : $code . '.00';
    $u = $_SESSION['user'] ?? [];
    return [
        'station_code'  => $codePart,
        'station_name'  => $name,
        'department_id' => $codePart,
        'generated_by'  => $u['username'] ?? ($u['full_name'] ?? 'SYSTEM'),
        'report_id'     => 'INPHVRPT01',
        'sheet_no'      => sprintf('%s/PHV/%s/%04d', $codePart, date('y'), $sheetNum),
    ];
}

/** Attach batch_number and UOM to sheet items */
function phvEnrichItems(\PDO $db, array $items): array {
    $central = null;
    try { $central = Database::getConnection(); } catch (\Throwable $e) {}
    $bStmt = $db->prepare("SELECT batch_number FROM fifo_batches WHERE id = :id LIMIT 1");
    $uStmt = $central ? $central->prepare("SELECT uom FROM fifo_master_items WHERE formatted_code = :c OR raw_code = :r LIMIT 1") : null;
    $uomCache = [];
    foreach ($items as &$it) {
        if (empty($it['batch_number']) && !empty($it['batch_id'])) {
            try { $bStmt->execute([':id' => $it['batch_id']]); $it['batch_number'] = $bStmt->fetchColumn() ?: '-'; } catch (\Throwable $e) {}
        }
        $sku = (string)($it['sku'] ?? '');
        if (!isset($uomCache[$sku])) {
            $uomCache[$sku] = 'NO';
            if ($uStmt && $sku !== '') {
                try {
                    $uStmt->execute([':c' => $sku, ':r' => preg_replace('/[^0-9A-Za-z]/', '', $sku)]);
                    $uomCache[$sku] = $uStmt->fetchColumn() ?: 'NO';
                } catch (\Throwable $e) {}
            }
        }
        $it['uom'] = $it['uom'] ?? $uomCache[$sku];
    }
    unset($it);
    return $items;
}

try {
    $db = Database::getStationConnection($locationId);

    switch ($action) {
        // -------------------------------------------------------------
        // List PHV Sessions
        // -------------------------------------------------------------
        case 'get_sessions':
            $stmt = $db->prepare("
                SELECT s.*, 
                (SELECT COUNT(*) FROM phv_entries WHERE session_id = s.id) as total_items,
                (SELECT SUM(variance_value) FROM phv_entries WHERE session_id = s.id) as net_variance_value
                FROM phv_sessions s
                WHERE s.location_id = :loc
                ORDER BY s.id DESC
            ");
            $stmt->execute([':loc' => $locationId]);
            $sessions = $stmt->fetchAll();
            Response::success('PHV sessions loaded', ['sessions' => $sessions]);
            break;

        // -------------------------------------------------------------
        // Create New Session
        // -------------------------------------------------------------
        case 'create_session':
            $title = trim($_POST['session_title'] ?? 'Store Physical Verification');
            $date = $_POST['verification_date'] ?? date('Y-m-d');
            $remarks = trim($_POST['remarks'] ?? '');
            $code = 'PHV-' . date('Y') . '-S' . rand(10, 99);

            $stmt = $db->prepare("
                INSERT INTO phv_sessions (location_id, session_code, session_title, verification_date, status, remarks, created_by)
                VALUES (:loc, :code, :title, :vdate, 'Draft', :rem, :uid)
            ");
            $stmt->execute([
                ':loc' => $locationId,
                ':code' => $code,
                ':title' => $title,
                ':vdate' => $date,
                ':rem' => $remarks,
                ':uid' => Auth::id() ?? 1
            ]);
            $sessionId = (int)$db->lastInsertId();

            Response::success('PHV Session created successfully', ['session_id' => $sessionId, 'session_code' => $code]);
            break;

        // -------------------------------------------------------------
        // Freeze / Unfreeze Batches
        // -------------------------------------------------------------
        case 'toggle_freeze':
            $sessionId = (int)($_POST['session_id'] ?? 0);
            $freeze = (bool)($_POST['freeze'] ?? false);

            if ($sessionId <= 0) {
                Response::error('Invalid session ID');
            }

            FifoEngine::setBatchFreeze($locationId, $freeze, $sessionId, Auth::id() ?? 1);

            $msg = $freeze 
                ? "All active inventory batches have been FROZEN for session #{$sessionId}. No stock issues or receipts allowed until unfreezing."
                : "Inventory batches have been UNFROZEN. Normal stock transactions resumed.";

            Response::success($msg, ['is_frozen' => $freeze]);
            break;

        // -------------------------------------------------------------
        // Generate Count Sheet (Loads all active batches into session)
        // -------------------------------------------------------------
        case 'generate_sheet':
            $sessionId = (int)($_POST['session_id'] ?? 1);
            if ($sessionId <= 0) $sessionId = 1;
            $warehouse = trim($_POST['warehouse'] ?? '');

            $central = Database::getConnection();
            if (!isWarehouseFrozenForPv($central, $locationId, $warehouse)) {
                $msg = $warehouse !== ''
                    ? "Warehouse \"{$warehouse}\" is not frozen. Please freeze it in the Freeze tab before generating sheets."
                    : 'Please freeze the warehouse in the Freeze tab before generating Verification Sheets.';
                Response::error($msg);
            }

            // Fetch current active batches (ordered by SKU ASC)
            $stmt = $db->prepare("
                SELECT * FROM fifo_batches 
                WHERE location_id = :loc AND remaining_quantity > 0
                ORDER BY location_bin ASC, sku ASC
            ");
            $stmt->execute([':loc' => $locationId]);
            $batches = $stmt->fetchAll();

            $db->beginTransaction();
            // Clear existing entries for this session
            $db->prepare("DELETE FROM phv_entries WHERE session_id = :sid")->execute([':sid' => $sessionId]);

            $ins = $db->prepare("
                INSERT INTO phv_entries 
                (session_id, batch_id, sku, item_name, bin_location, book_quantity, physical_quantity, unit_cost, remarks)
                VALUES
                (:sid, :bid, :sku, :name, :bin, :bqty, :pqty, :cost, '')
            ");

            foreach ($batches as $b) {
                $ins->execute([
                    ':sid' => $sessionId,
                    ':bid' => $b['id'],
                    ':sku' => $b['sku'],
                    ':name' => $b['item_name'],
                    ':bin' => $b['location_bin'],
                    ':bqty' => $b['remaining_quantity'],
                    ':pqty' => $b['remaining_quantity'], // default matching
                    ':cost' => $b['unit_cost']
                ]);
            }

            try {
                $chkCol = $db->query("SHOW COLUMNS FROM phv_sessions LIKE 'submitted_pages'")->fetch();
                if (!$chkCol) $db->exec("ALTER TABLE phv_sessions ADD COLUMN submitted_pages TEXT NULL");
            } catch (\Throwable $e) {}

            $db->prepare("
                INSERT INTO phv_sessions (id, location_id, session_code, session_title, verification_date, status, submitted_pages, created_by)
                VALUES (:sid, :loc, :code, 'Store Physical Verification', CURDATE(), 'In_Counting', '[]', :uid)
                ON DUPLICATE KEY UPDATE status = 'In_Counting', submitted_pages = '[]'
            ")->execute([
                ':sid' => $sessionId,
                ':loc' => $locationId,
                ':code' => 'PHV-' . date('Y') . '-S' . $sessionId,
                ':uid' => Auth::id() ?? 1
            ]);
            $db->commit();

            $totalItems = count($batches);
            $totalSheets = (int)ceil($totalItems / 21);

            Response::success("Count sheets generated: {$totalItems} items divided into {$totalSheets} sheets (21 items/sheet)", [
                'count' => $totalItems,
                'items_per_sheet' => 21,
                'total_sheets' => $totalSheets
            ]);
            break;

        // -------------------------------------------------------------
        // Get Entries for a Session (with 21 items/sheet pagination)
        // -------------------------------------------------------------
        case 'get_entries':
            $sessionId = (int)($_GET['session_id'] ?? 1);
            $sheetPage = isset($_GET['sheet']) ? (int)$_GET['sheet'] : 0;
            $perSheet = 21;

            $sessStatus = 'Draft';
            $submittedPages = [];
            try {
                $stSess = $db->prepare("SELECT status, submitted_pages FROM phv_sessions WHERE id = :sid LIMIT 1");
                $stSess->execute([':sid' => $sessionId]);
                if ($sRow = $stSess->fetch()) {
                    $sessStatus = (string)($sRow['status'] ?: 'Draft');
                    $submittedPages = json_decode((string)($sRow['submitted_pages'] ?? '[]'), true) ?: [];
                }
            } catch (\Throwable $e) {}
            $isSubmitted = in_array($sessStatus, ['Submitted', 'Validated', 'Approved', 'Posted'], true);

            $stmt = $db->prepare("SELECT * FROM phv_entries WHERE session_id = :sid ORDER BY bin_location ASC, sku ASC");
            $stmt->execute([':sid' => $sessionId]);
            $allEntries = $stmt->fetchAll();

            if (!empty($allEntries) && !$isSubmitted) {
                // Sync newly posted GRN batches (and remove cancelled/exhausted batches) into unsubmitted phv_entries
                $bSyncStmt = $db->prepare("
                    SELECT id, sku, item_name, location_bin, remaining_quantity, unit_cost
                    FROM fifo_batches
                    WHERE location_id = :loc AND remaining_quantity > 0
                ");
                $bSyncStmt->execute([':loc' => $locationId]);
                $liveBatches = $bSyncStmt->fetchAll();
                $liveMap = [];
                foreach ($liveBatches as $lb) {
                    $liveMap[(int)$lb['id']] = $lb;
                }

                $existingBatchIds = [];
                $staleEntryIds = [];
                foreach ($allEntries as $ae) {
                    $bid = (int)($ae['batch_id'] ?? 0);
                    if ($bid > 0 && !isset($liveMap[$bid])) {
                        $staleEntryIds[] = (int)$ae['id'];
                    } else {
                        $existingBatchIds[$bid] = true;
                    }
                }

                $didSync = false;
                if (!empty($staleEntryIds)) {
                    $inPlaceholders = implode(',', array_fill(0, count($staleEntryIds), '?'));
                    $db->prepare("DELETE FROM phv_entries WHERE id IN ({$inPlaceholders})")->execute($staleEntryIds);
                    $didSync = true;
                }

                $insNew = $db->prepare("
                    INSERT INTO phv_entries
                    (session_id, batch_id, sku, item_name, bin_location, book_quantity, physical_quantity, unit_cost, remarks)
                    VALUES (:sid, :bid, :sku, :name, :bin, :bqty, :pqty, :cost, '')
                ");
                foreach ($liveBatches as $lb) {
                    $bid = (int)$lb['id'];
                    if (!isset($existingBatchIds[$bid])) {
                        $insNew->execute([
                            ':sid' => $sessionId,
                            ':bid' => $bid,
                            ':sku' => $lb['sku'],
                            ':name' => $lb['item_name'],
                            ':bin' => $lb['location_bin'],
                            ':bqty' => $lb['remaining_quantity'],
                            ':pqty' => $lb['remaining_quantity'],
                            ':cost' => $lb['unit_cost']
                        ]);
                        $didSync = true;
                    }
                }

                if ($didSync) {
                    $stmt->execute([':sid' => $sessionId]);
                    $allEntries = $stmt->fetchAll();
                }
            }

            if (empty($allEntries)) {
                // If not yet generated into phv_entries, fall back to live active batches
                $bStmt = $db->prepare("
                    SELECT id as id, id as batch_id, sku, item_name, location_bin as bin_location, 
                           remaining_quantity as book_quantity, remaining_quantity as physical_quantity,
                           unit_cost, '' as remarks
                    FROM fifo_batches 
                    WHERE location_id = :loc AND remaining_quantity > 0 
                    ORDER BY location_bin ASC, sku ASC
                ");
                $bStmt->execute([':loc' => $locationId]);
                $allEntries = $bStmt->fetchAll();
            }

            $totalItems = count($allEntries);
            $totalSheets = max(1, (int)ceil($totalItems / $perSheet));

            if ($sheetPage > 0) {
                $offset = ($sheetPage - 1) * $perSheet;
                $entries = array_slice($allEntries, $offset, $perSheet);
            } else {
                $entries = $allEntries;
            }

            $entries = phvEnrichItems($db, $entries);
            $curSheet = $sheetPage > 0 ? $sheetPage : 1;

            Response::success('PHV entries loaded', [
                'entries' => $entries,
                'total_items' => $totalItems,
                'items_per_sheet' => $perSheet,
                'total_sheets' => $totalSheets,
                'current_sheet' => $curSheet,
                'session_status' => $sessStatus,
                'is_submitted' => $isSubmitted,
                'is_frozen' => isWarehouseFrozenForPv(Database::getConnection(), $locationId, ''),
                'submitted_pages' => array_values(array_unique(array_map('intval', $submittedPages))),
                'meta' => phvSheetMeta($locationId, $curSheet)
            ]);
            break;

        // -------------------------------------------------------------
        // Save Physical Counts (Verification Entry / Edit)
        // -------------------------------------------------------------
        case 'save_counts':
            if (!isWarehouseFrozenForPv(Database::getConnection(), $locationId, '')) {
                Response::error('Cannot save verification counts: please freeze the warehouse/store in the Freeze tab first.');
            }
            $sessionId = (int)($_POST['session_id'] ?? 0);
            $source = trim($_POST['source'] ?? 'entry');
            $counts = json_decode($_POST['counts'] ?? '[]', true);

            if (empty($counts)) Response::error('No count records received');

            try {
                $chkCol = $db->query("SHOW COLUMNS FROM phv_sessions LIKE 'submitted_pages'")->fetch();
                if (!$chkCol) $db->exec("ALTER TABLE phv_sessions ADD COLUMN submitted_pages TEXT NULL");
            } catch (\Throwable $e) {}

            if ($source === 'entry') {
                $stChk = $db->prepare("SELECT status, submitted_pages FROM phv_sessions WHERE id = :sid LIMIT 1");
                $stChk->execute([':sid' => $sessionId]);
                $chkRow = $stChk->fetch() ?: [];
                $curSt = (string)($chkRow['status'] ?? 'Draft');
                $curSubPages = json_decode((string)($chkRow['submitted_pages'] ?? '[]'), true) ?: [];
                if (in_array($curSt, ['Submitted', 'Validated', 'Approved', 'Posted'], true)) {
                    Response::error('All counts have already been submitted and locked. Resubmission is not allowed.');
                }
                $pageNum = (int)($_POST['page'] ?? $_POST['submit_page'] ?? 0);
                if ($pageNum > 0 && in_array($pageNum, array_map('intval', $curSubPages), true) && empty($_POST['submit_all'])) {
                    Response::error("Sheet {$pageNum} is already submitted and locked.");
                }
            }

            try {
                $chkDmg = $db->query("SHOW COLUMNS FROM phv_entries LIKE 'damages'")->fetch();
                if (!$chkDmg) $db->exec("ALTER TABLE phv_entries ADD COLUMN damages INT NOT NULL DEFAULT 0");
            } catch (\Throwable $e) {}

            $db->beginTransaction();
            $upd = $db->prepare("
                UPDATE phv_entries 
                SET physical_quantity = :pqty, damages = :dmg, remarks = :rem, verified_by = :uid
                WHERE id = :id AND session_id = :sid
            ");

            foreach ($counts as $c) {
                $upd->execute([
                    ':pqty' => (int)($c['physical_quantity'] ?? 0),
                    ':dmg' => (int)($c['damages'] ?? 0),
                    ':rem' => trim($c['remarks'] ?? ''),
                    ':uid' => Auth::id() ?? 1,
                    ':id' => (int)$c['id'],
                    ':sid' => $sessionId
                ]);
            }
            $db->commit();

            try {
                $chkCol = $db->query("SHOW COLUMNS FROM phv_sessions LIKE 'submitted_pages'")->fetch();
                if (!$chkCol) $db->exec("ALTER TABLE phv_sessions ADD COLUMN submitted_pages TEXT NULL");
            } catch (\Throwable $e) {}

            $submitPage = (int)($_POST['submit_page'] ?? 0);
            $submitAll = !empty($_POST['submit_all']) || !empty($_POST['submit']);

            if ($submitPage > 0) {
                $stSub = $db->prepare("SELECT submitted_pages FROM phv_sessions WHERE id = :sid LIMIT 1");
                $stSub->execute([':sid' => $sessionId]);
                $pages = json_decode((string)($stSub->fetchColumn() ?: '[]'), true) ?: [];
                if (!in_array($submitPage, array_map('intval', $pages), true)) {
                    $pages[] = $submitPage;
                }
                $db->prepare("
                    INSERT INTO phv_sessions (id, location_id, session_code, session_title, verification_date, status, submitted_pages, created_by)
                    VALUES (:sid, :loc, :code, 'Store Physical Verification', CURDATE(), 'In_Counting', :sp, :uid)
                    ON DUPLICATE KEY UPDATE submitted_pages = :sp2
                ")->execute([
                    ':sid' => $sessionId, ':loc' => $locationId, ':code' => 'PHV-' . date('Y') . '-S' . $sessionId,
                    ':sp' => json_encode(array_values($pages)), ':sp2' => json_encode(array_values($pages)), ':uid' => Auth::id() ?? 1
                ]);
            }

            if ($submitAll) {
                $db->prepare("
                    INSERT INTO phv_sessions (id, location_id, session_code, session_title, verification_date, status, created_by)
                    VALUES (:sid, :loc, :code, 'Store Physical Verification', CURDATE(), 'Submitted', :uid)
                    ON DUPLICATE KEY UPDATE status = 'Submitted'
                ")->execute([
                    ':sid' => $sessionId,
                    ':loc' => $locationId,
                    ':code' => 'PHV-' . date('Y') . '-S' . $sessionId,
                    ':uid' => Auth::id() ?? 1
                ]);
            }

            Response::success($submitAll ? 'All verification counts submitted!' : ($submitPage > 0 ? "Sheet {$submitPage} submitted!" : 'Physical counts updated successfully'));
            break;

        // -------------------------------------------------------------
        // Validation / Approval
        // -------------------------------------------------------------
        case 'update_status':
            $sessionId = (int)($_POST['session_id'] ?? 0);
            $status = trim($_POST['status'] ?? ''); // Validated, Approved, Posted

            $db->prepare("UPDATE phv_sessions SET status = :st WHERE id = :sid AND location_id = :loc")
               ->execute([':st' => $status, ':sid' => $sessionId, ':loc' => $locationId]);

            Response::success("PHV Session status set to {$status}");
            break;

        // -------------------------------------------------------------
        // Verification GL Posting (Adjust Stock Balances)
        // -------------------------------------------------------------
        case 'post_verification':
            $sessionId = (int)($_POST['session_id'] ?? 0);
            $stmt = $db->prepare("SELECT * FROM phv_sessions WHERE id = :sid AND location_id = :loc");
            $stmt->execute([':sid' => $sessionId, ':loc' => $locationId]);
            $session = $stmt->fetch();

            if (!$session || $session['status'] !== 'Approved') {
                Response::error('Verification session must be "Approved" by Auditor before Posting.');
            }

            // Fetch discrepancies
            $entriesStmt = $db->prepare("SELECT * FROM phv_entries WHERE session_id = :sid AND variance_quantity != 0");
            $entriesStmt->execute([':sid' => $sessionId]);
            $discrepancies = $entriesStmt->fetchAll();

            $db->beginTransaction();
            foreach ($discrepancies as $d) {
                // Adjust batch remaining_quantity to match physical_quantity
                $updBatch = $db->prepare("
                    UPDATE fifo_batches 
                    SET remaining_quantity = :pqty,
                        status = IF(:pqty <= 0, 'exhausted', 'active')
                    WHERE id = :bid
                ");
                $updBatch->execute([':pqty' => $d['physical_quantity'], ':bid' => $d['batch_id']]);

                // Create stock ledger adjustment entry
                $insTx = $db->prepare("
                    INSERT INTO inventory_transactions
                    (location_id, batch_id, transaction_type, document_no, sku, item_name, quantity, unit_price, total_value, transaction_date, reference_no, created_by, status)
                    VALUES
                    (:loc, :bid, 'RECONCILIATION', :doc, :sku, :name, :qty, :cost, :val, CURDATE(), :ref, :uid, 'POSTED')
                ");
                $insTx->execute([
                    ':loc' => $locationId,
                    ':bid' => $d['batch_id'],
                    ':doc' => $session['session_code'],
                    ':sku' => $d['sku'],
                    ':name' => $d['item_name'],
                    ':qty' => $d['variance_quantity'],
                    ':cost' => $d['unit_cost'],
                    ':val' => $d['variance_value'],
                    ':ref' => 'PHV Reconciliation Adjustment',
                    ':uid' => Auth::id() ?? 1
                ]);
            }

            // Unfreeze and close session
            FifoEngine::setBatchFreeze($locationId, false, $sessionId, Auth::id() ?? 1);
            $db->prepare("UPDATE phv_sessions SET status = 'Posted' WHERE id = :sid")->execute([':sid' => $sessionId]);

            $db->commit();
            Response::success('Physical verification posted! Stock ledgers and GL reconciliations updated.');
            break;

        // -------------------------------------------------------------
        // AV 7 Summary Report (Stores Board of Survey Sri Lanka Format)
        // -------------------------------------------------------------
        case 'get_av7_report':
            $sessionId = (int)($_GET['session_id'] ?? 1);
            $stmt = $db->prepare("
                SELECT e.*, b.batch_number, b.category
                FROM phv_entries e
                JOIN fifo_batches b ON e.batch_id = b.id
                WHERE e.session_id = :sid
                ORDER BY e.id ASC
            ");
            $stmt->execute([':sid' => $sessionId]);
            $rows = $stmt->fetchAll();

            $surplusTotal = 0.0;
            $deficitTotal = 0.0;
            foreach ($rows as $r) {
                $val = (float)$r['variance_value'];
                if ($val > 0) $surplusTotal += $val;
                if ($val < 0) $deficitTotal += abs($val);
            }

            Response::success('AV 7 Report Data', [
                'items' => $rows,
                'total_surplus_value' => $surplusTotal,
                'total_deficit_value' => $deficitTotal,
                'net_variance_value' => $surplusTotal - $deficitTotal
            ]);
            break;

        // -------------------------------------------------------------
        // Average Consumption Report
        // -------------------------------------------------------------
        case 'get_avg_consumption':
            $costCenter = trim($_GET['cost_center'] ?? '');
            $warehouse = trim($_GET['warehouse'] ?? '');
            $fromDate = $_GET['from_date'] ?? date('Y-01-01');
            $toDate = $_GET['to_date'] ?? date('Y-m-d');

            // Query items with issue history
            $stmt = $db->prepare("
                SELECT b.sku, b.item_name, 'NOS' as unit_of_measure, b.category, b.unit_cost,
                       b.remaining_quantity as current_qoh,
                       COALESCE(SUM(t.quantity), 0) as total_issued_qty,
                       COALESCE(SUM(t.total_value), 0) as total_issued_val
                FROM fifo_batches b
                LEFT JOIN inventory_transactions t 
                  ON b.id = t.batch_id AND t.transaction_type = 'ISSUE' 
                  AND t.transaction_date BETWEEN :fdate AND :tdate
                WHERE b.location_id = :loc
                GROUP BY b.sku, b.item_name, b.category, b.unit_cost, b.remaining_quantity
                ORDER BY total_issued_qty DESC, b.item_name ASC
            ");
            $stmt->execute([':loc' => $locationId, ':fdate' => $fromDate, ':tdate' => $toDate]);
            $items = $stmt->fetchAll();

            // Calculate months in range
            $m1 = new DateTime($fromDate);
            $m2 = new DateTime($toDate);
            $diffMonths = max(1, $m1->diff($m2)->m + ($m1->diff($m2)->y * 12));

            $reportData = [];
            foreach ($items as $item) {
                $totalIssued = (float)$item['total_issued_qty'];
                $monthlyAvg = round($totalIssued / $diffMonths, 2);
                $safetyStock = round($monthlyAvg * 1.5, 2);
                $reorderPoint = round($monthlyAvg * 2.0, 2);
                $status = ($item['current_qoh'] < $reorderPoint) ? 'REORDER_NOW' : 'NORMAL';

                $reportData[] = array_merge($item, [
                    'months_calculated' => $diffMonths,
                    'monthly_avg_consumption' => $monthlyAvg,
                    'safety_stock' => $safetyStock,
                    'reorder_point' => $reorderPoint,
                    'stock_health' => $status
                ]);
            }

            Response::success('Average consumption calculated', [
                'items' => $reportData,
                'period_months' => $diffMonths,
                'cost_center' => $costCenter ?: 'All Departments',
                'warehouse' => $warehouse ?: 'Central Main Store'
            ]);
            break;

        // -------------------------------------------------------------
        // PHV Sheet Summary
        // -------------------------------------------------------------
        case 'get_sheet_summary':
            $year = trim($_GET['phv_year'] ?? date('Y'));
            $costCenter = trim($_GET['cost_center'] ?? '');
            $warehouse = trim($_GET['warehouse'] ?? '');

            $stmt = $db->prepare("
                SELECT s.session_code, s.session_title, s.verification_date, s.status,
                       COUNT(e.id) as total_sheets_counted,
                       SUM(e.book_quantity) as total_book_qty,
                       SUM(e.physical_quantity) as total_phys_qty,
                       SUM(e.variance_quantity) as total_variance_qty,
                       SUM(e.variance_value) as total_variance_value
                FROM phv_sessions s
                LEFT JOIN phv_entries e ON s.id = e.session_id
                WHERE s.location_id = :loc
                GROUP BY s.id
                ORDER BY s.id DESC
            ");
            $stmt->execute([':loc' => $locationId]);
            $summary = $stmt->fetchAll();

            Response::success('PHV sheet summary generated', [
                'summary' => $summary,
                'phv_year' => $year,
                'cost_center' => $costCenter ?: 'All Departments',
                'warehouse' => $warehouse ?: 'Central Main Store'
            ]);
            break;

        // -------------------------------------------------------------
        // GL Transfer Preview & Details
        // -------------------------------------------------------------
        case 'get_gl_preview':
            $warehouse = trim($_GET['warehouse'] ?? 'Central Main Store');
            
            // Get discrepancies from latest session
            $stmt = $db->prepare("
                SELECT e.*, b.batch_number
                FROM phv_entries e
                JOIN fifo_batches b ON e.batch_id = b.id
                WHERE e.variance_quantity != 0
                ORDER BY e.id ASC
            ");
            $stmt->execute();
            $variances = $stmt->fetchAll();

            $totalDeficitVal = 0.0;
            $totalSurplusVal = 0.0;
            foreach ($variances as $v) {
                $val = (float)$v['variance_value'];
                if ($val < 0) $totalDeficitVal += abs($val);
                else $totalSurplusVal += $val;
            }

            $journalEntries = [
                [
                    'account_code' => '1020-STK-ADJ',
                    'account_name' => 'Store Inventory Adjustment Account (Surplus)',
                    'debit' => 0.0,
                    'credit' => $totalSurplusVal,
                    'narration' => "Credit surplus value from physical stock verification - $warehouse"
                ],
                [
                    'account_code' => '5030-STK-LOSS',
                    'account_name' => 'Loss on Stock Deficit / Shortage Account',
                    'debit' => $totalDeficitVal,
                    'credit' => 0.0,
                    'narration' => "Debit physical count shortage write-off - $warehouse"
                ],
                [
                    'account_code' => '1010-INV-CTRL',
                    'account_name' => 'Inventory Control General Ledger Asset',
                    'debit' => $totalSurplusVal,
                    'credit' => $totalDeficitVal,
                    'narration' => "Net inventory balance adjustment for $warehouse"
                ]
            ];

            Response::success('GL preview generated', [
                'warehouse' => $warehouse,
                'journal_entries' => $journalEntries,
                'total_surplus' => $totalSurplusVal,
                'total_deficit' => $totalDeficitVal,
                'discrepancy_count' => count($variances)
            ]);
            break;

        // -------------------------------------------------------------
        // Download All Count Sheets as a ZIP file (21 items per PDF sheet)
        // -------------------------------------------------------------
        case 'download_sheets_zip':
            $sessionId = (int)($_GET['session_id'] ?? 1);
            $station = trim($_GET['station'] ?? 'Victoria Hydro Power Station');
            $costCenter = trim($_GET['cost_center'] ?? 'Mechanical');
            $warehouse = trim($_GET['warehouse'] ?? 'Central Main Store');

            if (!isWarehouseFrozenForPv(Database::getConnection(), $locationId, $warehouse)) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                exit("Warehouse \"{$warehouse}\" is not frozen. Please freeze it in the Freeze tab before downloading Verification Sheets.");
            }

            $stmt = $db->prepare("
                SELECT e.* 
                FROM phv_entries e 
                WHERE e.session_id = :sid 
                ORDER BY e.bin_location ASC, e.sku ASC
            ");
            $stmt->execute([':sid' => $sessionId]);
            $items = $stmt->fetchAll();

            if (empty($items)) {
                $stmt = $db->prepare("
                    SELECT id as batch_id, sku, item_name, location_bin as bin_location, 
                           remaining_quantity as book_quantity, unit_cost 
                    FROM fifo_batches 
                    WHERE location_id = :loc AND remaining_quantity > 0 
                    ORDER BY location_bin ASC, sku ASC
                ");
                $stmt->execute([':loc' => $locationId]);
                $items = $stmt->fetchAll();
            }

            if (empty($items)) {
                die('No inventory items found to generate count sheets.');
            }

            // Configurable items per sheet (default 21)
            $items = phvEnrichItems($db, $items);
            $perPage = max(1, min(21, (int)($_GET['per_page'] ?? 21)));
            $chunks = array_chunk($items, $perPage);
            $totalSheets = count($chunks);

            $zipPath = tempnam(sys_get_temp_dir(), 'phv_zip_') . '.zip';
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                die('Could not initialize ZIP archive on server.');
            }

            require_once dirname(__DIR__) . '/app/helpers/PhvSheetPdf.php';

            // 1. Generate individual sheet PDFs (21 items each)
            foreach ($chunks as $index => $chunk) {
                $sheetNum = $index + 1;
                $pdfData = \App\Helpers\PhvSheetPdf::generateSheet(
                    $sheetNum, 
                    $totalSheets, 
                    $chunk, 
                    $station, 
                    $costCenter, 
                    $warehouse, 
                    date('Y-m-d'),
                    phvSheetMeta($locationId, $sheetNum)
                );
                $fileName = phvSheetFileName($locationId, $sheetNum);
                $zip->addFromString($fileName, $pdfData);
            }

            // 2. Add Verification CSV Master Index
            $csv = "Sheet No,Row In Sheet,Global Index,Bin Location,Item Code,Item Description,Book Quantity,Physical Tally,Auditor Initial,Notes\r\n";
            $globalIdx = 1;
            foreach ($chunks as $sIdx => $chunk) {
                $sNum = $sIdx + 1;
                foreach ($chunk as $rIdx => $it) {
                    $rowInSheet = $rIdx + 1;
                    $bin = str_replace(['"', ','], '', $it['bin_location'] ?? '-');
                    $sku = str_replace(['"', ','], '', $it['sku'] ?? '');
                    $desc = '"' . str_replace('"', '""', $it['item_name'] ?? '') . '"';
                    $book = $it['book_quantity'] ?? $it['remaining_quantity'] ?? 0;
                    $csv .= "{$sNum},{$rowInSheet},{$globalIdx},{$bin},{$sku},{$desc},{$book},,,\r\n";
                    $globalIdx++;
                }
            }
            $zip->addFromString('00_Master_Verification_Index.csv', $csv);

            // 3. Add Instructions README
            $readme = "CEB / EGL BOARD OF SURVEY - PHYSICAL STOCK VERIFICATION\r\n";
            $readme .= "============================================================\r\n";
            $readme .= "Power Station   : " . $station . "\r\n";
            $readme .= "Warehouse       : " . $warehouse . "\r\n";
            $readme .= "Cost Center     : " . $costCenter . "\r\n";
            $readme .= "Generated Date  : " . date('Y-m-d H:i:s') . "\r\n";
            $readme .= "Total Items     : " . count($items) . "\r\n";
            $readme .= "Items / Sheet   : 21 (Statutory Standard)\r\n";
            $readme .= "Total Sheets    : " . $totalSheets . " PDF Sheets\r\n";
            $readme .= "============================================================\r\n\r\n";
            $readme .= "INSTRUCTIONS FOR VERIFICATION OFFICERS:\r\n";
            $readme .= "1. Print each PDF sheet on standard A4 paper.\r\n";
            $readme .= "2. Count physical stocks item by item matching the bin location.\r\n";
            $readme .= "3. Write the exact count in the 'PHYSICAL COUNT' box.\r\n";
            $readme .= "4. The Verifier, Supervising Officer, and Board of Survey Auditor must sign every sheet.\r\n";
            $readme .= "5. Return completed tally sheets for data entry in FIFO ERP.\r\n";
            $zip->addFromString('README_Audit_Instructions.txt', $readme);

            $zip->close();

            while (ob_get_level()) {
                ob_end_clean();
            }

            $cleanWh = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $warehouse);
            $zipDownloadName = "PHV_Count_Sheets_{$cleanWh}_" . date('Ymd_His') . ".zip";

            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zipDownloadName . '"');
            header('Content-Transfer-Encoding: binary');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Pragma: public');
            header('Content-Length: ' . filesize($zipPath));
            readfile($zipPath);
            @unlink($zipPath);
            exit;

        // -------------------------------------------------------------
        // Download Single Count Sheet as PDF
        // -------------------------------------------------------------
        case 'download_sheet_pdf':
            $sessionId = (int)($_GET['session_id'] ?? 1);
            $sheetNum = max(1, (int)($_GET['sheet_num'] ?? 1));
            $station = trim($_GET['station'] ?? 'Victoria Hydro Power Station');
            $costCenter = trim($_GET['cost_center'] ?? 'Mechanical');
            $warehouse = trim($_GET['warehouse'] ?? 'Central Main Store');

            if (!isWarehouseFrozenForPv(Database::getConnection(), $locationId, $warehouse)) {
                http_response_code(403);
                header('Content-Type: text/plain; charset=utf-8');
                exit("Warehouse \"{$warehouse}\" is not frozen. Please freeze it in the Freeze tab before downloading Verification Sheets.");
            }

            $stmt = $db->prepare("
                SELECT e.* 
                FROM phv_entries e 
                WHERE e.session_id = :sid 
                ORDER BY e.bin_location ASC, e.sku ASC
            ");
            $stmt->execute([':sid' => $sessionId]);
            $items = $stmt->fetchAll();

            if (empty($items)) {
                $stmt = $db->prepare("
                    SELECT id as batch_id, sku, item_name, location_bin as bin_location, 
                           remaining_quantity as book_quantity, unit_cost 
                    FROM fifo_batches 
                    WHERE location_id = :loc AND remaining_quantity > 0 
                    ORDER BY location_bin ASC, sku ASC
                ");
                $stmt->execute([':loc' => $locationId]);
                $items = $stmt->fetchAll();
            }

            $items = phvEnrichItems($db, $items);
            $perPage = max(1, min(21, (int)($_GET['per_page'] ?? 21)));
            $chunks = array_chunk($items, $perPage);
            $totalSheets = max(1, count($chunks));
            $chunk = $chunks[$sheetNum - 1] ?? [];

            require_once dirname(__DIR__) . '/app/helpers/PhvSheetPdf.php';
            $pdfData = \App\Helpers\PhvSheetPdf::generateSheet(
                $sheetNum, 
                $totalSheets, 
                $chunk, 
                $station, 
                $costCenter, 
                $warehouse, 
                date('Y-m-d'),
                phvSheetMeta($locationId, $sheetNum)
            );

            while (ob_get_level()) {
                ob_end_clean();
            }

            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . phvSheetFileName($locationId, $sheetNum) . '"');
            header('Content-Length: ' . strlen($pdfData));
            echo $pdfData;
            exit;

        case 'get_warehouse_freeze_status':
            $central = Database::getConnection();
            $central->exec("CREATE TABLE IF NOT EXISTS erp_warehouse_freeze (
                id INT AUTO_INCREMENT PRIMARY KEY,
                location_id INT NOT NULL DEFAULT 1,
                department_id INT NOT NULL,
                department_code VARCHAR(50) DEFAULT '',
                department_name VARCHAR(150) DEFAULT '',
                is_frozen TINYINT(1) DEFAULT 0,
                frozen_at DATETIME NULL,
                frozen_by VARCHAR(100) NULL,
                UNIQUE KEY uniq_loc_dept (location_id, department_id)
            )");
            $u = $_SESSION['user'] ?? [];
            $isGlobal = empty($u['location_id']) || in_array($u['role_name'] ?? '', ['super_admin', 'technical_unit'], true);
            $stations = $central->query("SELECT id, code, name FROM locations WHERE status = 'active' ORDER BY code ASC, name ASC")->fetchAll();
            $reqLoc = $_GET['location_id'] ?? ($isGlobal ? 'all' : (string)$locationId);

            if ($isGlobal && $reqLoc === 'all') {
                $rows = $central->query("
                    SELECT l.id as location_id, l.code as station_code, l.name as station_name,
                           d.id, d.code, d.name,
                           COALESCE(f.is_frozen, 0) as is_frozen, f.frozen_at, f.frozen_by
                    FROM departments d
                    JOIN locations l ON l.id = d.location_id
                    LEFT JOIN erp_warehouse_freeze f ON f.location_id = d.location_id AND f.department_id = d.id
                    WHERE l.status = 'active' AND d.status = 'active'
                    ORDER BY l.code ASC, d.name ASC
                ")->fetchAll();
            } else {
                $targetLoc = $isGlobal ? (int)$reqLoc : $locationId;
                $st = $central->prepare("
                    SELECT l.id as location_id, l.code as station_code, l.name as station_name,
                           d.id, d.code, d.name,
                           COALESCE(f.is_frozen, 0) as is_frozen, f.frozen_at, f.frozen_by
                    FROM departments d
                    JOIN locations l ON l.id = d.location_id
                    LEFT JOIN erp_warehouse_freeze f ON f.location_id = d.location_id AND f.department_id = d.id
                    WHERE d.location_id = :loc AND d.status = 'active'
                    ORDER BY d.name ASC
                ");
                $st->execute([':loc' => $targetLoc]);
                $rows = $st->fetchAll();
            }
            Response::success('Warehouse freeze status loaded', [
                'warehouses' => $rows,
                'stations' => $stations,
                'is_global' => $isGlobal
            ]);
            break;

        case 'freeze_warehouses':
        case 'unfreeze_warehouses':
            $central = Database::getConnection();
            $central->exec("CREATE TABLE IF NOT EXISTS erp_warehouse_freeze (
                id INT AUTO_INCREMENT PRIMARY KEY,
                location_id INT NOT NULL DEFAULT 1,
                department_id INT NOT NULL,
                department_code VARCHAR(50) DEFAULT '',
                department_name VARCHAR(150) DEFAULT '',
                is_frozen TINYINT(1) DEFAULT 0,
                frozen_at DATETIME NULL,
                frozen_by VARCHAR(100) NULL,
                UNIQUE KEY uniq_loc_dept (location_id, department_id)
            )");

            // Support per-station items [{location_id, department_id}] or legacy department_ids
            $pairs = [];
            if (!empty($_POST['items'])) {
                $decoded = json_decode((string)$_POST['items'], true);
                if (is_array($decoded)) {
                    foreach ($decoded as $p) {
                        $lid = (int)($p['location_id'] ?? $locationId);
                        $did = (int)($p['department_id'] ?? 0);
                        if ($lid > 0 && $did > 0) $pairs[] = ['location_id' => $lid, 'department_id' => $did];
                    }
                }
            } else {
                $rawIds = $_POST['department_ids'] ?? '';
                $ids = is_array($rawIds) ? $rawIds : (json_decode($rawIds, true) ?: array_filter(explode(',', $rawIds)));
                $reqLoc = (int)($_POST['location_id'] ?? $locationId);
                foreach ($ids as $did) {
                    $did = (int)$did;
                    if ($did > 0) $pairs[] = ['location_id' => $reqLoc, 'department_id' => $did];
                }
            }

            if (empty($pairs)) {
                Response::error('Please select at least one warehouse/department.');
            }
            $isFreeze = ($action === 'freeze_warehouses') ? 1 : 0;
            $user = $_SESSION['role_name'] ?? '';
            if ($user === '' && !empty($_SESSION['role_id'])) {
                try {
                    $stR = $central->prepare("SELECT display_name, name FROM roles WHERE id = ?");
                    $stR->execute([(int)$_SESSION['role_id']]);
                    $rRow = $stR->fetch();
                    if ($rRow) {
                        $user = $rRow['display_name'] ?: $rRow['name'];
                    }
                } catch (\Throwable $e) {}
            }
            if ($user === '') {
                $user = $_SESSION['username'] ?? 'User';
            }
            $stDept = $central->prepare("SELECT id, code, name FROM departments WHERE id = ?");
            $stUpsert = $central->prepare("
                INSERT INTO erp_warehouse_freeze (location_id, department_id, department_code, department_name, is_frozen, frozen_at, frozen_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    department_code = VALUES(department_code),
                    department_name = VALUES(department_name),
                    is_frozen = VALUES(is_frozen),
                    frozen_at = VALUES(frozen_at),
                    frozen_by = VALUES(frozen_by)
            ");
            foreach ($pairs as $pair) {
                $did = $pair['department_id'];
                $lid = $pair['location_id'];
                $stDept->execute([$did]);
                $d = $stDept->fetch();
                if ($d) {
                    $stUpsert->execute([
                        $lid,
                        $did,
                        $d['code'] ?? '',
                        $d['name'] ?? '',
                        $isFreeze,
                        $isFreeze ? date('Y-m-d H:i:s') : null,
                        $isFreeze ? $user : null
                    ]);
                }
            }
            Response::success($isFreeze ? 'Selected warehouses have been FROZEN for Physical Verification.' : 'Selected warehouses have been UNFROZEN.');
            break;

        default:
            Response::error('Invalid PHV action: ' . $action);
    }
} catch (Exception $e) {
    Response::error($e->getMessage());
}

