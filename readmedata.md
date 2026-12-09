# FIFOERP — Enterprise Database Architecture & System Data Guide

> **System:** FIFOERP (`v2.0.0`) — Enterprise FIFO Inventory & Power Generation Operations Platform  
> **Organization:** Electricity Generation Lanka (Pvt) Ltd (`EGL`)  
> **Database Engine:** MySQL / MariaDB (`utf8mb4` / `InnoDB`)  
> **Intended Audience:** Office & Operations Staff, Management Reviewers, Technical Auditors, and AI Diagram/Report Generators (Claude AI)

---

## 1. Executive Summary (For Office & Operations Staff)

FIFOERP manages spare parts, consumables, fuel procurement, physical stock verification (PHV), material requisitions, and accounting ledgers across multiple Power Stations.

To keep operations **fast, secure, and completely isolated between power stations** while maintaining **company-wide master standards**, the system uses a **Hub-and-Spoke (Two-Tier) Multi-Database Architecture**:

1. **Central Governance Database (`fifonew` — The "Head Office Hub"):**
   - Stores **who can log in and what they can do** (`users`, `roles`, `role_permissions`, `user_permissions`, `activity_logs`).
   - Stores **company-wide standard item codes** (9-digit hierarchical master catalog: `tier_categories`, `fifo_master_items`, `code_requests`, `station_items`).
   - Stores **shared dropdowns & organizational directories** (`locations`, `departments`, `erp_cost_centers`, `erp_dept_ids`, `erp_my_prj_dest_depts`, `erp_issue_sections`, `erp_predefined_suppliers`, `issue_destination_codes`, `erp_warehouse_freeze`).

2. **Power Station Operational Databases (`fifonew_<code_name>` — One Isolated Database per Station):**
   - Each Power Station gets its own dedicated database (e.g., `fifonew_831_victoria`, `fifonew_832_kothmale`, `fifonew_833_ukuwela`, `fifonew_834_bowatenna`, `fifonew_835_rantambe_randenigala`, `fifonew_837_nillambe`, `fifonew_838_upper_kothmale`).
   - Stores all **live stock movements, FIFO batches, requisitions, GRNs, issues, reversals, PHV counts, and station finance entries** for that station alone.
   - **Why this matters to office staff:** Victoria Power Station's stock balances, GRNs, and requisitions can never accidentally mix with Kothmale's or Ukuwela's, yet everyone uses the exact same approved 9-digit material codes from Head Office.

---

## 2. High-Level Multi-Database Topology

```mermaid
flowchart TB
    subgraph Client["Web Desk UI & API Layer (PHP + PDO)"]
        UI["FIFOERP Web Desk (index.php / erp-desk.js)"]
        API["REST/JSON APIs (api/inventory.php, Controllers)"]
        ENG["FifoEngine.php (FIFO Queue, Locking, Reversal)"]
        DBR["Database.php & StationDatabase.php (Connection Router)"]
    end

    subgraph Central["Central Database: fifonew (Hub)"]
        C_AUTH["Auth & RBAC<br/>users, roles, role_permissions,<br/>user_permissions, activity_logs"]
        C_CAT["Master Item Governance<br/>tier_categories, fifo_master_items,<br/>code_requests, station_items"]
        C_ORG["Org & Dropdown Lookups<br/>locations, departments, erp_cost_centers,<br/>erp_dept_ids, erp_my_prj_dest_depts,<br/>erp_issue_sections, erp_predefined_suppliers,<br/>issue_destination_codes, erp_warehouse_freeze"]
    end

    subgraph Stations["Isolated Station Databases (Spokes)"]
        S1["fifonew_831_victoria<br/>(17 Operational Tables)"]
        S2["fifonew_832_kothmale<br/>(17 Operational Tables)"]
        S3["fifonew_833_ukuwela<br/>(17 Operational Tables)"]
        S4["fifonew_834_bowatenna<br/>(17 Operational Tables)"]
        S5["fifonew_835_rantambe_randenigala<br/>(17 Operational Tables)"]
        S6["fifonew_837_nillambe<br/>(17 Operational Tables)"]
        S7["fifonew_838_upper_kothmale<br/>(17 Operational Tables)"]
    end

    UI --> API
    API --> ENG
    API --> DBR
    ENG --> DBR

    DBR -- "Database::getConnection()" --> Central
    DBR -- "Database::getStationConnection(locationId)" --> S1
    DBR -- "resolveStationDbName()" --> S2
    DBR -.-> S3
    DBR -.-> S4
    DBR -.-> S5
    DBR -.-> S6
    DBR -.-> S7
```

