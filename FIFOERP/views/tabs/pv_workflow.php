<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
    <div id="tab-pv-workflow" class="tab-pane" style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Verification Workflow</h1>
          <div class="workspace-subtitle">Store Batch Freezing, Count Entry, Audit Validation &amp; Reconciliation</div>
        </div>
        <div class="header-action-btns">
          <button class="desk-btn desk-btn-default" onclick="Desk.switchTab('tab-pv-reports')">
            <?= Icon::get('file-check', 13) ?> View PHV Reports
          </button>
        </div>
      </div>


      <!-- SUB-PANE 1: FREEZE BATCHES -->
      <div id="pv-sub-freeze" class="pv-sub-pane active">
        <div class="desk-card" style="margin-bottom: 20px;">
          <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; flex-wrap: wrap; gap: 12px;">
            <div>
              <div style="font-weight: 700; font-size: 14px; color: var(--text-dark);">Warehouse / Branch Freeze Control</div>
              <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Select warehouses/departments below and freeze them before Physical Verification. Frozen warehouses cannot perform GRN or Material Issue transactions.</div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
              <select id="freezeStationFilter" class="desk-form-control" style="display: none; width: auto; min-width: 220px; height: 32px; font-size: 12px; font-weight: 600;" onchange="Desk.loadWarehouseFreezeTables()">
                <option value="all">All Power Stations</option>
              </select>
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadWarehouseFreezeTables()">
                <?= Icon::get('refresh', 13) ?> Refresh
              </button>
              <button class="desk-btn desk-btn-primary" onclick="Desk.freezeSelectedWarehouses(true)">
                <?= Icon::get('lock', 13) ?> Freeze Selected Warehouses
              </button>
            </div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th style="width: 40px; text-align: center;">
                    <input type="checkbox" id="freezeSelectAll" onchange="document.querySelectorAll('.freeze-wh-chk').forEach(c => { if(!c.disabled) c.checked = this.checked; })">
                  </th>
                  <th>Power Station</th>
                  <th>Code</th>
                  <th>Department / Warehouse Name</th>
                  <th>Status</th>
                  <th>Frozen At</th>
                  <th>Frozen By</th>
                </tr>
              </thead>
              <tbody id="freezeWarehousesTableBody">
                <tr><td colspan="7" style="text-align: center; color: #94a3b8; padding: 20px;">Loading warehouses...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 2: GENERATE SHEET -->
      <div id="pv-sub-generate" class="pv-sub-pane">
        <?php
        $pvActiveWarehouses = [];
        try {
          $pvDb = \App\Config\Database::getConnection();
          $pvLocId = $_SESSION['user']['location_id'] ?? null;
          if (!empty($pvLocId)) {
            $stPvWh = $pvDb->prepare("SELECT code, name FROM departments WHERE status = 'active' AND location_id = ? ORDER BY name ASC");
            $stPvWh->execute([(int)$pvLocId]);
            $pvActiveWarehouses = $stPvWh->fetchAll();
          } else {
            $pvActiveWarehouses = $pvDb->query("SELECT DISTINCT code, name FROM departments WHERE status = 'active' ORDER BY name ASC")->fetchAll();
          }
        } catch (\Throwable $e) {}
        ?>
        <!-- Filter and Generate Parameters -->
        <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
          <form id="formGenerateSheet" onsubmit="event.preventDefault();">
            <input type="hidden" id="sheetStation" value="<?= htmlspecialchars($_SESSION['user']['location_name'] ?? 'Victoria Hydro Power Station') ?>">
            <input type="hidden" id="sheetCostCenter" value="Mechanical">
            <input type="hidden" id="sheetYear" value="<?= date('Y') ?>">

            <div style="display: flex; gap: 16px; align-items: flex-end; max-width: 520px;">
              <div class="desk-form-group" style="margin: 0; flex: 1;">
                <label class="desk-form-label" style="font-weight: 700; color: #1e293b; margin-bottom: 6px;">Choose Warehouse / Store</label>
                <select id="sheetWarehouse" class="desk-form-control" style="height: 38px; font-weight: 600;" onchange="Desk.onSheetWarehouseChange()">
                  <?php if (!empty($pvActiveWarehouses)): ?>
                    <?php foreach ($pvActiveWarehouses as $wh): ?>
                      <?php 
                        $whLabel = trim(($wh['code'] ? $wh['code'] . ' -- ' : '') . $wh['name']);
                      ?>
                      <option value="<?= htmlspecialchars($whLabel) ?>"><?= htmlspecialchars($whLabel) ?></option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="CS -- Consumer Store">CS -- Consumer Store</option>
                    <option value="SS -- Spare Store">SS -- Spare Store</option>
                  <?php endif; ?>
                </select>
              </div>
            </div>
          </form>
        </div>

        <div id="pvSheetFreezeWarning" class="desk-card" style="display: none; padding: 20px 24px; margin-bottom: 20px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
          <div style="font-size: 14px; font-weight: 700; margin-bottom: 4px;">Warehouse Not Frozen</div>
          <div style="font-size: 13px;">Please freeze the selected warehouse in the <strong>Freeze</strong> tab first. ZIP &amp; PDF sheet downloads are locked until the warehouse is frozen.</div>
        </div>

        <div id="pvSheetContentContainer" style="display: none;">
        <!-- Sheet Management and Action Toolbar -->
        <div class="desk-card" style="margin-bottom: 20px; padding: 18px 24px;">
          <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
            <div>
              <div
                style="font-size: 15px; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                <span>Statutory Stock Count Sheets</span>
                <span class="badge"
                  style="background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 11px; padding: 3px 8px; border-radius: 4px;">21
                  Items / Sheet Standard</span>
              </div>
              <div
                style="font-size: 12px; color: #64748b; margin-top: 4px; display: flex; align-items: center; gap: 14px;">
                <span>Total Items: <strong id="genSheetTotalItemsBadge" style="color: #0f172a;">-</strong></span>
                <span>â€¢</span>
                <span>Total Sheets: <strong id="genSheetTotalSheetsBadge" style="color: #0f172a;">-</strong> PDFs</span>
                <span>â€¢</span>
                <span id="genSheetItemRange" style="color: #0284c7; font-weight: 600;">Loading items...</span>
              </div>
            </div>

            <!-- Download Action Buttons -->
            <div style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
              <div style="display: flex; align-items: center; gap: 6px;">
                <label for="sheetItemsPerPage" style="font-size: 12px; font-weight: 600; color: #475569; margin: 0;">Items / Sheet:</label>
                <input type="number" id="sheetItemsPerPage" class="desk-form-control" value="21" min="1" max="100"
                  style="width: 68px; padding: 5px 8px; font-size: 13px; font-weight: 600; text-align: center;">
              </div>
              <button type="button" class="desk-btn desk-btn-primary"
                style="background: #0284c7; border-color: #0284c7; font-weight: 600;"
                onclick="Desk.downloadAllSheetsZip()">
                <?= Icon::get('archive', 13) ?> Download All Sheets as ZIP
              </button>
              <button type="button" class="desk-btn desk-btn-default" onclick="Desk.downloadCurrentSheetPdf()">
                <?= Icon::get('file-text', 13) ?> Download Current Sheet (PDF)
              </button>
            </div>
          </div>

          <!-- Pagination & Sheet Switcher -->
          <div
            style="margin-top: 16px; padding-top: 14px; border-top: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 8px;">
              <span style="font-size: 12px; font-weight: 600; color: #475569;">Select Sheet:</span>
              <select id="genSheetPageSelect" class="desk-form-control"
                style="width: auto; height: 32px; font-size: 12px; font-weight: 600; padding: 2px 8px;"
                onchange="Desk.loadGeneratedSheet(this.value)">
                <option value="1">Sheet 1</option>
              </select>
            </div>
            <div style="display: flex; align-items: center; gap: 6px;">
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.prevSheetPage()">
                &larr; Prev Sheet
              </button>
              <span id="genSheetCurrentBadge"
                style="font-size: 12px; font-weight: 700; padding: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; color: #334155;">
                Sheet 1
              </span>
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.nextSheetPage()">
                Next Sheet &rarr;
              </button>
            </div>
          </div>
        </div>

        <!-- The 21-Row Official Physical Verification Sheet View -->
        <div id="printSheetSection" class="desk-card" style="padding: 28px 32px; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif;">
          <!-- Top Centered Company & Sheet Title -->
          <div style="text-align: center; margin-bottom: 6px;">
            <div style="font-size: 16px; font-weight: 700; color: #000;">Electricity Generation Lanka (Pvt) Ltd</div>
            <div style="font-size: 12px; color: #000; margin-top: 2px;">Physical Verification Sheet</div>
          </div>

          <!-- Report Meta Row -->
          <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px; margin-bottom: 6px; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Report ID</div><div id="pvSheetReportId">INPHVRPT01</div>
              <div>Generated By</div><div id="pvSheetGenBy">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 65px 150px; row-gap: 4px;">
              <div>Date</div><div id="pvSheetDate"><?= date('F d, Y') ?></div>
              <div>Time</div><div id="pvSheetTime"><?= date('h:i:s A') ?></div>
              <div>Page</div><div id="pvSheetPageTop">Page 1 of 1</div>
            </div>
          </div>

          <!-- Double Line -->
          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0;"></div>

          <!-- Profile & Sheet Info Row -->
          <div style="display: flex; justify-content: space-between; font-size: 12px; margin: 6px 0; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Document Profile</div><div id="pvSheetDocProfile">PHYSICAL VERIFICATION</div>
              <div>Department ID</div><div id="pvSheetDeptId">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 80px 160px; row-gap: 4px;">
              <div>Sheet No</div><div id="pvSheetNo">-</div>
              <div>Warehouse</div><div id="pvSheetWarehouse">-</div>
            </div>
          </div>

          <!-- Double Line -->
          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0 12px 0;"></div>

          <!-- Official 8-Column Item Table -->
          <div class="desk-table-wrapper" style="border: 1.5px solid #000; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 11px; color: #000;">
              <thead>
                <tr style="border-bottom: 1px solid #000; background: #fff;">
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 2px solid #000; min-width: 260px;">Mat Code &amp; Name</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 125px;">Batch</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px; font-size: 10px;">Current Gr</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 55px;">UOM</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 75px;">UP</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 70px;">Counted</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px;">Damages</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; width: 80px;">Remarks</th>
                </tr>
              </thead>
              <tbody id="generateSheetTableBody"></tbody>
            </table>
          </div>

          <!-- Official Footer: Verifiers + Total Quantity + Agreed + Notes -->
          <div style="display: flex; gap: 10px; margin-top: 12px; align-items: stretch; flex-wrap: wrap;">
            <!-- Left Box: Verifiers & CEB Observation Team -->
            <div style="flex: 1.65; min-width: 340px; border: 1.2px solid #000; padding: 10px 12px;">
              <div style="font-size: 11px; margin-bottom: 8px;">We do hereby clarify the stocks were physically counted as per the given statement</div>
              <div style="font-size: 10.5px; margin-bottom: 4px;">Verifires</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px;">
                <thead>
                  <tr>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 34%;">Name</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Designation</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Signature</th>
                  </tr>
                </thead>
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>

              <div style="font-size: 10.5px; margin-bottom: 4px;">CEB Observation Team</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px; width: 34%;"></td><td style="border: 1px solid #000; width: 33%;"></td><td style="border: 1px solid #000; width: 33%;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>
            </div>

            <!-- Right Column: Total Quantity + Agreed Box + Notes -->
            <div style="flex: 1; min-width: 240px; display: flex; flex-direction: column;">
              <div style="margin-bottom: 8px; font-size: 12px;">
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                <div>Total Quantity</div>
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
              </div>

              <div style="border: 1.2px solid #000; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                <div style="padding: 8px 10px; font-size: 10.5px;">
                  <div style="margin-bottom: 6px;">Agreed for Above Physical Count</div>
                  <div style="margin-bottom: 4px;">SK / ES</div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Name</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Signature</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between;"><span>Approved Date</span><span>............................................</span></div>
                </div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; width: 78px; vertical-align: top;">Notes for Remarks</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;"><strong>S:</strong> slow moving | <strong>N:</strong> non moving | <strong>D:</strong> Damage</td>
                  </tr>
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; vertical-align: top;">Notes to Stock Category</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;">1.Electrical items 2. Consumables 3.Fuel 4.Spare Parts 5. Goods in transit</td>
                  </tr>
                </table>
              </div>
            </div>
          </div>

          <div style="text-align: right; font-size: 11.5px; margin-top: 10px; padding-right: 24px;" id="pvSheetPageBot">Page 1 of 1</div>
        </div>
        </div>
      </div>

      <!-- SUB-PANE 3: VERIFICATION ENTRY (Official Annual Verification of Stores AV/1/A - 21 items/sheet) -->
      <div id="pv-sub-entry" class="pv-sub-pane">
        <!-- Toolbar & Sheet Switcher -->
        <div class="desk-card"
          style="margin-bottom: 16px; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
          <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            <div style="font-weight: 700; font-size: 14px;">Count Entry (AV/1/A)</div>
            <select id="pvEntryPageSelect" class="desk-form-control"
              style="width: auto; height: 32px; font-size: 12px; font-weight: 600; padding: 2px 8px;"
              onchange="Desk.loadPvEntry(this.value)">
              <option value="1">Sheet 1</option>
            </select>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.prevPvEntryPage()">&larr; Prev</button>
            <span id="pvEntryPageBadge" style="font-size: 12px; font-weight: 700; padding: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; color: #334155;">Sheet 1</span>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.nextPvEntryPage()">Next &rarr;</button>
          </div>
          <div style="display: flex; align-items: center; gap: 8px;">
            <span id="pvEntrySubmittedBadge" style="display: none; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 5px 12px; border-radius: 4px; font-size: 12px; font-weight: 700;">
              &#10003; Submitted
            </span>
            <button type="button" id="btnSubmitPvPage" class="desk-btn desk-btn-primary" onclick="Desk.submitPvPage()" style="display: inline-flex; align-items: center; gap: 5px;">
              Submit
            </button>
            <button type="button" id="btnSubmitPvEntry" class="desk-btn desk-btn-primary" onclick="Desk.submitPvCountEntry()" style="display: none; background: #0f766e; border-color: #0f766e;">
              <?= Icon::get('check-circle', 13) ?> Submit All
            </button>
          </div>
        </div>

        <div id="pvEntryFreezeWarning" class="desk-card" style="display: none; padding: 14px 20px; margin-bottom: 16px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 13px;">
          <strong>Warehouse Not Frozen:</strong> Please freeze the warehouse/store in the <strong>Freeze</strong> tab first before entering Verification Counts.
        </div>

        <!-- Official Physical Verification Sheet (100% same as Generate Sheet, with Counted/Damages/Remarks inputs) -->
        <div class="desk-card" style="padding: 28px 32px; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif;">
          <div style="text-align: center; margin-bottom: 6px;">
            <div style="font-size: 16px; font-weight: 700; color: #000;">Electricity Generation Lanka (Pvt) Ltd</div>
            <div style="font-size: 12px; color: #000; margin-top: 2px;">Physical Verification Sheet</div>
          </div>

          <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px; margin-bottom: 6px; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Report ID</div><div id="pvEntryReportId">INPHVRPT01</div>
              <div>Generated By</div><div id="pvEntryGenBy">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 65px 150px; row-gap: 4px;">
              <div>Date</div><div id="pvEntryDate"><?= date('F d, Y') ?></div>
              <div>Time</div><div id="pvEntryTime"><?= date('h:i:s A') ?></div>
              <div>Page</div><div id="pvEntryPageTop">Page 1 of 1</div>
            </div>
          </div>

          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0;"></div>

          <div style="display: flex; justify-content: space-between; font-size: 12px; margin: 6px 0; gap: 16px; flex-wrap: wrap;">
            <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
              <div>Document Profile</div><div id="pvEntryDocProfile">PHYSICAL VERIFICATION</div>
              <div>Department ID</div><div id="pvEntryCostCenter">-</div>
            </div>
            <div style="display: grid; grid-template-columns: 80px 160px; row-gap: 4px;">
              <div>Sheet No</div><div id="pvEntrySheetNo">-</div>
              <div>Warehouse</div><div id="pvEntryWarehouse">-</div>
            </div>
          </div>

          <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0 12px 0;"></div>

          <div class="desk-table-wrapper" style="border: 1.5px solid #000; overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse; font-size: 11px; color: #000;">
              <thead>
                <tr style="border-bottom: 1px solid #000; background: #fff;">
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 2px solid #000; min-width: 260px;">Mat Code &amp; Name</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 125px;">Batch</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px; font-size: 10px;">Current Gr</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 55px;">UOM</th>
                  <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 75px;">UP</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 90px;">Counted</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 85px;">Damages</th>
                  <th style="padding: 5px 6px; text-align: center; font-weight: 500; min-width: 120px;">Remarks</th>
                </tr>
              </thead>
              <tbody id="pvEntryTableBody"></tbody>
            </table>
          </div>

          <div style="display: flex; gap: 10px; margin-top: 12px; align-items: stretch; flex-wrap: wrap;">
            <div style="flex: 1.65; min-width: 340px; border: 1.2px solid #000; padding: 10px 12px;">
              <div style="font-size: 11px; margin-bottom: 8px;">We do hereby clarify the stocks were physically counted as per the given statement</div>
              <div style="font-size: 10.5px; margin-bottom: 4px;">Verifires</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px;">
                <thead>
                  <tr>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 34%;">Name</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Designation</th>
                    <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Signature</th>
                  </tr>
                </thead>
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>

              <div style="font-size: 10.5px; margin-bottom: 4px;">CEB Observation Team</div>
              <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                <tbody>
                  <tr><td style="border: 1px solid #000; height: 19px; width: 34%;"></td><td style="border: 1px solid #000; width: 33%;"></td><td style="border: 1px solid #000; width: 33%;"></td></tr>
                  <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                </tbody>
              </table>
            </div>

            <div style="flex: 1; min-width: 240px; display: flex; flex-direction: column;">
              <div style="margin-bottom: 8px; font-size: 12px;">
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                <div style="display: flex; justify-content: space-between;"><span>Total Quantity</span><strong id="pvEntryTotalQty">0</strong></div>
                <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
              </div>

              <div style="border: 1.2px solid #000; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                <div style="padding: 8px 10px; font-size: 10.5px;">
                  <div style="margin-bottom: 6px;">Agreed for Above Physical Count</div>
                  <div style="margin-bottom: 4px;">SK / ES</div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Name</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Signature</span><span>............................................</span></div>
                  <div style="display: flex; justify-content: space-between;"><span>Approved Date</span><span>............................................</span></div>
                </div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; width: 78px; vertical-align: top;">Notes for Remarks</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;"><strong>S:</strong> slow moving | <strong>N:</strong> non moving | <strong>D:</strong> Damage</td>
                  </tr>
                  <tr>
                    <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; vertical-align: top;">Notes to Stock Category</td>
                    <td style="border-top: 1px solid #000; padding: 4px 6px;">1.Electrical items 2. Consumables 3.Fuel 4.Spare Parts 5. Goods in transit</td>
                  </tr>
                </table>
              </div>
            </div>
          </div>

          <div style="text-align: right; font-size: 11.5px; margin-top: 10px; padding-right: 24px;" id="pvEntryPageBot">Page 1 of 1</div>
        </div>
      </div>

      <!-- SUB-PANE 4: VERIFICATION EDIT (Same Official AV/1/A Layout - 21 items/sheet, shown only after Count Entry Submit) -->
      <div id="pv-sub-edit" class="pv-sub-pane">
        <div id="pvEditEmptyNotice" class="desk-card" style="padding: 40px 24px; text-align: center; color: #64748b;">
          <div style="font-size: 15px; font-weight: 700; color: #1e293b; margin-bottom: 6px;">No Submitted Counts Yet</div>
          <div style="font-size: 12.5px;">Complete all sheets in the <strong>Count Entry</strong> tab and click <strong>Submit</strong> to view and edit verification counts here.</div>
        </div>

        <div id="pvEditContentWrapper" style="display: none;">
          <div class="desk-card"
          style="margin-bottom: 16px; padding: 14px 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
          <div style="font-weight: 700; font-size: 14px;">Verification Edit (AV/1/A)</div>
          <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <select id="pvEditPageSelect" class="desk-form-control"
              style="width: auto; height: 32px; font-size: 12px; font-weight: 600; padding: 2px 8px;"
              onchange="Desk.loadPvEdit(this.value)">
              <option value="1">Sheet 1</option>
            </select>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.prevPvEditPage()">&larr; Prev</button>
            <span id="pvEditPageBadge" style="font-size: 12px; font-weight: 700; padding: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; color: #334155;">Sheet 1</span>
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.nextPvEditPage()">Next &rarr;</button>
            <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.saveVerificationCounts('#pvEditTableBody')">
              <?= Icon::get('edit-3', 13) ?> Update All Changes
            </button>
          </div>
        </div>

          <!-- Official Physical Verification Sheet (Same 8-column INPHVRPT01 layout as Count Entry) -->
          <div class="desk-card" style="padding: 28px 32px; background: #fff; color: #000; font-family: Arial, Helvetica, sans-serif;">
            <div style="text-align: center; margin-bottom: 6px;">
              <div style="font-size: 16px; font-weight: 700; color: #000;">Electricity Generation Lanka (Pvt) Ltd</div>
              <div style="font-size: 12px; color: #000; margin-top: 2px;">Physical Verification Sheet</div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: flex-end; font-size: 12px; margin-bottom: 6px; gap: 16px; flex-wrap: wrap;">
              <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
                <div>Report ID</div><div id="pvEditReportId">INPHVRPT01</div>
                <div>Generated By</div><div id="pvEditGenBy">-</div>
              </div>
              <div style="display: grid; grid-template-columns: 65px 150px; row-gap: 4px;">
                <div>Date</div><div id="pvEditDate"><?= date('F d, Y') ?></div>
                <div>Time</div><div id="pvEditTime"><?= date('h:i:s A') ?></div>
                <div>Page</div><div id="pvEditPageTop">Page 1 of 1</div>
              </div>
            </div>

            <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0;"></div>

            <div style="display: flex; justify-content: space-between; font-size: 12px; margin: 6px 0; gap: 16px; flex-wrap: wrap;">
              <div style="display: grid; grid-template-columns: 110px auto; row-gap: 4px;">
                <div>Document Profile</div><div id="pvEditDocProfile">PHYSICAL VERIFICATION</div>
                <div>Department ID</div><div id="pvEditCostCenter">-</div>
              </div>
              <div style="display: grid; grid-template-columns: 80px 160px; row-gap: 4px;">
                <div>Sheet No</div><div id="pvEditSheetNo">-</div>
                <div>Warehouse</div><div id="pvEditWarehouse">-</div>
              </div>
            </div>

            <div style="border-top: 1px solid #000; border-bottom: 1px solid #000; height: 3px; margin: 6px 0 12px 0;"></div>

            <div class="desk-table-wrapper" style="border: 1.5px solid #000; overflow-x: auto;">
              <table style="width: 100%; border-collapse: collapse; font-size: 11px; color: #000;">
                <thead>
                  <tr style="border-bottom: 1px solid #000; background: #fff;">
                    <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 2px solid #000; min-width: 260px;">Mat Code &amp; Name</th>
                    <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 125px;">Batch</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 65px; font-size: 10px;">Current Gr</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 55px;">UOM</th>
                    <th style="padding: 5px 8px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 75px;">UP</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 90px;">Counted</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; border-right: 1px solid #000; width: 85px;">Damages</th>
                    <th style="padding: 5px 6px; text-align: center; font-weight: 500; min-width: 120px;">Remarks</th>
                  </tr>
                </thead>
                <tbody id="pvEditTableBody"></tbody>
              </table>
            </div>

            <div style="display: flex; gap: 10px; margin-top: 12px; align-items: stretch; flex-wrap: wrap;">
              <div style="flex: 1.65; min-width: 340px; border: 1.2px solid #000; padding: 10px 12px;">
                <div style="font-size: 11px; margin-bottom: 8px;">We do hereby clarify the stocks were physically counted as per the given statement</div>
                <div style="font-size: 10.5px; margin-bottom: 4px;">Verifires</div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 10px;">
                  <thead>
                    <tr>
                      <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 34%;">Name</th>
                      <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Designation</th>
                      <th style="border: 1px solid #000; padding: 2px 6px; font-weight: 500; text-align: center; width: 33%;">Signature</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  </tbody>
                </table>

                <div style="font-size: 10.5px; margin-bottom: 4px;">CEB Observation Team</div>
                <table style="width: 100%; border-collapse: collapse; font-size: 10.5px;">
                  <tbody>
                    <tr><td style="border: 1px solid #000; height: 19px; width: 34%;"></td><td style="border: 1px solid #000; width: 33%;"></td><td style="border: 1px solid #000; width: 33%;"></td></tr>
                    <tr><td style="border: 1px solid #000; height: 19px;"></td><td style="border: 1px solid #000;"></td><td style="border: 1px solid #000;"></td></tr>
                  </tbody>
                </table>
              </div>

              <div style="flex: 1; min-width: 240px; display: flex; flex-direction: column;">
                <div style="margin-bottom: 8px; font-size: 12px;">
                  <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                  <div style="display: flex; justify-content: space-between;"><span>Total Quantity</span><strong id="pvEditTotalQty">0</strong></div>
                  <div style="text-align: center; letter-spacing: 1px; font-size: 10px;">==============</div>
                </div>

                <div style="border: 1.2px solid #000; flex: 1; display: flex; flex-direction: column; justify-content: space-between;">
                  <div style="padding: 8px 10px; font-size: 10.5px;">
                    <div style="margin-bottom: 6px;">Agreed for Above Physical Count</div>
                    <div style="margin-bottom: 4px;">SK / ES</div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Name</span><span>............................................</span></div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;"><span>Signature</span><span>............................................</span></div>
                    <div style="display: flex; justify-content: space-between;"><span>Approved Date</span><span>............................................</span></div>
                  </div>
                  <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                    <tr>
                      <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; width: 78px; vertical-align: top;">Notes for Remarks</td>
                      <td style="border-top: 1px solid #000; padding: 4px 6px;"><strong>S:</strong> slow moving | <strong>N:</strong> non moving | <strong>D:</strong> Damage</td>
                    </tr>
                    <tr>
                      <td style="border-top: 1px solid #000; border-right: 1px solid #000; padding: 4px 6px; vertical-align: top;">Notes to Stock Category</td>
                      <td style="border-top: 1px solid #000; padding: 4px 6px;">1.Electrical items 2. Consumables 3.Fuel 4.Spare Parts 5. Goods in transit</td>
                    </tr>
                  </table>
                </div>
              </div>
            </div>

            <div style="text-align: right; font-size: 11.5px; margin-top: 10px; padding-right: 24px;" id="pvEditPageBot">Page 1 of 1</div>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 5: VERIFICATION VALIDATION -->
      <div id="pv-sub-validation" class="pv-sub-pane">
        <div class="desk-card"
          style="padding: 20px 24px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
          <div>
            <h4 style="font-size: 1.05rem; font-weight: 700; color: var(--text-dark); margin: 0 0 6px 0;">
              Following Documents are pending for your validation
            </h4>
            <div style="font-size: 13px; color: var(--text-muted);">
              Please review discrepancy thresholds prior to signing audit validation.
            </div>
          </div>
          <button class="desk-btn desk-btn-primary" onclick="Desk.validatePvSession()">
            <?= Icon::get('check-circle', 13) ?> Validate Verification Sheet
          </button>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Verification Batches Pending Validation</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Session Code</th>
                  <th>Cost Center</th>
                  <th>Date of Survey</th>
                  <th>Counted Items</th>
                  <th>Surplus Total</th>
                  <th>Deficit Total</th>
                  <th>Current Status</th>
                  <th>Action</th>
                </tr>
              </thead>
              <tbody id="pvValidationTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 6: VERIFICATION APPROVAL -->
      <div id="pv-sub-approval" class="pv-sub-pane">
        <div class="workspace-cards-grid"
          style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); margin-bottom: 20px;">
          <div class="desk-stat-card">
            <div class="stat-card-title">Validation Sign-off</div>
            <div class="stat-card-value" style="color: #059669; font-size: 1.2rem;">VALIDATED</div>
            <div style="font-size: 11px; color: var(--text-muted); margin-top: 4px;">Verified by Internal Audit Unit
            </div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Discrepancy Items Count</div>
            <div class="stat-card-value" id="pvApprovalDiscrepanciesCount">0 Items</div>
          </div>
          <div class="desk-stat-card">
            <div class="stat-card-title">Net Financial Impact</div>
            <div class="stat-card-value" id="pvApprovalNetImpact">Rs. 0.00</div>
          </div>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Approved Session Authorization Register</div>
            <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.approvePvSession()">
              <?= Icon::get('award', 13) ?> Approve for GL Posting
            </button>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Session Code</th>
                  <th>Title</th>
                  <th>Survey Date</th>
                  <th>Authorized Storekeeper</th>
                  <th>Lead Auditor</th>
                  <th>Approval Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="pvApprovalTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 7: VERIFICATION POSTING -->
      <div id="pv-sub-posting" class="pv-sub-pane">
        <div class="desk-card"
          style="padding: 20px 24px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center;">
          <div>
            <div style="font-weight: 700; font-size: 1.05rem; color: var(--text-dark); margin-bottom: 4px;">
              Pending Inventory Adjustments Ready for Posting
            </div>
            <div style="font-size: 13px; color: var(--text-muted);">
              Updates live FIFO batch remaining quantities to match audited counts and writes reconciliation ledger
              entries.
            </div>
          </div>
          <button class="desk-btn desk-btn-primary" onclick="Desk.postVerification()">
            <?= Icon::get('send', 13) ?> Post Verification to Inventory
          </button>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">Stock Ledger Adjustments Preview</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>SKU</th>
                  <th>Description</th>
                  <th>Bin</th>
                  <th>Book Qty</th>
                  <th>Audited Count</th>
                  <th>Adjustment</th>
                  <th>Unit Price</th>
                  <th>Total Value (LKR)</th>
                  <th>Adjustment Type</th>
                </tr>
              </thead>
              <tbody id="pvPostingTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 8: VERIFICATION GL POSTING -->
      <div id="pv-sub-gl" class="pv-sub-pane">
        <div class="desk-card" style="padding: 20px 24px; margin-bottom: 20px;">
          <form id="pvGlPostingForm" onsubmit="event.preventDefault(); Desk.loadGlPreview();">
            <div
              style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
              <div style="display: flex; align-items: center; gap: 14px;">
                <label style="font-weight: 700; font-size: 14px; white-space: nowrap;">Warehouse:</label>
                <select id="glWarehouse" class="desk-form-control" style="width: 280px;">
                  <option value="Central Main Store" selected>Central Main Store</option>
                  <option value="Mechanical Spares Warehouse">Mechanical Spares Warehouse</option>
                  <option value="Electrical Spares Warehouse">Electrical Spares Warehouse</option>
                  <option value="Turbine & Heavy Equipment Yard">Turbine & Heavy Equipment Yard</option>
                  <option value="Fuel & Lubricant Depot">Fuel & Lubricant Depot</option>
                </select>
                <button type="submit" class="desk-btn desk-btn-default">
                  Get Details
                </button>
              </div>
              <button type="button" class="desk-btn desk-btn-primary" onclick="Desk.transferToGL()">
                <?= Icon::get('database', 13) ?> Transfer Values to GL
              </button>
            </div>
          </form>
        </div>

        <div class="desk-card">
          <div class="desk-card-header">
            <div class="desk-card-title">General Ledger (GL) Journal Voucher Entry Preview</div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Account Code</th>
                  <th>Account Name</th>
                  <th>Debit (Rs.)</th>
                  <th>Credit (Rs.)</th>
                  <th>Narration</th>
                </tr>
              </thead>
              <tbody id="pvGlTableBody"></tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- SUB-PANE 9: UNFREEZE BATCHES -->
      <div id="pv-sub-unfreeze" class="pv-sub-pane">
        <div class="desk-card" style="margin-bottom: 20px;">
          <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 20px; flex-wrap: wrap; gap: 12px;">
            <div>
              <div style="font-weight: 700; font-size: 14px; color: var(--text-dark);">Unfreeze Warehouses / Branches</div>
              <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">Select frozen warehouses below to re-open them for normal GRN and Material Issue operations.</div>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
              <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.loadWarehouseFreezeTables()">
                <?= Icon::get('refresh', 13) ?> Refresh
              </button>
              <button class="desk-btn desk-btn-primary" onclick="Desk.freezeSelectedWarehouses(false)">
                <?= Icon::get('unlock', 13) ?> Unfreeze Selected Warehouses
              </button>
            </div>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th style="width: 40px; text-align: center;">
                    <input type="checkbox" id="unfreezeSelectAll" onchange="document.querySelectorAll('.unfreeze-wh-chk').forEach(c => { if(!c.disabled) c.checked = this.checked; })">
                  </th>
                  <th>Code</th>
                  <th>Department / Warehouse Name</th>
                  <th>Status</th>
                  <th>Frozen At</th>
                  <th>Frozen By</th>
                </tr>
              </thead>
              <tbody id="unfreezeWarehousesTableBody">
                <tr><td colspan="6" style="text-align: center; color: #94a3b8; padding: 20px;">Loading frozen warehouses...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div> <!-- Close #tab-pv-workflow -->

    <!-- ============================================================
         PANE: PHV REPORTS (AV 7 & AUDIT DESK)
         ============================================================ -->
