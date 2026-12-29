# Request Materials & Sent Material Requests — In-Depth Operational & Technical User Guide

This manual provides a complete, step-by-step operational and system-level reference for **Request Materials** and **Sent Material Requests** in the FIFO ERP system. It is designed for Station Requesters, Engineers, Storekeepers, Validators, and Approvers.

---

## 1. End-to-End Requisition Lifecycle

A **Material Requisition (`REQ-YYYY-XXXX`)** is the formal request created by a station user before any **Material Issue (FIFO)** can be posted.

```text
[1] Request Materials (Station User / Requester)
      ├─▶ Save as Draft              ──▶ Status: Draft
      └─▶ Submit Requisition         ──▶ Status: Pending Validation
                                              │
                                              ▼
[2] Validation (Material Issues → Validation)
      ├─▶ Validate                   ──▶ Status: Validated
      └─▶ Cancel                     ──▶ Status: Cancelled
                                              │
                                              ▼
[3] Approval (Material Issues → Approval)
      ├─▶ Approve                    ──▶ Status: Approved
      └─▶ Cancel                     ──▶ Status: Cancelled
                                              │
                                              ▼
[4] Material Issues (FIFO) → Entry & Posting (Storekeeper)
      ├─▶ Partial Issue Posted       ──▶ Status: Partially Issued
      ├─▶ Full Issue Posted          ──▶ Status: Completed
      ├─▶ Short-Close Remaining Qty  ──▶ Status: Closed
      └─▶ Cancel (if 0 issued)       ──▶ Status: Cancelled (Mandatory Reason)

[5] Sent Material Requests (Requester Tracking & Management)
      └─▶ View filled details, Edit/Delete (Draft / Pending Validation),
          Map unlisted codes, or Cancel Approved (0 issued) with reason
```

---

## 2. Tab 1: `Request Materials`

**Purpose:** Allow station staff or engineers to request spares, consumables, or unlisted items from stores with full destination, cost center, and reference tracking.

### Step-by-Step Field Guide

1. **Dates** *(Required)*
   - **Current Date (`#reqDeliveryDate`):** System date (read-only) recording when the request was initiated.
   - **Required Date (`#reqDateInput`):** Target date by which the requested materials are needed.

2. **Request To (`#reqIssueToSelect`) & Select Warehouse (`#reqWarehouseSelect`)** *(Required)*
   - **Select Warehouse:** Choose the issuing store/warehouse at the power station.
   - **Request To** controls the dynamic destination section (`#reqIssueToDynamicSection`):
     - **Cost Center:** Reveals **Dept Id** (`#reqIssueToCostCenterSelect`) to select the station/corporate cost center code.
     - **Warehouse:** Uses the selected **Warehouse** directly.
     - **My Project:** Reveals **My Project** (`#reqIssueToMyProjectSelect`) to select a project code.
     - **Section:** Reveals **Section** (`#reqIssueToSectionSelect`) and **Cost Code** (`#reqIssueToCostCodeSelect`) to select the station's active cost code.

3. **Reference Fields**
   - **REF 1 (`#reqRef1`)** and **REF 2 (`#reqRef2`)** are shown by default.
   - Enabling **Extra References (`#reqExtraRefToggle`)** reveals **REF 3** and **REF 4** for additional work-order, job, or tracking numbers.
   - **Requester / Party / Work Order / Department / Remarks:** Filled as applicable for storekeeper and DOA review.

4. **Requested Line Items**
   - Search and select registered Station/Master Item Codes (or submit an unlisted item description if permitted, which can later be mapped to a Master Code via `map_requisition_item_code`).
   - Enter **Requested Quantity** (`requested_qty > 0`) and **UoM**.
   - **Validation Rule:** At least one valid item with `quantity > 0` is required (`create_requisition`).

5. **Save / Submit Actions**
   - **Save as Draft (`is_draft = 1`):** Saves the requisition in **`Draft`** status so the requester can edit or complete it later.
   - **Submit Requisition (`is_draft = 0`):** Generates a unique `REQ-YYYY-XXXX` reference and places it in **`Pending Validation`**.

---

## 3. Tab 2: `Sent Material Requests`

**Purpose:** Provide requesters and station staff with a live tracking dashboard for all Material Requisitions submitted at their station.

### Key Capabilities
1. **Live Status Tracking:**
   - Displays every requisition (`REQ-YYYY-XXXX`), **Required Date**, **Dept / Cost Center** (full selected text), **Requested Items & Quantities (`requested_qty` vs `issued_qty`)**, and **Current Status**:
     - `Draft`
     - `Pending Validation`
     - `Validated`
     - `Approved`
     - `Partially Issued`
     - `Completed`
     - `Closed`
     - `Cancelled`