### How Station Database Routing Works (`App\Config\Database`)
- `Database::getConnection()` always connects to the central `fifonew` database.
- `Database::getStationConnection($stationIdentifier)` looks up `locations.database_name` in `fifonew` (or computes `fifonew_<cleanCode>_<cleanName>` via `StationDatabase::getDbName()`).
- If a new station is registered and its database does not yet exist, `StationDatabase::createStationDb()` automatically creates the MySQL database and runs the 17-table station schema DDL.

---

## 3. Central Database (`fifonew`) — Schema Reference

### 3.1 Identity, Access Control (RBAC) & Audit Trail

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `users` | User accounts, station assignment, login status | `id` [PK], `role_id` [IDX], `location_id`, `username` [UQ], `email` [UQ], `password_hash`, `full_name`, `department`, `status`, `last_login_at` |
| `roles` | Role definitions scoped optionally by location/department | `id` [PK], `name` [UQ], `code`, `display_name`, `description`, `location_id`, `department_id` |
| `role_permissions` | Permission matrix granted to each role | `id` [PK], `role_id` [IDX], `permission_key`, `is_granted`, `updated_at` |
| `user_permissions` | Per-user permission overrides | `id` [PK], `user_id` [IDX], `permission_key`, `is_granted`, `updated_at` |
| `activity_logs` | Security & action audit log | `id` [PK], `user_id` [IDX], `action`, `entity_type`, `entity_id`, `details`, `ip_address`, `created_at` |

### 3.2 Master Catalog & 9-Digit Code Governance

Items follow a **4-tier 9-digit structured code** (`TT.SS.GG.NNN`, e.g., `01.01.01.003`):
- **Tier 1 (`2 digits`)** -> Category
- **Tier 2 (`2 digits`)** -> Sub-Category
- **Tier 3 (`2 digits`)** -> Group
- **Tier 4 (`3 digits`)** -> Item Sequence (`tier4_seq`)

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `tier_categories` | Hierarchy tree for Tier 1, Tier 2, Tier 3 codes | `id` [PK], `tier_level` [IDX], `code_val`, `parent_id`, `name`, `description` |
| `fifo_master_items` | Approved global 9-digit master items (`ACTIVE` / `INACTIVE`) | `id` [PK], `tier1` [IDX], `tier2`, `tier3`, `tier4_seq`, `formatted_code` [UQ], `raw_code` [UQ], `item_name`, `specifications`, `uom`, `unit_price`, `image_url_1`, `image_url_2`, `status`, `origin_station_id`, `code_request_id` |
| `code_requests` | Station requests for new master item codes before HQ approval | `id` [PK], `request_no` [UQ], `tier1` [IDX], `tier2`, `tier3`, `suggested_tier4_seq`, `item_name`, `specifications`, `uom`, `origin_station_id`, `requested_by`, `status`, `reviewed_by`, `review_remarks`, `assigned_tier4_seq`, `generated_master_item_id`, `is_added_to_master`, `unit_price`, `image_url_1`, `image_url_2` |
| `code_requests_backup_catalog` | Snapshot/backup of catalog requests | Mirrors `code_requests` metadata columns |
| `station_items` | Maps which global master items are enabled in each station's store | `id` [PK], `station_id` [IDX], `master_item_id`, `local_bay_location`, `min_reorder_level`, `max_stock_level`, `is_active`, `imported_by`, `imported_at` |

