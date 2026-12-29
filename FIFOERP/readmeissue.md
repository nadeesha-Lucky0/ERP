# Material Issues (FIFO) — In-Depth Operational & Technical User Guide

This manual provides a complete, step-by-step operational and system-level reference for **Material Issues (FIFO)** in the FIFO ERP system. It is designed for Storekeepers, Validators, Approvers (Chief Engineer / Plant Manager), and System Administrators.

---

## 1. End-to-End Architecture & Lifecycle

Every Material Issue follows a strict **Delegation of Authority (DOA)** pipeline separated into independent stages so that no single user creates, validates, approves, and posts their own stock deduction unverified.

```text
[1] Request Materials (Station User)
      └─▶ Status: Pending Validation ──▶ Validated ──▶ Approved
                                                          │
                                                          ▼
[2] Material Issues (FIFO) → Entry (Storekeeper)
      ├─▶ Save as Draft           ──▶ Status: Draft
      └─▶ Submit for Validation   ──▶ Status: Pending Validation
                                           │
                                           ▼
[3] Material Issues (FIFO) → Validation (Validator)
      ├─▶ Validate                ──▶ Status: Validated
      └─▶ Reject                  ──▶ Status: Rejected
                                           │
                                           ▼
[4] Material Issues (FIFO) → Approval (Chief Engineer / Approver)
      ├─▶ Approve                 ──▶ Status: Approved
      └─▶ Reject / Cancel         ──▶ Status: Rejected / Cancelled
                                           │
                                           ▼
[5] Inventory - FIFO → Posting (Authorized Poster)
      └─▶ Post to FIFO Ledger     ──▶ Status: Posted
                                      (Deducts oldest active fifo_batches,
                                       updates requisition issued_qty & status)
                                           │
                                           ▼
[6] Material Issues (FIFO) → Posted Cancellation (If Reversal Needed)
      └─▶ Cancel Posted           ──▶ Status: Cancelled
                                      (Restores exact batches & requisition qty)
```

### Parallel & Exception Paths
- **Unposted Document Edit:** Edit any unposted issue (`Draft`, `Pending Validation`, `Validated`, `Approved`) before Posting.
- **Unposted Cancellation:** Cancel or discard any unposted issue (`Draft`, `Pending Validation`, `Validated`, `Approved`, `Cancelled`, `Rejected`) before Posting without affecting stock.

---

## 2. Sub-Tab 1: `Entry` (`Material Issues (FIFO) → Entry`)

**Purpose:** Issue spares or consumables against an **Approved** or **Partially Issued** Material Requisition and submit the issue document into the validation queue.

### Step-by-Step Field Guide

1. **Document Profile (`#issueDocProfileSelect`)** *(Required)*
   - Select the issue document profile (e.g., `TV-ISSUE`, `MAT-REQ`, `ISSUE`).
   - Determines the document series prefix (`MAT-REQ-.YYYY.-`, etc.).

2. **Approved Material Requisition (`#issueRequisitionSelect`)** *(Required)*
   - Lists requisitions in **`Approved`** or **`Partially Issued`** status.
   - Selecting a requisition automatically loads:
     - **Requester Details** (requester name, department/section, work order / job reference).
     - **Remaining Open Quantities** (`requested_qty - issued_qty`) for each item.
     - **Auto-populated Line Items** in the items table.

3. **Issue To (`#issueToDestinationSelect`) & Dynamic Destination Details** *(Required — appears after selecting a requisition)*
   - Choose one of the 4 destination types:
     - **Cost Center:** Shows **Project Dest Dept / Cost Center** dropdown (`#issueToCostCenterSelect`).
     - **Warehouse:** Shows **Warehouse to Issue** dropdown (`#issueToWarehouseSelect`).
     - **My Project:** Shows **My Project** dropdown (`#issueToMyProjectSelect`).
     - **Section:** Shows **Section** (`Cost Code`) dropdown (`#issueToSectionSelect`).

4. **Dates** *(Required)*
   - **Delivery Date (`#issueDeliveryDate`):** Physical date items are handed over.
   - **Acc Date (`#issueAccDate`):** Accounting / ledger posting date.

5. **Line Items & Live Stock Validation**
   - Each line item includes **SKU / Item Code**, **Item Description**, **Requested / Remaining Qty**, **Issue Qty**, and **Available FIFO Stock**.
   - **Validation Rules:**
     - `quantity` must be strictly **greater than `0`**.
     - `quantity` cannot exceed the remaining open quantity on the requisition (`requested_qty - issued_qty`).
     - `quantity` cannot exceed total `remaining_quantity` across active `fifo_batches` for that SKU at your station.

