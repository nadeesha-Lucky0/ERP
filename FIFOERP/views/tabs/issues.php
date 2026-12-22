<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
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

            <input type="hidden" name="series" id="issueSeries" value="MAT-REQ-.YYYY.-">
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
                <div id="issueRefGroup3">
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
                <span style="font-size: 11.5px; color: #15803d;">Each scan verifies against the selected Requisition &amp; marks the checklist âœ“</span>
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
            <h3 class="desk-card-title" id="issueReqApprovalTitle">Material Requisitions â€” Validation &amp; Approval</h3>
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