### 3.3 Organization, Warehouses & Admin-Managed Dropdown Lookups

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `locations` | Power stations & their mapped isolated MySQL DBs | `id` [PK], `name` [UQ], `code` [UQ], `database_name`, `type`, `capacity_mw`, `province`, `district`, `status` |
| `departments` | Operational warehouses/stores per station | `id` [PK], `location_id` [IDX], `name`, `code`, `description`, `head_of_department`, `status` |
| `erp_warehouse_freeze` | Tracks whether a warehouse is frozen for PHV | `id` [PK], `location_id` [IDX], `department_id`, `department_code`, `department_name`, `is_frozen`, `frozen_at`, `frozen_by` |
| `erp_cost_centers` | Cost Centers used in requisitions & receipts | `id` [PK], `code`, `name`, `status`, `created_at` |
| `erp_dept_ids` | Dept IDs shown under `Issue To -> Cost Center` | `id` [PK], `code`, `name`, `status`, `created_at` |
| `erp_my_prj_dest_depts` | Project Dest Depts shown under `Issue To -> My Project` | `id` [PK], `code`, `name`, `status`, `created_at` |
| `erp_issue_sections` | Sections shown under `Issue To -> Section` | `id` [PK], `code`, `name`, `status`, `created_at` |
| `issue_destination_codes` | Cost Codes shown under `Issue To -> Section -> Cost Code` | `id` [PK], `category`, `code`, `title`, `display_label`, `sort_order`, `status` |
| `erp_predefined_suppliers` | Approved suppliers for Purchase Orders / GRN | `id` [PK], `name`, `status`, `created_at` |

> **Note:** The central `fifonew` database also contains default fallback schemas for the 17 operational tables, while live station operations read/write to each station's isolated `fifonew_<station>` database.

---

## 4. Station Operational Database (`fifonew_<station>`) — Schema Reference

Every Power Station database (such as `fifonew_831_victoria`) contains **17 operational tables** grouped into 5 business domains:

### 4.1 Material Requisition Workflow (Demand Planning)

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `material_requisitions` | Header record for material requests; tracks approval & closure | `id` [PK], `location_id` [IDX], `req_no` [UQ], `req_date`, `department_code`, `destination_code`, `warehouse`, `requested_by`, `remarks`, `status`, `created_by`, `validated_by`, `approved_by`, `closed_by`, `closed_at`, `doc_profile`, `issue_to_type`, `delivery_date`, `acc_date`, `ref_1..ref_4`, `party_name`, `work_order_ref`, `dept_section`, `issued_to_employee` |
| `material_requisition_items` | Requested line items, partial issue progress, and closed unissued qty | `id` [PK], `requisition_id` [IDX], `sku`, `item_name`, `uom`, `requested_qty`, `issued_qty`, `closed_unissued_qty`, `status` |

### 4.2 Document Staging & Approval Workflow (GRN & Material Issues)

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `unposted_documents` | Staging header for GRNs (`RECEIPT`) and Issues (`ISSUE`) through `Draft -> Pending Validation -> Validated -> Approved -> Posted / Cancelled` | `id` [PK], `location_id`, `doc_type`, `doc_no` [UQ], `doc_date`, `receipt_from`, `department_code`, `destination_code`, `warehouse`, `status`, `invoice_total`, `vat`, `transport`, `nbt`, `other_cost`, `invoice_number`, `order_reference`, `requisition_id`, `requisition_no`, `remarks`, `created_by`, `validated_by`, `approved_by`, `posted_by`, `doc_profile`, `doc_profile_code`, `source_dept`, `delivery_date`, `acc_date`, `due_date`, `other_ref_1..4` |
| `unposted_document_items` | Line items belonging to a staged GRN or Issue document | `id` [PK], `document_id` [IDX], `batch_id`, `sku`, `item_name`, `requested_quantity`, `quantity`, `unit_cost`, `total_cost`, `bin_location`, `expiry_date` |