2. **View Request Details (Clean Filled-Only View):**
   - Clicking **Details / View** displays all **filled** requisition fields (skipping blank/unused fields), including full **Dept Id / Cost Center / Project / Section / Cost Code** details, references (`REF 1`–`REF 4`), item breakdown (`requested_qty`, `issued_qty`, remaining qty), and linked Material Issues.

3. **Edit & Resubmit (`update_requisition`):**
   - Available **only** while the requisition is in **`Draft`** or **`Pending Validation`** status.
   - Clicking **Edit** opens the **Request Materials** form with an edit banner (`#reqEditBanner`) showing the requisition number so you can update dates, destination, references, or items.
   - Once **`Validated`**, **`Approved`**, **`Partially Issued`**, **`Completed`**, or **`Closed`**, editing is blocked.

4. **Delete / Cancel Unverified Requisition (`delete_requisition`):**
   - Available while status is **`Draft`** or **`Pending Validation`**.
   - Permanently deletes the unverified requisition and its line items (`material_requisition_items`).

5. **Cancel an Approved Requisition (`update_requisition_status` → `Cancelled`):**
   - If an **`Approved`** requisition was raised by mistake (and **`issued_qty = 0`** across all items), it can be cancelled from **Sent Material Requests** (or Approval).
   - **Mandatory Cancel Reason:** The system requires a non-empty `cancel_reason` before setting status to `Cancelled` (with `cancelled_by` and `cancelled_at` logged).
   - **Guard:** If any quantity has already been issued (`SUM(issued_qty) > 0`), cancellation is blocked—use **Close** instead.

6. **Map Unlisted Item to Master Code (`map_requisition_item_code`):**
   - If a requisition line item was initially entered without a formal code (`UNLISTED-REQ`), authorized users can map it to an active Master/Station SKU before issuing (blocked only if `Closed` or `Cancelled`).

---

## 4. How Requisitions Connect to Material Issues (FIFO)

1. **Validation & Approval:**
   - Requisitions in `Pending Validation` appear in **Material Issues (FIFO) → Validation** (`Pending Validation` → `Validated`).
   - Requisitions in `Validated` appear in **Material Issues (FIFO) → Approval** (`Validated` → `Approved`).
2. **Issuing Against the Requisition (`Material Issues → Entry`):**
   - Once **`Approved`** (or **`Partially Issued`**), the requisition appears in the **Approved Material Requisition** dropdown in **Material Issues (FIFO) → Entry**.
   - Selecting it auto-fills requester details, references, and remaining open quantities (`requested_qty - issued_qty`).
3. **Automatic Quantity & Status Updates on Posting:**
   - When an Issue is **`Posted`**, `issued_qty` is incremented on each matching `material_requisition_items` row:
     - If `issued_qty >= requested_qty`, the item status becomes **`Completed`**; otherwise **`Open`**.
     - If all items are `Completed`, the requisition header becomes **`Completed`**; otherwise **`Partially Issued`**.
4. **Short-Closing (`Closed`):**
   - If a `Partially Issued` or `Approved` requisition will not receive further issues, **Close** records `closed_unissued_qty = requested_qty - issued_qty`, sets `requested_qty = issued_qty`, marks items and header **`Closed`**, and prevents further edits or issues.
5. **Reversal on Posted Issue Cancellation:**
   - If a `Posted` issue is later reversed via **Posted Cancellation**, `issued_qty` is reduced back down and the requisition status automatically reverts to **`Partially Issued`** or **`Approved`** (unless `Closed`).

---

## 5. Quick Troubleshooting Reference

| Message / Block | Cause | How to Resolve |
|---|---|---|
| `Edit not allowed: Requisition ... is already 'Validated' / 'Approved'.` | Requisition has already moved past `Draft` / `Pending Validation`. | Cancel the requisition (if unissued) and create a new one, or handle via Store/Approver. |
| `A cancel reason is required to cancel an Approved requisition.` | Trying to cancel an `Approved` requisition with an empty reason. | Enter a clear cancellation reason. |
| `Items have already been issued against this requisition. Please Close it instead of cancelling.` | At least one `Posted` issue already deducted stock (`issued_qty > 0`). | Use **Close** to short-close the remaining balance, or reverse the posted issue first via **Posted Cancellation**. |
| `This Requisition is already Closed and cannot be modified.` | Requisition was finalized as `Closed`. | Create a new Material Requisition if additional materials are needed. |
