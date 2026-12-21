<!-- Admin Lookup Add/Edit Modal (Section, Supplier, Cost Center) -->
<div id="adminLookupModal" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal" style="max-width: 440px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header" style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 id="adminLookupModalTitle" style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Add Item</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeModal('adminLookupModal')">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 20px 24px;">
      <input type="hidden" id="adminLookupType" value="">
      <input type="hidden" id="adminLookupId" value="0">
      <div id="adminLookupCodeGroup" style="margin-bottom: 14px;">
        <label class="frappe-label">Code <span style="color: #e02424;">*</span></label>
        <input type="text" id="adminLookupCode" class="frappe-control" placeholder="e.g. 831.10 or SEC-01">
      </div>
      <div style="margin-bottom: 14px;">
        <label class="frappe-label" id="adminLookupNameLabel">Name / Title <span style="color: #e02424;">*</span></label>
        <input type="text" id="adminLookupName" class="frappe-control" placeholder="Enter name or title">
      </div>
      <div>
        <label class="frappe-label">Status</label>
        <select id="adminLookupStatus" class="frappe-control frappe-select">
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
      </div>
    </div>
    <div class="desk-modal-footer" style="border-top: 1px solid #e2e8f0; padding: 14px 24px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeModal('adminLookupModal')">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.saveAdminLookup()">Save</button>
    </div>
  </div>
</div>

<!-- ==============================================================
     FRAPPE STOCK ENTRY SELECTION MODALS
     ============================================================== -->

<!-- Modal 1: Add Multiple Items -->
<div id="modalStockEntryAddMultiple" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal" style="max-width: 680px; width: 90%; border-radius: 8px; background: #fff;">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Add Multiple Items</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeAddMultipleModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 16px 20px;">
      <div style="margin-bottom: 12px;">
        <input type="text" id="seAddMultipleSearch" class="frappe-control"
          placeholder="Filter items by SKU, Part No, Description..." oninput="Desk.filterAddMultipleList(this.value)">
      </div>
      <div style="max-height: 320px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 6px;">
        <table class="frappe-table" id="seAddMultipleTable">
          <thead>
            <tr>
              <th style="width: 36px; text-align: center;"><input type="checkbox" id="seAddMultipleCheckAll"
                  onchange="Desk.toggleAddMultipleAll(this.checked)"></th>
              <th>Item Code / Description</th>
              <th style="width: 80px; text-align: center;">UOM</th>
              <th style="width: 110px; text-align: right;">Unit Rate</th>
            </tr>
          </thead>
          <tbody id="seAddMultipleBody"></tbody>
        </table>
      </div>
    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 12px 20px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeAddMultipleModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmAddMultiple()">Add Selected
        Items</button>
    </div>
  </div>
</div>

<!-- Modal 2: Get Items From Cost Center -->

<!-- Modal: Select Purchase Order with Predefined Suppliers -->
<div id="modalGetItemsFromPO" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal"
    style="max-width: 660px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Select Purchase Order &amp; Supplier
      </h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closePoSelectionModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 22px 26px;">

      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Predefined Supplier <span style="color: #e02424;">*</span></label>
        <select id="modalPoSupplierSelect" class="frappe-control frappe-select" style="font-weight: 500;"
          onchange="Desk.onModalSupplierChanged(this.value)">
          <option value="">-- Select Predefined Supplier --</option>
        </select>
      </div>

      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Target Warehouse</label>
        <select id="modalPoWarehouseSelect" class="frappe-control frappe-select" style="width: 100%; max-width: 100%;">
          <option value="" selected>-- Select Warehouse --</option>
          <?php if (!empty($departments)): foreach ($departments as $dept): if (($dept['status'] ?? '') === 'active'):
            $whLabel = trim(($dept['code'] ?? '') . ' -- ' . ($dept['name'] ?? ''), ' -');
          ?>
            <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
          <?php endif; endforeach; endif; ?>
        </select>
      </div>

      <div style="margin-bottom: 8px;">
        <label class="frappe-label">Purchase Order Ref <span style="color: #e02424;">*</span></label>
        <input type="text" id="modalPoRefInput" class="frappe-control" placeholder="e.g. PO-2026-081"
          value="PO-2026-081">
      </div>

    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closePoSelectionModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmGetItemsFromPO()">Apply to Stock
        Entry</button>
    </div>
  </div>
