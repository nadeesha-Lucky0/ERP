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
$rawLoc = $_GET['location_id'] ?? $_POST['location_id'] ?? null;
if ($rawLoc === null || $rawLoc === '' || (int) $rawLoc <= 0) {
    $rawLoc = !empty($_SESSION['location_id']) ? $_SESSION['location_id'] : (!empty($_SESSION['user']['location_id']) ? $_SESSION['user']['location_id'] : 1);
}
$locationId = max(1, (int) $rawLoc);

function computeFifoValuation(PDO $db, int $locationId, string $sku, float $reqQty): array
{
    $st = $db->prepare("
        SELECT id, batch_number, received_date, remaining_quantity, unit_cost
        FROM fifo_batches
        WHERE sku = :sku AND location_id = :loc AND remaining_quantity > 0 AND status = 'active'
        ORDER BY received_date ASC, id ASC
    ");
    $st->execute([':sku' => $sku, ':loc' => $locationId]);
    $batches = $st->fetchAll();

    $need = max(0.0, $reqQty);
    $totalCost = 0.0;
    $breakdown = [];
    foreach ($batches as $b) {
        if ($need <= 0)
            break;
        $avail = (float) $b['remaining_quantity'];
        $take = min($need, $avail);
        if ($take <= 0)
            continue;
        $rate = (float) $b['unit_cost'];
        $sub = round($take * $rate, 2);
        $totalCost += $take * $rate;
        $breakdown[] = [
            'batch_number' => $b['batch_number'],
            'received_date' => $b['received_date'],
            'qty' => $take,
            'unit_cost' => $rate,
            'subtotal' => $sub
        ];
        $need -= $take;
    }
    $totalCost = round($totalCost, 2);
    $weightedRate = $reqQty > 0 ? round($totalCost / $reqQty, 4) : 0.0;
    return [
        'total_cost' => $totalCost,
        'weighted_rate' => $weightedRate,
        'breakdown' => $breakdown
    ];
}

function ensureRequisitionTables(PDO $db): void
{
    $db->exec("CREATE TABLE IF NOT EXISTS material_requisitions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        location_id INT NOT NULL,
        req_no VARCHAR(60) NOT NULL UNIQUE,
        req_date DATE NOT NULL,
        department_code VARCHAR(100) DEFAULT '',
        destination_code VARCHAR(100) DEFAULT '',
        warehouse VARCHAR(150) DEFAULT '',
        requested_by VARCHAR(120) DEFAULT '',
        remarks TEXT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'Pending Validation',
        created_by INT NULL,
        validated_by INT NULL,
        approved_by INT NULL,
        closed_by INT NULL,
        closed_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_loc_status (location_id, status)
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS material_requisition_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        requisition_id INT NOT NULL,
        sku VARCHAR(60) NOT NULL,
        item_name VARCHAR(200) NOT NULL,
        uom VARCHAR(30) DEFAULT 'Nos',
        requested_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
        issued_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
        closed_unissued_qty DECIMAL(12,3) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'Open',
        INDEX idx_req_sku (requisition_id, sku)
    )");
    try {
        $cols = $db->query("SHOW COLUMNS FROM unposted_documents LIKE 'requisition_id'")->fetchAll();
        if (empty($cols)) {
            $db->exec("ALTER TABLE unposted_documents ADD COLUMN requisition_id INT NULL AFTER order_reference, ADD COLUMN requisition_no VARCHAR(60) NULL AFTER requisition_id");
        }
    } catch (\Throwable $e) {
    }
    try {
        $reqCols = $db->query("SHOW COLUMNS FROM material_requisitions")->fetchAll(PDO::FETCH_COLUMN);
        $extraCols = [
            'doc_profile' => "VARCHAR(30) DEFAULT 'MAT-REQ'",
            'issue_to_type' => "VARCHAR(60) DEFAULT 'Cost Center'",
            'delivery_date' => "DATE NULL",
            'acc_date' => "DATE NULL",
            'ref_1' => "VARCHAR(120) DEFAULT ''",
            'ref_2' => "VARCHAR(120) DEFAULT ''",
            'ref_3' => "VARCHAR(120) DEFAULT ''",
            'ref_4' => "VARCHAR(120) DEFAULT ''",
            'party_name' => "VARCHAR(150) DEFAULT ''",
            'work_order_ref' => "VARCHAR(120) DEFAULT ''",
            'dept_section' => "VARCHAR(120) DEFAULT ''",
            'issued_to_employee' => "VARCHAR(150) DEFAULT ''",
            'cancel_reason' => "VARCHAR(500) DEFAULT ''",
            'validated_at' => "DATETIME NULL",
            'approved_at' => "DATETIME NULL",
            'cancelled_by' => "INT NULL",
            'cancelled_at' => "DATETIME NULL"
        ];
        foreach ($extraCols as $cName => $cDef) {
            if (!in_array($cName, $reqCols, true)) {
                $db->exec("ALTER TABLE material_requisitions ADD COLUMN {$cName} {$cDef}");
            }
        }
    } catch (\Throwable $e) {
    }
}

function ensureLookupLocationColumns(PDO $central): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $tables = [
        'issue_destination_codes',
        'erp_predefined_suppliers',
        'erp_cost_centers',
        'erp_dept_ids',
        'erp_my_prj_dest_depts',
        'erp_issue_sections'
    ];
    foreach ($tables as $tbl) {
        try {
            $chk = $central->query("SHOW COLUMNS FROM `{$tbl}` LIKE 'location_id'")->fetch();
            if (!$chk) {
                $central->exec("ALTER TABLE `{$tbl}` ADD COLUMN `location_id` INT NOT NULL DEFAULT 1 AFTER `id`, ADD INDEX `idx_loc` (`location_id`)");
            }
        } catch (\Throwable $e) {
        }
    }
}

