# Material Issues (FIFO) Module — End-to-End Operational Guide

This guide explains the complete **Material Issues (FIFO)** workflow in the FIFO ERP system, covering every sub-tab under **Material Issues (FIFO)** and the final **Posting** step that deducts stock from the oldest active FIFO batches.

---

## Material Issue Lifecycle Overview

```text
Request Materials (Material Requisition)
  └──▶ Validation (Validated) ──▶ Approval (Approved)
         └──▶ Material Issues (FIFO) → Entry (Draft / Pending Validation)
                ├──▶ Validation (Storekeeper FIFO Stock Check)
                │      └──▶ Approval (Chief Engineer / Plant Manager Sign-Off)
                │             └──▶ Posting (Posted ──▶ FIFO Stock Deducted)
                │                    └──▶ Posted Cancellation (Cancelled + Stock Restored)
                ├──▶ Unposted Document Edit (Modify Draft / Pending / Validated / Approved)
                └──▶ Unposted Cancellation (Cancel / Discard before Posting)
```

---

## 1. Entry (`Material Issues (FIFO) → Entry`)

**Purpose:** Create a Material Issue document against an **Approved** (or **Partially Issued**) Material Requisition and submit it into the issue workflow.

### Key Operations
1. **Select Document Profile & Material Requisition:**
   - Choose the **Document Profile** (`#issueDocProfileSelect`).
   - Select an **Approved Material Requisition** (`#issueRequisitionSelect`). Selecting a requisition automatically loads the requester's details, requested items, and remaining open quantities.
2. **Destination / Issue To Details:**
   - Choose **Issue To** (`Cost Center`, `Warehouse`, `My Project`, or `Section`) and select the corresponding destination code (`Project Dest Dept` / `Cost Center`, `Warehouse to Issue`, `My Project`, or `Section`).
   - Set **Delivery Date** and **Accounting Date (`Acc Date`)**.
3. **Line Items & FIFO Availability Check:**
   - Review or adjust issue quantities for each requested SKU.
   - Quantities must be greater than `0` and cannot exceed either the remaining open quantity on the requisition or the physical available stock in active `fifo_batches`.
4. **Remarks & Save / Submit:**
   - Add issuer **Remarks / Note**.
   - **Save as Draft:** Saves the issue in `Draft` status.
   - **Submit for Validation:** Moves the issue to `Pending Validation` for storekeeper verification.
5. **Status Tracking Table (Bottom Panel):**
   - Tracks in-progress issues (`Draft`, `Pending Validation`, `Validated`, `Approved`) and linked posted issues for the selected requisition.

---

## 2. Validation (`Material Issues (FIFO) → Validation`)

**Purpose:** Storekeeper verification of requested quantities and active FIFO stock balances before final approval.

**Who uses it:** Storekeeper / Technical Validator (DOA role separate from Entry/Approval).

### Key Operations
- Displays **Material Requisitions** and **Material Issue** documents pending validation (`Pending Validation`).
- The validator inspects the full request/issue details (requester, destination/cost center, requested items, and available FIFO stock).
- **Actions:**
  - **Validate:** Certifies stock availability and request details; moves status to **`Validated`** for **Approval**.
  - **Reject / Return:** Halts the document if stock or request details are invalid.

---

## 3. Approval (`Material Issues (FIFO) → Approval`)

**Purpose:** Chief Engineer / Plant Manager authorization prior to deducting spares from FIFO stock.

**Who uses it:** Authorized Approver (Chief Engineer / Plant Manager).

### Key Operations
- Displays **`Validated`** requisitions and issue documents awaiting final sign-off.
- Approvers can inspect all destination, reference, and item details.
- **Actions:**
  - **Approve:** Authorizes the issue and updates status to **`Approved`**, making it ready for **Posting**. (Approved requisitions can also be cancelled with a mandatory reason if required.)
  - **Reject:** Denies authorization with remarks.

---

## 4. Unposted Document Edit (`Material Issues (FIFO) → Unposted Document Edit`)

**Purpose:** Modify an unposted Material Issue **before** it is posted to the FIFO Stock Ledger.

### Key Operations
- Lists all unposted issue documents in **`Draft`**, **`Pending Validation`**, **`Validated`**, or **`Approved`** status.
- Clicking **Edit** loads the issue into the editor so authorized users can update dates, destination/cost center details, line item quantities (validated live against active FIFO batch quantities), and remarks.
- **Restriction:** **`Posted`** issues cannot be edited (use **Posted Cancellation** instead).

---

## 5. Unposted Cancellation (`Material Issues (FIFO) → Unposted Cancellation`)

**Purpose:** Cancel or discard an unposted Material Issue created by mistake or no longer required, **prior to FIFO posting**.

### Key Operations
- Lists unposted documents (`Draft`, `Pending Validation`, `Validated`, `Approved`, `Cancelled`, `Rejected`).
- Cancelling/discarding an unposted issue removes or marks it cancelled **without deducting or altering `fifo_batches` or requisition issued quantities**.

---

## 6. Posting (`Inventory - FIFO → Posting`) *(Final FIFO Deduction Step)*

**Purpose:** Officially post **`Approved`** Material Issues and deduct stock using **First-In, First-Out (FIFO)** valuation.

### Key Operations
- Only documents in **`Approved`** status can be posted.
- On **Post** (`FifoEngine::issueStock`):
  1. Validates that requested quantities do not exceed the remaining open quantities on any linked Material Requisition.
  2. Deducts stock starting from the **oldest active batch** in `fifo_batches` for each SKU, moving sequentially to newer batches if needed.
  3. Calculates the exact total FIFO issue value and updates `invoice_total` on the document.
  4. Updates the linked Material Requisition (`issued_qty` per item, and requisition status to **`Partially Issued`** or **`Completed`**).
  5. Marks the issue document as **`Posted`** and records the posting user.

---

## 7. Posted Cancellation (`Material Issues (FIFO) → Posted Cancellation`)

**Purpose:** Reverse a **`Posted`** Material Issue if an error is discovered after FIFO stock was already deducted.

### Key Operations
- Lists only **`Posted`** Material Issues.
- Clicking **Cancel Posted** executes `FifoEngine::cancelIssue()`:
  1. Restores the deducted quantities back into the corresponding `fifo_batches` with an audit reversal entry.
  2. Reduces `issued_qty` on the linked `material_requisition_items` and restores the requisition status back to **`Approved`** or **`Partially Issued`** (unless `Closed`).
  3. Updates the issue document status from **`Posted`** to **`Cancelled`**.
