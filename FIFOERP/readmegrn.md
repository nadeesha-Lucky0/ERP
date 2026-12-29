# Receipts (GRN) Module — End-to-End Operational Guide

This guide explains the complete **Goods Received Note (GRN)** workflow in the FIFO ERP system, covering every sub-tab under **Receipts (GRN)** and the final **Posting** step into the FIFO Stock Ledger.

---

## GRN Lifecycle Overview

```text
Entry (Draft / Pending Validation)
  ├──▶ Validation (Validated)
  │      └──▶ Approval (Approved)
  │             └──▶ Posting (Posted ──▶ Active FIFO Stock Batches)
  │                    └──▶ Posted Cancellation (Cancelled + Stock Reversed)
  ├──▶ Unposted Document Edit (Modify Draft / Pending / Validated / Approved)
  └──▶ Unposted Cancellation (Cancel / Discard before Posting)
```

---

## 1. Entry (`Receipts (GRN) → Entry`)

**Purpose:** Create a new Goods Received Note (GRN) for incoming spares, consumables, or materials and submit it into the approval workflow.

### Key Operations
1. **Header & Source Selection:**
   - Select **Document Type / Profile**, **Target Warehouse**, **Delivery Date**, and **Accounting Date**.
   - Choose **Base On / Receipt From**:
     - **Purchase Order:** Enter PO Reference and select the Supplier.
     - **Cost Center / Section / My Project:** Select the applicable Cost Center, Section, or Project code.
2. **Line Items (`#grnItemsTable`):**
   - Search and add registered Master/Station Item Codes, enter received **Quantity**, **Unit Cost**, and **Bin / Bay Location**.
3. **Taxes, Charges & Totals:**
   - Enter **NBT**, **VAT**, **Transport**, and **Other Costs** (with **Exclude** options if not added to unit cost), plus **Discount** (`Amount` or `%`) and **Single Material** flag if applicable.
4. **Reference Data & Remarks:**
   - Fill in **Invoice Date**, **Purchase Order No**, **Invoice No / Delivery Note**, **Supplier Consignment Ref**, and **Remarks**.
5. **Save / Submit:**
   - **Save as Draft:** Saves the GRN in `Draft` status for later completion.
   - **Submit for Validation:** Moves the GRN to `Pending Validation` so it appears in the **Validation** queue.
6. **Status Tracking Table (Bottom Panel):**
   - Displays all in-progress unposted GRNs (`Draft`, `Pending Validation`, `Validated`, `Approved`) with live **Drafts** and **In Progress** counters.

---

## 2. Validation (`Receipts (GRN) → Validation`)

**Purpose:** Technical and store audit verification before management approval.

**Who uses it:** Store / Technical Validator (DOA role separate from Entry).

### Key Operations
- Displays all GRNs with status **`Pending Validation`**.
- The validator opens and inspects the **full GRN details** (header, supplier/cost center details, line items, quantities, unit prices, taxes, and invoice/PO references).
- **Actions:**
  - **Validate:** Certifies that the physical delivery and documentation match; changes status to **`Validated`** and moves the document to **Approval**.
  - **Reject / Return:** Stops progression if quantities, codes, or documents are incorrect.

---

## 3. Approval (`Receipts (GRN) → Approval`)

**Purpose:** Final management / Chief Engineer authorization before stock is committed to the live FIFO ledger.

**Who uses it:** Authorized Approver (e.g., Chief Engineer / Station Approver).

### Key Operations
- Displays all GRNs with status **`Validated`**.
- The approver reviews the complete consignment details and totals.
- **Actions:**
  - **Approve:** Grants electronic sign-off and updates status to **`Approved`**. The GRN is now queued for **Posting**.
  - **Reject:** Rejects the consignment with remarks if authorization is withheld.

---

## 4. Unposted Document Edit (`Receipts (GRN) → Unposted Document Edit`)

**Purpose:** Correct or update any GRN **before** it has been posted to the FIFO Stock Ledger.

### Key Operations
- Lists all unposted GRNs in **`Draft`**, **`Pending Validation`**, **`Validated`**, or **`Approved`** status.
- Clicking **Edit** opens the GRN form pre-filled with existing data so authorized users can update:
  - Target warehouse, dates, supplier/PO or cost center references
  - Line items, quantities, unit prices, taxes, discounts, and remarks
- **Restriction:** Once a GRN is **`Posted`**, editing is blocked (use **Posted Cancellation** instead).

---

## 5. Unposted Cancellation (`Receipts (GRN) → Unposted Cancellation`)

**Purpose:** Cancel or discard an unposted GRN that was created in error or is no longer needed, **prior to stock posting**.

### Key Operations
- Displays unposted documents (`Draft`, `Pending Validation`, `Validated`, `Approved`, `Cancelled`, `Rejected`).
- Cancelling/discarding an unposted GRN removes or marks it cancelled **without affecting `fifo_batches` or stock balances**, because no inventory has been posted yet.

---

## 6. Posting (`Inventory - FIFO → Posting`) *(Final Commit Step)*

**Purpose:** Officially post **`Approved`** GRNs into the live **FIFO Stock Ledger**.

### Key Operations
- Only documents in **`Approved`** status can be posted.
- On **Post**:
  1. Allocates the station's formatted **GRN Batch Number** (e.g., `831.00/GRN/26/0000`) via `FifoEngine::allocateGrnBatchNumber()`.
  2. Creates active stock batches in `fifo_batches` (`FifoEngine::receiveStock`) with received quantity, unit cost, bin location, and receipt date.
  3. Updates the document status to **`Posted`** and records the posting user.

---

## 7. Posted Cancellation (`Receipts (GRN) → Posted Cancellation`)

**Purpose:** Reverse a **`Posted`** GRN if an error is discovered after the stock was already committed to the FIFO ledger.

### Key Operations
- Lists only **`Posted`** GRNs.
- Clicking **Cancel Posted** executes `FifoEngine::cancelGrn()`:
  1. Reverses the stock batch/quantities from `fifo_batches` with an audit trail.
  2. Updates the GRN status from **`Posted`** to **`Cancelled`**.
  3. **Batch Number Rule:** The cancelled GRN's 4-digit batch sequence remains retired (idle) and is **never reused** by future GRNs, preserving strict audit continuity.