</div>

<div id="modalGetItemsFromCostCenter" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal"
    style="max-width: 540px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Select Receipt Dept</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeCostCenterSelectionModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 22px 26px;">
      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Receipt Dept <span style="color: #e02424;">*</span></label>
        <select id="modalCostCenterSelector" class="frappe-control frappe-select"
          style="font-weight: 500; width: 100%;">
          <option value="">-- Select Receipt Dept --</option>
        </select>
      </div>
      <div>
        <label class="frappe-label">Target Warehouse</label>
        <select id="modalCostCenterWarehouseSelect" class="frappe-control frappe-select"
          style="width: 100%; max-width: 100%;">
          <option value="" selected>-- Select Warehouse --</option>
          <?php if (!empty($departments)): foreach ($departments as $dept): if (($dept['status'] ?? '') === 'active'):
            $whLabel = trim(($dept['code'] ?? '') . ' -- ' . ($dept['name'] ?? ''), ' -');
          ?>
            <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
          <?php endif; endforeach; endif; ?>
        </select>
      </div>
    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeCostCenterSelectionModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmGetItemsFromCostCenter()">Apply
        Receipt Dept</button>
    </div>
  </div>
</div>

<!-- Modal 5: Search Station & Master Codebase for No-Code Requisition Item -->
<div id="issueNoCodeSearchModal" class="desk-modal-backdrop" style="display: none; position: fixed; inset: 0; align-items: center; justify-content: center; background: rgba(15, 23, 42, 0.45); z-index: 10050; padding: 16px;">
  <div class="desk-modal" style="max-width: 980px; width: 95%; max-height: 92vh; display: flex; flex-direction: column; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.22); overflow: hidden;">
    <div class="desk-modal-header" style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; flex-shrink: 0;">
      <div>
        <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a;">Search Codebase for Requested Item</h3>
        <div id="issueNoCodeSearchSubtitle" style="font-size: 12px; color: #64748b; margin-top: 2px;"></div>
      </div>
      <button type="button" class="desk-modal-close" onclick="Desk.closeNoCodeSearchModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 18px 22px; overflow-y: auto;">
      <div style="display: flex; gap: 8px; margin-bottom: 14px;">
        <input type="text" id="issueNoCodeSearchInput" class="frappe-control" placeholder="Search by item name or code..."
          oninput="Desk.onNoCodeSearchInput(this.value)" style="flex: 1;">
        <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.runNoCodeSearch(document.getElementById('issueNoCodeSearchInput').value)">Search</button>
      </div>

      <!-- 1. Power Station Codebase -->
      <div style="margin-bottom: 16px;">
        <div style="font-size: 12.5px; font-weight: 700; color: #0f766e; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center;">
          <span>1. Power Station Codebase (Already Added to This Station)</span>
          <span id="noCodeStationCount" class="desk-badge badge-draft">0</span>
        </div>
        <div id="noCodeStationResults" style="border: 1px solid #e2e8f0; border-radius: 6px; max-height: 240px; overflow-y: auto; background: #fff;"></div>
      </div>

      <!-- 2. Global Master Catalog & Requested Codes -->
      <div style="margin-bottom: 14px;">
        <div style="font-size: 12.5px; font-weight: 700; color: #1d4ed8; margin-bottom: 6px; display: flex; justify-content: space-between; align-items: center;">
          <span>2. Global Master Catalog &amp; Requested Codes (Not Yet in Station)</span>
          <span id="noCodeMasterCount" class="desk-badge badge-draft">0</span>
        </div>
        <div id="noCodeMasterResults" style="border: 1px solid #e2e8f0; border-radius: 6px; max-height: 320px; overflow-y: auto; background: #fff;"></div>
      </div>

      <!-- 3. Request New Code Fallback -->
      <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 10px 12px; background: #fef9c3; border: 1px solid #fde047; border-radius: 6px; flex-wrap: wrap;">
        <div style="font-size: 12px; color: #854d0e;">
          Not found in Power Station Codebase or Global Master?
        </div>
        <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background: #b45309;" onclick="Desk.requestNewCodeFromNoCodeSearch()">
          + Request New Code
        </button>
      </div>
    </div>
  </div>
</div>