### 4.3 Core FIFO Inventory Ledger & Exact Reversal Tracking

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `fifo_batches` | Live stock lots created on GRN posting; depleted oldest-first (`received_date ASC, id ASC`) | `id` [PK], `location_id`, `batch_number` [UQ], `sku` [IDX], `item_name`, `category`, `initial_quantity`, `remaining_quantity`, `unit_cost`, `received_date` [IDX], `expiry_date`, `location_bin`, `status`, `freeze_status`, `freeze_session_id`, `created_by` |
| `issue_grn_allocations` | Exact batch-level deduction audit log enabling 100% accurate Posted Issue reversal | `id` [PK], `location_id`, `document_no` [IDX], `batch_id` [IDX], `sku`, `qty_deducted`, `unit_cost`, `status` (`ACTIVE` / `CANCELLED`), `created_by`, `created_at`, `cancelled_by`, `cancelled_at` |
| `inventory_transactions` | Immutable stock movement ledger (`RECEIPT`, `ISSUE`, `REVERSAL`, `ADJUSTMENT`) | `id` [PK], `location_id`, `batch_id` [IDX], `transaction_type`, `document_no`, `sku`, `item_name`, `quantity`, `unit_price`, `total_value`, `transaction_date`, `reference_no`, `destination_code`, `department_name`, `status`, `created_by` |
| `stock_transfers` | Inter-bay or inter-department stock transfers | `id` [PK], `from_location`, `transfer_ref` [UQ], `from_bay`, `to_department`, `sku`, `item_name`, `quantity`, `transfer_date`, `status` |

### 4.4 Physical Stock Verification (PHV), Cost & Quantity Corrections

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `phv_sessions` | Physical verification freeze/unfreeze sessions & page submission tracking | `id` [PK], `location_id`, `session_code` [UQ], `session_title`, `verification_date`, `freeze_status`, `frozen_at`, `frozen_by`, `unfrozen_at`, `unfrozen_by`, `status`, `submitted_pages` |
| `phv_entries` | Physical count vs book quantity & valuation variance per batch | `id` [PK], `session_id` [IDX], `batch_id`, `sku`, `item_name`, `bin_location`, `book_quantity`, `physical_quantity`, `variance_quantity`, `unit_cost`, `variance_value`, `verified_by` |
| `cost_adjustments` | Authorized unit cost adjustments on existing batches | `id` [PK], `adjustment_ref` [UQ], `batch_id`, `sku`, `item_name`, `old_unit_cost`, `new_unit_cost`, `variance_per_unit`, `remaining_qty`, `total_valuation_delta`, `authorized_by`, `status` |
| `qty_corrections` | Authorized release/correction of allocated quantities back to free stock | `id` [PK], `correction_ref` [UQ], `batch_id`, `sku`, `item_name`, `allocated_qty_before`, `corrected_allocated_qty`, `qty_released_to_free_stock`, `work_order_ref`, `authorized_by`, `status` |

### 4.5 Fuel Procurement, Finance & Operations Support

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `cpc_procurements` | CPC fuel/diesel tanker consignments into station tanks | `id` [PK], `location_id`, `order_no` [UQ], `fuel_type`, `tank_id`, `quantity_litres`, `unit_price_lkr`, `total_amount_lkr`, `consignment_date`, `delivery_ref`, `bowser_no`, `supplier_depot`, `status` |
| `diesel_price_logs` | Monthly average diesel procurement cost & trend tracking | `id` [PK], `effective_month`, `fuel_type`, `avg_price_per_litre`, `total_procured_litres`, `total_procurement_cost`, `price_trend` |
| `cash_book_entries` | Station cash book vouchers (Receipts / Payments) | `id` [PK], `location_id`, `entry_date`, `voucher_no`, `entry_type`, `account_title`, `payee_or_source`, `amount`, `status`, `created_by` |
| `payslip_cancellations` | Payroll payslip cancellation requests & approvals | `id` [PK], `location_id`, `cancellation_ref` [UQ], `payslip_no`, `employee_name`, `epf_no`, `department`, `pay_period`, `amount`, `status`, `requested_by`, `approved_by` |
| `authorized_tasks` | Station authorized work tasks / maintenance jobs | `id` [PK], `task_code` [UQ], `title`, `department`, `priority`, `status`, `created_at` |

