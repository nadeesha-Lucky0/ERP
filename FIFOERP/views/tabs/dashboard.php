<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
      <div id="tab-dashboard" class="tab-pane">
        <div class="workspace-header" style="margin-bottom: 16px;">
          <div class="workspace-title-box">
            <h1>Home Desk</h1>
            <div class="workspace-subtitle">Cumulative Transaction Values &amp; Financial Ledger Overview</div>
          </div>
        </div>

        <!-- ============================================================
           MAIN CUMULATIVE TRANSACTION VALUES CHART (MATCHING SCREENSHOT)
           ============================================================ -->
        <div class="chart-card">
          <div class="chart-card-header">
            <h2 class="chart-italic-title">
              Below Chart Displays the Cumulative Transaction Values for Each Month on the Current Year
            </h2>
            <div class="chart-sub-meta">
              Financial Year <?= $chartYear ?> &bull; Electricity Generation Lanka (Pvt) Ltd Operational Ledger &bull;
              Victoria Hydro Power Station (831)
            </div>
          </div>

          <div class="chart-layout-grid">
            <!-- Interactive SVG Bar Chart -->
            <div class="chart-svg-container" id="svgChartWrapper">
              <div id="chartTooltip" class="chart-tooltip"></div>
              <svg viewBox="0 0 740 380" width="100%" height="380"
                style="overflow: visible; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
                <!-- Grid lines -->
                <g class="chart-grid" stroke="#d1d5db" stroke-dasharray="2,3" stroke-width="0.8">
                  <line x1="120" y1="40" x2="680" y2="40" />
                  <line x1="120" y1="105" x2="680" y2="105" />
                  <line x1="120" y1="170" x2="680" y2="170" />
                  <line x1="120" y1="235" x2="680" y2="235" />
                  <line x1="120" y1="300" x2="680" y2="300" stroke="#475569" stroke-dasharray="0" stroke-width="1.5" />
                </g>
                <line x1="120" y1="35" x2="120" y2="305" stroke="#475569" stroke-width="1.5" />

                <!-- Y-Axis Ticks & Labels -->
                <g font-size="12" fill="#1e293b" text-anchor="end" font-weight="500">
                  <text x="112" y="44">$20,000,000.00</text>
                  <line x1="115" y1="40" x2="120" y2="40" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="109">$15,000,000.00</text>
                  <line x1="115" y1="105" x2="120" y2="105" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="174">$10,000,000.00</text>
                  <line x1="115" y1="170" x2="120" y2="170" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="239">$5,000,000.00</text>
                  <line x1="115" y1="235" x2="120" y2="235" stroke="#475569" stroke-width="1.5" />

                  <text x="112" y="304">$0.00</text>
                  <line x1="115" y1="300" x2="120" y2="300" stroke="#475569" stroke-width="1.5" />
                </g>

                <!-- Y-Axis Title -->
                <text transform="rotate(-90)" x="-170" y="20" font-size="12" font-weight="600" fill="#334155"
                  text-anchor="middle">
                  Transaction Value in LKR
                </text>

                <!-- Cluster 1: Receipts Bars -->
                <g id="receiptsBarsGroup">
                  <?php
                  $barWidth = 14;
                  $barGap = 3;
                  $step = $barWidth + $barGap;
                  $numBars = count($monthlyTransactionData);
                  $groupWidth = ($numBars * $step) - $barGap;
                  $receiptsBaseX = 282 - ($groupWidth / 2);
                  $maxVal = 20000000.00;
                  $chartHeightPixels = 260;

                  $posIdx = 0;
                  foreach ($monthlyTransactionData as $m):
                    $val = $m['receipts'];
                    $barHeight = ($val / $maxVal) * $chartHeightPixels;
                    if ($barHeight < 2 && $val > 0)
                      $barHeight = 2;
                    $xPos = $receiptsBaseX + ($posIdx * $step);
                    $yPos = 300 - $barHeight;
                    $posIdx++;
                    ?>
                    <rect x="<?= round($xPos, 1) ?>" y="<?= round($yPos, 1) ?>" width="<?= $barWidth ?>"
                      height="<?= round($barHeight, 1) ?>" fill="<?= $m['color'] ?>" class="chart-bar-rect"
                      data-category="Receipts" data-month="<?= htmlspecialchars($m['label']) ?>"
                      data-month-name="<?= htmlspecialchars($m['month_name']) ?>" data-val="<?= number_format($val, 2) ?>"
                      style="cursor: pointer; transition: opacity 0.15s ease;">
                      <title>Receipts (<?= $m['label'] ?>): Rs. <?= number_format($val, 2) ?></title>
                    </rect>
                  <?php endforeach; ?>
                </g>

                <!-- Cluster 2: Issues Bars -->
                <g id="issuesBarsGroup">
                  <?php
                  $issuesBaseX = 502 - ($groupWidth / 2);
                  $posIdx = 0;
                  foreach ($monthlyTransactionData as $m):
                    $val = $m['issues'];
                    $barHeight = ($val / $maxVal) * $chartHeightPixels;
                    if ($barHeight < 2 && $val > 0)
                      $barHeight = 2;
                    $xPos = $issuesBaseX + ($posIdx * $step);
                    $yPos = 300 - $barHeight;
                    $posIdx++;
                    ?>
                    <rect x="<?= round($xPos, 1) ?>" y="<?= round($yPos, 1) ?>" width="<?= $barWidth ?>"
                      height="<?= round($barHeight, 1) ?>" fill="<?= $m['color'] ?>" class="chart-bar-rect"
                      data-category="Issues" data-month="<?= htmlspecialchars($m['label']) ?>"
                      data-month-name="<?= htmlspecialchars($m['month_name']) ?>" data-val="<?= number_format($val, 2) ?>"
                      style="cursor: pointer; transition: opacity 0.15s ease;">
                      <title>Issues (<?= $m['label'] ?>): Rs. <?= number_format($val, 2) ?></title>
                    </rect>
                  <?php endforeach; ?>
                </g>

                <!-- X-Axis Major Labels -->
                <text x="282" y="324" font-size="14" font-weight="600" fill="#1e293b" text-anchor="middle">
                  Receipts
                </text>
                <text x="502" y="324" font-size="14" font-weight="600" fill="#1e293b" text-anchor="middle">
                  Issues
                </text>
                <text x="392" y="354" font-size="13" font-weight="600" fill="#334155" text-anchor="middle">
                  Transaction Type
                </text>
              </svg>
            </div>

            <!-- Color-Coded Right Legend (11-2026 to 1-2026) -->
            <div class="chart-legend-box">
              <?php
              $reversedMonths = array_reverse($monthlyTransactionData);
              foreach ($reversedMonths as $rm):
                ?>
                <div class="legend-item" title="<?= htmlspecialchars($rm['month_name']) ?> <?= $chartYear ?>">
                  <span class="legend-color-box" style="background-color: <?= $rm['color'] ?>;"></span>
                  <span><?= htmlspecialchars($rm['label']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- ============================================================
             REAL FINANCIAL REPORT BREAKDOWN TABLE
             ============================================================ -->
          <div style="margin-top: 28px; border-top: 1px solid #e2e8f0; padding-top: 20px;">
            <div
              style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; flex-wrap: wrap; gap: 10px;">
              <div>
                <div
                  style="font-weight: 700; font-size: 15px; color: var(--text-dark); display: flex; align-items: center; gap: 8px;">
                  <?= Icon::get('file-text', 16) ?>
                  <span>Monthly Cumulative Transaction Values Ledger</span>
                </div>
                <div style="font-size: 12px; color: var(--text-muted); margin-top: 2px;">
                  Audited Inward Receipts (GRN), Outward Issues (FIFO) and Net Stock Movement for Financial Year
                  <?= $chartYear ?>
                </div>
              </div>
              <div style="display: flex; gap: 8px;">
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="window.print()">
                  <?= Icon::get('printer', 13) ?> Print Report
                </button>
              </div>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Period (Month)</th>
                    <th style="text-align: right;">GRN Receipts (LKR)</th>
                    <th style="text-align: right;">Material Issues (LKR)</th>
                    <th style="text-align: right;">Net Monthly Variance (LKR)</th>
                    <th style="text-align: right;">Cumulative Stock Retention (LKR)</th>
                    <th style="text-align: center;">Audit Status</th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $totRx = 0;
                  $totIss = 0;
                  foreach ($monthlyTransactionData as $m):
                    $totRx += $m['receipts'];
                    $totIss += $m['issues'];
                    ?>
                    <tr>
                      <td>
                        <span class="legend-color-box"
                          style="display: inline-block; vertical-align: middle; margin-right: 6px; width: 10px; height: 10px; background-color: <?= $m['color'] ?>;"></span>
                        <strong><?= htmlspecialchars($m['month_name']) ?>     <?= $chartYear ?></strong>
                        (<?= htmlspecialchars($m['label']) ?>)
                      </td>
                      <td style="text-align: right; color: #0d9488; font-weight: 600;">Rs.
                        <?= number_format($m['receipts'], 2) ?></td>
                      <td style="text-align: right; color: #e11d48; font-weight: 600;">Rs.
                        <?= number_format($m['issues'], 2) ?></td>
                      <td
                        style="text-align: right; font-weight: 600; color: <?= ($m['variance'] >= 0) ? '#0284c7' : '#d97706' ?>;">
                        Rs. <?= number_format($m['variance'], 2) ?>
                      </td>
                      <td style="text-align: right; font-weight: 700; color: #0f172a;">Rs.
                        <?= number_format($m['cumulative'], 2) ?></td>
                      <td style="text-align: center;">
                        <?php if ($m['month_index'] <= 10): ?>
                          <span class="badge badge-success" style="font-size: 11px;">Audit Closed</span>
                        <?php else: ?>
                          <span class="badge badge-warning" style="font-size: 11px;">Current Period</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
                <tfoot>
                  <tr style="background: #f8fafc; font-weight: 700; border-top: 2px solid #cbd5e1;">
                    <td>Year-to-Date (YTD) Total</td>
                    <td style="text-align: right; color: #0d9488;">Rs. <?= number_format($totRx, 2) ?></td>
                    <td style="text-align: right; color: #e11d48;">Rs. <?= number_format($totIss, 2) ?></td>
                    <td style="text-align: right; color: #0284c7;">Rs. <?= number_format($totRx - $totIss, 2) ?></td>
                    <td style="text-align: right; color: #0f172a;">Rs. <?= number_format($totRx - $totIss, 2) ?></td>
                    <td style="text-align: center;"><span class="badge badge-info"
                        style="font-size: 11px;">Verified</span></td>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
        </div>

        <?php
        $lowStockAlerts = [];
        try {
          $lsCentral = \App\Config\Database::getConnection();
          $lsLocId = (int)($currentUser['location_id'] ?? 1);
          $lsStationDb = \App\Config\Database::getStationConnection($lsLocId);
          $stConfigured = $lsCentral->prepare("
            SELECT m.formatted_code AS sku, m.raw_code, m.item_name, m.uom, s.min_reorder_level
            FROM station_items s
            JOIN fifo_master_items m ON s.master_item_id = m.id
            WHERE s.station_id = :loc
              AND s.min_reorder_level > 0
              AND (s.is_active = 1 OR s.is_active IS NULL)
              AND m.status = 'ACTIVE'
            ORDER BY m.formatted_code ASC
          ");
          $stConfigured->execute([':loc' => $lsLocId]);
          $configuredItems = $stConfigured->fetchAll();
          if (!empty($configuredItems)) {
            $stockMap = [];
            $stBat = $lsStationDb->prepare("SELECT sku, COALESCE(SUM(remaining_quantity), 0) AS qty FROM fifo_batches WHERE location_id = :loc AND (status IS NULL OR status = 'active') GROUP BY sku");
            $stBat->execute([':loc' => $lsLocId]);
            foreach ($stBat->fetchAll() as $br) {
              $stockMap[trim((string)$br['sku'])] = (float)$br['qty'];
            }
            foreach ($configuredItems as $ci) {
              $curQty = $stockMap[trim((string)$ci['sku'])] ?? ($stockMap[trim((string)$ci['raw_code'])] ?? 0.0);
              if ($curQty <= (float)$ci['min_reorder_level']) {
                $ci['current_qty'] = $curQty;
                $lowStockAlerts[] = $ci;
              }
            }
          }
        } catch (\Throwable $e) {
        }
        if (!empty($lowStockAlerts)):
        ?>
        <div class="desk-card" style="margin-top: 20px; border: 1px solid #fecaca;">
          <div class="desk-card-header" style="background: #fef2f2; border-bottom: 1px solid #fecaca;">
            <div>
              <h3 class="desk-card-title" style="color: #991b1b;">Low Stock &amp; Reorder Level Alerts</h3>
              <p class="desk-card-subtitle" style="color: #b91c1c;">Items at or below their configured minimum reorder level</p>
            </div>
            <span class="desk-badge badge-danger"><?= count($lowStockAlerts) ?> Alert(s)</span>
          </div>
          <div class="desk-table-wrapper">
            <table class="desk-table">
              <thead>
                <tr>
                  <th>Item Code</th>
                  <th>Item Name</th>
                  <th>UOM</th>
                  <th style="text-align: right;">Current Stock</th>
                  <th style="text-align: right;">Min Reorder Level</th>
                  <th>Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($lowStockAlerts as $ls): ?>
                  <tr>
                    <td><code><?= htmlspecialchars($ls['sku']) ?></code></td>
                    <td><strong><?= htmlspecialchars($ls['item_name']) ?></strong></td>
                    <td><?= htmlspecialchars($ls['uom'] ?? 'Nos') ?></td>
                    <td style="text-align: right; font-weight: 700; color: #b91c1c;"><?= number_format((float)$ls['current_qty'], 2) ?></td>
                    <td style="text-align: right; font-weight: 600;"><?= number_format((float)$ls['min_reorder_level'], 2) ?></td>
                    <td>
                      <span class="desk-badge badge-danger">
                        <?= ((float)$ls['current_qty'] <= 0) ? 'Out of Stock' : 'Low Stock' ?>
                      </span>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <!-- ============================================================
         PANE: Quantity On Hand (QOH) - Batch Wise & Material Wise
         ============================================================ -->
      <div id="tab-qoh" class="tab-pane" style="display: none;">
        <div class="workspace-header">
          <div class="workspace-title-box">
            <h1>Quantity On Hand (QOH)</h1>
            <div class="workspace-subtitle">Store Batch-wise &amp; Material-wise Physical Stock Balance Reports</div>
          </div>
          <div class="header-action-btns">
            <button class="desk-btn desk-btn-default" onclick="Desk.refreshCurrentQoh()">
              <?= Icon::get('refresh', 13) ?> Refresh
            </button>
          </div>
        </div>

        <!-- Sub-tabs Strip (Fixed, Clean Wrap, Zero Side Scroll) -->
        <div class="desk-card"
          style="padding: 10px 14px; margin-bottom: 20px; border-radius: 8px; background: #ffffff; border: 1px solid #e2e8f0;">
          <div id="qohPills" class="pv-pills-wrap">
            <button type="button" class="pv-pill-btn active" data-qoh-btn="qoh-sub-batch"
              onclick="Desk.switchQohSubTab('qoh-sub-batch')">
              <?= Icon::get('package', 12) ?> Batch wise report
            </button>
            <button type="button" class="pv-pill-btn" data-qoh-btn="qoh-sub-material"
              onclick="Desk.switchQohSubTab('qoh-sub-material')">
              <?= Icon::get('layers', 12) ?> Material wise report
            </button>
          </div>
        </div>

        <!-- SUB-PANE 1: BATCH WISE REPORT -->
        <div id="qoh-sub-batch" class="qoh-sub-pane active">
          <div class="desk-card">
            <div class="desk-card-header">
              <div class="desk-card-title">Batch-wise Quantity On Hand &amp; Valuations</div>
              <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openModal('modalNewGrn')">
                <?= Icon::get('plus', 13) ?> Receive New Batch (GRN)
              </button>
            </div>
            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Batch Number</th>
                    <th>SKU</th>
                    <th>Material Description</th>
                    <th>Remaining / Initial Qty</th>
                    <th>Unit Cost</th>
                    <th>Total Valuation</th>
                    <th>Storage Bin</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody id="batchesTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 2: MATERIAL WISE REPORT -->
        <div id="qoh-sub-material" class="qoh-sub-pane" style="display: none;">
          <div class="desk-card">
            <div class="desk-card-header">
              <div class="desk-card-title">Material-wise Consolidated Balance Grouped by SKU</div>
            </div>
            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>SKU</th>
                    <th>Material Description</th>
                    <th>Category</th>
                    <th>Physical On-Hand</th>
                    <th>Pending Reserved</th>
                    <th>Available to Issue</th>
                    <th>Avg Unit Cost</th>
                    <th>Total Valuation</th>
                    <th>Status</th>
                  </tr>
                </thead>
                <tbody id="qohMaterialTableBody"></tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

    <!-- ============================================================
         PANE 3A: Receipts (GRN) Management
         ============================================================ -->