<!-- Modal 4: Get Items From Section -->
<div id="modalGetItemsFromSection" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal"
    style="max-width: 540px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 10px 30px rgba(0,0,0,0.18);">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center;">
      <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #1f272e;">Select Section</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeSectionSelectionModal()">&times;</button>
    </div>
    <div class="desk-modal-body" style="padding: 22px 26px;">
      <div style="margin-bottom: 16px;">
        <label class="frappe-label">Section <span style="color: #e02424;">*</span></label>
        <select id="modalSectionSelector" class="frappe-control frappe-select" style="font-weight: 500; width: 100%;">
          <option value="">-- Select Section --</option>
        </select>
      </div>
      <div>
        <label class="frappe-label">Target Warehouse</label>
        <select id="modalSectionWarehouseSelect" class="frappe-control frappe-select"
          style="width: 100%; max-width: 100%;">
          <option value="" selected>-- Select Warehouse --</option>
          <?php if (!empty($departments)): foreach ($departments as $dept): if (($dept['status'] ?? '') === 'active'):
            $whLabel = trim(($dept['code'] ?? '') . ' -- ' . ($dept['name'] ?? ''), ' -');
          ?>
            <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
          <?php endif; endforeach; endif; ?>
        </select>
      </div>
    </div>
    <div class="desk-modal-footer"
      style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 8px;">
      <button type="button" class="frappe-btn" onclick="Desk.closeSectionSelectionModal()">Cancel</button>
      <button type="button" class="frappe-btn frappe-btn-primary" onclick="Desk.confirmGetItemsFromSection()">Apply
        Section</button>
    </div>
  </div>
</div>