6. **Remarks / Note**
   - Enter any issuer notes, gate-pass references, or handover remarks.

7. **Save / Submit Actions**
   - **Save as Draft:** Stores the document in `unposted_documents` with status **`Draft`**.
   - **Submit for Validation:** Submits the document with status **`Pending Validation`** so it appears in the **Validation** tab.

8. **Bottom Status Tracking Table**
   - When a requisition is selected, displays all unposted issues (`Draft`, `Pending Validation`, `Validated`, `Approved`) and linked `Posted` issues for that requisition, with live **Drafts** and **In Progress** counters.

---

## 3. Sub-Tab 2: `Validation` (`Material Issues (FIFO) → Validation`)

**Purpose:** Storekeeper / technical audit verification before management sign-off.

**Who uses it:** Designated Validator (separate DOA user from Entry and Approval).

### What Happens Here
- Displays two queues as needed:
  1. **Material Requisitions pending validation** (`#issueRequisitionApprovalCard`).
  2. **Material Issue documents** with status **`Pending Validation`**.
- The validator opens the full details view to inspect:
  - Requester & destination details (`Issue To`, Cost Center / Project / Warehouse / Section)
  - Work order / job number references & remarks
  - Every SKU, requested/issue quantity, and available FIFO batch balance
- **Actions:**
  - **Validate:** Updates document status from **`Pending Validation`** → **`Validated`** and routes it to **Approval**.
  - **Reject:** Marks the document **`Rejected`** with reason if quantities, codes, or stock balances are invalid.

---

## 4. Sub-Tab 3: `Approval` (`Material Issues (FIFO) → Approval`)

**Purpose:** Chief Engineer / Plant Manager authorization before physical FIFO stock deduction.

**Who uses it:** Chief Engineer / Plant Manager / Authorized Approver.

### What Happens Here
- Displays **`Validated`** Material Requisitions and Material Issue documents awaiting final approval.
- Approvers review the full document details (requester, destination, quantities, estimated FIFO value, and remarks).
- **Actions:**
  - **Approve:** Updates status from **`Validated`** → **`Approved`**, queuing the document for **Posting**.
  - **Reject:** Moves status to **`Rejected`**.
  - **Cancel Approved Requisition (with Mandatory Reason):** If an approved requisition was created by mistake or is no longer needed, an authorized user can cancel it by entering a mandatory cancellation reason.

---

## 5. Sub-Tab 4: `Unposted Document Edit` (`Material Issues (FIFO) → Unposted Document Edit`)

**Purpose:** Modify an unposted Material Issue before it is posted to the FIFO Stock Ledger.

### Eligible Statuses
- **`Draft`**
- **`Pending Validation`**
- **`Validated`**
- **`Approved`**

### Key Operations & Protections
- Clicking **Edit** opens the issue form pre-populated with all saved header fields, `Issue To` destination values, dates, remarks, and line items.
- When saving changes (`action=update_document`), the backend validates:
  - The document is **not** `Posted` (posted documents are strictly locked from editing).
  - Every line item has `quantity > 0`.
  - Every line item has sufficient active FIFO stock (`SUM(remaining_quantity) >= reqQty`).

---

## 6. Sub-Tab 5: `Unposted Cancellation` (`Material Issues (FIFO) → Unposted Cancellation`)

**Purpose:** Cancel or discard an unposted Material Issue that should not proceed to posting.

### Eligible Statuses
- `Draft`, `Pending Validation`, `Validated`, `Approved`, `Cancelled`, `Rejected`

### Impact
- Removes or cancels the unposted record in `unposted_documents`.
- **Zero Stock Impact:** Since the document was never posted, `fifo_batches`, `inventory_transactions`, `issue_grn_allocations`, and requisition `issued_qty` are completely untouched.

---

## 7. Final Step: `Posting` (`Inventory - FIFO → Posting`)

**Purpose:** Commit **`Approved`** Material Issues to the live FIFO Stock Ledger and deduct physical inventory.

### Pre-Posting Checks (`post_document`)
1. Document status must be **`Approved`**.
2. Document must contain at least one line item.
3. If linked to a Material Requisition (`requisition_id > 0`), requested quantities cannot exceed remaining open requisition quantities (`requested_qty - issued_qty`).
4. **PHV Freeze Guard (`FifoEngine::issueStock`):**
   - If any active batch (`remaining_quantity > 0`) for that SKU at the station has `freeze_status = 'frozen'` (under active Physical Verification), posting is **blocked** (`Stock movement is BLOCKED: SKU '...' has batches locked under active Physical Verification (PHV Frozen)`).

