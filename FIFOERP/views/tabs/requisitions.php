<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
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
          <h3 style="margin:0 0 10px 0; font-size:1rem; color:#0f172a;">1. GRN (Goods Receipt) â€” All Sub-parts Flow</h3>
          <div id="monitorGrnPipeline" style="display:flex; flex-wrap:wrap; gap:8px; align-items:center; font-size:0.82rem;"></div>
          <div style="margin-top:10px; font-size:0.78rem; color:#64748b;">
            Side Flows: <strong>Unposted Document Edit</strong> &bull; <strong>Unposted Cancellation</strong> &bull; <strong>Posted Cancellation</strong>
          </div>
        </div>
        <div class="desk-card" style="padding:18px;">
          <h3 style="margin:0 0 10px 0; font-size:1rem; color:#0f172a;">2. Material Issue â€” All Sub-parts Flow</h3>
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
          <div style="font-size: 13px;">Editing Requisition <strong id="reqEditBannerNo"></strong> (Unverified â€” changes will update this request)</div>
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