<!-- Modal 5: Request & Add New Item Code -->
<div id="modalRequestItemCode" class="desk-modal-backdrop"
  style="display: none; align-items: center; justify-content: center; z-index: 1050;">
  <div class="desk-modal"
    style="max-width: 600px; width: 92%; border-radius: 8px; background: #fff; box-shadow: 0 16px 36px rgba(0,0,0,0.22); overflow: hidden;">
    <div class="desk-modal-header"
      style="border-bottom: 1px solid #e2e8f0; padding: 16px 24px; display: flex; justify-content: space-between; align-items: center; background: #fafbfc;">
      <div style="display: flex; align-items: center; gap: 10px;">
        <span
          style="display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; background: #eef2ff; color: #4338ca; border-radius: 6px; font-weight: 700; font-size: 15px;">➕</span>
        <div>
          <h3 style="font-size: 15px; font-weight: 700; margin: 0; color: #0f172a;">Request &amp; Add New Item Code</h3>
          <div style="font-size: 12px; color: #64748b; margin-top: 2px;">Register an unlisted material so you can
            continue this Stock Entry immediately.</div>
        </div>
      </div>
      <button type="button" class="desk-modal-close" onclick="Desk.closeRequestItemCodeModal()"
        style="font-size: 20px; line-height: 1;">&times;</button>
    </div>
    <form id="formRequestItemCode" onsubmit="event.preventDefault(); Desk.submitRequestItemCode();">
      <div class="desk-modal-body" style="padding: 22px 26px; max-height: calc(85vh - 130px); overflow-y: auto;">

        <div style="margin-bottom: 16px;">
          <label class="frappe-label">Material / Item Name <span style="color: #e02424;">*</span></label>
          <input type="text" id="reqItemName" class="frappe-control" placeholder="e.g. Centrifugal Pump Impeller 125mm"
            required style="width: 100%;">
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
          <div>
            <label class="frappe-label">Suggested Code / SKU (Optional)</label>
            <input type="text" id="reqItemCode" class="frappe-control" placeholder="Auto-generated if empty"
              style="width: 100%;">
            <div style="font-size: 11px; color: #64748b; margin-top: 3px;">Leave blank to auto-generate CEB tier code.
            </div>
          </div>
          <div>
            <label class="frappe-label">Category / Classification <span style="color: #e02424;">*</span></label>
            <select id="reqItemCategory" class="frappe-control frappe-select" style="width: 100%;">
              <option value="Mechanical" selected>Mechanical Spares (Tier 1)</option>
              <option value="Electrical">Electrical Spares (Tier 2)</option>
              <option value="Civil">Civil Engineering (Tier 3)</option>
              <option value="Consumable">Consumables &amp; Hardware (Tier 4)</option>
              <option value="Lubricant">Chemical &amp; Lubricants (Tier 5)</option>
              <option value="Instrumentation">Instrumentation &amp; Control (Tier 6)</option>
            </select>
          </div>
        </div>

        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
          <div>
            <label class="frappe-label">Unit of Measure (UOM) <span style="color: #e02424;">*</span></label>
            <select id="reqItemUom" class="frappe-control frappe-select" style="width: 100%;">
              <option value="Nos" selected>Nos (Each / Units)</option>
              <option value="Sets">Sets</option>
              <option value="Liters">Liters</option>
              <option value="Meters">Meters</option>
              <option value="Kg">Kg</option>
              <option value="Rolls">Rolls</option>
              <option value="Bottles">Bottles</option>
              <option value="Packs">Packs</option>
              <option value="Tins">Tins</option>
              <option value="Pairs">Pairs</option>
            </select>
          </div>
          <div>
            <label class="frappe-label">Estimated Unit Cost (LKR)</label>
            <input type="number" step="0.01" min="0" id="reqItemPrice" class="frappe-control" placeholder="0.00"
              style="width: 100%;">
          </div>
        </div>

        <div style="margin-bottom: 12px;">
          <label class="frappe-label">Technical Specification / Notes (Optional)</label>
          <textarea id="reqItemSpecs" class="frappe-control"
            style="width: 100%; height: 60px; padding: 6px 10px; resize: vertical;"
            placeholder="Part number, model, brand, or justification..."></textarea>
        </div>

        <div
          style="background: #f1f5f9; border-radius: 6px; padding: 10px 14px; font-size: 11.5px; color: #475569; display: flex; align-items: center; gap: 8px;">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2">
            <circle cx="12" cy="12" r="10" />
            <line x1="12" y1="16" x2="12" y2="12" />
            <line x1="12" y1="8" x2="12.01" y2="8" />
          </svg>
          <span>This code will be added to the material database and immediately inserted into your active items table
            row.</span>
        </div>

      </div>
      <div class="desk-modal-footer"
        style="border-top: 1px solid #e2e8f0; padding: 14px 26px; display: flex; justify-content: flex-end; gap: 10px; background: #fafbfc;">
        <button type="button" class="frappe-btn" onclick="Desk.closeRequestItemCodeModal()">Cancel</button>
        <button type="submit" class="frappe-btn frappe-btn-primary" id="reqItemSubmitBtn"
          style="background: #18181b; color: #fff; font-weight: 600; padding: 8px 20px;">
          Save &amp; Add to Table
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Cancel Approved Material Requisition Modal (Reason Required) -->
<div id="cancelRequisitionReasonModal" class="desk-modal-backdrop" style="display: none;">
  <div class="desk-modal" style="max-width: 480px; width: 92%;">
    <div class="desk-modal-header">
      <h3 class="desk-modal-title" style="color: #b91c1c;">Cancel Approved Material Requisition</h3>
      <button type="button" class="desk-modal-close" onclick="Desk.closeModal('cancelRequisitionReasonModal')">&times;</button>
    </div>
    <form onsubmit="event.preventDefault(); Desk.submitCancelRequisitionWithReason();">
      <div class="desk-modal-body" style="padding: 18px 22px;">
        <input type="hidden" id="cancelReqReasonId" value="">
        <p style="margin: 0 0 12px 0; font-size: 13px; color: #334155;">
          You are about to cancel Approved Requisition <strong id="cancelReqReasonDocNo"></strong>. Please enter a reason for cancellation.
        </p>
        <label class="frappe-label">Cancel Reason <span style="color: #e02424;">*</span></label>
        <textarea id="cancelReqReasonInput" class="frappe-control" rows="3" required
          style="width: 100%; height: auto; padding: 8px 10px; resize: vertical;"
          placeholder="Enter reason for cancelling this approved request..."></textarea>
      </div>
      <div class="desk-modal-footer" style="padding: 12px 22px; display: flex; justify-content: flex-end; gap: 10px; border-top: 1px solid #e2e8f0;">
        <button type="button" class="desk-btn desk-btn-default" onclick="Desk.closeModal('cancelRequisitionReasonModal')">Close</button>
        <button type="submit" class="desk-btn desk-btn-danger" style="font-weight: 600;">Confirm Cancel Request</button>
      </div>
    </form>
  </div>
</div>

