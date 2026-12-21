<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
    <div id="tab-cashbook" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Cash Book Vouchers</h1>
          <div class="workspace-subtitle">Receipts, Emergency Handling & Petty Cash</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadCashBook()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Cash Book Voucher Entry Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('dollar-sign', 16) ?> Enter Cash Book Voucher
        </h3>
        <form id="bodyCashVoucherForm" onsubmit="event.preventDefault(); Desk.submitBodyCashVoucher(this);">
          <div
            style="display: grid; grid-template-columns: 180px 1fr 1fr 180px; gap: 14px; margin-bottom: 14px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Voucher Type *</label>
              <select name="entry_type" class="desk-form-control"
                style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="Payment">Payment Voucher</option>
                <option value="Receipt">Receipt Voucher</option>
                <option value="Petty Cash">Petty Cash Voucher</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Account Title *</label>
              <input type="text" name="account_title" class="desk-form-control"
                placeholder="e.g. Fuel Emergency / Spares Petty Cash" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Payee / Source *</label>
              <input type="text" name="payee_or_source" class="desk-form-control"
                placeholder="e.g. CEB / CPC / Station Cashier" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Amount (Rs.) *</label>
              <input type="number" name="amount" class="desk-form-control" step="0.01" min="1" placeholder="0.00"
                required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">Description / Remarks</label>
            <input type="text" name="description" class="desk-form-control"
              placeholder="Details and authorization reference..."
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('plus', 13) ?> Record Cash Voucher
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Voucher Entries</div>
          <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadCashBook()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Voucher No</th>
                <th>Date</th>
                <th>Type</th>
                <th>Account Title</th>
                <th>Payee / Source</th>
                <th>Amount</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="cashBookTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 7: Payslip Cancellations
         ============================================================ -->
    <div id="tab-payslips" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Payslip Cancellations Workflow</h1>
          <div class="workspace-subtitle">Review, Approval, and Reversals for Station Payroll</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadPayslipCancellations()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Payslip Cancellation Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1px solid #e2e8f0; border-radius: 6px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('alert-triangle', 16) ?> Payslip Cancellation Entry
        </h3>
        <form id="bodyPayslipCancelForm" onsubmit="event.preventDefault(); Desk.submitBodyPayslipCancel(this);">
          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Document Profile</label>
              <select name="doc_profile" class="desk-form-control">
                <option value="">-Select DOC PF-</option>
                <option value="PAY-CANCEL">PAY-CANCEL</option>
                <option value="PS-REV">PS-REV</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Profile Description</label>
              <input type="text" name="profile_desc" class="desk-form-control" placeholder="Document Profile Description" readonly style="background: #f8fafc;">
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Document Number *</label>
              <input type="text" name="payslip_no" class="desk-form-control" placeholder="e.g. PS-2026-11-831-042" required>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Document Date</label>
              <input type="date" name="doc_date" class="desk-form-control" value="<?= date('Y-m-d') ?>">
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Source Doc Profile</label>
              <select name="src_doc_profile" class="desk-form-control">
                <option value="">-Select Src DOC PF-</option>
                <option value="PAYSLIP">PAYSLIP</option>
                <option value="PV-PAY">PV-PAY</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Accounting Date</label>
              <input type="date" name="acc_date" class="desk-form-control" value="<?= date('Y-m-d') ?>">
            </div>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Source Doc Number</label>
              <select name="src_doc_no" class="desk-form-control">
                <option value="">-Select Src DOC NO-</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Pay Period *</label>
              <input type="text" name="pay_period" class="desk-form-control" value="<?= date('F Y') ?>" required>
            </div>
          </div>

          <div class="desk-form-group" style="margin-bottom: 14px;">
            <label class="desk-form-label" style="font-weight: 600;">Cancellation Reason *</label>
            <textarea name="reason" class="desk-form-control" rows="3" placeholder="Enter reason for cancellation..." required></textarea>
          </div>

          <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Non Taxable Amount</label>
              <input type="number" name="non_taxable_amount" class="desk-form-control" step="0.01" min="0" placeholder="0.00">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 600;">Total Payable to Supplier (Rs.) *</label>
              <input type="number" name="amount" class="desk-form-control" step="0.01" min="1" placeholder="0.00" required>
            </div>
          </div>

          <!-- Expand to View Payee Details -->
          <div style="border: 1px solid #cbd5e1; border-radius: 6px; margin-bottom: 16px; overflow: hidden;">
            <div style="background: #f1f5f9; padding: 10px 14px; font-weight: 600; font-size: 0.88rem; color: #1e293b; cursor: pointer; display: flex; justify-content: space-between; align-items: center;"
              onclick="const b = document.getElementById('payeeDetailsBody'); b.style.display = b.style.display === 'none' ? 'block' : 'none';">
              <span>Expand to View Payee Details</span>
              <span style="font-size: 12px;">&#9662;</span>
            </div>
            <div id="payeeDetailsBody" style="padding: 14px; background: #eff6ff; border-top: 1px solid #cbd5e1;">
              <div class="desk-form-group" style="margin-bottom: 12px;">
                <label class="desk-form-label" style="font-weight: 600;">Payee Name *</label>
                <input type="text" name="employee_name" class="desk-form-control" placeholder="Enter Payee Name" required>
              </div>
              <div class="desk-form-group" style="margin: 0;">
                <label class="desk-form-label" style="font-weight: 600;">Payee Address</label>
                <textarea name="payee_address" class="desk-form-control" rows="2" placeholder="Enter Payee Address"></textarea>
              </div>
            </div>
          </div>

          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 10px; font-weight: 600; font-size: 0.88rem; color: #334155;">
            Project Costing Details
          </div>
          <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 16px; font-weight: 600; font-size: 0.88rem; color: #334155;">
            Cash Book Payment Details
          </div>

          <div style="display: flex; justify-content: flex-end; gap: 10px;">
            <button type="button" class="desk-btn desk-btn-default" style="padding: 7px 20px;" onclick="document.getElementById('bodyPayslipCancelForm').reset();">
              Clear
            </button>
            <button type="submit" class="desk-btn desk-btn-danger" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('send', 13) ?> Cancel Pay Slip
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Payslip Cancellation Requests</div>
          <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadPayslipCancellations()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Cancellation Ref</th>
                <th>Payslip No</th>
                <th>Employee (EPF)</th>
                <th>Department</th>
                <th>Period</th>
                <th>Amount</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody id="payslipsTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>


    <!-- ============================================================
         PANE 9: CPC Fuel Procurements
         ============================================================ -->
    <div id="tab-report-cpc" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>CPC Fuel Procurements</h1>
          <div class="workspace-subtitle">Ceylon Petroleum Corporation Bulk Diesel Consignments</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadCpcProcurements()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body CPC Fuel Consignment Entry Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('droplet', 16) ?> Enter CPC Fuel Procurement Order
        </h3>
        <form id="bodyCpcOrderForm" onsubmit="event.preventDefault(); Desk.submitBodyCpcOrder(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 14px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">CPC Order / Bowzer No *</label>
              <input type="text" name="order_no" class="desk-form-control" placeholder="e.g. CPC-BWZ-2026-88" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Fuel Type *</label>
              <select name="fuel_type" class="desk-form-control" style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="Auto Diesel">Auto Diesel (Standard)</option>
                <option value="Super Diesel">Super Diesel (10ppm)</option>
                <option value="Heavy Fuel Oil">Heavy Fuel Oil (Furnace Oil)</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Storage Tank ID *</label>
              <input type="text" name="tank_id" class="desk-form-control" value="Main Tank T-01" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Quantity (Litres) *</label>
              <input type="number" name="quantity_litres" class="desk-form-control" min="1" placeholder="e.g. 13200"
                required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Unit Price LKR / Litre *</label>
              <input type="number" name="unit_price_lkr" class="desk-form-control" step="0.01" min="1"
                placeholder="e.g. 348.00" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Consignment Date *</label>
              <input type="date" name="consignment_date" class="desk-form-control" value="<?= date('Y-m-d') ?>" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">CPC Invoice / Delivery Note
              Ref</label>
            <input type="text" name="delivery_ref" class="desk-form-control" placeholder="e.g. CPC-INV-KOLONNAWA-4412"
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Record CPC Consignment
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Order No</th>
                <th>Date</th>
                <th>Fuel Grade</th>
                <th>Tank ID</th>
                <th>Volume (Litres)</th>
                <th>Unit Rate (LKR)</th>
                <th>Total Amount</th>
                <th>Delivery Ref (Bowser)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="cpcTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 10: Average Diesel Price
         ============================================================ -->
    <div id="tab-report-diesel" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Average Diesel Price Log</h1>
          <div class="workspace-subtitle">Monthly Fuel Price Indices and Expenditure Trends</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadDieselPriceLogs()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Diesel Price Log Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('trending-up', 16) ?> Enter Monthly Diesel Price Log
        </h3>
        <form id="bodyDieselPriceForm" onsubmit="event.preventDefault(); Desk.submitBodyDieselPrice(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Effective Month *</label>
              <input type="month" name="effective_month" class="desk-form-control" value="<?= date('Y-m') ?>" required
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Fuel Type *</label>
              <select name="fuel_type" class="desk-form-control" style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="Auto Diesel">Auto Diesel (Standard)</option>
                <option value="Super Diesel">Super Diesel (10ppm)</option>
                <option value="Heavy Fuel Oil">Heavy Fuel Oil (Furnace Oil)</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Average Price / Litre (LKR)
                *</label>
              <input type="number" name="avg_price_per_litre" class="desk-form-control" step="0.01" min="1"
                placeholder="e.g. 348.00" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Total Procured Litres</label>
              <input type="number" name="total_procured_litres" class="desk-form-control" min="0"
                placeholder="e.g. 45000" style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Save Price Log
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Effective Month</th>
                <th>Fuel Type</th>
                <th>Average Price / Litre</th>
                <th>Procured Volume</th>
                <th>Total Cost</th>
                <th>Price Trend</th>
              </tr>
            </thead>
            <tbody id="dieselTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 11: Monthly Transfers
         ============================================================ -->
    <div id="tab-report-transfers" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Monthly Stock Transfers</h1>
          <div class="workspace-subtitle">Transfers between Central Stores and Station Maintenance Bays</div>
        </div>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Transfer Ref</th>
                <th>Date</th>
                <th>From Bay</th>
                <th>To Department</th>
                <th>Material</th>
                <th>Quantity</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="transfersTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 12: Job-Wise Issues
         ============================================================ -->
    <div id="tab-report-jobs" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Job-Wise Material Issues</h1>
          <div class="workspace-subtitle">Spares and Consumables Apportioned by Destination Work Orders</div>
        </div>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Document No</th>
                <th>Date</th>
                <th>Destination Code</th>
                <th>Job Destination Area</th>
                <th>Material</th>
                <th>Quantity</th>
                <th>Total Cost</th>
              </tr>
            </thead>
            <tbody id="jobIssuesTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Inventory Inquiry Report
         ============================================================ -->
    <div id="tab-report-inventory-inquiry" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Inventory Inquiry Report</h1>
          <div class="workspace-subtitle">Comprehensive Stock Ledger Balance with Cumulative Receipts &amp; Issues</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadInventoryInquiry()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Report
          </button>
        </div>
      </div>

      <!-- Filter Form -->
      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formInventoryInquiry" onsubmit="event.preventDefault(); Desk.loadInventoryInquiry();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Search SKU / Item Name</label>
              <input type="text" id="inquirySku" class="desk-form-control" placeholder="e.g. 01-01-01 or Turbine">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Cost Center / Department</label>
              <select id="inquiryCostCenter" class="desk-form-control">
                <option value="">All Cost Centers</option>
                <option value="Mechanical">Mechanical Maintenance</option>
                <option value="Electrical">Electrical Maintenance</option>
                <option value="Civil">Civil Works</option>
                <option value="Operations">Hydraulic Operations</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">From Date</label>
              <input type="date" id="inquiryFromDate" class="desk-form-control">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">To Date</label>
              <input type="date" id="inquiryToDate" class="desk-form-control">
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('search', 13) ?> Filter Inquiry
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Live Stock Ledger Balance &amp; Valuation</div>
          <span id="inquiryCountBadge" style="font-size: 12px; color: var(--text-muted); font-weight: 600;"></span>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Bin</th>
                <th>SKU</th>
                <th>Material Description</th>
                <th>Category</th>
                <th style="text-align: right;">Initial Receipts</th>
                <th style="text-align: right;">Total Dispatched (Issues)</th>
                <th style="text-align: right;">Current QOH</th>
                <th style="text-align: right;">Unit Cost (LKR)</th>
                <th style="text-align: right;">Total Valuation (LKR)</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="inventoryInquiryTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Monthly Transaction Report
         ============================================================ -->
    <div id="tab-report-monthly-tx" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Monthly Transactions Report</h1>
          <div class="workspace-subtitle">Detailed Audit Log of Receipts (GRN), Issues (GIN), Transfers &amp;
            Adjustments</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadMonthlyTx()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Report
          </button>
        </div>
      </div>

      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formMonthlyTx" onsubmit="event.preventDefault(); Desk.loadMonthlyTx();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Document Type</label>
              <select id="monthlyTxDocType" class="desk-form-control">
                <option value="ALL">All Document Types</option>
                <option value="GRN">Goods Received Note (GRN)</option>
                <option value="GIN">Goods Issue Note (GIN)</option>
                <option value="MTN">Material Transfer Note (MTN)</option>
                <option value="ADJ">Audit Reconciliations</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Year</label>
              <input type="number" id="monthlyTxYear" class="desk-form-control" value="<?= date('Y') ?>">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Month</label>
              <select id="monthlyTxMonth" class="desk-form-control">
                <option value="">All Months</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                  <option value="<?= $m ?>" <?= ($m == date('n')) ? 'selected' : '' ?>>
                    <?= date('F', mktime(0, 0, 0, $m, 10)) ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Warehouse</label>
              <select id="monthlyTxWarehouse" class="desk-form-control">
                <option value="">All Store Locations</option>
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Bay">Mechanical Spares Bay</option>
                <option value="Electrical Spares Bay">Electrical Spares Bay</option>
              </select>
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('file-text', 13) ?> Filter Logs
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Transaction Audit Register</div>
          <span id="monthlyTxCountBadge" style="font-size: 12px; color: var(--text-muted); font-weight: 600;"></span>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Tx Date</th>
                <th>Document No</th>
                <th>Type</th>
                <th>SKU</th>
                <th>Material Description</th>
                <th style="text-align: right;">Quantity</th>
                <th style="text-align: right;">Unit Rate (LKR)</th>
                <th style="text-align: right;">Total Value (LKR)</th>
                <th>Reference / Job</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="monthlyTxTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: GRN - Issue Summary Report
         ============================================================ -->
    <div id="tab-report-grn-issue-summary" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>GRN - Issue Summary Report</h1>
          <div class="workspace-subtitle">Comparison Analysis between Total Receipts (GRN) and Issues</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadGrnIssueSummary()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Summary
          </button>
        </div>
      </div>

      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formGrnIssueSummary" onsubmit="event.preventDefault(); Desk.loadGrnIssueSummary();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Cost Center / Department</label>
              <select id="grnSumCostCenter" class="desk-form-control">
                <option value="">All Departments</option>
                <option value="Mechanical">Mechanical Maintenance</option>
                <option value="Electrical">Electrical Maintenance</option>
                <option value="Civil">Civil Works</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Store / Warehouse</label>
              <select id="grnSumWarehouse" class="desk-form-control">
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
              </select>
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('clipboard', 13) ?> Generate Summary
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Cumulative Receipts vs Dispatches Summary</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Item Code</th>
                <th>Material Description</th>
                <th>UOM</th>
                <th style="text-align: right;">GRN Qty</th>
                <th style="text-align: right;">GRN Value (LKR)</th>
                <th style="text-align: right;">Issue Qty</th>
                <th style="text-align: right;">Issue Value (LKR)</th>
                <th style="text-align: right;">Net Balance Qty</th>
                <th style="text-align: right;">Net Balance Value (LKR)</th>
              </tr>
            </thead>
            <tbody id="grnIssueSummaryTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Material Flow Report
         ============================================================ -->
    <div id="tab-report-material-flow" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Material Flow Report</h1>
          <div class="workspace-subtitle">Stock Movement Cycle: Opening Balance + Receipts - Issues = Closing Balance
          </div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadMaterialFlow()">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
          <button class="desk-btn desk-btn-default" onclick="window.print()">
            <?= Icon::get('printer', 13) ?> Print Report
          </button>
        </div>
      </div>

      <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
        <form id="formMaterialFlow" onsubmit="event.preventDefault(); Desk.loadMaterialFlow();">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)) 140px; gap: 16px; align-items: flex-end;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Material SKU Filter</label>
              <input type="text" id="matFlowSku" class="desk-form-control" placeholder="All materials or enter code">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">Warehouse</label>
              <select id="matFlowWarehouse" class="desk-form-control">
                <option value="Central Main Store" selected>Central Main Store</option>
                <option value="Mechanical Spares Bay">Mechanical Spares Bay</option>
                <option value="Electrical Spares Bay">Electrical Spares Bay</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">From Date</label>
              <input type="date" id="matFlowFromDate" class="desk-form-control" value="<?= date('Y-01-01') ?>">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label">To Date</label>
              <input type="date" id="matFlowToDate" class="desk-form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <button type="submit" class="desk-btn desk-btn-primary"
              style="height: 38px; justify-content: center; font-weight: 600;">
              <?= Icon::get('repeat', 13) ?> View Flow
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Material Movement &amp; Velocity Ledger</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Item Code</th>
                <th>Material Description</th>
                <th style="text-align: right;">Opening Balance</th>
                <th style="text-align: right;">Receipts (+)</th>
                <th style="text-align: right;">Issues (-)</th>
                <th style="text-align: right;">Closing Balance</th>
                <th style="text-align: right;">Unit Cost (LKR)</th>
                <th style="text-align: right;">Closing Valuation (LKR)</th>
              </tr>
            </thead>
            <tbody id="materialFlowTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 13: Cost Adjustments
         ============================================================ -->
    <div id="tab-cost-adjust" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Cost & Valuation Adjustments</h1>
          <div class="workspace-subtitle">Freight, Customs Cess & Valuation Surcharges</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadCostAdjustments(); Desk.populateTaskBatches();">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Cost Adjustment Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('sliders', 16) ?> Enter Cost &amp; Valuation Adjustment
        </h3>
        <form id="bodyCostAdjustForm" onsubmit="event.preventDefault(); Desk.submitBodyCostAdjust(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Select FIFO Batch to Adjust
                *</label>
              <select name="batch_id" id="bodyCostAdjustBatch" class="desk-form-control"
                onchange="Desk.onCostAdjustBatchChange(this)" required
                style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="">-- Loading active inventory batches... --</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Current Unit Cost</label>
              <input type="text" id="bodyCostAdjustCurrentCost" class="desk-form-control" readonly
                placeholder="Select a batch..."
                style="background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">New Unit Cost (Rs.) *</label>
              <input type="number" name="new_unit_cost" id="bodyCostAdjustNewCost" class="desk-form-control" step="0.01"
                min="0" placeholder="e.g. 95000.00" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">Reason / Valuation Adjustment
              Justification *</label>
            <input type="text" name="reason" class="desk-form-control"
              placeholder="e.g. Additional freight/customs cess surcharge allocation" required
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Apply Valuation Adjustment
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Valuation Adjustments History &amp; Audit Log</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Adjustment Ref</th>
                <th>SKU</th>
                <th>Material</th>
                <th>Old Unit Cost</th>
                <th>New Unit Cost</th>
                <th>Valuation Delta</th>
                <th>Reason</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="costAdjustTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 14: Allocated Qty Correction
         ============================================================ -->
    <div id="tab-qty-correct" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Allocated Quantity Corrections</h1>
          <div class="workspace-subtitle">Unlock Stuck Allocations & Restore Available Stock</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.loadQtyCorrections(); Desk.populateTaskBatches();">
            <?= Icon::get('refresh', 13) ?> Refresh
          </button>
        </div>
      </div>

      <!-- In-Body Allocated Qty Correction Form -->
      <div class="desk-card"
        style="margin-bottom: 22px; padding: 22px 26px; border: 1.5px solid #000000; border-radius: 4px; background: #ffffff;">
        <h3
          style="margin: 0 0 16px 0; font-size: 1.05rem; font-weight: 700; color: #000000; display: flex; align-items: center; gap: 8px;">
          <?= Icon::get('check-square', 16) ?> Enter Allocated Quantity Correction &amp; Stock Release
        </h3>
        <form id="bodyQtyCorrectForm" onsubmit="event.preventDefault(); Desk.submitBodyQtyCorrect(this);">
          <div
            style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 16px;">
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Select FIFO Batch *</label>
              <select name="batch_id" id="bodyQtyCorrectBatch" class="desk-form-control"
                onchange="Desk.onQtyCorrectBatchChange(this)" required
                style="border: 1px solid #71717a; border-radius: 2px;">
                <option value="">-- Loading active inventory batches... --</option>
              </select>
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Allocated Qty Before</label>
              <input type="number" name="allocated_qty_before" id="bodyQtyAllocBefore" class="desk-form-control" min="0"
                value="0" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Corrected Allocated Qty</label>
              <input type="number" name="corrected_allocated_qty" id="bodyQtyAllocAfter" class="desk-form-control"
                min="0" value="0" required style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
            <div class="desk-form-group" style="margin: 0;">
              <label class="desk-form-label" style="font-weight: 700; color: #000000;">Work Order / Task Ref</label>
              <input type="text" name="work_order_ref" class="desk-form-control" placeholder="e.g. WO-2026-TURB-01"
                style="border: 1px solid #71717a; border-radius: 2px;">
            </div>
          </div>
          <div class="desk-form-group" style="margin-bottom: 16px;">
            <label class="desk-form-label" style="font-weight: 700; color: #000000;">Reason for Correction *</label>
            <input type="text" name="reason" class="desk-form-control"
              placeholder="e.g. Released stuck reservation from cancelled maintenance work order" required
              style="border: 1px solid #71717a; border-radius: 2px;">
          </div>
          <div style="display: flex; justify-content: flex-end;">
            <button type="submit" class="desk-btn desk-btn-primary" style="padding: 7px 22px; font-weight: 600;">
              <?= Icon::get('check', 13) ?> Apply Quantity Correction
            </button>
          </div>
        </form>
      </div>

      <div class="desk-card">
        <div class="desk-card-header">
          <div class="desk-card-title">Allocation Corrections History &amp; Stock Release Log</div>
        </div>
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Correction Ref</th>
                <th>SKU</th>
                <th>Material</th>
                <th>Allocated Before</th>
                <th>Corrected Allocated</th>
                <th>Restored to Free Stock</th>
                <th>Reason</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody id="qtyCorrectTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE 15: Destination Codes
         ============================================================ -->
    <div id="tab-dest-codes" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Issue Categories & Destination Codes</h1>
          <div class="workspace-subtitle">Power Generation Units, Penstocks, and Cost Centers</div>
        </div>
      </div>

      <div class="desk-card">
        <div class="desk-table-wrapper">
          <table class="desk-table">
            <thead>
              <tr>
                <th>Category Code</th>
                <th>Category Name</th>
                <th>Destination Code</th>
                <th>Destination Description</th>
                <th>Scope Details</th>
              </tr>
            </thead>
            <tbody id="destCodesTableBody"></tbody>
          </table>
        </div>
      </div>
    </div>

    <!-- ============================================================
         PANE: Item & Material Codes (Code Main Tab)
         ============================================================ -->