function ensureAndLoadDeptIds(PDO $central, bool $activeOnly = false, int $locationId = 1): array
{
    $central->exec("CREATE TABLE IF NOT EXISTS erp_dept_ids (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, code VARCHAR(60) NOT NULL, name VARCHAR(255) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
    ensureLookupLocationColumns($central);
    if ($locationId === 2 && (int) $central->query("SELECT COUNT(*) FROM erp_dept_ids WHERE location_id = 2")->fetchColumn() === 0) {
        $seedDeptIds = [
            '700.00-COO - DIVISION 3 -832.00-L9200',
            '911.00-DFM - HEAD QUARTERS -832.00-L9200',
            '910.00-DIRECTOR - CORPORATE FINANCE -832.00-L9200',
            '900.00-CFO-EDL -832.00-L9200',
            '950.00-CHIEF INTERNAL AUDITOR -832.00-L9200',
            '203.00-MANAGER SECURITY -832.00-L9200',
            '250.10-WELFARE OFFICER -832.00-L9200',
            '270.00-DIRECTOR-TRAINING AND CONSULTANCY -832.00-L9200',
            '270.20-PRINCIPAL - TC PILIYANDALA -832.00-L9200',
            '520.00-DIRECTOR-SOUTHERN PROVINCE I -832.00-L9200',
            '530.20-CHIEF ENGINEER (CONSTRUCTION) -832.00-L9200',
            '554.00-AREA ELECTRICAL ENGINEER RUWANWELLA -832.00-L9200',
            '300.00-COO - SYSTEM OPERATIONS -832.00-L9200',
            '320.00-DIRECTOR-COMMUNICATION SYSTEMS AND SCADA -832.00-L9200',
            '340.10-CE - TRANSMISSION OPERATION & MAINTENANCE - CENTRAL -832.00-L9200',
            '600.00-COO - DIVISION 2 -832.00-L9200',
            '400.00-COO-DIVISION 1 -832.00-L9200',
            '411.00-AREA ELECTRICAL ENGINEER JAFFNA -832.00-L9200',
            '430.00-DIRECTOR-CENTRAL PROVINCE I -832.00-L9200',
            '430.20-CHIEF ENGINEER (CONSTRUCTION) -832.00-L9200',
            '431.00-AREA ELECTRICAL ENGINEER - NAWALAPIYTIYA -832.00-L9200',
            '434.00-AREA ELECTRICAL ENGINEER KANDY CITY -832.00-L9200',
            '435.00-AREA ELECTRICAL ENGINEER KATUGASTOTA -832.00-L9200',
            '436.00-AREA ELECTRICAL ENGINEER MATALE -832.00-L9200',
            '463.00-AREA ELECTRICAL ENGINEER AMPARA -832.00-L9200',
            '970.00-COO - DIVISION 4 -832.00-L9200',
            '960.00-COO-ENERGY VENTURES -832.00-L9200',
            '843.00-CHIEF ENGINEER - KUKULE POWER STATION -832.00-L9100',
            '844.00-ELECTRICAL ENGINEER - INGINIYAGALA POWER STATION -832.00-L9100',
            '913.00-ACCOUNTANT PAYMENT -832.00-L9200',
            '914.00-ACCOUNTANT LEDGER -832.00-L9200',
            '653.00-CE (POWER PLANT) -832.00-L9200',
            '656.00-CE (AIR CONDITIONING AND REFRIGERATION) -832.00-L9200',
            '800.00-CHIEF EXECUTIVE OFFICER-EGL -832.00-L9100',
            '820.00-DIRECTOR-LAXAPANA COMPLEX -832.00-L9100',
            '821.00-CHIEF ENGINEER - (LAXAPANA POWER STATION) -832.00-L9100',
            '822.00-ELECTRICAL ENGINEER - SAMANALA POWER STATION -832.00-L9100',
            '823.00-ELECTRICAL ENGINEER - WIMALASURENDRA POWER STATION -832.00-L9100',
            '824.00-ELECTRICAL ENGINEER - CANYON POWER STATION -832.00-L9100',
            '830.00-DIRECTOR-MAHAWELI COMPLEX -832.00-L9100',
            '831.00-CHIEF ENGINEER -VICTORIA POWER STATION -832.00-L9100',
            '832.00-CHIEF ENGINEER - KOTMALE POWER STATION -832.00-L9100',
            '833.00-CHIEF ENGINEER - UKUWELA POWER STATION -832.00-L9100',
            '834.00-ELECTRICAL ENGINEER - BOWATENNA POWER STATION -832.00-L9100',
            '835.00-CHIEF ENGINEER - RANDENIGALA POWER STATION -832.00-L9100',
            '837.00-ELECTRICAL ENGINEER - NILAMBE POWER STATION -832.00-L9100',
            '810.00-DIRECTOR-THERMAL COMPLEX -832.00-L9100',
            '811.00-CHIEF ENGINEER (KELANITISSA POWER STATION) -832.00-L9100',
            '812.00-CHIEF ENGINEER (KELANITISSA COMBINED CYCLE POWER STATION) -832.00-L9100',
            '813.00-CHIEF ENGINEER (SAPUGASKANDA POWER STATION) -832.00-L9100',
            '815.00-CHUNAKAM POWER STATION -832.00-L9100',
            '816.00-UTHURU JANANI POWER STATION (UJPS) -832.00-L9100',
            '817.00-BARGE POWER STATION -832.00-L9100',
            '860.00-DIRECTOR-GENERATION PROJECTS AND CONTRACTS MANAGEMENT -832.00-L9100',
            '840.00-DIRECTOR-SAMANALA COMPLEX -832.00-L9100',
            '880.00-DIRECTOR-PROCUREMENT -832.00-L9100',
            '870.00-DIRECTOR-ENERGY SALES AND REGULATORY AFFAIRS -832.00-L9100',
            '501.11-PROVINCIAL STORE KEEPER - WESTERN PROVINCE SOUTH II -832.00-L9200',
            '430.80-ACCOUNTANT (REVENUE) -832.00-L9200',
            '865.00-DIRECTOR-ASSETS MANAGEMENT (MECHANICAL) -832.00-L9100',
            '875.00-DIRECTOR-ASSETS MANAGEMENT (ELECTRICAL) -832.00-L9100',
            '885.00-DIRECTOR-ENGINEERING (THERMAL POWER) -832.00-L9100',
            '890.00-CFO-EGL -832.00-L9100',
            '960.10-DIRECTOR-FINANCE (ENERGY VENTURES) -832.00-L9200',
            '980.00-CTO-NTNSP -832.00-L9200',
            '980.47-PROJECT DIRECTOR (UPPER KOTHMALE HYDRO POWER PROJECT) -832.00-L9200',
            '895.00-DIRECTOR-DAM SAFETY ENV AND CIVIL STRUCTURE MAINTENANCE -832.00-L9100',
            '805.00-DIRECTOR-LAKVIJAYA POWER PLANT -832.00-L9100',
            '841.00-CHIEF ENGINEER - SAMANALAWEWA POWER STATION -832.00-L9100',
            '845.00-ELECTRICAL ENGINEER - UDAWALAWE POWER STATION -832.00-L9100',
            '600.41-Chief Engineer -LC&M-P&HM-DD2 -832.00-L9200',
            '472.00-AREA ELECTRICAL ENGINEER MAWANELLA -832.00-L9200',
            '470.00-AREA ELECTRICAL ENGINEER GALAGEDARA -832.00-L9200',
            '471.00-AREA ELECTRICAL ENGINEER DAMBULLA -832.00-L9200',
            '838.00-C.E. (UPPER KOTHMALE POWER STATION) -832.00-L9100',
            '960.05-DIRECTOR-SERVICES -832.00-L9200',
            '980.80-DIRECTOR PROJECT III -832.00-L9200',
            '330.20-CHIEF ENGINEER (PROTECTION DEVELOPMENT) -832.00-L9200',
            '860.25-PM - REFURBISHMENT OF KPS FRAME V GAS TURBINE PROJECT -832.00-L9100',
            '490.20-CE (CONSTRUCTION) CP-2 -832.00-L9200',
            '980.62-DIRECTOR PROJECT II -832.00-L9200',
            '980.82-PROJECT MANAGER (NDTND AND EIP) PACKAGE 02 -832.00-L9200',
            '855.00-DIRECTOR-ENGINEERING (RENEWABLE ENERGY) -832.00-L9100',
            '860.90-EXTENSION FOR ENHANCING COAL HANDLING CAPACITY PROJECT -832.00-L9100',
            '358.00-CE - TRANSMISSION OPERATION & MAINTENANCE - WESTERN NORTH -832.00-L9200',
            '846.00-CHIEF ENGINEER - UMA OYA HYDRO POWER STATION -832.00-L9100',
            '491.00-AREA ELECTRICAL ENGINEER - NAWALAPITIYA CP2 -832.00-L9200',
            '495.00-AREA ELECTRICAL ENGINEER - GINIGATHHENA CP2 -832.00-L9200',
            '860.26-PROJECT MANAGER (KELANITISSA GAS TURBINE PROJECT) -832.00-L9100',
            '839.00-CHIEF ENGINEER - MANNAR WIND POWER STATION -832.00-L9100',
            '492.00-AREA ELECTRICAL ENGINEER - NUWARAELIYA CP2 -832.00-L9200',
            '986.20-CE (TRANSMISSION LINES) -832.00-L9200',
            '986.00-DIRECTOR-EPC -832.00-L9200'
        ];
        $stSeed = $central->prepare("INSERT INTO erp_dept_ids (location_id, code, name, status) VALUES (2, ?, ?, 'active')");
        foreach ($seedDeptIds as $rowName) {
            $parts = explode('-', $rowName, 2);
            $code = trim($parts[0]);
            $stSeed->execute([$code, $rowName]);
        }
    }
    $sql = "SELECT id, code, name, status FROM erp_dept_ids WHERE location_id = :loc" . ($activeOnly ? " AND status = 'active'" : "") . " ORDER BY code ASC, id ASC";
    $st = $central->prepare($sql);
    $st->execute([':loc' => $locationId]);
    return $st->fetchAll() ?: [];
}

function ensureAndLoadMyPrjDestDepts(PDO $central, bool $activeOnly = false, int $locationId = 1): array
{
    $central->exec("CREATE TABLE IF NOT EXISTS erp_my_prj_dest_depts (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, code VARCHAR(60) NOT NULL, name VARCHAR(255) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
    ensureLookupLocationColumns($central);
    if ($locationId === 1 && (int) $central->query("SELECT COUNT(*) FROM erp_my_prj_dest_depts WHERE location_id = 1")->fetchColumn() === 0) {
        $seedItems = [
            '700.00-COO - DIVISION 3 -831.00-L9200',
            '911.00-DFM - HEAD QUARTERS -831.00-L9200',
            '910.00-DIRECTOR - CORPORATE FINANCE -831.00-L9200',
            '900.00-CFO-EDL -831.00-L9200',
            '203.00-MANAGER SECURITY -831.00-L9200',
            '250.10-WELFARE OFFICER -831.00-L9200',
            '270.00-DIRECTOR-TRAINING AND CONSULTANCY -831.00-L9200',
            '270.20-PRINCIPAL - TC PILIYANDALA -831.00-L9200',
            '520.00-DIRECTOR-SOUTHERN PROVINCE I -831.00-L9200',
            '520.20-CHIEF ENGINEER (CONSTRUCTION) -831.00-L9200',
            '550.00-DIRECTOR-SABARAGAMUWA PROVINCE -831.00-L9200',
            '300.00-COO - SYSTEM OPERATIONS -831.00-L9200',
            '320.00-DIRECTOR-COMMUNICATION SYSTEMS AND SCADA -831.00-L9200',
            '340.10-CE - TRANSMISSION OPERATION & MAINTENANCE - CENTRAL -831.00-L9200',
            '600.00-COO - DIVISION 2 -831.00-L9200',
            '640.00-DIRECTOR-CIVIL WORKS AND BUILDINGS -831.00-L9200',
            '400.00-COO-DIVISION 1 -831.00-L9200',
            '430.00-DIRECTOR-CENTRAL PROVINCE I -831.00-L9200',
            '430.11-PROVINCIAL STORE KEEPER - CENTRALPROVINCE -831.00-L9200',
            '434.00-AREA ELECTRICAL ENGINEER KANDY CITY -831.00-L9200',
            '435.00-AREA ELECTRICAL ENGINEER KATUGASTOTA -831.00-L9200',
            '436.00-AREA ELECTRICAL ENGINEER MATALE -831.00-L9200',
            '437.00-AREA ELECTRICAL ENGINEER KUNDASALE -831.00-L9200',
            '452.00-E.E. - KURUNEGALA -831.00-L9200',
            '460.00-DIRECTOR-EASTERN PROVINCE -831.00-L9200',
            '463.00-AREA ELECTRICAL ENGINEER AMPARA -831.00-L9200',
            '970.00-COO - DIVISION 4 -831.00-L9200',
            '960.00-COO-ENERGY VENTURES -831.00-L9200',
            '843.00-CHIEF ENGINEER - KUKULE POWER STATION -831.00-L9100',
            '844.00-ELECTRICAL ENGINEER - INGINIYAGALA POWER STATION -831.00-L9100',
            '913.00-ACCOUNTANT PAYMENT -831.00-L9200',
            '653.00-CE (POWER PLANT) -831.00-L9200',
            '656.00-CE (AIR CONDITIONING AND REFRIGERATION) -831.00-L9200',
            '800.00-CHIEF EXECUTIVE OFFICER-EGL -831.00-L9100',
            '820.00-DIRECTOR-LAXAPANA COMPLEX -831.00-L9100',
            '821.00-CHIEF ENGINEER - (LAXAPANA POWER STATION) -831.00-L9100',
            '822.00-ELECTRICAL ENGINEER - SAMANALA POWER STATION -831.00-L9100',
            '823.00-ELECTRICAL ENGINEER - WIMALASURENDRA POWER STATION -831.00-L9100',
            '824.00-ELECTRICAL ENGINEER - CANYON POWER STATION -831.00-L9100',
            '830.00-DIRECTOR-MAHAWELI COMPLEX -831.00-L9100',
            '831.00-CHIEF ENGINEER -VICTORIA POWER STATION -831.00-L9100',
            '832.00-CHIEF ENGINEER - KOTMALE POWER STATION -831.00-L9100',
            '833.00-CHIEF ENGINEER - UKUWELA POWER STATION -831.00-L9100',
            '834.00-ELECTRICAL ENGINEER - BOWATENNA POWER STATION -831.00-L9100',
            '835.00-CHIEF ENGINEER - RANDENIGALA POWER STATION -831.00-L9100',
            '837.00-ELECTRICAL ENGINEER - NILAMBE POWER STATION -831.00-L9100',
            '810.00-DIRECTOR-THERMAL COMPLEX -831.00-L9100',
            '811.00-CHIEF ENGINEER (KELANITISSA POWER STATION) -831.00-L9100',
            '812.00-CHIEF ENGINEER (KELANITISSA COMBINED CYCLE POWER STATION) -831.00-L9100',
            '813.00-CHIEF ENGINEER (SAPUGASKANDA POWER STATION) -831.00-L9100',
            '815.00-CHUNAKAM POWER STATION -831.00-L9100',
            '816.00-UTHURU JANANI POWER STATION (UJPS) -831.00-L9100',
            '817.00-BARGE POWER STATION -831.00-L9100',
            '818.00-1MW*50 DIESEL GENERATORS -831.00-L9100',
            '860.00-DIRECTOR-GENERATION PROJECTS AND CONTRACTS MANAGEMENT -831.00-L9100',
            '840.00-DIRECTOR-SAMANALA COMPLEX -831.00-L9100',
            '850.00-DIRECTOR-ESG ASPECTS AND CORPORATE STRATEGIES -831.00-L9100',
            '880.00-DIRECTOR-PROCUREMENT -831.00-L9100',
            '460.21-ELECTRICAL ENGINEER (CONSTRUCTION) AMPARA SITE -831.00-L9200',
            '870.00-DIRECTOR-ENERGY SALES AND REGULATORY AFFAIRS -831.00-L9100',
            '865.00-DIRECTOR-ASSETS MANAGEMENT (MECHANICAL) -831.00-L9100',
            '875.00-DIRECTOR-ASSETS MANAGEMENT (ELECTRICAL) -831.00-L9100',
            '885.00-DIRECTOR-ENGINEERING (THERMAL POWER) -831.00-L9100',
            '890.00-CFO-EGL -831.00-L9100',
            '960.10-DIRECTOR-FINANCE (ENERGY VENTURES) -831.00-L9200',
            '980.00-CTO-NTNSP -831.00-L9200',
            '980.30-PROJECT DIRECTOR (TRINCOMALEE COAL POWER PROJECT) -831.00-L9200',
            '895.00-DIRECTOR-DAM SAFETY ENV AND CIVIL STRUCTURE MAINTENANCE -831.00-L9100',
            '805.00-DIRECTOR-LAKVIJAYA POWER PLANT -831.00-L9100',
            '841.00-CHIEF ENGINEER - SAMANALAWEWA POWER STATION -831.00-L9100',
            '845.00-ELECTRICAL ENGINEER - UDAWALAWE POWER STATION -831.00-L9100',
            '600.41-Chief Engineer -LC&M-P&HM-DD2 -831.00-L9200',
            '430.13-CHIEF ENGINEER (COMMERCIAL) -831.00-L9200',
            '472.00-AREA ELECTRICAL ENGINEER MAWANELLA -831.00-L9200',
            '470.00-AREA ELECTRICAL ENGINEER GALAGEDARA -831.00-L9200',
            '471.00-AREA ELECTRICAL ENGINEER DAMBULLA -831.00-L9200',
            '838.00-C.E. (UPPER KOTHMALE POWER STATION) -831.00-L9100',
            '330.30-CHIEF ENGINEER (SUBSTATION AUTOMATION SYSTEM) -831.00-L9200',
            '860.25-PM - REFURBISHMENT OF KPS FRAME V GAS TURBINE PROJECT -831.00-L9100',
            '818.40-MATHUGAMA -831.00-L9100',
            '490.20-CE (CONSTRUCTION) CP-2 -831.00-L9200',
            '490.30-CE (DISTRIBUTION & MAINTENANCE) CP-2 -831.00-L9200',
            '855.00-DIRECTOR-ENGINEERING (RENEWABLE ENERGY) -831.00-L9100',
            '980.85-PROJECT MANAGER - MANNAR WIND POWER PROJECT -831.00-L9200',
            '860.90-EXTENSION FOR ENHANCING COAL HANDLING CAPACITY PROJECT -831.00-L9100',
            '359.00-CE - TRANSMISSION OPERATION & MAINTENANCE - WESTERN SOUTH -831.00-L9200',
            '330.10-CHIEF ENGINEER (PROTECTION SYSTEM) -831.00-L9200',
            '818.10-KOLONNAWA 01 -831.00-L9100',
            '818.20-KOLONNAWA 02 -831.00-L9100',
            '818.30-THULHIRIYA -831.00-L9100',
            '846.00-CHIEF ENGINEER - UMA OYA HYDRO POWER STATION -831.00-L9100',
            '482.00-AREA ELECTRICAL ENGINEER - KURUNEGALA -831.00-L9200',
            '495.00-AREA ELECTRICAL ENGINEER - GINIGATHHENA CP2 -831.00-L9200',
            '986.30-CE (GRID SUBSTATIONS) -831.00-L9200',
            '490.70-ACCOUNTANT - REVENUE (CP-2) -831.00-L9200',
            '860.26-PROJECT MANAGER (KELANITISSA GAS TURBINE PROJECT) -831.00-L9100',
            '494.00-AREA ELECTRICAL ENGINEER - MAWANELLA CP2 -831.00-L9200',
            '986.11-STORES - TCP -831.00-L9200',
            '493.03-AREA STORE KEEPER - KEGALLE -831.00-L9200',
            '839.00-CHIEF ENGINEER - MANNAR WIND POWER STATION -831.00-L9100',
            '497.00-AREA ELECTRICAL ENGINIEER HANGURANKETHA CP2 -831.00-L9200',
            '497.03-AREA STORE KEEPER - HANGURANKETHA -831.00-L9200',
            '493.00-AREA ELECTRICAL ENGINEER - KEGALLE CP2 -831.00-L9200',
            '986.20-CE (TRANSMISSION LINES) -831.00-L9200'
        ];
        $stSeed = $central->prepare("INSERT INTO erp_my_prj_dest_depts (code, name, status) VALUES (?, ?, 'active')");
        foreach ($seedItems as $rowName) {
            $parts = explode('-', $rowName, 2);
            $stSeed->execute([trim($parts[0]), $rowName]);
        }
    }
    $sql = "SELECT id, code, name, status FROM erp_my_prj_dest_depts WHERE location_id = :loc" . ($activeOnly ? " AND status = 'active'" : "") . " ORDER BY code ASC, id ASC";
    $st = $central->prepare($sql);
    $st->execute([':loc' => $locationId]);
    return $st->fetchAll() ?: [];
}

function ensureAndLoadIssueSections(PDO $central, bool $activeOnly = false, int $locationId = 1): array
{
    $central->exec("CREATE TABLE IF NOT EXISTS erp_issue_sections (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, code VARCHAR(60) NOT NULL, name VARCHAR(255) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
    ensureLookupLocationColumns($central);
    if ($locationId === 1 && (int) $central->query("SELECT COUNT(*) FROM erp_issue_sections WHERE location_id = 1")->fetchColumn() === 0) {
        $seedItems = [
            '1',
            '2',
            '3',
            '4',
            '5',
            '6',
            '7',
            '8',
            '831.00',
            'CIVIL',
            'ELEC_MAINTENANCE',
            'I&D',
            'MECHANICAL',
            'OFFICE',
            'OP',
            'OPERATION',
            'SECURITY'
        ];
        $stSeed = $central->prepare("INSERT INTO erp_issue_sections (code, name, status) VALUES (?, ?, 'active')");
        foreach ($seedItems as $rowName) {
            $stSeed->execute([$rowName, $rowName]);
        }
    }
    $sql = "SELECT id, code, name, status FROM erp_issue_sections WHERE location_id = :loc" . ($activeOnly ? " AND status = 'active'" : "") . " ORDER BY id ASC";
    $st = $central->prepare($sql);
    $st->execute([':loc' => $locationId]);
    return $st->fetchAll() ?: [];
}

try {
    $db = Database::getStationConnection($locationId);
    ensureRequisitionTables($db);

    switch ($action) {
        // -------------------------------------------------------------
        // Lookups for Receipts Entry Form (Sections, Cost Centers, Suppliers, Warehouses)
        // -------------------------------------------------------------
        case 'get_receipt_lookups':
        case 'get_issue_lookups':
            $central = Database::getConnection();
            ensureLookupLocationColumns($central);

            // Cost Codes from issue_destination_codes (per station)
            $sections = [];
            try {
                $stSec = $central->prepare("SELECT code, title, display_label FROM issue_destination_codes WHERE location_id = :loc AND status = 'active' ORDER BY sort_order ASC, code ASC");
                $stSec->execute([':loc' => $locationId]);
                $sections = $stSec->fetchAll();
            } catch (\Throwable $e) {
            }

            // Cost Centers from erp_cost_centers (per station)
            $costCenters = [];
            try {
                $central->exec("CREATE TABLE IF NOT EXISTS erp_cost_centers (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, code VARCHAR(50) NOT NULL, name VARCHAR(150) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
                if ($locationId === 1 && (int) $central->query("SELECT COUNT(*) FROM erp_cost_centers WHERE location_id = 1")->fetchColumn() === 0) {
                    $seedCc = [
                        ['831.00', '831.00 - Victoria Operations & Capital'],
                        ['831.10', '831.10 - Mechanical Maintenance - Victoria PS'],
                        ['831.20', '831.20 - Electrical Maintenance - Victoria PS'],
                        ['831.30', '831.30 - Civil Engineering & Dam Safety - Victoria'],
                        ['831.40', '831.40 - Instrumentation & Control System - Victoria'],
                        ['831.50', '831.50 - Power House Auxiliary Stores - Victoria'],
                        ['831.60', '831.60 - Chemical & Lubricants Division - Victoria']
                    ];
                    $stSeed = $central->prepare("INSERT INTO erp_cost_centers (location_id, code, name, status) VALUES (1, ?, ?, 'active')");
                    foreach ($seedCc as $c) {
                        $stSeed->execute($c);
                    }
                }
                $stCc = $central->prepare("SELECT code, name FROM erp_cost_centers WHERE location_id = :loc AND status = 'active' ORDER BY code ASC");
                $stCc->execute([':loc' => $locationId]);
                $costCenters = $stCc->fetchAll();
            } catch (\Throwable $e) {
            }

            // Projects
            $projects = [
                'PRJ-831-01 - Turbine Runner Replacement Project - Victoria PS',
                'PRJ-831-02 - Spillway Radial Gate Automation Project - Victoria',
                'PRJ-831-03 - 220kV Switchyard Transformer Refurbishment - Victoria',
                'PRJ-831-04 - Penstock Ultrasonic Thickness Survey & Recoating',
                'PRJ-831-05 - Power House Cooling Water System Modernization',
                'PRJ-GEN-CAP - Generation Division Capital Project'
            ];

            // My Projects
            $myProjects = [
                'MY-PRJ-01 - Unit 1 Annual Scheduled Overhaul',
                'MY-PRJ-02 - Excitation System Diagnostic Upgrade',
                'MY-PRJ-03 - Auxiliary Cooling Pump Overhaul',
                'MY-PRJ-04 - Stator Core Re-wedging & Winding Inspection'
            ];

            // Issuing Types for "Genaration as Expenditure"
            $issuingTypes = [
                'Routine Plant Maintenance',
                'Major Scheduled Overhaul',
                'Emergency Breakdown Repair',
                'Plant Operations & Shift Running',
                'General Store Consumption',
                'Station Civil & Dam Maintenance',
                'Capital Asset Maintenance'
            ];

            // Cost Codes
            $costCodes = [
                ['code' => '831.00', 'label' => '831.00 - Victoria Operations & Capital'],
                ['code' => 'A1001', 'label' => 'A1001 - Land & Civil Works'],
                ['code' => 'A1003', 'label' => 'A1003 - Buildings & Structures'],
                ['code' => 'A1113', 'label' => 'A1113 - Dams, Tunnels & Spillways'],
                ['code' => 'A1123', 'label' => 'A1123 - Turbine & Generator Sets'],
                ['code' => 'A1203', 'label' => 'A1203 - Switchyard & Transformers'],
                ['code' => 'M201', 'label' => 'M201 - Mechanical Spare Parts'],
                ['code' => 'E301', 'label' => 'E301 - Electrical & Electronic Spares'],
                ['code' => 'C401', 'label' => 'C401 - Lubricants, Greases & Consumables']
            ];

            // Approved Suppliers from erp_predefined_suppliers (per station)
            $suppliers = [];
            try {
                $central->exec("CREATE TABLE IF NOT EXISTS erp_predefined_suppliers (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, name VARCHAR(200) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
                if ($locationId === 1 && (int) $central->query("SELECT COUNT(*) FROM erp_predefined_suppliers WHERE location_id = 1")->fetchColumn() === 0) {
                    $seedSup = [
                        'Lanka Lubricants Ltd',
                        'Colombo Electrical Supplies Ltd',
                        'Industrial Spares (Pvt) Ltd',
                        'Diesel & Motor Engineering (DIMO)',
                        'United Motors Lanka PLC',
                        'Hayleys Power & Energy',
                        'Ceylon Petroleum Corporation (CPC)',
                        'State Engineering Corporation',
                        'Walker Sons & Co Ltd',
                        'Kelani Cables PLC',
                        'Brown & Company PLC',
                        'Tokyo Cement Company',
                        'Avent Technologies (Pvt) Ltd'
                    ];
                    $stSeedSup = $central->prepare("INSERT INTO erp_predefined_suppliers (location_id, name, status) VALUES (1, ?, 'active')");
                    foreach ($seedSup as $s) {
                        $stSeedSup->execute([$s]);
                    }
                }
                $stSup = $central->prepare("SELECT name FROM erp_predefined_suppliers WHERE location_id = :loc AND status = 'active' ORDER BY name ASC");
                $stSup->execute([':loc' => $locationId]);
                $suppliers = $stSup->fetchAll(PDO::FETCH_COLUMN);
            } catch (\Throwable $e) {
            }

            // Warehouses from Admin Panel (Operational Departments & Warehouses), excluding frozen ones
            $warehouses = [];
            try {
                $frozenKeys = [];
                try {
                    $stFrozen = $central->prepare("SELECT department_code, department_name FROM erp_warehouse_freeze WHERE is_frozen = 1 AND location_id = :loc");
                    $stFrozen->execute([':loc' => $locationId]);
                    foreach ($stFrozen->fetchAll() as $fr) {
                        $fc = strtolower(trim((string) ($fr['department_code'] ?? '')));
                        $fn = strtolower(trim((string) ($fr['department_name'] ?? '')));
                        if ($fc !== '')
                            $frozenKeys[$fc] = true;
                        if ($fn !== '')
                            $frozenKeys[$fn] = true;
                        if ($fc !== '' && $fn !== '')
                            $frozenKeys[$fc . ' -- ' . $fn] = true;
                    }
                } catch (\Throwable $e) {
                }

                $stWh = $central->prepare("SELECT code, name FROM departments WHERE status = 'active' AND location_id = :loc ORDER BY name ASC");
                $stWh->execute([':loc' => $locationId]);
                $depts = $stWh->fetchAll();
                foreach ($depts as $d) {
                    $code = trim((string) ($d['code'] ?? ''));
                    $name = trim((string) ($d['name'] ?? ''));
                    $label = ($name !== '') ? $name : $code;
                    if ($label === '')
                        continue;
                    if (isset($frozenKeys[strtolower($label)]) || ($code !== '' && isset($frozenKeys[strtolower($code)])) || ($name !== '' && isset($frozenKeys[strtolower($name)]))) {
                        continue;
                    }
                    $warehouses[] = $label;
                }
            } catch (\Throwable $e) {
            }

            // Power station's added items only (from station_items joined with fifo_master_items)
            $materials = [];
            try {
                $stMat = $central->prepare("
                    SELECT m.formatted_code as sku, m.raw_code, m.item_name, m.uom, m.unit_price, s.local_bay_location, s.min_reorder_level
                    FROM station_items s
                    JOIN fifo_master_items m ON s.master_item_id = m.id
                    WHERE s.station_id = :loc
                      AND (s.is_active = 1 OR s.is_active IS NULL)
                      AND m.status = 'ACTIVE'
                    ORDER BY m.formatted_code ASC
                ");
                $stMat->execute([':loc' => $locationId]);
                $materials = $stMat->fetchAll();
            } catch (\Throwable $e) {
            }

            $deptIds = [];
            try {
                $deptIds = ensureAndLoadDeptIds($central, true, $locationId);
            } catch (\Throwable $e) {
            }
            $myProjects = [];
            try {
                $myProjects = ensureAndLoadMyPrjDestDepts($central, true, $locationId);
            } catch (\Throwable $e) {
            }
            $issueSections = [];
            try {
                $issueSections = ensureAndLoadIssueSections($central, true, $locationId);
            } catch (\Throwable $e) {
            }

            Response::success('Lookups loaded', [
                'sections' => $sections,
                'issue_sections' => $issueSections,
                'cost_centers' => $costCenters,
                'dept_ids' => $deptIds,
                'projects' => $projects,
                'my_projects' => $myProjects,
                'issuing_types' => $issuingTypes,
                'cost_codes' => $costCodes,
                'suppliers' => $suppliers,
                'warehouses' => $warehouses,
                'materials' => $materials
            ]);
            break;

        case 'get_admin_lookups':
            $central = Database::getConnection();
            ensureLookupLocationColumns($central);
            $adminLocId = max(1, (int) ($_GET['location_id'] ?? $locationId ?? 1));
            $sections = [];
            $suppliers = [];
            $costCenters = [];
            try {
                $stSec = $central->prepare("SELECT id, code, title, display_label, status FROM issue_destination_codes WHERE location_id = :loc ORDER BY sort_order ASC, code ASC");
                $stSec->execute([':loc' => $adminLocId]);
                $sections = $stSec->fetchAll();
            } catch (\Throwable $e) {
            }
            try {
                $central->exec("CREATE TABLE IF NOT EXISTS erp_predefined_suppliers (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, name VARCHAR(200) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
                if ($adminLocId === 1 && (int) $central->query("SELECT COUNT(*) FROM erp_predefined_suppliers WHERE location_id = 1")->fetchColumn() === 0) {
                    $seedSup = [
                        'Lanka Lubricants Ltd',
                        'Colombo Electrical Supplies Ltd',
                        'Industrial Spares (Pvt) Ltd',
                        'Diesel & Motor Engineering (DIMO)',
                        'United Motors Lanka PLC',
                        'Hayleys Power & Energy',
                        'Ceylon Petroleum Corporation (CPC)',
                        'State Engineering Corporation',
                        'Walker Sons & Co Ltd',
                        'Kelani Cables PLC',
                        'Brown & Company PLC',
                        'Tokyo Cement Company',
                        'Avent Technologies (Pvt) Ltd'
                    ];
                    $stSeedSup = $central->prepare("INSERT INTO erp_predefined_suppliers (location_id, name, status) VALUES (1, ?, 'active')");
                    foreach ($seedSup as $s) {
                        $stSeedSup->execute([$s]);
                    }
                }
                $stSup = $central->prepare("SELECT id, name, status FROM erp_predefined_suppliers WHERE location_id = :loc ORDER BY name ASC");
                $stSup->execute([':loc' => $adminLocId]);
                $suppliers = $stSup->fetchAll();
            } catch (\Throwable $e) {
            }
            try {
                $central->exec("CREATE TABLE IF NOT EXISTS erp_cost_centers (id INT AUTO_INCREMENT PRIMARY KEY, location_id INT NOT NULL DEFAULT 1, code VARCHAR(50) NOT NULL, name VARCHAR(150) NOT NULL, status VARCHAR(20) DEFAULT 'active', created_at DATETIME DEFAULT CURRENT_TIMESTAMP, INDEX idx_loc (location_id))");
                if ($adminLocId === 1 && (int) $central->query("SELECT COUNT(*) FROM erp_cost_centers WHERE location_id = 1")->fetchColumn() === 0) {
                    $seedCc = [
                        ['831.00', '831.00 - Victoria Operations & Capital'],
                        ['831.10', '831.10 - Mechanical Maintenance - Victoria PS'],
                        ['831.20', '831.20 - Electrical Maintenance - Victoria PS'],
                        ['831.30', '831.30 - Civil Engineering & Dam Safety - Victoria'],
                        ['831.40', '831.40 - Instrumentation & Control System - Victoria'],
                        ['831.50', '831.50 - Power House Auxiliary Stores - Victoria'],
                        ['831.60', '831.60 - Chemical & Lubricants Division - Victoria']
                    ];
                    $stSeedCc = $central->prepare("INSERT INTO erp_cost_centers (location_id, code, name, status) VALUES (1, ?, ?, 'active')");
                    foreach ($seedCc as $c) {
                        $stSeedCc->execute($c);
                    }
                }
                $stCc = $central->prepare("SELECT id, code, name, status FROM erp_cost_centers WHERE location_id = :loc ORDER BY code ASC");
                $stCc->execute([':loc' => $adminLocId]);
                $costCenters = $stCc->fetchAll();
            } catch (\Throwable $e) {
            }
            $deptIds = [];
            try {
                $deptIds = ensureAndLoadDeptIds($central, false, $adminLocId);
            } catch (\Throwable $e) {
            }
            $myPrjDestDepts = [];
            try {
                $myPrjDestDepts = ensureAndLoadMyPrjDestDepts($central, false, $adminLocId);
            } catch (\Throwable $e) {
            }
            $issueSections = [];
            try {
                $issueSections = ensureAndLoadIssueSections($central, false, $adminLocId);
            } catch (\Throwable $e) {
            }
            Response::success('Admin lookups loaded', [
                'location_id' => $adminLocId,
                'sections' => $sections,
                'suppliers' => $suppliers,
                'cost_centers' => $costCenters,
                'dept_ids' => $deptIds,
                'my_prj_dest_depts' => $myPrjDestDepts,
                'issue_sections' => $issueSections
            ]);
            break;

        case 'save_admin_lookup':
            if (!Auth::isAdmin()) {
                Response::error('Access restricted to administrators.', [], 403);
            }
            $central = Database::getConnection();
            ensureLookupLocationColumns($central);
            $targetLocId = max(1, (int) ($_POST['location_id'] ?? $locationId ?? 1));
            $type = trim($_POST['type'] ?? '');
            $id = (int) ($_POST['id'] ?? 0);
            $code = trim($_POST['code'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $status = trim($_POST['status'] ?? 'active');

            if ($type === 'section') {
                if ($code === '' || $name === '')
                    Response::error('Code and Title are required.');
                $displayLabel = $code . ' - ' . $name;
                if ($id > 0) {
                    $st = $central->prepare("UPDATE issue_destination_codes SET code = ?, title = ?, display_label = ?, status = ? WHERE id = ?");
                    $st->execute([$code, $name, $displayLabel, $status, $id]);
                } else {
                    $st = $central->prepare("INSERT INTO issue_destination_codes (location_id, code, title, display_label, status) VALUES (?, ?, ?, ?, ?)");
                    $st->execute([$targetLocId, $code, $name, $displayLabel, $status]);
                }
                Response::success('Cost Code saved.');
            } elseif ($type === 'supplier') {
                if ($name === '')
                    Response::error('Supplier Name is required.');
                if ($id > 0) {
                    $st = $central->prepare("UPDATE erp_predefined_suppliers SET name = ?, status = ? WHERE id = ?");
                    $st->execute([$name, $status, $id]);
                } else {
                    $st = $central->prepare("INSERT INTO erp_predefined_suppliers (location_id, name, status) VALUES (?, ?, ?)");
                    $st->execute([$targetLocId, $name, $status]);
                }
                Response::success('Supplier saved.');
            } elseif ($type === 'cost_center') {
                if ($code === '' || $name === '')
                    Response::error('Code and Name are required.');
                if ($id > 0) {
                    $st = $central->prepare("UPDATE erp_cost_centers SET code = ?, name = ?, status = ? WHERE id = ?");
                    $st->execute([$code, $name, $status, $id]);
                } else {
                    $st = $central->prepare("INSERT INTO erp_cost_centers (location_id, code, name, status) VALUES (?, ?, ?, ?)");
                    $st->execute([$targetLocId, $code, $name, $status]);
                }
                Response::success('Cost Center saved.');
            } elseif ($type === 'dept_id') {
                if ($name === '')
                    Response::error('Receipt Dept Name is required.');
                if ($code === '') {
                    $parts = explode('-', $name, 2);
                    $code = trim($parts[0]);
                }
                if ($id > 0) {
                    $st = $central->prepare("UPDATE erp_dept_ids SET code = ?, name = ?, status = ? WHERE id = ?");
                    $st->execute([$code, $name, $status, $id]);
                } else {
                    $st = $central->prepare("INSERT INTO erp_dept_ids (location_id, code, name, status) VALUES (?, ?, ?, ?)");
                    $st->execute([$targetLocId, $code, $name, $status]);
                }
                Response::success('Receipt Dept saved.');
            } elseif ($type === 'my_prj_dest_dept') {
                if ($name === '')
                    Response::error('My Project Name is required.');
                if ($code === '') {
                    $parts = explode('-', $name, 2);
                    $code = trim($parts[0]);
                }
                if ($id > 0) {
                    $st = $central->prepare("UPDATE erp_my_prj_dest_depts SET code = ?, name = ?, status = ? WHERE id = ?");
                    $st->execute([$code, $name, $status, $id]);
                } else {
                    $st = $central->prepare("INSERT INTO erp_my_prj_dest_depts (location_id, code, name, status) VALUES (?, ?, ?, ?)");
                    $st->execute([$targetLocId, $code, $name, $status]);
                }
                Response::success('My Project saved.');
            } elseif ($type === 'issue_section') {
                if ($name === '')
                    Response::error('Section Name is required.');
                if ($code === '') {
                    $code = $name;
                }
                if ($id > 0) {
                    $st = $central->prepare("UPDATE erp_issue_sections SET code = ?, name = ?, status = ? WHERE id = ?");
                    $st->execute([$code, $name, $status, $id]);
                } else {
                    $st = $central->prepare("INSERT INTO erp_issue_sections (location_id, code, name, status) VALUES (?, ?, ?, ?)");
                    $st->execute([$targetLocId, $code, $name, $status]);
                }
                Response::success('Issue Section saved.');
            } else {
                Response::error('Invalid lookup type.');
            }
            break;

        case 'toggle_admin_lookup_status':
            if (!Auth::isAdmin()) {
                Response::error('Access restricted to administrators.', [], 403);
            }
            $central = Database::getConnection();
            $type = trim($_POST['type'] ?? '');
            $id = (int) ($_POST['id'] ?? 0);
            $status = strtolower(trim($_POST['status'] ?? ''));
            if ($id <= 0 || !in_array($status, ['active', 'inactive'], true)) {
                Response::error('Valid ID and status (active/inactive) are required.');
            }
            $tableMap = [
                'section' => 'issue_destination_codes',
                'supplier' => 'erp_predefined_suppliers',
                'cost_center' => 'erp_cost_centers',
                'dept_id' => 'erp_dept_ids',
                'my_prj_dest_dept' => 'erp_my_prj_dest_depts',
                'issue_section' => 'erp_issue_sections'
            ];
            if (!isset($tableMap[$type]))
                Response::error('Invalid lookup type.');
            $central->prepare("UPDATE {$tableMap[$type]} SET status = ? WHERE id = ?")->execute([$status, $id]);
            Response::success('Status updated.');
            break;

        case 'delete_admin_lookup':
            if (!Auth::isAdmin()) {
                Response::error('Access restricted to administrators.', [], 403);
            }
            $central = Database::getConnection();
            $type = trim($_POST['type'] ?? '');
            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0)
                Response::error('Invalid ID.');
            if ($type === 'section') {
                $central->prepare("DELETE FROM issue_destination_codes WHERE id = ?")->execute([$id]);
            } elseif ($type === 'supplier') {
                $central->prepare("DELETE FROM erp_predefined_suppliers WHERE id = ?")->execute([$id]);
            } elseif ($type === 'cost_center') {
                $central->prepare("DELETE FROM erp_cost_centers WHERE id = ?")->execute([$id]);
            } elseif ($type === 'dept_id') {
                $central->prepare("DELETE FROM erp_dept_ids WHERE id = ?")->execute([$id]);
            } elseif ($type === 'my_prj_dest_dept') {
                $central->prepare("DELETE FROM erp_my_prj_dest_depts WHERE id = ?")->execute([$id]);
            } elseif ($type === 'issue_section') {
                $central->prepare("DELETE FROM erp_issue_sections WHERE id = ?")->execute([$id]);
            } else {
                Response::error('Invalid lookup type.');
            }
            Response::success('Deleted successfully.');
            break;

        case 'search_materials':
            $q = trim($_GET['q'] ?? '');
            $central = Database::getConnection();
            $materials = [];
            if (!empty($q)) {
                $cleanQ = preg_replace('/[^a-zA-Z0-9]/', '', $q);
                $strippedQ = ltrim($cleanQ, '0');

                $whereParts = [
                    'm.formatted_code LIKE :rawQ',
                    'm.item_name LIKE :nameQ'
                ];
                $params = [
                    ':loc' => $locationId,
                    ':rawQ' => '%' . $q . '%',
                    ':nameQ' => '%' . $q . '%'
                ];

                if (!empty($cleanQ)) {
                    $whereParts[] = "REPLACE(REPLACE(REPLACE(m.formatted_code, '-', ''), ' ', ''), '.', '') LIKE :cleanQ";
                    $params[':cleanQ'] = '%' . $cleanQ . '%';
                }

                if (!empty($strippedQ)) {
                    $whereParts[] = "TRIM(LEADING '0' FROM REPLACE(REPLACE(REPLACE(m.formatted_code, '-', ''), ' ', ''), '.', '')) LIKE :strippedQ";
                    $params[':strippedQ'] = '%' . $strippedQ . '%';
                }

                $sql = "SELECT m.formatted_code as sku, m.raw_code, m.item_name, m.uom, m.unit_price, s.local_bay_location, s.min_reorder_level 
                        FROM station_items s
                        JOIN fifo_master_items m ON s.master_item_id = m.id
                        WHERE s.station_id = :loc 
                          AND (s.is_active = 1 OR s.is_active IS NULL)
                          AND m.status = 'ACTIVE' 
                          AND (" . implode(' OR ', $whereParts) . ") 
                        ORDER BY m.formatted_code ASC
                        LIMIT 100";

                $stmt = $central->prepare($sql);
                $stmt->execute($params);
                $materials = $stmt->fetchAll();
            } else {
                $stmt = $central->prepare("
                    SELECT m.formatted_code as sku, m.raw_code, m.item_name, m.uom, m.unit_price, s.local_bay_location, s.min_reorder_level 
                    FROM station_items s
                    JOIN fifo_master_items m ON s.master_item_id = m.id
                    WHERE s.station_id = :loc 
                      AND (s.is_active = 1 OR s.is_active IS NULL)
                      AND m.status = 'ACTIVE'
                    ORDER BY m.formatted_code ASC
                    LIMIT 100
                ");
                $stmt->execute([':loc' => $locationId]);
                $materials = $stmt->fetchAll();
            }
            Response::success('Materials found', ['materials' => $materials]);
            break;

        case 'search_no_code_matches':
            $q = trim($_GET['q'] ?? '');
            $central = Database::getConnection();
            $stationMatches = [];
            $masterMatches = [];

            if ($q !== '') {
                $likeQ = '%' . $q . '%';
                $stStation = $central->prepare("
                    SELECT m.id AS master_item_id, m.formatted_code AS sku, m.raw_code, m.item_name, m.uom, m.unit_price, s.local_bay_location
                    FROM station_items s
                    JOIN fifo_master_items m ON s.master_item_id = m.id
                    WHERE s.station_id = :loc
                      AND (s.is_active = 1 OR s.is_active IS NULL)
                      AND m.status = 'ACTIVE'
                      AND (m.item_name LIKE :q1 OR m.formatted_code LIKE :q2 OR m.raw_code LIKE :q3 OR m.specifications LIKE :q4)
                    ORDER BY m.item_name ASC
                    LIMIT 25
                ");
                $stStation->execute([':loc' => $locationId, ':q1' => $likeQ, ':q2' => $likeQ, ':q3' => $likeQ, ':q4' => $likeQ]);
                $stationMatches = $stStation->fetchAll();

                foreach ($stationMatches as &$sm) {
                    $stStock = $db->prepare("SELECT COALESCE(SUM(remaining_quantity), 0) FROM fifo_batches WHERE sku = :sku AND location_id = :loc AND status = 'active'");
                    $stStock->execute([':sku' => $sm['sku'], ':loc' => $locationId]);
                    $sm['store_avail_qty'] = (float) $stStock->fetchColumn();
                }
                unset($sm);

                $stMaster = $central->prepare("
                    SELECT 'master' AS source_type, m.id AS master_item_id, m.formatted_code AS sku, m.raw_code, m.item_name, m.uom, m.unit_price, '' AS request_no, m.status AS req_status
                    FROM fifo_master_items m
                    WHERE m.status = 'ACTIVE'
                      AND m.id NOT IN (
                        SELECT s2.master_item_id FROM station_items s2
                        WHERE s2.station_id = :loc AND (s2.is_active = 1 OR s2.is_active IS NULL)
                      )
                      AND (m.item_name LIKE :q1 OR m.formatted_code LIKE :q2 OR m.raw_code LIKE :q3 OR m.specifications LIKE :q4)
                    ORDER BY m.item_name ASC
                    LIMIT 25
                ");
                $stMaster->execute([':loc' => $locationId, ':q1' => $likeQ, ':q2' => $likeQ, ':q3' => $likeQ, ':q4' => $likeQ]);
                $masterItems = $stMaster->fetchAll();

                $stReqCodes = $central->prepare("
                    SELECT 'code_request' AS source_type, 0 AS master_item_id,
                           CONCAT(LPAD(cr.tier1, 2, '0'), '.', LPAD(cr.tier2, 2, '0'), '.', LPAD(cr.tier3, 2, '0'), '.', LPAD(COALESCE(cr.assigned_tier4_seq, cr.suggested_tier4_seq, 0), 3, '0')) AS sku,
                           '' AS raw_code, cr.item_name, cr.uom, cr.unit_price, cr.request_no, cr.status AS req_status
                    FROM code_requests cr
                    WHERE (cr.is_added_to_master = 0 OR cr.is_added_to_master IS NULL)
                      AND UPPER(COALESCE(cr.status, '')) NOT IN ('INACTIVE', 'REJECTED')
                      AND (
                        cr.item_name LIKE :q1
                        OR cr.request_no LIKE :q2
                        OR cr.specifications LIKE :q3
                        OR CONCAT(LPAD(cr.tier1, 2, '0'), '.', LPAD(cr.tier2, 2, '0'), '.', LPAD(cr.tier3, 2, '0'), '.', LPAD(COALESCE(cr.assigned_tier4_seq, cr.suggested_tier4_seq, 0), 3, '0')) LIKE :q4
                        OR CONCAT(cr.tier1, '-', LPAD(cr.tier2, 2, '0'), '-', LPAD(cr.tier3, 2, '0'), '-', LPAD(COALESCE(cr.assigned_tier4_seq, cr.suggested_tier4_seq, 0), 3, '0')) LIKE :q5
                      )
                    ORDER BY cr.item_name ASC
                    LIMIT 25
                ");
                $stReqCodes->execute([':q1' => $likeQ, ':q2' => $likeQ, ':q3' => $likeQ, ':q4' => $likeQ, ':q5' => $likeQ]);
                $reqCodeItems = $stReqCodes->fetchAll();

                $masterMatches = array_merge($masterItems, $reqCodeItems);
            }

            Response::success('No-code search completed', [
                'station_matches' => $stationMatches,
                'master_matches' => $masterMatches
            ]);
            break;

        case 'import_and_map_master_item':
            $masterId = (int) ($_POST['master_item_id'] ?? 0);
            $reqId = (int) ($_POST['requisition_id'] ?? 0);
            $reqItemId = (int) ($_POST['req_item_id'] ?? 0);
            if ($masterId <= 0 || $reqId <= 0 || $reqItemId <= 0) {
                Response::error('Master item, requisition, and item row are required.');
            }

            $central = Database::getConnection();
            $stM = $central->prepare("SELECT id, formatted_code, item_name, uom FROM fifo_master_items WHERE id = :id AND status = 'ACTIVE' LIMIT 1");
            $stM->execute([':id' => $masterId]);
            $masterRow = $stM->fetch();
            if (!$masterRow) {
                Response::error('Master item not found or inactive.');
            }

            $stExist = $central->prepare("SELECT id FROM station_items WHERE station_id = :loc AND master_item_id = :mid LIMIT 1");
            $stExist->execute([':loc' => $locationId, ':mid' => $masterId]);
            $existId = $stExist->fetchColumn();
            if ($existId) {
                $central->prepare("UPDATE station_items SET is_active = 1 WHERE id = :id")->execute([':id' => $existId]);
            } else {
                $central->prepare("INSERT INTO station_items (station_id, master_item_id, local_bay_location, is_active, imported_by) VALUES (:loc, :mid, 'Bay-A1', 1, :uid)")
                    ->execute([':loc' => $locationId, ':mid' => $masterId, ':uid' => Auth::id() ?? 1]);
            }

            ensureRequisitionTables($db);
            $stReq = $db->prepare("SELECT id, status FROM material_requisitions WHERE id = :id AND location_id = :loc");
            $stReq->execute([':id' => $reqId, ':loc' => $locationId]);
            $reqRow = $stReq->fetch();
            if (!$reqRow || in_array($reqRow['status'], ['Closed', 'Cancelled'], true)) {
                Response::error('Requisition cannot be modified.');
            }

            $db->prepare("UPDATE material_requisition_items SET sku = :sku, item_name = :name, uom = :uom WHERE id = :riid AND requisition_id = :rid")
                ->execute([
                    ':sku' => $masterRow['formatted_code'],
                    ':name' => $masterRow['item_name'],
                    ':uom' => $masterRow['uom'] ?: 'Nos',
                    ':riid' => $reqItemId,
                    ':rid' => $reqId
                ]);

            Response::success("Item [{$masterRow['formatted_code']}] added to station & linked to requisition!", [
                'sku' => $masterRow['formatted_code'],
                'item_name' => $masterRow['item_name'],
                'uom' => $masterRow['uom'] ?: 'Nos'
            ]);
            break;

        case 'get_all_master_codes':
            $central = Database::getConnection();
            $sql = "SELECT id, formatted_code as sku, raw_code, item_name, specifications, uom, unit_price, status, created_at,
                           CASE tier1 
                             WHEN 1 THEN 'Mechanical'
                             WHEN 2 THEN 'Electrical'
                             WHEN 3 THEN 'Civil'
                             WHEN 4 THEN 'Consumable'
                             WHEN 5 THEN 'Lubricant'
                             WHEN 6 THEN 'Instrumentation'
                             ELSE 'General'
                           END as category
                    FROM fifo_master_items 
                    WHERE status = 'ACTIVE'
                    ORDER BY id DESC";
            $stmt = $central->query($sql);
            $items = $stmt->fetchAll();
            Response::success('Master codes loaded', ['codes' => $items]);
            break;

        // -------------------------------------------------------------
        // Request & Add New Material Item Code
        // -------------------------------------------------------------
        case 'request_add_material_code':
            $itemName = trim($_POST['item_name'] ?? '');
            if (empty($itemName)) {
                Response::error('Material Item Name is required.');
            }

            $userCode = trim($_POST['code'] ?? '');
            $uom = trim($_POST['uom'] ?? 'Nos');
            $unitPrice = (float) ($_POST['unit_price'] ?? 0);
            $category = trim($_POST['category'] ?? 'Mechanical');
            $specifications = trim($_POST['specifications'] ?? '');

            $central = Database::getConnection();

            if (!empty($userCode)) {
                $formattedCode = $userCode;
                $rawCode = preg_replace('/[^A-Za-z0-9]/', '', $userCode);
                $tier1 = 1;
                $tier2 = 1;
                $tier3 = 1;
                $tier4Seq = 1;
            } else {
                $tier1 = match ($category) {
                    'Electrical' => 2,
                    'Civil' => 3,
                    'Consumable' => 4,
                    'Lubricant' => 5,
                    'Instrumentation' => 6,
                    default => 1 // Mechanical
                };
                $tier2 = 1;
                $tier3 = 1;

                $maxSeqRow = $central->query("SELECT MAX(tier4_seq) as max_seq, MAX(id) as max_id FROM fifo_master_items WHERE tier1 = {$tier1}")->fetch();
                $tier4Seq = ((int) ($maxSeqRow['max_seq'] ?? 0)) + 1;
                $formattedCode = sprintf("%d-%02d-%02d-%03d", $tier1, $tier2, $tier3, $tier4Seq);
                $rawCode = sprintf("%02d%02d%02d%03d", $tier1, $tier2, $tier3, $tier4Seq);
            }

            // Check if code collision
            $chk = $central->prepare("SELECT id FROM fifo_master_items WHERE formatted_code = :c OR raw_code = :r LIMIT 1");
            $chk->execute([':c' => $formattedCode, ':r' => $rawCode]);
            if ($chk->fetch()) {
                $suffix = substr((string) time(), -4);
                $formattedCode .= '-' . $suffix;
                $rawCode .= $suffix;
            }

            $stmt = $central->prepare("
                INSERT INTO fifo_master_items 
                (tier1, tier2, tier3, tier4_seq, formatted_code, raw_code, item_name, specifications, uom, unit_price, status, created_by, origin_station_id)
                VALUES 
                (:t1, :t2, :t3, :t4, :fcode, :rcode, :name, :spec, :uom, :price, 'ACTIVE', :uid, :station)
            ");
            $stmt->execute([
                ':t1' => $tier1,
                ':t2' => $tier2,
                ':t3' => $tier3,
                ':t4' => $tier4Seq,
                ':fcode' => $formattedCode,
                ':rcode' => $rawCode,
                ':name' => $itemName,
                ':spec' => $specifications,
                ':uom' => $uom ?: 'Nos',
                ':price' => $unitPrice > 0 ? $unitPrice : null,
                ':uid' => Auth::id() ?? 1,
                ':station' => $locationId
            ]);
            $newId = (int) $central->lastInsertId();

            // Also provision immediately into station_items for current station
            try {
                $stStation = $central->prepare("
                    INSERT INTO station_items (station_id, master_item_id, local_bay_location, is_active, imported_by)
                    VALUES (:sid, :mid, 'Bay-A1', 1, :uid)
                ");
                $stStation->execute([
                    ':sid' => $locationId,
                    ':mid' => $newId,
                    ':uid' => Auth::id() ?? 1
                ]);
            } catch (\Throwable $e) {
            }

            Response::success('New material item code created successfully', [
                'item' => [
                    'id' => $newId,
                    'sku' => $formattedCode,
                    'item_name' => $itemName,
                    'uom' => $uom ?: 'Nos',
                    'unit_price' => $unitPrice
                ]
            ]);
            break;

        // -------------------------------------------------------------
        // Batches List (Quantity On Hand) with Live Reservation Data
        // -------------------------------------------------------------
        case 'get_batches':
            $stmt = $db->prepare("
                SELECT b.*,
                    COALESCE((
                        SELECT SUM(udi.quantity)
                        FROM unposted_document_items udi
                        JOIN unposted_documents ud ON udi.document_id = ud.id
                        WHERE udi.sku = b.sku 
                          AND ud.location_id = b.location_id
                          AND ud.doc_type = 'ISSUE'
                          AND ud.status IN ('Draft', 'Pending Validation', 'Validated', 'Approved')
                    ), 0) as sku_allocated_quantity
                FROM fifo_batches b 
                WHERE b.location_id = :loc 
                ORDER BY b.received_date DESC, b.id DESC
            ");
            $stmt->execute([':loc' => $locationId]);
            $batches = $stmt->fetchAll();
            Response::success('Batches loaded', ['batches' => $batches]);
            break;

        // -------------------------------------------------------------
        // Three-Tier Real-Time Stock Availability & Reservation Check
        // -------------------------------------------------------------
        case 'get_stock_availability':
            $sku = trim($_GET['sku'] ?? '');
            if (empty($sku)) {
                Response::error('SKU is required.');
            }

            // 1. Physical on-hand from active batches
            $stTotPhys = $db->prepare("
                SELECT COALESCE(SUM(remaining_quantity), 0) FROM fifo_batches
                WHERE sku = :sku AND location_id = :loc AND status = 'active'
            ");
            $stTotPhys->execute([':sku' => $sku, ':loc' => $locationId]);
            $physicalQty = (int) $stTotPhys->fetchColumn();

            $stmtPhysical = $db->prepare("
                SELECT item_name, unit_cost
                FROM fifo_batches 
                WHERE sku = :sku AND location_id = :loc AND status = 'active'
                ORDER BY received_date ASC
                LIMIT 1
            ");
            $stmtPhysical->execute([':sku' => $sku, ':loc' => $locationId]);
            $physRow = $stmtPhysical->fetch();
            $itemName = $physRow['item_name'] ?? $sku;
            $unitCost = (float) ($physRow['unit_cost'] ?? 0);

            // 2. Allocated / Reserved quantity:
            //    (a) Unissued qty on Approved / Partially Issued Material Requisitions
            //    (b) Standalone unposted ISSUE documents (not linked to a requisition, to avoid double counting)
            $excludeReqId = (int) ($_GET['exclude_req_id'] ?? 0);
            $reqPendingQty = 0.0;
            $reqPendingCount = 0;
            try {
                $sqlReqPend = "
                    SELECT COALESCE(SUM(GREATEST(0, mri.requested_qty - mri.issued_qty)), 0) AS req_pend_qty,
                           COUNT(DISTINCT mr.id) AS req_pend_cnt
                    FROM material_requisition_items mri
                    JOIN material_requisitions mr ON mri.requisition_id = mr.id
                    WHERE mri.sku = :sku
                      AND mr.location_id = :loc
                      AND mr.status IN ('Approved', 'Partially Issued')
                ";
                $reqParams = [':sku' => $sku, ':loc' => $locationId];
                if ($excludeReqId > 0) {
                    $sqlReqPend .= " AND mr.id != :ex_rid";
                    $reqParams[':ex_rid'] = $excludeReqId;
                }
                $stReqPend = $db->prepare($sqlReqPend);
                $stReqPend->execute($reqParams);
                $rpRow = $stReqPend->fetch();
                $reqPendingQty = (float) ($rpRow['req_pend_qty'] ?? 0);
                $reqPendingCount = (int) ($rpRow['req_pend_cnt'] ?? 0);
            } catch (\Throwable $e) {
            }

            $stmtAlloc = $db->prepare("
                SELECT COALESCE(SUM(udi.quantity), 0) as allocated_qty,
                       COUNT(DISTINCT ud.id) as pending_doc_count
                FROM unposted_document_items udi
                JOIN unposted_documents ud ON udi.document_id = ud.id
                WHERE udi.sku = :sku 
                  AND ud.location_id = :loc
                  AND ud.doc_type = 'ISSUE'
                  AND ud.status IN ('Draft', 'Pending Validation', 'Validated', 'Approved')
                  AND (ud.requisition_id IS NULL OR ud.requisition_id = 0)
            ");
            $stmtAlloc->execute([':sku' => $sku, ':loc' => $locationId]);
            $allocRow = $stmtAlloc->fetch();
            $standaloneIssueQty = (float) ($allocRow['allocated_qty'] ?? 0);
            $allocatedQty = $reqPendingQty + $standaloneIssueQty;
            $pendingDocsCount = $reqPendingCount + (int) ($allocRow['pending_doc_count'] ?? 0);

            // 3. True available stock to issue / request (Free Stock)
            $availableQty = max(0, $physicalQty - $allocatedQty);

            // 4. Reorder level for this station/SKU
            $reorderLevel = 0;
            try {
                $central = Database::getConnection();
                $stReord = $central->prepare("
                    SELECT COALESCE(s.min_reorder_level, 0) 
                    FROM station_items s
                    JOIN fifo_master_items m ON s.master_item_id = m.id
                    WHERE (m.raw_code = :sku OR m.formatted_code = :sku) 
                      AND s.station_id = :loc 
                    LIMIT 1
                ");
                $stReord->execute([':sku' => $sku, ':loc' => $locationId]);
                $reorderLevel = (int) ($stReord->fetchColumn() ?: 0);
            } catch (\Throwable $e) {
                $reorderLevel = 0;
            }

            $reqPreviewQty = isset($_GET['qty']) ? (float) $_GET['qty'] : 0.0;
            $fifoPreview = ($reqPreviewQty > 0) ? computeFifoValuation($db, $locationId, $sku, $reqPreviewQty) : null;

            Response::success('Stock availability retrieved', [
                'sku' => $sku,
                'item_name' => $itemName,
                'unit_cost' => ($fifoPreview && $fifoPreview['weighted_rate'] > 0) ? $fifoPreview['weighted_rate'] : $unitCost,
                'physical_on_hand' => $physicalQty,
                'allocated_reserved' => $allocatedQty,
                'available_to_issue' => $availableQty,
                'reorder_level' => $reorderLevel,
                'pending_doc_count' => $pendingDocsCount,
                'fifo_total' => $fifoPreview ? $fifoPreview['total_cost'] : null,
                'fifo_weighted_rate' => $fifoPreview ? $fifoPreview['weighted_rate'] : null,
                'fifo_breakdown' => $fifoPreview ? $fifoPreview['breakdown'] : []
            ]);
            break;

        // -------------------------------------------------------------
        // Unposted / Active Documents (GRN & Issues)
        // -------------------------------------------------------------
        case 'get_documents':
            $docType = $_GET['type'] ?? '';
            $sql = "SELECT d.*, 
                    (SELECT COUNT(*) FROM unposted_document_items WHERE document_id = d.id) as item_count
                    FROM unposted_documents d 
                    WHERE d.location_id = :loc";
            $params = [':loc' => $locationId];

            if (!empty($docType)) {
                $sql .= " AND d.doc_type = :type";
                $params[':type'] = strtoupper($docType);
            }
            $sql .= " ORDER BY d.id DESC";

            $stmt = $db->prepare($sql);
            $stmt->execute($params);
            $docs = $stmt->fetchAll();

            $stDocItems = $db->prepare("SELECT sku, item_name, quantity FROM unposted_document_items WHERE document_id = :id ORDER BY id ASC");
            $stAllocTot = $db->prepare("SELECT COALESCE(SUM(qty_deducted * unit_cost), 0) FROM issue_grn_allocations WHERE document_no = :doc AND location_id = :loc");
            foreach ($docs as &$d) {
                if (($d['doc_type'] ?? '') === 'ISSUE') {
                    $stDocItems->execute([':id' => $d['id']]);
                    $dItems = $stDocItems->fetchAll();
                    $d['items'] = $dItems;
                    if (in_array($d['status'] ?? '', ['Posted', 'Cancelled'], true)) {
                        try {
                            $stAllocTot->execute([':doc' => $d['doc_no'], ':loc' => $locationId]);
                            $allocTot = round((float) $stAllocTot->fetchColumn(), 2);
                            if ($allocTot > 0) {
                                $d['invoice_total'] = $allocTot;
                            }
                        } catch (\Throwable $e) {
                        }
                    } else {
                        if (!empty($dItems)) {
                            $fifoSum = 0.0;
                            foreach ($dItems as $di) {
                                $v = computeFifoValuation($db, $locationId, trim($di['sku'] ?? ''), (float) ($di['quantity'] ?? 0));
                                $fifoSum += $v['total_cost'];
                            }
                            if ($fifoSum > 0) {
                                $d['invoice_total'] = $fifoSum;
                            }
                        }
                    }
                }
            }
            unset($d);

            Response::success('Documents loaded', ['documents' => $docs]);
            break;

        // -------------------------------------------------------------
        // Single Document Detail with Items
        // -------------------------------------------------------------
        case 'get_document_detail':
            $docId = (int) ($_GET['id'] ?? 0);
            $stmt = $db->prepare("SELECT * FROM unposted_documents WHERE id = :id AND location_id = :loc");
            $stmt->execute([':id' => $docId, ':loc' => $locationId]);
            $doc = $stmt->fetch();
            if (!$doc) {
                Response::error('Document not found');
            }

            $itemsStmt = $db->prepare("SELECT * FROM unposted_document_items WHERE document_id = :id");
            $itemsStmt->execute([':id' => $docId]);
            $items = $itemsStmt->fetchAll();

            if ($doc['doc_type'] === 'ISSUE' && !empty($items)) {
                $recalcTotal = 0.0;
                foreach ($items as &$it) {
                    $itSku = trim($it['sku'] ?? '');
                    $itQty = (float) ($it['quantity'] ?? 0);
                    $bd = [];
                    if ($doc['status'] === 'Posted' || $doc['status'] === 'Cancelled') {
                        try {
                            $stBd = $db->prepare("
                                SELECT b.batch_number, b.received_date, a.qty_deducted AS qty, a.unit_cost,
                                       ROUND(a.qty_deducted * a.unit_cost, 2) AS subtotal
                                FROM issue_grn_allocations a
                                LEFT JOIN fifo_batches b ON b.id = a.batch_id
                                WHERE a.document_no = :doc AND a.location_id = :loc AND a.sku = :sku
                                ORDER BY a.id ASC
                            ");
                            $stBd->execute([':doc' => $doc['doc_no'], ':loc' => $locationId, ':sku' => $itSku]);
                            $bd = $stBd->fetchAll();
                            if (!empty($bd)) {
                                $bdSum = array_sum(array_column($bd, 'subtotal'));
                                $it['total_cost'] = round($bdSum, 2);
                                if ($itQty > 0) {
                                    $it['unit_cost'] = round($bdSum / $itQty, 4);
                                }
                            }
                        } catch (\Throwable $e) {
                        }
                    } else if ($itQty > 0) {
                        $val = computeFifoValuation($db, $locationId, $itSku, $itQty);
                        $bd = $val['breakdown'];
                        if ($val['total_cost'] > 0) {
                            $it['unit_cost'] = $val['weighted_rate'];
                            $it['total_cost'] = $val['total_cost'];
                        }
                    }
                    $it['fifo_breakdown'] = $bd;
                    $recalcTotal += (float) ($it['total_cost'] ?? 0);
                }
                unset($it);
                if ($recalcTotal > 0) {
                    $doc['invoice_total'] = round($recalcTotal, 2);
                }
            }

            Response::success('Document details', ['document' => $doc, 'items' => $items]);
            break;

        // -------------------------------------------------------------
        // Create Document (GRN or Issue)
        // -------------------------------------------------------------
        case 'create_document':
            $docType = strtoupper(trim($_POST['doc_type'] ?? 'GRN'));
            $receiptFrom = trim($_POST['receipt_from'] ?? '');
            $deptCode = trim($_POST['department_code'] ?? 'STORES-01');
            $destCode = trim($_POST['destination_code'] ?? 'DEST-ST-01');
            $warehouse = trim($_POST['warehouse'] ?? 'Main Store Bay-01');

            // Block GRN & Material Issue if the selected warehouse is frozen for Physical Verification
            try {
                $centralChk = Database::getConnection();
                $stFrz = $centralChk->prepare("
                    SELECT department_code, department_name FROM erp_warehouse_freeze
                    WHERE is_frozen = 1
                      AND (CONCAT(department_code, ' -- ', department_name) = ? OR department_name = ? OR department_code = ?)
                    LIMIT 1
                ");
                $stFrz->execute([$warehouse, $warehouse, $warehouse]);
                $frozenRow = $stFrz->fetch();
                if ($frozenRow) {
                    Response::error("Warehouse '{$warehouse}' is currently FROZEN for Physical Verification. GRN and Material Issue transactions are blocked until unfrozen.");
                }
            } catch (\Throwable $e) {
            }
            $remarks = trim($_POST['remarks'] ?? '');
            $itemsJson = $_POST['items'] ?? '[]';
            $items = is_string($itemsJson) ? json_decode($itemsJson, true) : $itemsJson;

            if (empty($items)) {
                Response::error('Please add at least one item to the document.');
            }

            // Strict Requisition + Three-Tier Stock Verification for Material Issues
            $requisitionId = (int) ($_POST['requisition_id'] ?? 0);
            $requisitionNo = '';
            if ($docType === 'ISSUE') {
                ensureRequisitionTables($db);
                if ($requisitionId <= 0) {
                    Response::error('An Approved Material Requisition is mandatory before issuing items from the store.');
                }
                $stReqChk = $db->prepare("SELECT * FROM material_requisitions WHERE id = :id AND location_id = :loc");
                $stReqChk->execute([':id' => $requisitionId, ':loc' => $locationId]);
                $reqRow = $stReqChk->fetch();
                if (!$reqRow) {
                    Response::error('Selected Material Requisition not found.');
                }
                if (!in_array($reqRow['status'], ['Approved', 'Partially Issued'], true)) {
                    Response::error("Requisition {$reqRow['req_no']} is '{$reqRow['status']}'. Only Approved or Partially Issued requisitions can be issued.");
                }
                $requisitionNo = $reqRow['req_no'];

                $stReqItems = $db->prepare("SELECT sku, requested_qty, issued_qty FROM material_requisition_items WHERE requisition_id = :rid");
                $stReqItems->execute([':rid' => $requisitionId]);
                $reqItemMap = [];
                foreach ($stReqItems->fetchAll() as $ri) {
                    $reqItemMap[trim($ri['sku'])] = max(0.0, (float) $ri['requested_qty'] - (float) $ri['issued_qty']);
                }

                foreach ($items as $chkItem) {
                    $itemSku = trim($chkItem['sku'] ?? '');
                    $reqQty = (float) ($chkItem['quantity'] ?? 1);
                    if ($reqQty <= 0) {
                        Response::error("Issue quantity for SKU '{$itemSku}' must be greater than 0.");
                    }
                    if (!isset($reqItemMap[$itemSku])) {
                        Response::error("SKU '{$itemSku}' is not in Requisition {$requisitionNo}.");
                    }
                    $reqBal = $reqItemMap[$itemSku];
                    if ($reqQty > $reqBal + 0.0001) {
                        Response::error("Cannot issue {$reqQty} units for SKU '{$itemSku}'. Only {$reqBal} units remain on Requisition {$requisitionNo}.");
                    }

                    // 1. Total physical on-hand
                    $sPhys = $db->prepare("
                        SELECT COALESCE(SUM(remaining_quantity), 0) FROM fifo_batches 
                        WHERE sku = :sku AND location_id = :loc AND status = 'active'
                    ");
                    $sPhys->execute([':sku' => $itemSku, ':loc' => $locationId]);
                    $phys = (float) $sPhys->fetchColumn();

                    // 2. Currently committed / reserved in pending unposted issues
                    $sAlloc = $db->prepare("
                        SELECT COALESCE(SUM(udi.quantity), 0) FROM unposted_document_items udi
                        JOIN unposted_documents ud ON udi.document_id = ud.id
                        WHERE udi.sku = :sku 
                          AND ud.location_id = :loc 
                          AND ud.doc_type = 'ISSUE' 
                          AND ud.status IN ('Draft', 'Pending Validation', 'Validated', 'Approved')
                    ");
                    $sAlloc->execute([':sku' => $itemSku, ':loc' => $locationId]);
                    $alloc = (float) $sAlloc->fetchColumn();

                    $available = max(0.0, $phys - $alloc);

                    if ($reqQty > $available + 0.0001) {
                        Response::error(
                            "Stock Reservation Conflict: Cannot issue {$reqQty} units for SKU '{$itemSku}'. Only {$available} units are free in store ({$phys} physical on-hand, {$alloc} reserved)."
                        );
                    }
                }
            }

            $prefix = ($docType === 'GRN') ? 'GRN' : 'ISS';
            $docNo = $prefix . '-' . date('Y') . '-' . str_pad((string) rand(100, 9999), 4, '0', STR_PAD_LEFT);

            $docProfile = trim($_POST['doc_profile'] ?? 'Goods Received Note');
            $docProfileCode = trim($_POST['doc_profile_code'] ?? 'PF-GRN');
            $sourceDept = trim($_POST['source_dept'] ?? '831.00');
            $receiptDetails = trim($_POST['receipt_details'] ?? '');
            $deliveryDate = !empty($_POST['delivery_date']) ? date('Y-m-d', strtotime($_POST['delivery_date'])) : date('Y-m-d');
            $accDate = !empty($_POST['acc_date']) ? date('Y-m-d', strtotime($_POST['acc_date'])) : date('Y-m-d');
            $dueDate = !empty($_POST['due_date']) ? date('Y-m-d', strtotime($_POST['due_date'])) : null;
            $baseOn = trim($_POST['base_on'] ?? '');
            $nbt = (float) ($_POST['nbt'] ?? 0);
            $nbtExcluded = !empty($_POST['nbt_excluded']) ? 1 : 0;
            $vat = (float) ($_POST['vat'] ?? 0);
            $vatExcluded = !empty($_POST['vat_excluded']) ? 1 : 0;
            $transport = (float) ($_POST['transport'] ?? 0);
            $transportExcluded = !empty($_POST['transport_excluded']) ? 1 : 0;
            $otherCost = (float) ($_POST['other_cost'] ?? 0);
            $otherExcluded = !empty($_POST['other_excluded']) ? 1 : 0;
            $invoiceNumber = trim($_POST['invoice_number'] ?? '');
            $orderReference = trim($_POST['order_reference'] ?? '');
            $otherRef1 = trim($_POST['other_ref_1'] ?? '');
            $otherRef2 = trim($_POST['other_ref_2'] ?? '');
            $otherRef3 = trim($_POST['other_ref_3'] ?? '');
            $otherRef4 = trim($_POST['other_ref_4'] ?? '');
            $invTotalManual = (float) ($_POST['invoice_total'] ?? 0);
            $isSingleMaterial = !empty($_POST['is_single_material']) ? 1 : 0;
            $discountForAll = (float) ($_POST['discount_for_all'] ?? 0);
            $isPercentage = !empty($_POST['is_percentage']) ? 1 : 0;
            $isDraft = (!empty($_POST['is_draft']) && (string) $_POST['is_draft'] === '1');
            $initialStatus = $isDraft ? 'Draft' : (($docType === 'ISSUE') ? 'Approved' : 'Pending Validation');

            $db->beginTransaction();
            $insDoc = $db->prepare("
                INSERT INTO unposted_documents
                (location_id, doc_type, doc_no, doc_date, doc_profile, doc_profile_code, source_dept, receipt_from, receipt_details, delivery_date, acc_date, due_date, department_code, destination_code, warehouse, base_on, status, invoice_total, vat, vat_excluded, transport, transport_excluded, nbt, nbt_excluded, other_cost, other_excluded, invoice_number, order_reference, requisition_id, requisition_no, other_ref_1, other_ref_2, other_ref_3, other_ref_4, is_single_material, discount_for_all, is_percentage, remarks, created_by, posted_by)
                VALUES
                (:loc, :dtype, :dno, :acc_date, :doc_prof, :doc_prof_code, :s_dept, :from, :rec_det, :deliv_date, :acc_date2, :due_date, :dept, :dest, :wh, :base_on, :init_status, :inv_tot, :vat, :vat_ex, :trans, :trans_ex, :nbt, :nbt_ex, :other, :other_ex, :inv_no, :order_ref, :req_id, :req_no, :ref1, :ref2, :ref3, :ref4, :single_mat, :discount, :is_pct, :rem, :uid, :p_uid)
            ");
            $insDoc->execute([
                ':loc' => $locationId,
                ':dtype' => $docType,
                ':dno' => $docNo,
                ':acc_date' => $accDate,
                ':doc_prof' => $docProfile,
                ':doc_prof_code' => $docProfileCode,
                ':s_dept' => $sourceDept,
                ':from' => $receiptFrom,
                ':rec_det' => $receiptDetails,
                ':deliv_date' => $deliveryDate,
                ':acc_date2' => $accDate,
                ':due_date' => $dueDate,
                ':dept' => $deptCode,
                ':dest' => $destCode,
                ':wh' => $warehouse,
                ':base_on' => $baseOn,
                ':init_status' => $initialStatus,
                ':inv_tot' => $invTotalManual,
                ':vat' => $vat,
                ':vat_ex' => $vatExcluded,
                ':trans' => $transport,
                ':trans_ex' => $transportExcluded,
                ':nbt' => $nbt,
                ':nbt_ex' => $nbtExcluded,
                ':other' => $otherCost,
                ':other_ex' => $otherExcluded,
                ':inv_no' => $invoiceNumber,
                ':order_ref' => $orderReference ?: $requisitionNo,
                ':req_id' => $requisitionId > 0 ? $requisitionId : null,
                ':req_no' => $requisitionNo !== '' ? $requisitionNo : null,
                ':ref1' => $otherRef1,
                ':ref2' => $otherRef2,
                ':ref3' => $otherRef3,
                ':ref4' => $otherRef4,
                ':single_mat' => $isSingleMaterial,
                ':discount' => $discountForAll,
                ':is_pct' => $isPercentage,
                ':rem' => $remarks,
                ':uid' => Auth::id() ?? 1,
                ':p_uid' => null
            ]);
            $documentId = (int) $db->lastInsertId();

            $totalInvoice = 0.0;
            $insItem = $db->prepare("
                INSERT INTO unposted_document_items
                (document_id, sku, item_name, requested_quantity, quantity, unit_cost, total_cost, bin_location)
                VALUES
                (:doc_id, :sku, :name, :req_qty, :qty, :cost, :total, :bin)
            ");

            foreach ($items as $item) {
                $sku = trim($item['sku'] ?? '');
                $name = trim($item['item_name'] ?? '');
                $qty = (float) ($item['quantity'] ?? 1);
                $cost = (float) ($item['unit_cost'] ?? 0);
                $bin = trim($item['bin_location'] ?? 'Bay A');
                $subTotal = $qty * $cost;
                if ($docType === 'ISSUE' && $qty > 0) {
                    $fifoVal = computeFifoValuation($db, $locationId, $sku, $qty);
                    if ($fifoVal['total_cost'] > 0) {
                        $subTotal = $fifoVal['total_cost'];
                        $cost = $fifoVal['weighted_rate'];
                    }
                }
                $totalInvoice += $subTotal;

                $insItem->execute([
                    ':doc_id' => $documentId,
                    ':sku' => $sku,
                    ':name' => $name,
                    ':req_qty' => $qty,
                    ':qty' => $qty,
                    ':cost' => $cost,
                    ':total' => $subTotal,
                    ':bin' => $bin
                ]);
            }

            // Update total
            $db->prepare("UPDATE unposted_documents SET invoice_total = :tot WHERE id = :id")
                ->execute([':tot' => $totalInvoice, ':id' => $documentId]);

            $db->commit();

            Response::success('Document created successfully', ['document_id' => $documentId, 'doc_no' => $docNo]);
            break;

        // -------------------------------------------------------------
        // Delete Unposted Document (Draft / Pending / Cancelled)
        // -------------------------------------------------------------
        case 'delete_document':
            $docId = (int) ($_POST['id'] ?? 0);
            if ($docId <= 0)
                Response::error('Invalid document ID');

            $chk = $db->prepare("SELECT doc_no, status FROM unposted_documents WHERE id = :id AND location_id = :loc LIMIT 1");
            $chk->execute([':id' => $docId, ':loc' => $locationId]);
            $docRow = $chk->fetch();
            if (!$docRow)
                Response::error('Document not found');
            if (strtolower((string) $docRow['status']) === 'posted') {
                Response::error('Posted documents cannot be deleted. Use Posted Cancellation instead.');
            }

            $db->beginTransaction();
            $db->prepare("DELETE FROM unposted_document_items WHERE document_id = :id")->execute([':id' => $docId]);
            $db->prepare("DELETE FROM unposted_documents WHERE id = :id AND location_id = :loc")->execute([':id' => $docId, ':loc' => $locationId]);
            $db->commit();

            Response::success("Document {$docRow['doc_no']} deleted successfully");
            break;

        // -------------------------------------------------------------
        // Document Status Transition (Validate, Approve, Cancel)
        // -------------------------------------------------------------
        case 'update_status':
            $docId = (int) ($_POST['id'] ?? 0);
            $newStatus = trim($_POST['status'] ?? ''); // Validated, Approved, Cancelled

            $allowed = ['Draft', 'Pending Validation', 'Validated', 'Approved', 'Cancelled'];
            if (!in_array($newStatus, $allowed)) {
                Response::error('Invalid document status: ' . $newStatus);
            }

            $stmt = $db->prepare("UPDATE unposted_documents SET status = :st WHERE id = :id AND location_id = :loc");
            $stmt->execute([':st' => $newStatus, ':id' => $docId, ':loc' => $locationId]);

            Response::success("Document status updated to {$newStatus}");
            break;

        // -------------------------------------------------------------
        // Update / Edit Unposted Document Details
        // -------------------------------------------------------------
        case 'update_document':
            $docId = (int) ($_POST['id'] ?? 0);
            $stmt = $db->prepare("SELECT * FROM unposted_documents WHERE id = :id AND location_id = :loc");
            $stmt->execute([':id' => $docId, ':loc' => $locationId]);
            $doc = $stmt->fetch();

            if (!$doc) {
                Response::error('Document not found');
            }
            if ($doc['status'] === 'Posted') {
                Response::error('Posted documents cannot be edited. Use Posted Cancellation instead.');
            }

            if (isset($_POST['items']) && $doc['doc_type'] === 'ISSUE') {
                $chkItems = is_string($_POST['items']) ? json_decode($_POST['items'], true) : $_POST['items'];
                foreach (($chkItems ?: []) as $chkItem) {
                    $itemSku = trim($chkItem['sku'] ?? '');
                    $reqQty = (float) ($chkItem['quantity'] ?? 0);
                    if ($reqQty <= 0) {
                        Response::error("Required quantity for SKU '{$itemSku}' must be greater than 0.");
                    }
                    $sPhys = $db->prepare("SELECT COALESCE(SUM(remaining_quantity), 0) FROM fifo_batches WHERE sku = :sku AND location_id = :loc AND status = 'active'");
                    $sPhys->execute([':sku' => $itemSku, ':loc' => $locationId]);
                    $phys = (float) $sPhys->fetchColumn();

                    $sAlloc = $db->prepare("
                        SELECT COALESCE(SUM(udi.quantity), 0) FROM unposted_document_items udi
                        JOIN unposted_documents ud ON udi.document_id = ud.id
                        WHERE udi.sku = :sku AND ud.location_id = :loc AND ud.doc_type = 'ISSUE'
                          AND ud.id != :doc_id AND ud.status IN ('Draft', 'Pending Validation', 'Validated', 'Approved')
                    ");
                    $sAlloc->execute([':sku' => $itemSku, ':loc' => $locationId, ':doc_id' => $docId]);
                    $alloc = (float) $sAlloc->fetchColumn();
                    $available = max(0, $phys - $alloc);

                    if ($reqQty > $available) {
                        Response::error("Cannot save Issue: Required quantity ({$reqQty}) for SKU '{$itemSku}' exceeds Available Quantity ({$available}).");
                    }
                }
            }

            $db->beginTransaction();

            // If full items array is provided (from in-body Stock Entry Form)
            if (isset($_POST['items'])) {
                $warehouse = trim($_POST['warehouse'] ?? $doc['warehouse']);
                $receiptFrom = trim($_POST['receipt_from'] ?? $doc['receipt_from']);
                $orderReference = trim($_POST['order_reference'] ?? $doc['order_reference']);
                $invoiceNumber = trim($_POST['invoice_number'] ?? $doc['invoice_number']);
                $otherRef1 = trim($_POST['other_ref_1'] ?? $doc['other_ref_1']);
                $remarks = trim($_POST['remarks'] ?? $doc['remarks']);
                $deliveryDate = !empty($_POST['delivery_date']) ? $_POST['delivery_date'] : $doc['delivery_date'];
                $accDate = !empty($_POST['acc_date']) ? $_POST['acc_date'] : $doc['acc_date'];
                $invTotalManual = (float) ($_POST['invoice_total'] ?? 0);

                $isDraft = (!empty($_POST['is_draft']) && (string) $_POST['is_draft'] === '1');
                $newStatus = $isDraft ? 'Draft' : 'Pending Validation';

                $updDoc = $db->prepare("
                    UPDATE unposted_documents
                    SET warehouse = :wh,
                        receipt_from = :from,
                        order_reference = :order_ref,
                        invoice_number = :inv_no,
                        other_ref_1 = :ref1,
                        remarks = :rem,
                        delivery_date = :deliv_date,
                        acc_date = :acc_date,
                        status = :status,
                        invoice_total = :inv_tot
                    WHERE id = :id
                ");
                $updDoc->execute([
                    ':wh' => $warehouse,
                    ':from' => $receiptFrom,
                    ':order_ref' => $orderReference,
                    ':inv_no' => $invoiceNumber,
                    ':ref1' => $otherRef1,
                    ':rem' => $remarks,
                    ':deliv_date' => $deliveryDate,
                    ':acc_date' => $accDate,
                    ':status' => $newStatus,
                    ':inv_tot' => $invTotalManual,
                    ':id' => $docId
                ]);

                // Replace line items
                $delItems = $db->prepare("DELETE FROM unposted_document_items WHERE document_id = :id");
                $delItems->execute([':id' => $docId]);

                $items = json_decode($_POST['items'] ?? '[]', true) ?: [];
                if ($doc['doc_type'] === 'ISSUE' && !empty($doc['requisition_id'])) {
                    ensureRequisitionTables($db);
                    $stReqItems = $db->prepare("SELECT sku, requested_qty, issued_qty FROM material_requisition_items WHERE requisition_id = :rid");
                    $stReqItems->execute([':rid' => (int) $doc['requisition_id']]);
                    $reqItemMap = [];
                    foreach ($stReqItems->fetchAll() as $ri) {
                        $reqItemMap[trim($ri['sku'])] = max(0.0, (float) $ri['requested_qty'] - (float) $ri['issued_qty']);
                    }
                    foreach ($items as $chkIt) {
                        $chkSku = trim($chkIt['sku'] ?? '');
                        $chkQty = (float) ($chkIt['quantity'] ?? 0);
                        if ($chkQty <= 0) {
                            $db->rollBack();
                            Response::error("Issue quantity for SKU '{$chkSku}' must be greater than 0.");
                        }
                        if (!isset($reqItemMap[$chkSku])) {
                            $db->rollBack();
                            Response::error("SKU '{$chkSku}' is not in the linked Requisition.");
                        }
                        if ($chkQty > $reqItemMap[$chkSku] + 0.0001) {
                            $db->rollBack();
                            Response::error("Cannot issue {$chkQty} units for SKU '{$chkSku}'. Only {$reqItemMap[$chkSku]} units remain on the Requisition.");
                        }
                    }
                }
                $insItem = $db->prepare("
                    INSERT INTO unposted_document_items
                    (document_id, sku, item_name, requested_quantity, quantity, unit_cost, total_cost, bin_location)
                    VALUES
                    (:doc_id, :sku, :name, :req_qty, :qty, :cost, :total, :bin)
                ");

                $totalInvoice = 0.0;
                foreach ($items as $item) {
                    $sku = trim($item['sku'] ?? '');
                    $name = trim($item['item_name'] ?? '');
                    $qty = (float) ($item['quantity'] ?? 1);
                    $cost = (float) ($item['unit_cost'] ?? 0);
                    $bin = trim($item['bin_location'] ?? 'Bay A');
                    $subTotal = $qty * $cost;
                    if ($doc['doc_type'] === 'ISSUE' && $qty > 0) {
                        $fifoVal = computeFifoValuation($db, $locationId, $sku, $qty);
                        if ($fifoVal['total_cost'] > 0) {
                            $subTotal = $fifoVal['total_cost'];
                            $cost = $fifoVal['weighted_rate'];
                        }
                    }
                    $totalInvoice += $subTotal;

                    $insItem->execute([
                        ':doc_id' => $docId,
                        ':sku' => $sku,
                        ':name' => $name,
                        ':req_qty' => $qty,
                        ':qty' => $qty,
                        ':cost' => $cost,
                        ':total' => $subTotal,
                        ':bin' => $bin
                    ]);
                }

                if ($invTotalManual <= 0 || $doc['doc_type'] === 'ISSUE') {
                    $updTot = $db->prepare("UPDATE unposted_documents SET invoice_total = :tot WHERE id = :id");
                    $updTot->execute([':tot' => $totalInvoice, ':id' => $docId]);
                }

                $db->commit();
                Response::success("Draft {$doc['doc_no']} updated successfully.", ['doc_no' => $doc['doc_no'], 'status' => $newStatus]);
                break;
            }

            $deptCode = trim($_POST['department_code'] ?? $doc['department_code']);
            $destCode = trim($_POST['destination_code'] ?? $doc['destination_code']);
            $receiptFrom = trim($_POST['receipt_from'] ?? $doc['receipt_from']);
            $remarks = trim($_POST['remarks'] ?? $doc['remarks']);
            $qty = isset($_POST['quantity']) ? (int) $_POST['quantity'] : null;

            $upd = $db->prepare("
                UPDATE unposted_documents 
                SET department_code = :dept, destination_code = :dest, receipt_from = :from, remarks = :rem
                WHERE id = :id
            ");
            $upd->execute([
                ':dept' => $deptCode,
                ':dest' => $destCode,
                ':from' => $receiptFrom,
                ':rem' => $remarks,
                ':id' => $docId
            ]);

            // Update item quantity if specified
            if ($qty !== null && $qty > 0) {
                $updItem = $db->prepare("
                    UPDATE unposted_document_items 
                    SET quantity = :qty, requested_quantity = :qty, total_cost = (:qty * unit_cost)
                    WHERE document_id = :docId LIMIT 1
                ");
                $updItem->execute([':qty' => $qty, ':docId' => $docId]);

                // Recalculate document total
                $recalc = $db->prepare("
                    UPDATE unposted_documents 
                    SET invoice_total = (SELECT IFNULL(SUM(total_cost), 0) FROM unposted_document_items WHERE document_id = :docId)
                    WHERE id = :docId
                ");
                $recalc->execute([':docId' => $docId]);
            }

            $db->commit();
            Response::success("Document {$doc['doc_no']} updated successfully.");
            break;

        // -------------------------------------------------------------
        // Post Document (Executes FIFO movements and updates stock ledger)
        // -------------------------------------------------------------
        case 'post_document':
            $docId = (int) ($_POST['id'] ?? 0);
            $stmt = $db->prepare("SELECT * FROM unposted_documents WHERE id = :id AND location_id = :loc");
            $stmt->execute([':id' => $docId, ':loc' => $locationId]);
            $doc = $stmt->fetch();

            if (!$doc) {
                Response::error('Document not found');
            }
            if ($doc['status'] !== 'Approved') {
                Response::error('Document must be "Approved" before posting.');
            }

            $itemsStmt = $db->prepare("SELECT * FROM unposted_document_items WHERE document_id = :id");
            $itemsStmt->execute([':id' => $docId]);
            $items = $itemsStmt->fetchAll();

            if (empty($items)) {
                Response::error('Document has no line items');
            }

            if ($doc['doc_type'] === 'GRN') {
                $grnBatchNo = FifoEngine::allocateGrnBatchNumber($locationId, $doc['doc_date'] ?? null);
                foreach ($items as $item) {
                    FifoEngine::receiveStock(
                        $locationId,
                        $item['sku'],
                        $item['item_name'],
                        'General Spares',
                        (int) $item['quantity'],
                        (float) $item['unit_cost'],
                        $doc['doc_no'],
                        $item['bin_location'] ?? 'Bay A',
                        $item['expiry_date'] ?? null,
                        Auth::id() ?? 1,
                        $doc['doc_date'] ?? null,
                        $grnBatchNo
                    );
                }
            } else if ($doc['doc_type'] === 'ISSUE') {
                $postedIssueTotal = 0.0;
                $reqId = (int) ($doc['requisition_id'] ?? 0);
                if ($reqId > 0) {
                    ensureRequisitionTables($db);
                    $stReqItems = $db->prepare("SELECT sku, requested_qty, issued_qty FROM material_requisition_items WHERE requisition_id = :rid");
                    $stReqItems->execute([':rid' => $reqId]);
                    $reqItemMap = [];
                    foreach ($stReqItems->fetchAll() as $ri) {
                        $reqItemMap[trim($ri['sku'])] = max(0.0, (float) $ri['requested_qty'] - (float) $ri['issued_qty']);
                    }
                    foreach ($items as $chkIt) {
                        $chkSku = trim($chkIt['sku'] ?? '');
                        $chkQty = (float) ($chkIt['quantity'] ?? 0);
                        if (isset($reqItemMap[$chkSku]) && $chkQty > $reqItemMap[$chkSku] + 0.0001) {
                            Response::error("Cannot post {$chkQty} units for SKU '{$chkSku}'. Only {$reqItemMap[$chkSku]} units remain on the Requisition.");
                        }
                    }
                }
                foreach ($items as $item) {
                    $issRes = FifoEngine::issueStock(
                        $locationId,
                        $item['sku'],
                        (int) $item['quantity'],
                        $doc['doc_no'],
                        $doc['destination_code'],
                        $doc['department_code'],
                        Auth::id() ?? 1
                    );
                    $postedIssueTotal += (float) ($issRes['total_value'] ?? 0);

                    if ($reqId > 0) {
                        $db->prepare("
                            UPDATE material_requisition_items
                            SET issued_qty = issued_qty + :q,
                                status = IF(issued_qty + :q2 >= requested_qty, 'Completed', 'Open')
                            WHERE requisition_id = :rid AND sku = :sku
                        ")->execute([
                                    ':q' => (float) ($item['quantity'] ?? 0),
                                    ':q2' => (float) ($item['quantity'] ?? 0),
                                    ':rid' => $reqId,
                                    ':sku' => trim($item['sku'] ?? '')
                                ]);
                    }
                }
                if ($postedIssueTotal > 0) {
                    $db->prepare("UPDATE unposted_documents SET invoice_total = :tot WHERE id = :id")
                        ->execute([':tot' => round($postedIssueTotal, 2), ':id' => $docId]);
                }
                if ($reqId > 0) {
                    $stOpenCnt = $db->prepare("SELECT COUNT(*) FROM material_requisition_items WHERE requisition_id = :rid AND (requested_qty - issued_qty) > 0.0001");
                    $stOpenCnt->execute([':rid' => $reqId]);
                    $newReqStatus = ((int) $stOpenCnt->fetchColumn() === 0) ? 'Completed' : 'Partially Issued';
                    $db->prepare("UPDATE material_requisitions SET status = :st WHERE id = :rid AND status != 'Closed'")
                        ->execute([':st' => $newReqStatus, ':rid' => $reqId]);
                }
            }

            // Mark document posted
            $upd = $db->prepare("UPDATE unposted_documents SET status = 'Posted', posted_by = :uid WHERE id = :id");
            $upd->execute([':uid' => Auth::id() ?? 1, ':id' => $docId]);

            Response::success("Document {$doc['doc_no']} successfully POSTED to FIFO Stock Ledger!");
            break;

        // -------------------------------------------------------------
        // Posted Cancellation (Reverse Transaction)
        // -------------------------------------------------------------
        case 'cancel_posted':
            $docNo = trim($_POST['doc_no'] ?? '');
            if (empty($docNo)) {
                Response::error('Document number required');
            }

            $stmt = $db->prepare("SELECT * FROM unposted_documents WHERE doc_no = :doc AND location_id = :loc");
            $stmt->execute([':doc' => $docNo, ':loc' => $locationId]);
            $doc = $stmt->fetch();

            if (!$doc || $doc['status'] !== 'Posted') {
                Response::error('Only POSTED documents can be reversed with Posted Cancellation.');
            }

            if ($doc['doc_type'] === 'ISSUE') {
                FifoEngine::cancelIssue($locationId, $docNo, Auth::id() ?? 1);
                if (!empty($doc['requisition_id'])) {
                    ensureRequisitionTables($db);
                    $rid = (int) $doc['requisition_id'];
                    $stDocIts = $db->prepare("SELECT sku, quantity FROM unposted_document_items WHERE document_id = :id");
                    $stDocIts->execute([':id' => $doc['id']]);
                    foreach ($stDocIts->fetchAll() as $di) {
                        $db->prepare("
                            UPDATE material_requisition_items
                            SET issued_qty = GREATEST(0, issued_qty - :q),
                                status = IF(status = 'Closed', 'Closed', 'Open')
                            WHERE requisition_id = :rid AND sku = :sku
                        ")->execute([':q' => (float) $di['quantity'], ':rid' => $rid, ':sku' => trim($di['sku'])]);
                    }
                    $stIssSum = $db->prepare("SELECT COALESCE(SUM(issued_qty), 0) FROM material_requisition_items WHERE requisition_id = :rid");
                    $stIssSum->execute([':rid' => $rid]);
                    $totIss = (float) $stIssSum->fetchColumn();
                    $db->prepare("
                        UPDATE material_requisitions
                        SET status = IF(status = 'Closed', 'Closed', :st)
                        WHERE id = :rid
                    ")->execute([':st' => ($totIss > 0 ? 'Partially Issued' : 'Approved'), ':rid' => $rid]);
                }
            } else if ($doc['doc_type'] === 'GRN') {
                FifoEngine::cancelGrn($locationId, $docNo, Auth::id() ?? 1);
            }

            // Update status to Cancelled (idempotent: only if still Posted)
            $db->prepare("UPDATE unposted_documents SET status = 'Cancelled' WHERE id = :id AND status = 'Posted'")->execute([':id' => $doc['id']]);

            Response::success("Posted document {$docNo} has been CANCELLED and reversal noted.");
            break;

        // -------------------------------------------------------------
        // Temporary Client Demo: FIFO Process Monitor (GRN & Issue Flow)
        // -------------------------------------------------------------
        case 'get_fifo_monitor':
            $skuFilter = trim($_GET['sku'] ?? '');
            $docCounts = ['GRN' => [], 'ISSUE' => []];
            $stCnt = $db->prepare("
                SELECT doc_type, status, COUNT(*) AS cnt
                FROM unposted_documents
                WHERE location_id = :loc
                GROUP BY doc_type, status
            ");
            $stCnt->execute([':loc' => $locationId]);
            foreach ($stCnt->fetchAll() as $r) {
                $docCounts[$r['doc_type']][$r['status']] = (int) $r['cnt'];
            }

            $skuSql = $skuFilter !== '' ? " AND b.sku = :sku" : "";
            $stBatches = $db->prepare("
                SELECT b.id, b.batch_number, b.sku, b.item_name, b.initial_quantity, b.remaining_quantity,
                       b.unit_cost, b.received_date, b.status, b.freeze_status
                FROM fifo_batches b
                WHERE b.location_id = :loc {$skuSql}
                  AND (
                    b.batch_number IN (SELECT doc_no FROM unposted_documents WHERE location_id = :loc2)
                    OR b.sku IN (
                      SELECT DISTINCT di.sku
                      FROM unposted_document_items di
                      JOIN unposted_documents ud ON ud.id = di.document_id
                      WHERE ud.location_id = :loc3
                    )
                  )
                ORDER BY b.received_date ASC, b.id ASC
                LIMIT 100
            ");
            $bParams = [':loc' => $locationId, ':loc2' => $locationId, ':loc3' => $locationId];
            if ($skuFilter !== '')
                $bParams[':sku'] = $skuFilter;
            $stBatches->execute($bParams);
            $batches = $stBatches->fetchAll();

            $allocs = [];
            try {
                $aSql = $skuFilter !== '' ? " AND a.sku = :sku" : "";
                $stAllocs = $db->prepare("
                    SELECT a.id, a.document_no, a.batch_id, a.sku, a.qty_deducted, a.unit_cost, a.status,
                           a.created_at, a.cancelled_at, b.batch_number, b.received_date, b.item_name
                    FROM issue_grn_allocations a
                    LEFT JOIN fifo_batches b ON b.id = a.batch_id
                    WHERE a.location_id = :loc {$aSql}
                    ORDER BY a.id DESC
                    LIMIT 100
                ");
                $aParams = [':loc' => $locationId];
                if ($skuFilter !== '')
                    $aParams[':sku'] = $skuFilter;
                $stAllocs->execute($aParams);
                $allocs = $stAllocs->fetchAll();
            } catch (\Throwable $e) {
                // Table may not exist yet before first issue
            }

            $stSkus = $db->prepare("
                SELECT DISTINCT di.sku, di.item_name
                FROM unposted_document_items di
                JOIN unposted_documents ud ON ud.id = di.document_id
                WHERE ud.location_id = :loc
                ORDER BY di.sku ASC
            ");
            $stSkus->execute([':loc' => $locationId]);
            $skus = $stSkus->fetchAll();

            Response::success('FIFO monitor loaded', [
                'doc_counts' => $docCounts,
                'batches' => $batches,
                'allocations' => $allocs,
                'skus' => $skus
            ]);
            break;

        // -------------------------------------------------------------
        // Material Requisitions (Request Materials & Sent Requests Workflow)
        // -------------------------------------------------------------
        case 'create_requisition':
            ensureRequisitionTables($db);
            $deliveryDate = date('Y-m-d');
            $accDate = date('Y-m-d');
            $reqDate = !empty($_POST['req_date']) ? date('Y-m-d', strtotime($_POST['req_date'])) : date('Y-m-d');
            $docProfile = trim($_POST['doc_profile'] ?? 'MAT-REQ');
            $issueToType = trim($_POST['issue_to_type'] ?? 'Cost Center');
            $deptCode = trim($_POST['department_code'] ?? '');
            $destCode = trim($_POST['destination_code'] ?? '');
            $warehouse = trim($_POST['warehouse'] ?? '');
            $ref1 = trim($_POST['ref_1'] ?? '');
            $ref2 = trim($_POST['ref_2'] ?? '');
            $ref3 = trim($_POST['ref_3'] ?? '');
            $ref4 = trim($_POST['ref_4'] ?? '');
            $partyName = trim($_POST['party_name'] ?? '');
            $workOrderRef = trim($_POST['work_order_ref'] ?? '');
            $deptSection = trim($_POST['dept_section'] ?? '');
            $issuedToEmployee = trim($_POST['issued_to_employee'] ?? '');
            $requestedBy = trim($_POST['requested_by'] ?? ($_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? ''));
            $remarks = trim($_POST['remarks'] ?? '');
            $isDraft = (!empty($_POST['is_draft']) && (string) $_POST['is_draft'] === '1');
            $status = $isDraft ? 'Draft' : 'Pending Validation';
            $items = json_decode($_POST['items'] ?? '[]', true) ?: [];

            if (empty($items)) {
                Response::error('Please add at least one material item to the requisition.');
            }
            $reqNo = 'REQ-' . date('Y') . '-' . str_pad((string) rand(1000, 9999), 4, '0', STR_PAD_LEFT);

            $db->beginTransaction();
            $stIns = $db->prepare("
                INSERT INTO material_requisitions
                (location_id, req_no, req_date, delivery_date, acc_date, doc_profile, issue_to_type, department_code, destination_code, warehouse, ref_1, ref_2, ref_3, ref_4, party_name, work_order_ref, dept_section, issued_to_employee, requested_by, remarks, status, created_by)
                VALUES (:loc, :rno, :rdate, :ddate, :adate, :dprof, :ito, :dept, :dest, :wh, :r1, :r2, :r3, :r4, :pname, :woref, :dsec, :emp, :rby, :rem, :st, :uid)
            ");
            $stIns->execute([
                ':loc' => $locationId,
                ':rno' => $reqNo,
                ':rdate' => $reqDate,
                ':ddate' => $deliveryDate,
                ':adate' => $accDate,
                ':dprof' => $docProfile,
                ':ito' => $issueToType,
                ':dept' => $deptCode,
                ':dest' => $destCode,
                ':wh' => $warehouse,
                ':r1' => $ref1,
                ':r2' => $ref2,
                ':r3' => $ref3,
                ':r4' => $ref4,
                ':pname' => $partyName,
                ':woref' => $workOrderRef,
                ':dsec' => $deptSection,
                ':emp' => $issuedToEmployee,
                ':rby' => $requestedBy,
                ':rem' => $remarks,
                ':st' => $status,
                ':uid' => Auth::id() ?? 1
            ]);
            $reqId = (int) $db->lastInsertId();

            $stItem = $db->prepare("
                INSERT INTO material_requisition_items
                (requisition_id, sku, item_name, uom, requested_qty, issued_qty, status)
                VALUES (:rid, :sku, :name, :uom, :qty, 0, 'Open')
            ");
            foreach ($items as $it) {
                $sku = trim($it['sku'] ?? '');
                $qty = (float) ($it['quantity'] ?? 0);
                if ($sku === '' || $qty <= 0) {
                    $db->rollBack();
                    Response::error('Each requisition item must have a valid SKU and quantity > 0.');
                }
                $stItem->execute([
                    ':rid' => $reqId,
                    ':sku' => $sku,
                    ':name' => trim($it['item_name'] ?? $sku),
                    ':uom' => trim($it['uom'] ?? 'Nos'),
                    ':qty' => $qty
                ]);
            }
            $db->commit();
            Response::success("Material Requisition {$reqNo} created ({$status}).", ['id' => $reqId, 'req_no' => $reqNo]);
            break;

        case 'update_requisition':
            ensureRequisitionTables($db);
            $reqId = (int) ($_POST['id'] ?? 0);
            $stChk = $db->prepare("SELECT * FROM material_requisitions WHERE id = :id AND location_id = :loc");
            $stChk->execute([':id' => $reqId, ':loc' => $locationId]);
            $existingReq = $stChk->fetch();
            if (!$existingReq) {
                Response::error('Requisition not found.');
            }
            if (!in_array($existingReq['status'], ['Draft', 'Pending Validation'], true)) {
                Response::error("Edit not allowed: Requisition {$existingReq['req_no']} is already '{$existingReq['status']}'.");
            }

            $reqDate = !empty($_POST['req_date']) ? date('Y-m-d', strtotime($_POST['req_date'])) : $existingReq['req_date'];
            $docProfile = trim($_POST['doc_profile'] ?? 'MAT-REQ');
            $issueToType = trim($_POST['issue_to_type'] ?? 'Cost Center');
            $deptCode = trim($_POST['department_code'] ?? '');
            $destCode = trim($_POST['destination_code'] ?? '');
            $warehouse = trim($_POST['warehouse'] ?? '');
            $ref1 = trim($_POST['ref_1'] ?? '');
            $ref2 = trim($_POST['ref_2'] ?? '');
            $ref3 = trim($_POST['ref_3'] ?? '');
            $ref4 = trim($_POST['ref_4'] ?? '');
            $partyName = trim($_POST['party_name'] ?? '');
            $workOrderRef = trim($_POST['work_order_ref'] ?? '');
            $deptSection = trim($_POST['dept_section'] ?? '');
            $issuedToEmployee = trim($_POST['issued_to_employee'] ?? '');
            $remarks = trim($_POST['remarks'] ?? '');
            $isDraft = (!empty($_POST['is_draft']) && (string) $_POST['is_draft'] === '1');
            $status = $isDraft ? 'Draft' : 'Pending Validation';
            $items = json_decode($_POST['items'] ?? '[]', true) ?: [];

            if (empty($items)) {
                Response::error('Please add at least one material item to the requisition.');
            }

            $db->beginTransaction();
            $stUpd = $db->prepare("
                UPDATE material_requisitions
                SET req_date = :rdate, doc_profile = :dprof, issue_to_type = :ito,
                    department_code = :dept, destination_code = :dest, warehouse = :wh,
                    ref_1 = :r1, ref_2 = :r2, ref_3 = :r3, ref_4 = :r4,
                    party_name = :pname, work_order_ref = :woref, dept_section = :dsec,
                    issued_to_employee = :emp, remarks = :rem, status = :st
                WHERE id = :id AND location_id = :loc
            ");
            $stUpd->execute([
                ':rdate' => $reqDate,
                ':dprof' => $docProfile,
                ':ito' => $issueToType,
                ':dept' => $deptCode,
                ':dest' => $destCode,
                ':wh' => $warehouse,
                ':r1' => $ref1,
                ':r2' => $ref2,
                ':r3' => $ref3,
                ':r4' => $ref4,
                ':pname' => $partyName,
                ':woref' => $workOrderRef,
                ':dsec' => $deptSection,
                ':emp' => $issuedToEmployee,
                ':rem' => $remarks,
                ':st' => $status,
                ':id' => $reqId,
                ':loc' => $locationId
            ]);

            $db->prepare("DELETE FROM material_requisition_items WHERE requisition_id = :rid")->execute([':rid' => $reqId]);
            $stItem = $db->prepare("
                INSERT INTO material_requisition_items
                (requisition_id, sku, item_name, uom, requested_qty, issued_qty, status)
                VALUES (:rid, :sku, :name, :uom, :qty, 0, 'Open')
            ");
            foreach ($items as $it) {
                $sku = trim($it['sku'] ?? '');
                $qty = (float) ($it['quantity'] ?? 0);
                if ($sku === '' || $qty <= 0) {
                    $db->rollBack();
                    Response::error('Each requisition item must have a valid SKU and quantity > 0.');
                }
                $stItem->execute([
                    ':rid' => $reqId,
                    ':sku' => $sku,
                    ':name' => trim($it['item_name'] ?? $sku),
                    ':uom' => trim($it['uom'] ?? 'Nos'),
                    ':qty' => $qty
                ]);
            }
            $db->commit();
            Response::success("Material Requisition {$existingReq['req_no']} updated ({$status}).", ['id' => $reqId, 'req_no' => $existingReq['req_no']]);
            break;

        case 'delete_requisition':
            ensureRequisitionTables($db);
            $reqId = (int) ($_POST['id'] ?? 0);
            $stChk = $db->prepare("SELECT id, req_no, status FROM material_requisitions WHERE id = :id AND location_id = :loc");
            $stChk->execute([':id' => $reqId, ':loc' => $locationId]);
            $existingReq = $stChk->fetch();
            if (!$existingReq) {
                Response::error('Requisition not found.');
            }
            if (!in_array($existingReq['status'], ['Draft', 'Pending Validation'], true)) {
                Response::error("Cancel/Delete not allowed: Requisition {$existingReq['req_no']} is already '{$existingReq['status']}'.");
            }

            $db->beginTransaction();
            $db->prepare("DELETE FROM material_requisition_items WHERE requisition_id = :rid")->execute([':rid' => $reqId]);
            $db->prepare("DELETE FROM material_requisitions WHERE id = :id AND location_id = :loc")->execute([':id' => $reqId, ':loc' => $locationId]);
            $db->commit();
            Response::success("Requisition {$existingReq['req_no']} cancelled and deleted.");
            break;

        case 'get_requisitions':
            ensureRequisitionTables($db);
            $statusFilter = trim($_GET['status'] ?? '');
            $sql = "SELECT r.*,
                           (SELECT COUNT(*) FROM material_requisition_items WHERE requisition_id = r.id) AS item_count,
                           (SELECT COALESCE(SUM(requested_qty), 0) FROM material_requisition_items WHERE requisition_id = r.id) AS total_requested,
                           (SELECT COALESCE(SUM(issued_qty), 0) FROM material_requisition_items WHERE requisition_id = r.id) AS total_issued
                    FROM material_requisitions r
                    WHERE r.location_id = :loc";
            $params = [':loc' => $locationId];
            if ($statusFilter === 'approved_open') {
                $sql .= " AND r.status IN ('Approved', 'Partially Issued')";
            } else if ($statusFilter !== '' && $statusFilter !== 'All') {
                $sql .= " AND r.status = :st";
                $params[':st'] = $statusFilter;
            }
            $sql .= " ORDER BY r.id DESC";
            $st = $db->prepare($sql);
            $st->execute($params);
            $reqs = $st->fetchAll();

            // Resolve full text labels for destination_code (Dept Id / My Project / Section)
            try {
                $central = Database::getConnection();
                $mapDept = [];
                $mapPrj = [];
                $mapSec = [];
                foreach ($central->query("SELECT code, name FROM erp_dept_ids WHERE location_id = " . (int)$locationId)->fetchAll() as $row) {
                    $mapDept[trim((string)$row['code'])] = $row['name'];
                }
                foreach ($central->query("SELECT code, name FROM erp_my_prj_dest_depts WHERE location_id = " . (int)$locationId)->fetchAll() as $row) {
                    $mapPrj[trim((string)$row['code'])] = $row['name'];
                }
                foreach ($central->query("SELECT code, name FROM erp_issue_sections WHERE location_id = " . (int)$locationId)->fetchAll() as $row) {
                    $mapSec[trim((string)$row['code'])] = $row['name'];
                }
                foreach ($reqs as &$rq) {
                    $dc = trim((string)($rq['destination_code'] ?? ''));
                    $dp = trim((string)($rq['department_code'] ?? ''));
                    $key = $dc !== '' ? $dc : $dp;
                    $it = trim((string)($rq['issue_to_type'] ?? ''));
                    if ($it === 'Cost Center' && isset($mapDept[$key])) {
                        $rq['destination_full_name'] = $mapDept[$key];
                    } elseif ($it === 'My Project' && isset($mapPrj[$key])) {
                        $rq['destination_full_name'] = $mapPrj[$key];
                    } elseif ($it === 'Section' && isset($mapSec[$key])) {
                        $rq['destination_full_name'] = $mapSec[$key];
                    } else {
                        $rq['destination_full_name'] = $dc !== '' ? $dc : $dp;
                    }
                }
                unset($rq);
            } catch (\Throwable $e) {
            }

            Response::success('Requisitions loaded', ['requisitions' => $reqs]);
            break;

        case 'get_requisition_detail':
            ensureRequisitionTables($db);
            $reqId = (int) ($_GET['id'] ?? 0);
            $st = $db->prepare("SELECT * FROM material_requisitions WHERE id = :id AND location_id = :loc");
            $st->execute([':id' => $reqId, ':loc' => $locationId]);
            $req = $st->fetch();
            if (!$req)
                Response::error('Requisition not found.');

            // Resolve full display labels for destination_code and dept_section from station lookup tables
            $req['destination_full_name'] = $req['destination_code'] ?? '';
            $req['dept_section_full_name'] = $req['dept_section'] ?? '';
            try {
                $central = Database::getConnection();
                $dCode = trim((string) ($req['destination_code'] ?? ''));
                $iType = trim((string) ($req['issue_to_type'] ?? ''));
                if ($dCode !== '') {
                    $tbl = $iType === 'My Project' ? 'erp_my_prj_dest_depts' : ($iType === 'Section' ? 'erp_issue_sections' : ($iType === 'Cost Center' ? 'erp_dept_ids' : ''));
                    if ($tbl !== '') {
                        $stFull = $central->prepare("SELECT name FROM {$tbl} WHERE location_id = :loc AND (code = :c OR name = :c) LIMIT 1");
                        $stFull->execute([':loc' => $locationId, ':c' => $dCode]);
                        $fullName = $stFull->fetchColumn();
                        if ($fullName) $req['destination_full_name'] = $fullName;
                    }
                }
                $dSec = trim((string) ($req['dept_section'] ?? ''));
                if ($dSec !== '' && $iType === 'Section') {
                    $stSecFull = $central->prepare("SELECT display_label FROM issue_destination_codes WHERE location_id = :loc AND (code = :c OR display_label = :c) LIMIT 1");
                    $stSecFull->execute([':loc' => $locationId, ':c' => $dSec]);
                    $secFull = $stSecFull->fetchColumn();
                    if ($secFull) $req['dept_section_full_name'] = $secFull;
                }
            } catch (\Throwable $e) {
            }

            // Resolve DOA user names for audit trail
            try {
                $centralUsers = $central ?? Database::getConnection();
                $uIds = array_values(array_unique(array_filter([
                    (int)($req['validated_by'] ?? 0),
                    (int)($req['approved_by'] ?? 0),
                    (int)($req['cancelled_by'] ?? 0)
                ])));
                if (!empty($uIds)) {
                    $inList = implode(',', $uIds);
                    $uMap = [];
                    foreach ($centralUsers->query("SELECT id, full_name, username FROM users WHERE id IN ({$inList})")->fetchAll() as $ur) {
                        $uMap[(int)$ur['id']] = trim((string)($ur['full_name'] ?: $ur['username']));
                    }
                    if (!empty($req['validated_by'])) $req['validated_by_name'] = $uMap[(int)$req['validated_by']] ?? '';
                    if (!empty($req['approved_by']))  $req['approved_by_name']  = $uMap[(int)$req['approved_by']] ?? '';
                    if (!empty($req['cancelled_by'])) $req['cancelled_by_name'] = $uMap[(int)$req['cancelled_by']] ?? '';
                }
            } catch (\Throwable $e) {
            }

            $stItems = $db->prepare("
                SELECT *, GREATEST(0, requested_qty - issued_qty) AS remaining_qty
                FROM material_requisition_items
                WHERE requisition_id = :rid
                ORDER BY id ASC
            ");
            $stItems->execute([':rid' => $reqId]);
            $items = $stItems->fetchAll();

            // Attach current store available qty for each item
            foreach ($items as &$it) {
                $stPhys = $db->prepare("SELECT COALESCE(SUM(remaining_quantity), 0) FROM fifo_batches WHERE sku = :sku AND location_id = :loc AND status = 'active'");
                $stPhys->execute([':sku' => $it['sku'], ':loc' => $locationId]);
                $it['store_avail_qty'] = (float) $stPhys->fetchColumn();
                if ($req['status'] === 'Closed') {
                    $it['remaining_qty'] = 0;
                }
            }
            unset($it);

            $stIss = $db->prepare("SELECT id, doc_no, doc_date, status, invoice_total FROM unposted_documents WHERE requisition_id = :rid AND location_id = :loc ORDER BY id DESC");
            $stIss->execute([':rid' => $reqId, ':loc' => $locationId]);
            $linkedIssues = $stIss->fetchAll();

            Response::success('Requisition detail loaded', [
                'requisition' => $req,
                'items' => $items,
                'issues' => $linkedIssues
            ]);
            break;

        case 'update_requisition_status':
            ensureRequisitionTables($db);
            $reqId = (int) ($_POST['id'] ?? 0);
            $newStatus = trim($_POST['status'] ?? '');
            $uid = Auth::id() ?? 1;

            $st = $db->prepare("SELECT * FROM material_requisitions WHERE id = :id AND location_id = :loc");
            $st->execute([':id' => $reqId, ':loc' => $locationId]);
            $req = $st->fetch();
            if (!$req)
                Response::error('Requisition not found.');

            if ($req['status'] === 'Closed') {
                Response::error('This Requisition is already Closed and cannot be modified.');
            }

            if ($newStatus === 'Pending Validation' && $req['status'] === 'Draft') {
                $db->prepare("UPDATE material_requisitions SET status = 'Pending Validation' WHERE id = :id")->execute([':id' => $reqId]);
            } else if ($newStatus === 'Validated' && $req['status'] === 'Pending Validation') {
                $db->prepare("UPDATE material_requisitions SET status = 'Validated', validated_by = :uid, validated_at = NOW() WHERE id = :id")->execute([':uid' => $uid, ':id' => $reqId]);
            } else if ($newStatus === 'Approved' && $req['status'] === 'Validated') {
                $db->prepare("UPDATE material_requisitions SET status = 'Approved', approved_by = :uid, approved_at = NOW() WHERE id = :id")->execute([':uid' => $uid, ':id' => $reqId]);
            } else if ($newStatus === 'Closed') {
                if (!in_array($req['status'], ['Approved', 'Partially Issued'], true)) {
                    Response::error('Only Approved or Partially Issued requisitions can be Closed.');
                }
                $db->beginTransaction();
                $db->prepare("
                    UPDATE material_requisition_items
                    SET closed_unissued_qty = GREATEST(0, requested_qty - issued_qty),
                        requested_qty = issued_qty,
                        status = 'Closed'
                    WHERE requisition_id = :rid
                ")->execute([':rid' => $reqId]);
                $db->prepare("
                    UPDATE material_requisitions
                    SET status = 'Closed', closed_by = :uid, closed_at = NOW()
                    WHERE id = :rid
                ")->execute([':uid' => $uid, ':rid' => $reqId]);
                $db->commit();
            } else if ($newStatus === 'Cancelled' && in_array($req['status'], ['Draft', 'Pending Validation', 'Validated', 'Approved'], true)) {
                $cancelReason = trim($_POST['cancel_reason'] ?? '');
                if ($req['status'] === 'Approved') {
                    if ($cancelReason === '') {
                        Response::error('A cancel reason is required to cancel an Approved requisition.');
                    }
                    $stIssSum = $db->prepare("SELECT COALESCE(SUM(issued_qty), 0) FROM material_requisition_items WHERE requisition_id = :rid");
                    $stIssSum->execute([':rid' => $reqId]);
                    if ((float) $stIssSum->fetchColumn() > 0) {
                        Response::error('Items have already been issued against this requisition. Please Close it instead of cancelling.');
                    }
                }
                $db->prepare("UPDATE material_requisitions SET status = 'Cancelled', cancel_reason = :reason, cancelled_by = :uid, cancelled_at = NOW() WHERE id = :id")
                    ->execute([':reason' => $cancelReason, ':uid' => $uid, ':id' => $reqId]);
            } else {
                Response::error("Invalid status transition from '{$req['status']}' to '{$newStatus}'.");
            }

            Response::success("Requisition {$req['req_no']} updated to {$newStatus}.");
            break;

        case 'map_requisition_item_code':
            ensureRequisitionTables($db);
            $reqId = (int) ($_POST['requisition_id'] ?? 0);
            $reqItemId = (int) ($_POST['req_item_id'] ?? 0);
            $sku = trim($_POST['sku'] ?? '');
            $itemName = trim($_POST['item_name'] ?? '');
            $uom = trim($_POST['uom'] ?? 'Nos');

            if ($reqId <= 0 || $reqItemId <= 0 || $sku === '' || $sku === 'UNLISTED-REQ') {
                Response::error('Valid requisition item and Item Code are required.');
            }

            $stReq = $db->prepare("SELECT id, status FROM material_requisitions WHERE id = :id AND location_id = :loc");
            $stReq->execute([':id' => $reqId, ':loc' => $locationId]);
            $reqRow = $stReq->fetch();
            if (!$reqRow)
                Response::error('Requisition not found.');
            if ($reqRow['status'] === 'Closed' || $reqRow['status'] === 'Cancelled') {
                Response::error('Cannot map item code on a Closed or Cancelled requisition.');
            }

            $stUpd = $db->prepare("
                UPDATE material_requisition_items
                SET sku = :sku, item_name = :name, uom = :uom
                WHERE id = :id AND requisition_id = :rid
            ");
            $stUpd->execute([
                ':sku' => $sku,
                ':name' => $itemName ?: $sku,
                ':uom' => $uom ?: 'Nos',
                ':id' => $reqItemId,
                ':rid' => $reqId
            ]);

            Response::success('Requisition item mapped to Item Code.', [
                'req_item_id' => $reqItemId,
                'requisition_id' => $reqId,
                'sku' => $sku,
                'item_name' => $itemName ?: $sku,
                'uom' => $uom ?: 'Nos'
            ]);
            break;

        default:
            Response::error('Invalid inventory action: ' . $action);
    }
} catch (Exception $e) {
    Response::error($e->getMessage());
}