---

## 5. Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    %% Central Governance (fifonew)
    locations ||--o{ users : "assigns"
    roles ||--o{ users : "grants_role"
    roles ||--o{ role_permissions : "defines"
    users ||--o{ user_permissions : "overrides"
    users ||--o{ activity_logs : "audited_in"

    tier_categories ||--o{ fifo_master_items : "classifies"
    code_requests ||--o| fifo_master_items : "generates"
    fifo_master_items ||--o{ station_items : "enabled_at_station"
    locations ||--o{ station_items : "stocks"
    locations ||--o{ departments : "has_warehouses"
    locations ||--o{ erp_warehouse_freeze : "freezes"

    %% Station Operational Flow (fifonew_<station>)
    material_requisitions ||--|{ material_requisition_items : "contains"
    material_requisitions ||--o{ unposted_documents : "fulfilled_by_issue"

    unposted_documents ||--|{ unposted_document_items : "contains"
    fifo_batches ||--o{ unposted_document_items : "referenced_by"

    fifo_batches ||--o{ issue_grn_allocations : "deducted_in"
    fifo_batches ||--o{ inventory_transactions : "logged_in"
    fifo_batches ||--o{ cost_adjustments : "revalued_by"
    fifo_batches ||--o{ qty_corrections : "corrected_by"

    phv_sessions ||--|{ phv_entries : "records"
    fifo_batches ||--o{ phv_entries : "verified_in"

    locations {
        int id PK
        varchar code UK
        varchar name UK
        varchar database_name
    }
    fifo_master_items {
        bigint id PK
        varchar formatted_code UK
        varchar raw_code UK
        varchar item_name
        varchar uom
        varchar status
    }
    material_requisitions {
        int id PK
        varchar req_no UK
        varchar status
        varchar department_code
        varchar warehouse
    }
    material_requisition_items {
        int id PK
        int requisition_id FK
        varchar sku
        decimal requested_qty
        decimal issued_qty
        decimal closed_unissued_qty
    }
    unposted_documents {
        int id PK
        varchar doc_type
        varchar doc_no UK
        varchar status
        int requisition_id FK
    }
    fifo_batches {
        int id PK
        varchar batch_number UK
        varchar sku
        int initial_quantity
        int remaining_quantity
        decimal unit_cost
        date received_date
        varchar freeze_status
    }
    issue_grn_allocations {
        int id PK
        varchar document_no
        int batch_id FK
        int qty_deducted
        decimal unit_cost
        enum status
    }
    inventory_transactions {
        int id PK
        int batch_id FK
        varchar transaction_type
        varchar document_no
        int quantity
        decimal total_value
    }
```

---

## 6. End-to-End Business Workflows & Data Flows

### 6.1 Requisition-Driven Material Issue & Partial Fulfillment

1. **Request (`material_requisitions` + `material_requisition_items`):**
   - Office/engineering staff submit a Material Requisition for all items needed for a job (even if current store stock is `0` or an item does not yet have a master code).
   - If a requested item has no code yet, Store/Catalog Admin creates a `code_requests` entry -> approved into `fifo_master_items` -> linked to `station_items`.
2. **Approval:**
   - Requisition passes Validation & Approval (`Approved`). Once approved, Storekeeper can issue against it multiple times without re-approving every partial issue.
3. **Partial or Full Issue (`unposted_documents` + `unposted_document_items`):**
   - Storekeeper selects the Approved Requisition, scans item QR/barcodes, and saves an `ISSUE` document (`Draft -> Pending Validation -> Validated -> Approved -> Posted`).
   - On **Posting**, `FifoEngine::issueStock()`:
     - Checks `fifo_batches.freeze_status` (blocks if PHV frozen).
     - Locks active batches for that `sku` ordered strictly by `received_date ASC, id ASC` (`SELECT ... FOR UPDATE`).
     - Deducts `remaining_quantity` from the oldest GRN batch first, then newer batches if needed.
     - Writes each batch split into `issue_grn_allocations` (`ACTIVE`) and `inventory_transactions` (`ISSUE`).
     - Increments `material_requisition_items.issued_qty` and updates `material_requisitions.status` (`Partially Issued` or `Issued`).
4. **Closure:**
   - When the job is complete, closing the requisition records any remaining balance into `closed_unissued_qty` and locks the requisition against further issues.

### 6.2 Sequence Diagram: FIFO Stock Deduction & Exact Posted Reversal

```mermaid
sequenceDiagram
    actor SK as Storekeeper
    participant API as api/inventory.php
    participant FIFO as FifoEngine.php
    participant DB as Station DB (fifonew_831_victoria)

    Note over SK,DB: Flow A: Posting an Approved Material Issue (Strict FIFO)
    SK->>API: Post Issue Document (doc_no = ISS-2026-8104)
    API->>FIFO: issueStock(locationId, sku, qty, doc_no)
    FIFO->>DB: BEGIN TRANSACTION
    FIFO->>DB: Check fifo_batches WHERE freeze_status = 'frozen'
    FIFO->>DB: SELECT * FROM fifo_batches WHERE sku=? AND remaining_quantity>0 ORDER BY received_date ASC, id ASC FOR UPDATE
    loop Until requestedQty == 0
        FIFO->>DB: UPDATE fifo_batches SET remaining_quantity = remaining_quantity - takeQty
        FIFO->>DB: INSERT INTO issue_grn_allocations (document_no, batch_id, qty_deducted, unit_cost, status='ACTIVE')
        FIFO->>DB: INSERT INTO inventory_transactions (batch_id, transaction_type='ISSUE', quantity, unit_price, total_value)
    end
    FIFO->>DB: UPDATE material_requisition_items SET issued_qty = issued_qty + qty
    FIFO->>DB: COMMIT
    API-->>SK: Posted to FIFO (Exact batch costs recorded)

    Note over SK,DB: Flow B: Posted Cancellation (Exact Batch Restoration)
    SK->>API: Cancel Posted Issue (doc_no = ISS-2026-8104)
    API->>FIFO: reversePostedDocument(doc_no)
    FIFO->>DB: BEGIN TRANSACTION
    FIFO->>DB: SELECT * FROM issue_grn_allocations WHERE document_no=? AND status='ACTIVE'
    loop For each allocated batch
        FIFO->>DB: UPDATE fifo_batches SET remaining_quantity = remaining_quantity + qty_deducted, status='active'
        FIFO->>DB: UPDATE issue_grn_allocations SET status='CANCELLED', cancelled_at=NOW()
        FIFO->>DB: INSERT INTO inventory_transactions (transaction_type='REVERSAL', ...)
    end
    FIFO->>DB: UPDATE unposted_documents SET status='Cancelled'
    FIFO->>DB: Restore material_requisition_items.issued_qty
    FIFO->>DB: COMMIT
    API-->>SK: Stock restored to original GRN batches
```

---

## 7. Prompt Guide for Claude AI (Generating Reports & Diagrams)

When feeding this `readmedata.md` file to Claude AI to generate visual diagrams, executive presentations, or technical reports, use prompts such as:

- **Full ERD / Visual Schema:**  
  *"Using Section 3, Section 4, and Section 5 of `readmedata.md`, generate a clean color-coded architectural diagram separating the Central Hub (`fifonew`) from the Isolated Station Databases (`fifonew_831_victoria`, etc.) and showing how `fifo_batches` connects GRN, Issues, PHV, and Reversals."*
- **Office Staff Training Flowchart:**  
  *"Using Section 1 and Section 6 of `readmedata.md`, create a simple non-technical workflow diagram for storekeepers and engineers showing Requisition -> Code Request -> GRN -> QR Issue -> Posted Cancellation."*
- **Audit & Compliance Report:**  
  *"Summarize how FIFOERP guarantees stock isolation across power stations, prevents stock movement during PHV (`erp_warehouse_freeze` & `phv_sessions`), and preserves exact batch-level cost auditability via `issue_grn_allocations`."*
