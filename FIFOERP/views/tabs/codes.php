<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
    <div id="tab-codes" class="tab-pane" style="display: none;">
      <div id="codeTabReqItemBanner" style="display: none; margin-bottom: 14px; padding: 12px 16px; background: #fefce8; border: 1px solid #fde047; border-radius: 6px; align-items: center; justify-content: space-between; gap: 12px;">
        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
          <span style="font-size: 12px; font-weight: 700; color: #854d0e; text-transform: uppercase; letter-spacing: 0.4px;">Requested Item Name:</span>
          <strong id="codeTabReqItemName" style="font-size: 15px; color: #713f12;"></strong>
        </div>
        <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.clearPendingReqCodeBanner()" title="Clear requested item banner">&times; Clear</button>
      </div>
      <?php
        $allTiersGrouped = $allTiersGrouped ?? (new \App\Models\MasterItem())->getAllTiersGrouped();
        $searchPrefix = 'user';
        include dirname(__DIR__) . '/components/item_search_module.php';
      ?>

      <!-- My Station's Submitted Code Creation Requests Card -->
      <div class="card" id="myStationRequestsCard" style="padding: 0; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); margin: 24px 0 0 0; overflow: hidden;">
        <div style="padding: 10px 14px; background: #f8fafc; border-bottom: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="font-size: 0.95rem; font-weight: 700; color: #0f172a; margin: 0;">My Station's Code Creation Requests</h4>
            <span style="font-size: 0.75rem; color: #64748b;">
              Track approval status of requested item codes submitted by <strong><?= htmlspecialchars($currentUser['location_name'] ?? 'Power Station') ?></strong>
            </span>
          </div>
          <button type="button" class="btn btn-secondary btn-sm" onclick="if(typeof loadStationRequests==='function') loadStationRequests();"
            style="font-size: 0.75rem; font-weight: 600; padding: 3px 10px; height: 28px; border-radius: 3px; border: 1px solid #cbd5e1; background: #ffffff; cursor: pointer;" title="Refresh Requests List">
            Refresh Requests
          </button>
        </div>

        <div style="overflow-x: auto; max-height: 480px; overflow-y: auto;">
          <table style="width: 100%; border-collapse: collapse; font-size: 0.8125rem; margin-bottom: 0;">
            <thead style="position: sticky; top: 0; background: #f1f5f9; z-index: 2; border-bottom: 1px solid #cbd5e1;">
              <tr>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 140px;">ITEM CODE</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px;">ITEM DESCRIPTION &amp; SPECS</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 70px;">UOM</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 130px;">REQUESTED AT</th>
                <th style="padding: 6px 10px; text-align: left; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 150px;">STATUS</th>
                <th style="padding: 6px 10px; text-align: right; font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; width: 140px;">ACTION</th>
              </tr>
            </thead>
            <tbody id="stationRequestsTableBody">
              <tr>
                <td colspan="6" style="text-align: center; padding: 20px; color: #64748b; font-size: 0.8125rem;">
                  No code creation requests found. Use the <strong>Request Code</strong> button above to request new codes.
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      <div style="display: none;">
      <div class="workspace-header">
        <div class="workspace-title-box">
          <h1>Item &amp; Material Codes Directory</h1>
          <div class="workspace-subtitle">Master CEB Inventory Items, Technical Specifications &amp; Stock SKU Registry</div>
        </div>
        <div class="workspace-actions">
          <button type="button" class="desk-btn desk-btn-primary" onclick="Desk.openRequestItemCodeModal('grn')">
            <span class="desk-btn-icon"><?= Icon::get('plus', 14) ?></span>
            <span>+ Request &amp; Add New Code</span>
          </button>
        </div>
      </div>

      <!-- Search, Filter & Quick Stats Bar -->
      <div class="desk-card" style="margin-bottom: 16px; padding: 14px 18px;">
        <div style="display: flex; gap: 14px; align-items: center; flex-wrap: wrap; justify-content: space-between;">
          <!-- Multi-format Search Input -->
          <div style="position: relative; flex: 1; min-width: 320px; max-width: 540px;">
            <span style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 13px;">ðŸ”</span>
            <input type="text" 
                   id="masterCodesSearchInput" 
                   class="frappe-control" 
                   style="height: 36px; padding-left: 36px; padding-right: 30px; font-size: 12.5px; border-radius: 6px; width: 100%;"
                   placeholder="Search code or name (e.g. 10101000, 01-01-01-000, 1-01, Bearing...)"
                   oninput="Desk.filterCodesTab(this.value)">
            <span id="codesSearchClearBtn" 
                  onclick="document.getElementById('masterCodesSearchInput').value=''; Desk.filterCodesTab('');"
                  style="display: none; position: absolute; right: 10px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #94a3b8; font-size: 16px;">&times;</span>
          </div>

          <!-- Category Filter Pills -->
          <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;" id="codesCategoryPills">
            <button type="button" class="desk-tab-pill active" onclick="Desk.setCodesCategoryFilter('', this)">All Categories</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Mechanical', this)">Mechanical</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Electrical', this)">Electrical</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Civil', this)">Civil</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Consumable', this)">Consumables</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Lubricant', this)">Lubricants</button>
            <button type="button" class="desk-tab-pill" onclick="Desk.setCodesCategoryFilter('Instrumentation', this)">Instrumentation</button>
          </div>
        </div>
      </div>

      <!-- Master Codes Table Card -->
      <div class="desk-card">
        <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px 18px; border-bottom: 1px solid #e2e8f0; background: #f8fafc;">
          <div style="font-size: 13px; font-weight: 600; color: #1e293b;" id="codesCountBadge">
            Loading item codes...
          </div>
          <div style="font-size: 11.5px; color: #64748b;">
            Intelligent format search active (hyphens, raw digits, leading zeros)
          </div>
        </div>
        <div class="desk-table-wrapper" style="max-height: 560px; overflow-y: auto;">
          <table class="desk-table">
            <thead>
              <tr>
                <th style="width: 50px; text-align: center;">#</th>
                <th style="width: 170px;">Item Code (SKU)</th>
                <th>Item Description / Name</th>
                <th style="width: 140px;">Category</th>
                <th style="width: 90px; text-align: center;">UOM</th>
                <th style="width: 140px; text-align: right;">Std Unit Rate</th>
                <th style="width: 100px; text-align: center;">Status</th>
                <th style="width: 120px; text-align: center;">Actions</th>
              </tr>
            </thead>
            <tbody id="codesTableBody">
              <tr>
                <td colspan="8" style="text-align: center; padding: 30px; color: #64748b;">Loading codes directory...</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
      </div>
    </div>