### Exact FIFO Deduction Mechanics (`FifoEngine::issueStock`)
Batches in `fifo_batches` are locked (`FOR UPDATE`) and ordered strictly oldest-first:
```sql
ORDER BY received_date ASC, id ASC
```

#### Worked Example (Multi-Batch FIFO Consumption)
Suppose **SKU `010101001`** has two active batches at Station 831:
- **Batch A** (`831.00/GRN/26/0001`, received `2026-01-10`): `6` units @ `Rs. 1,000.00`
- **Batch B** (`831.00/GRN/26/0004`, received `2026-02-05`): `10` units @ `Rs. 1,200.00`

If an issue is posted for **`8` units**:
1. **Batch A** is consumed first: `6` units deducted → `remaining_quantity = 0`, batch status becomes **`exhausted`** (`6 × 1,000 = Rs. 6,000.00`).
2. **Batch B** supplies the remaining `2` units → `remaining_quantity = 8`, batch status stays **`active`** (`2 × 1,200 = Rs. 2,400.00`).
3. **Total FIFO Issue Value:** `Rs. 8,400.00` (saved to `unposted_documents.invoice_total`).
4. **Audit & Reversal Records Created:**
   - `inventory_transactions`: Two `MATERIAL_ISSUE` rows (`POSTED`)—one per batch consumed.
   - `issue_grn_allocations`: Two `ACTIVE` allocation rows linking `document_no` → `batch_id`, `qty_deducted`, and `unit_cost` for exact FIFO reversal if ever cancelled.
5. **Requisition Update:**
   - Adds `8` to `material_requisition_items.issued_qty`.
   - Sets item status to `Completed` (if `issued_qty >= requested_qty`) or `Open`.
   - Sets requisition header status to **`Completed`** (if all items fulfilled) or **`Partially Issued`**.
6. **Document Status:** Updated to **`Posted`** with `posted_by` recorded.

---

## 8. Sub-Tab 6: `Posted Cancellation` (`Material Issues (FIFO) → Posted Cancellation`)

**Purpose:** Reverse a **`Posted`** Material Issue when an error is discovered after FIFO stock deduction.

### Exact Reversal Mechanics (`FifoEngine::cancelIssue` + `cancel_posted`)
1. **Validation & Idempotency Guard:**
   - Only **`Posted`** documents can be reversed.
   - Checks `issue_grn_allocations` (`status = 'CANCELLED'`) and `inventory_transactions` (`transaction_type = 'ISSUE_REVERSAL'`) to prevent double-cancellation.
2. **Exact Batch Restoration:**
   - Reads the `ACTIVE` rows from `issue_grn_allocations` (or legacy `MATERIAL_ISSUE` rows) for that `document_no`.
   - Locks each original `batch_id` in `fifo_batches` (`FOR UPDATE`), adds `qty_deducted` back to `remaining_quantity`, and sets batch status back to **`active`** (reviving any `exhausted` batch).
3. **Audit Trail:**
   - Inserts `ISSUE_REVERSAL` rows in `inventory_transactions` for each restored batch.
   - Marks `issue_grn_allocations` rows as **`CANCELLED`** with `cancelled_by` and `cancelled_at`.
4. **Requisition Restoration:**
   - Subtracts the cancelled quantities from `material_requisition_items.issued_qty` (floored at `0`).
   - Restores `material_requisitions.status` to **`Partially Issued`** (if other issues remain) or **`Approved`** (if `issued_qty` returns to `0`), unless the requisition is `Closed`.
5. **Document Status:** Updates `unposted_documents.status` from **`Posted`** to **`Cancelled`**.

---

## 9. Quick Troubleshooting Reference

| Message / Block | Cause | How to Resolve |
|---|---|---|
| `Document must be "Approved" before posting.` | Trying to post a `Draft`, `Pending Validation`, or `Validated` issue. | Complete **Validation** and **Approval** first. |
| `Stock movement is BLOCKED: SKU '...' has batches locked under active Physical Verification (PHV Frozen).` | An active PHV freeze session is locking that SKU's batches. | Complete or unfreeze the active PHV session before posting. |
| `Insufficient stock for SKU '...'.` | Total active `remaining_quantity` across non-exhausted batches is less than requested. | Reduce issue quantity or post a GRN first to add stock. |
| `Cannot post X units for SKU '...'. Only Y units remain on the Requisition.` | Issue quantity exceeds the requisition's remaining open balance. | Reduce quantity to `Y` or less. |
| `Posted documents cannot be edited. Use Posted Cancellation instead.` | Attempting to edit an already `Posted` issue. | Use **Posted Cancellation** to reverse it, then create a corrected issue. |
