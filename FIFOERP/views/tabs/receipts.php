<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
    <div id="tab-receipts" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Receipts (GRN) Management</h1>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadReceipts()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>



      <!-- In-Body Receipts Entry Form (Modern Frappe/ERPNext Desk Design System) -->
      <style>
        .grn-card {
          margin-bottom: 24px;
          padding: 24px 28px;
          border: 1px solid var(--border);
          border-radius: var(--radius-md);
          background: #ffffff;
          box-shadow: var(--shadow-sm);
        }

        .grn-field-label {
          display: block;
          font-size: 12.5px;
          font-weight: 600;
          color: #475569;
          margin-bottom: 6px;
        }

        .grn-input {
          height: 36px;
          padding: 0 12px;
          font-size: 13px;
          color: var(--text-main);
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          background: #ffffff;
          outline: none;
          box-sizing: border-box;
          transition: border-color 0.15s, box-shadow 0.15s;
          width: 100%;
        }

        .grn-input:focus {
          border-color: var(--primary);
          box-shadow: 0 0 0 3px var(--primary-focus);
        }

        .grn-input[readonly] {
          background: #f8fafc;
          color: #64748b;
          border-color: #e2e8f0;
          cursor: not-allowed;
        }

        .grn-checkbox-label {
          display: inline-flex;
          align-items: center;
          gap: 7px;
          font-size: 12.5px;
          font-weight: 600;
          color: #475569;
          cursor: pointer;
          user-select: none;
        }

        .grn-checkbox-label input[type="checkbox"] {
          width: 16px;
          height: 16px;
          accent-color: var(--primary);
          cursor: pointer;
        }

        .grn-accordion-card {
          margin-bottom: 14px;
          border: 1px solid var(--border);
          border-radius: 8px;
          overflow: hidden;
          background: #ffffff;
          box-shadow: 0 1px 2px rgba(0, 0, 0, 0.02);
        }

        .grn-accordion-header {
          background: #f8fafc;
          color: var(--text-main);
          padding: 11px 16px;
          font-weight: 600;
          font-size: 13px;
          display: flex;
          justify-content: space-between;
          align-items: center;
          cursor: pointer;
          user-select: none;
          transition: background 0.15s;
        }

        .grn-accordion-header:hover {
          background: #f1f5f9;
        }

        .grn-toggle-icon {
          display: inline-flex;
          align-items: center;
          justify-content: center;
          width: 22px;
          height: 22px;
          border-radius: 4px;
          background: #e2e8f0;
          color: #475569;
          font-size: 12px;
          font-weight: 700;
        }

        .grn-accordion-body {
          padding: 16px 20px;
          background: #ffffff;
          border-top: 1px solid var(--border);
        }
      </style>

      <!-- In-Body Real Frappe / ERPNext Stock Entry Form (Replaces legacy card) -->
      <div id="bodyGrnEntryCard" class="frappe-form-page" style="display: none; margin-bottom: 24px;">
        <form id="formStockEntry_grn" onsubmit="event.preventDefault(); Desk.submitStockEntryForm('grn');">

          <!-- TOP BREADCRUMB & HEADER BAR -->
          <div class="frappe-top-bar">
            <div class="frappe-breadcrumbs">
              <span style="font-size: 15px; color: #6c7680; margin-right: 4px;">&#8962;</span>
              <span>/</span>
              <a href="javascript:void(0)" onclick="Desk.setTab('stock')">Stock</a>
              <span>/</span>
              <a href="javascript:void(0)" onclick="Desk.setTab('receipts')">Stock Entry</a>
              <span>/</span>
              <span class="current-doc" id="grnDocTitle">New Stock Entry</span>
            </div>
          </div>

          <!-- TABS -->
          <div class="frappe-tabs">
            <button type="button" class="frappe-tab-btn active" id="tabBtn-grn-details"
              onclick="Desk.switchStockEntryTab('grn', 'details')">Details</button>
          </div>

          <!-- TAB CONTENT: DETAILS -->
          <div id="tabContent-grn-details" class="frappe-tab-content">

            <input type="hidden" name="series" id="grnSeries" value="GRN-.YYYY.-">
            <input type="hidden" name="stock_entry_type" id="grnStockEntryType" value="Material Receipt">

            <!-- Document Profile, Receipt From, Warehouse, Delivery Date & Acc Date -->
            <div
              style="background: #ffffff; border: 1px solid #bfdbfe; border-radius: 6px; padding: 14px 18px; margin-bottom: 18px;">
              <div style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 12px;">
                GRN Header Details
              </div>
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 14px;">
                <div>
                  <label class="frappe-label">1. Document Profile <span style="color: #e02424;">*</span></label>
                  <select id="grnDocTypeSelect" class="frappe-control frappe-select" style="font-weight: 600;"
                    onchange="if(this.value) Desk.createDocType('grn', this.value); else Desk.setSelectedCreateDoc('grn', '');">
                    <option value="">-- Select Document Profile --</option>
                    <option value="GRN">GRN</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label">2. Receipt From</label>
                  <select id="grnGetItemsSelect" class="frappe-control frappe-select" style="font-weight: 600;"
                    onchange="Desk.onGrnGetItemsSelectChange(this.value)">
                    <option value="">-- Select Receipt From --</option>
                    <option value="Purchase Order">Purchase Order</option>
                    <option value="Cost Center">Cost Center</option>
                    <option value="Section">Section</option>
                  </select>
                </div>
                <div>
                  <label class="frappe-label">3. Warehouse <span style="color: #e02424;">*</span></label>
                  <div id="grnWhSection" style="display: block;">
                    <div id="grnSourceWhGroup" style="display: none;">
                      <select name="default_source_warehouse" id="grnDefSourceWh" class="frappe-control frappe-select"
                        onchange="Desk.applyDefaultWarehouse('grn')" style="width: 100%; height: 38px;">
                        <option value="" selected>-- Select Warehouse --</option>
                      </select>
                    </div>
                    <div id="grnTargetWhGroup" style="display: block;">
                      <select name="default_target_warehouse" id="grnDefTargetWh" class="frappe-control frappe-select"
                        onchange="Desk.applyDefaultWarehouse('grn')" style="width: 100%; height: 38px;">
                        <option value="" selected>-- Select Warehouse --</option>
                      </select>
                    </div>
                  </div>
                </div>
              </div>
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
                <div>
                  <label class="frappe-label">4. Delivery Date <span style="color: #e02424;">*</span></label>
                  <input type="date" name="delivery_date" id="grnDeliveryDate" class="frappe-control"
                    value="<?= date('Y-m-d') ?>">
                </div>
                <div>
                  <label class="frappe-label">5. Acc Date <span style="color: #e02424;">*</span></label>
                  <input type="date" name="acc_date" id="grnAccDate" class="frappe-control"
                    value="<?= date('Y-m-d') ?>">
                </div>
                <div>
                  <label for="grnBaseOnSelect" class="frappe-label">Base on</label>
                  <select name="base_on" id="grnBaseOnSelect" class="frappe-control frappe-select" style="width: 100%; height: 38px;">
                    <option value="" selected>-Select Type-</option>
                    <option value="Invoice">Invoice</option>
                    <option value="Measurement Report">Measurement Report</option>
                  </select>
                </div>
              </div>

              <!-- Purchase Order & Supplier Information (Inside GRN Header Details) -->
              <div id="grnPurchaseSection"
                style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-top: 16px;">
                <div
                  style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                  <span>Purchase &amp; Predefined Supplier Selection</span>
                  <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="frappe-table-btn"
                      style="font-size: 13px; height: 26px; padding: 0 8px; color: #64748b;" title="Clear Selection"
                      onclick="Desk.clearSourceSelection('grn')">
                      &times;
                    </button>
                  </div>
                </div>
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                  <div>
                    <label class="frappe-label">Purchase Order Ref</label>
                    <input type="text" name="po_reference_input" id="grnPoRefInput" class="frappe-control"
                      placeholder="Enter PO Number (e.g. PO-831-2026)" oninput="Desk.syncPoRefInput('grn', this.value)">
                  </div>
                  <div>
                    <label class="frappe-label">Supplier</label>
                    <select name="supplier_selection" id="grnSupplierSelect" class="frappe-control frappe-select"
                      onchange="Desk.onSupplierSelectChange('grn', this.value)">
                      <option value="">-- Select Supplier --</option>
                    </select>
                  </div>
                </div>
              </div>

              <!-- Cost Center / Section Selection (Inside GRN Header Details) -->
              <div id="grnCostCenterSection"
                style="display: none; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 14px 16px; margin-top: 16px;">
                <div
                  style="font-size: 13px; font-weight: 600; color: #1f272e; margin-bottom: 10px; display: flex; align-items: center; justify-content: space-between;">
                  <span id="grnCostCenterSectionTitle">Receipt From Details</span>
                  <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="frappe-table-btn"
                      style="font-size: 13px; height: 26px; padding: 0 8px; color: #64748b;" title="Clear Selection"
                      onclick="Desk.clearSourceSelection('grn')">
                      &times;
                    </button>
                  </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px;">
                  <div id="grnGrp_costCenter">
                    <label class="frappe-label">Receipt Dept <span style="color: #e02424;">*</span></label>
                    <select name="cost_center" id="grnCostCenterSelect" class="frappe-control frappe-select"
                      onchange="Desk.onCostCenterSelectChange('grn', this.value)">
                      <option value="">-- Select Receipt Dept --</option>
                    </select>
                  </div>
                  <div id="grnGrp_adminCostCenter">
                    <label class="frappe-label">Cost Center</label>
                    <select name="admin_cost_center" id="grnAdminCostCenterSelect" class="frappe-control frappe-select">
                      <option value="">-- Select Cost Center --</option>
                    </select>
                  </div>
                  <div id="grnGrp_section">
                    <label class="frappe-label">Section <span style="color: #e02424;">*</span></label>
                    <select name="section_code" id="grnSectionSelect" class="frappe-control frappe-select"
                      onchange="Desk.onSectionSelectChange('grn', this.value)">
                      <option value="">-- Select Section --</option>
                    </select>
                  </div>
                  <div id="grnGrp_project" style="display: none;">
                    <label class="frappe-label">Project / Work Order</label>
                    <select name="project_select" id="grnProjectSelect" class="frappe-control frappe-select">
                      <option value="">-- Select Project / Section --</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>



            <!-- Items Section -->
            <div style="margin-bottom: 18px;">
              <div style="font-size: 14px; font-weight: 700; color: #1f272e; margin-bottom: 4px;">Items</div>
              <label class="frappe-label" style="margin-bottom: 8px;">Items</label>

              <!-- Child Table -->
              <div style="overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 6px; margin-bottom: 10px;">
                <table class="frappe-table" id="grnItemsTable">
                  <thead>
                    <tr>
                      <th style="width: 38px; text-align: center;"><input type="checkbox" id="grnCheckAll"
                          onchange="Desk.toggleSelectAllRows('grn', this.checked)"></th>
                      <th style="width: 44px; text-align: center;">No.</th>
                      <th>Item Code <span style="color: #e02424;">*</span></th>
                      <th style="width: 130px; text-align: right;">Qty <span style="color: #e02424;">*</span></th>
                      <th style="width: 150px; text-align: right;">Basic Rate (as per ...)</th>
                      <th style="width: 44px; text-align: center; color: #8d99a6;">&#9881;</th>
                    </tr>
                  </thead>
                  <tbody id="grnItemsBody">
                    <!-- Populated dynamically via Desk.renderStockEntryRows('grn') -->
                  </tbody>
                </table>
              </div>

              <!-- Buttons Under Table -->
              <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 24px;">
                <button type="button" class="frappe-table-btn" onclick="Desk.addStockEntryRow('grn')">Add row</button>
                <button type="button" class="frappe-table-btn" onclick="Desk.openAddMultipleModal('grn')">Add
                  multiple</button>
              </div>
            </div>

            <!-- SECTION 1: Values To Consider for Material Unit Price -->
            <div class="frappe-card-section" id="grnUnitPriceValuesSection"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; overflow: hidden;">
              <div class="frappe-section-header" onclick="Desk.toggleStockEntrySection('grnUnitPriceValuesBody', this)"
                style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none;">
                <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Values To Consider for Material Unit
                  Price</span>
                <span class="frappe-sec-toggle-icon"
                  style="font-size: 14px; font-weight: 700; color: #64748b; line-height: 1;">&minus;</span>
              </div>
              <div id="grnUnitPriceValuesBody" style="padding: 16px 20px;">
                <div style="display: flex; flex-direction: column; gap: 10px; max-width: 660px;">

                  <!-- NBT -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">NBT</label>
                    <input type="number" step="0.01" min="0" name="val_nbt" id="grnValNbt" class="frappe-control"
                      placeholder="0.00" style="text-align: right;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="nbt_exclude" id="grnNbtExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                  <!-- VAT -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">VAT</label>
                    <input type="number" step="0.01" min="0" name="val_vat" id="grnValVat" class="frappe-control"
                      placeholder="0.00" style="text-align: right;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="vat_exclude" id="grnVatExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                  <!-- Transport -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">Transport</label>
                    <input type="number" step="0.01" min="0" name="val_transport" id="grnValTransport"
                      class="frappe-control" placeholder="0.00" style="text-align: right;"
                      oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="transport_exclude" id="grnTransportExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                  <!-- Other -->
                  <div style="display: grid; grid-template-columns: 100px 180px auto; gap: 16px; align-items: center;">
                    <label class="frappe-label"
                      style="margin-bottom: 0; font-weight: 600; font-size: 12.5px;">Other</label>
                    <input type="number" step="0.01" min="0" name="val_other" id="grnValOther" class="frappe-control"
                      placeholder="0.00" style="text-align: right;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 8px; margin: 0; font-size: 12px; color: #475569; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="other_exclude" id="grnOtherExclude"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Exclude from Unit Price
                    </label>
                  </div>

                </div>
              </div>
            </div>

            <!-- SECTION 2: Reference Data -->
            <div class="frappe-card-section"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; overflow: hidden;">
              <div class="frappe-section-header" onclick="Desk.toggleStockEntrySection('grnReferenceDataBody', this)"
                style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none;">
                <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Expand to Add,Edit Or view Reference
                  Data</span>
                <span class="frappe-sec-toggle-icon"
                  style="font-size: 14px; font-weight: 700; color: #64748b; line-height: 1;">&minus;</span>
              </div>
              <div id="grnReferenceDataBody" style="padding: 16px 20px;">
                <div
                  style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; max-width: 780px;">
                  <div>
                    <label class="frappe-label" id="grnRefLabel1">INVOICE DATE :</label>
                    <input type="text" name="invoice_date" id="grnInvoiceDate" class="frappe-control"
                      placeholder="YYYY-MM-DD or delivery date">
                  </div>
                  <div>
                    <label class="frappe-label" id="grnRefLabel2">PURCHASE ORDER NO :</label>
                    <input type="text" name="po_reference" id="grnPoRef" class="frappe-control"
                      placeholder="e.g. PO-2026-081">
                  </div>
                  <div>
                    <label class="frappe-label" id="grnRefLabel3">INVOICE NO / DELIVERY NOTE :</label>
                    <input type="text" name="invoice_no" id="grnInvoiceNo" class="frappe-control"
                      placeholder="e.g. INV-2026-992">
                  </div>
                  <div>
                    <label class="frappe-label" id="grnRefLabel4">SUPPLIER CONSIGNMENT REF :</label>
                    <input type="text" name="supplier_ref" id="grnSupplierRef" class="frappe-control"
                      placeholder="e.g. CON-2026-081">
                  </div>
                </div>
              </div>
            </div>

            <!-- SECTION 3: Remarks -->
            <div class="frappe-card-section"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; overflow: hidden;">
              <div class="frappe-section-header" onclick="Desk.toggleStockEntrySection('grnRemarksBody', this)"
                style="padding: 12px 18px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; cursor: pointer; user-select: none;">
                <span style="font-size: 13px; font-weight: 700; color: #0f172a;">Expand to Add,Edit Or view
                  Remarks</span>
                <span class="frappe-sec-toggle-icon"
                  style="font-size: 14px; font-weight: 700; color: #64748b; line-height: 1;">&minus;</span>
              </div>
              <div id="grnRemarksBody" style="padding: 16px 20px;">
                <div style="max-width: 780px;">
                  <label class="frappe-label">Remarks</label>
                  <textarea name="remarks" id="grnRemarks" class="frappe-control"
                    style="height: 75px; padding: 8px 12px; resize: vertical;"
                    placeholder="Add internal remarks or consignment notes..."></textarea>
                </div>
              </div>
            </div>

            <!-- SECTION 4: Invoice Total (Without Tax) & Discount Controls -->
            <div class="frappe-card-section" id="grnInvoiceTotalsSection"
              style="background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 18px; padding: 18px 20px;">
              <div
                style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; max-width: 820px; align-items: flex-end;">

                <!-- Invoice Total (Without Tax) -->
                <div>
                  <label class="frappe-label">Invoice Total (Without Tax) <span style="color: #e02424;">*</span></label>
                  <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="position: relative; flex: 1;">
                      <span
                        style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-size: 11.5px; color: #64748b; font-weight: 600;">Rs</span>
                      <input type="number" step="0.01" min="0" name="invoice_total_without_tax"
                        id="grnInvoiceTotalWithoutTax" class="frappe-control" placeholder="0.00"
                        style="padding-left: 30px; font-weight: 600;" oninput="Desk.recalcGrnUnitPriceFactors()">
                    </div>
                    <label
                      style="display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12px; color: #475569; white-space: nowrap; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="single_material" id="grnSingleMaterial"
                        style="accent-color: #18181b; cursor: pointer;">
                      Single Material
                    </label>
                  </div>
                </div>

                <!-- Discount For All -->
                <div>
                  <label class="frappe-label">Discount For All</label>
                  <div style="display: flex; align-items: center; gap: 10px;">
                    <input type="number" step="0.01" min="0" name="discount_for_all" id="grnDiscountForAll"
                      class="frappe-control" placeholder="0.00" style="flex: 1;"
                      oninput="Desk.recalcGrnUnitPriceFactors()">
                    <label
                      style="display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12px; color: #475569; white-space: nowrap; cursor: pointer; user-select: none;">
                      <input type="checkbox" name="is_discount_percentage" id="grnDiscountPercentage"
                        style="accent-color: #18181b; cursor: pointer;" onchange="Desk.recalcGrnUnitPriceFactors()">
                      Precentage
                    </label>
                  </div>
                </div>

                <!-- Select Discount Type -->
                <div>
                  <label class="frappe-label">Discount Type</label>
                  <select name="discount_type" id="grnDiscountType" class="frappe-control frappe-select"
                    onchange="Desk.recalcGrnUnitPriceFactors()">
                    <option value="">-Select Discount Type-</option>
                    <option value="For Quantity">For Quantity</option>
                    <option value="For Cost">For Cost</option>
                  </select>
                </div>

              </div>
            </div>

            <!-- BOTTOM APPLICATION ACTIONS (SAVE AT END OF FORM) -->
            <div
              style="margin-top: 24px; padding: 16px 20px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.04);">
              <div id="grnEntrySecondaryActions" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                <button type="button" class="frappe-table-btn" onclick="Desk.submitStockEntryForm('grn', true)"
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
                <button type="button" class="frappe-table-btn" onclick="Desk.cancelStockEntryForm('grn')"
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

          </div><!-- /tabContent-grn-details -->

        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header"
          style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
          <div>
            <div class="desk-card-title" id="receiptsCardTitle">Goods Received Documents (GRN)</div>
            <div id="receiptsCardSubtitle" style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
              Manage goods receipt notes through technical inspection, audit validation and FIFO ledger entry
            </div>
          </div>
          <div id="receiptsHeaderAction"></div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>GRN Number</th>
                <th>Receipt Date</th>
                <th>Supplier / Source</th>
                <th>Warehouse Bay</th>
                <th>Invoice Total</th>
                <th>Status</th>
                <th>Workflow Actions</th>
              </tr>
            </thead>
            <tbody id="receiptsTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 3B: Material Issues (FIFO Queue)
         ============================================================ -->
