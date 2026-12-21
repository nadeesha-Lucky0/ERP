<?php
use App\Core\Auth;
use App\Core\Session;
use App\Helpers\Icon;
?>
      <div id="tab-admin" class="tab-pane" style="display: block;">
        <div class="workspace-header">
          <div class="workspace-title-box">
            <h1>Administration &amp; Governance Console</h1>
            <div class="workspace-subtitle">Power Stations, Operational Departments, User Accounts, Roles &amp;
              Permissions Matrix</div>
          </div>
        </div>

        <!-- SUB-PANE 1: POWER STATIONS & LOCATIONS -->
        <div id="admin-sub-locations" class="admin-sub-pane active">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Power Stations &amp; Operational
                  Locations</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Hydroelectric &amp; Thermal Power
                  Generation Complex Stations</div>
              </div>
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                onclick="Desk.openModal('createLocationModal')">
                + Add Location
              </button>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Station / Location Name</th>
                    <th>Code</th>
                    <th>Assigned Depts</th>
                    <th>Staff</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                  </tr>
                </thead>
                <tbody id="locationsTableBody">
                  <?php if (empty($locations)): ?>
                    <tr>
                      <td colspan="6" style="text-align: center; color: #94a3b8; padding: 20px;">No power stations found.
                      </td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($locations as $loc): ?>
                      <tr id="loc-row-<?= $loc['id'] ?>">
                        <td><strong style="color: #0f172a;"><?= htmlspecialchars($loc['name']) ?></strong></td>
                        <td><span class="desk-badge badge-draft"
                            style="font-family: monospace; font-weight: 700;"><?= htmlspecialchars($loc['code']) ?></span>
                        </td>
                        <td><strong style="color: #650b2b;"><?= (int) ($loc['department_count'] ?? 0) ?></strong> Depts</td>
                        <td><span><?= (int) ($loc['staff_count'] ?? 0) ?></span> Users</td>
                        <td>
                          <span class="desk-badge <?= ($loc['status'] === 'active') ? 'badge-approved' : 'badge-danger' ?>">
                            <?= ucfirst(htmlspecialchars($loc['status'])) ?>
                          </span>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                          <button class="desk-btn desk-btn-default desk-btn-sm"
                            onclick="Desk.openEditLocationModal(<?= $loc['id'] ?>, '<?= addslashes(htmlspecialchars($loc['name'])) ?>', '<?= addslashes(htmlspecialchars($loc['code'])) ?>', '<?= htmlspecialchars($loc['status']) ?>')">
                            Edit
                          </button>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteLocation(<?= $loc['id'] ?>, '<?= addslashes(htmlspecialchars($loc['name'])) ?>')">
                            Delete
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 2: DEPARTMENTS & STORES -->
        <div id="admin-sub-departments" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header"
              style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Operational Departments &amp;
                  Warehouses</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Station divisions, mechanical, electrical
                  &amp; central stores</div>
              </div>
              <div style="display: flex; gap: 10px; align-items: center;">
                <select id="filterDeptLocation" class="desk-form-control"
                  style="width: auto; padding: 5px 10px; font-size: 0.82rem;"
                  onchange="Desk.filterDepartmentsByLocation(this.value)">
                  <option value="">All Stations &amp; Locations</option>
                  <?php foreach ($locations as $loc): ?>
                    <option value="<?= $loc['id'] ?>"><?= htmlspecialchars($loc['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                  onclick="Desk.openModal('createDepartmentModal')">
                  + Add Department
                </button>
              </div>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Power Station / Location</th>
                    <th>Department Name</th>
                    <th>Assigned Staff</th>
                    <th>Status</th>
                    <th style="text-align: right;">Actions</th>
                  </tr>
                </thead>
                <tbody id="departmentsTableBody">
                  <?php if (empty($departments)): ?>
                    <tr>
                      <td colspan="5" style="text-align: center; color: #94a3b8; padding: 20px;">No departments found.</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($departments as $dept):
                      $isDeptAct = (($dept['status'] ?? 'active') === 'active');
                      $nextDeptSt = $isDeptAct ? 'inactive' : 'active';
                    ?>
                      <tr id="dept-row-<?= $dept['id'] ?>" data-location-id="<?= $dept['location_id'] ?>" style="<?= !$isDeptAct ? 'background:#fef2f2;' : '' ?>">
                        <td>
                          <span class="desk-badge badge-draft" style="font-size: 0.75rem; font-weight: 700;">
                            <?= htmlspecialchars($dept['location_name'] ?? 'General') ?>
                          </span>
                        </td>
                        <td><strong style="color: #0f172a;"><?= htmlspecialchars($dept['name']) ?></strong></td>
                        <td style="font-weight: 600; color: #650b2b;"><?= (int) ($dept['user_count'] ?? 0) ?> Members</td>
                        <td>
                          <span id="dept-status-badge-<?= $dept['id'] ?>" class="desk-badge <?= $isDeptAct ? 'badge-approved' : 'badge-danger' ?>">
                            <?= ucfirst(htmlspecialchars($dept['status'])) ?>
                          </span>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                          <button type="button" id="dept-toggle-btn-<?= $dept['id'] ?>" class="desk-btn desk-btn-default desk-btn-sm"
                            style="color: <?= $isDeptAct ? '#b91c1c' : '#15803d' ?>; font-weight: 600;"
                            onclick="Desk.toggleDepartmentStatus(<?= $dept['id'] ?>, '<?= $nextDeptSt ?>')">
                            <?= $isDeptAct ? 'Set Inactive' : 'Set Active' ?>
                          </button>
                          <button class="desk-btn desk-btn-default desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.openEditDepartmentModal(<?= $dept['id'] ?>, <?= (int) $dept['location_id'] ?>, '<?= addslashes(htmlspecialchars($dept['name'])) ?>', '<?= addslashes(htmlspecialchars($dept['code'])) ?>', '<?= htmlspecialchars($dept['status']) ?>')">
                            Edit
                          </button>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteDepartment(<?= $dept['id'] ?>, '<?= addslashes(htmlspecialchars($dept['name'])) ?>')">
                            Delete
                          </button>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 3: USER ACCOUNTS -->
        <div id="admin-sub-users" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">User Accounts &amp; Operational
                  Access</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Station engineers, storekeepers,
                  accountants &amp; operators</div>
              </div>
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                onclick="Desk.openModal('createUserModal')">
                + Add User
              </button>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Username</th>
                    <th>Assigned Station &amp; Dept</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Created Date</th>
                    <th style="text-align: right;">Action</th>
                  </tr>
                </thead>
                <tbody id="usersTableBody">
                  <?php
                    $mainRoleOrder = ['super_admin' => 1, 'code_admin' => 2, 'technical_officer' => 3];
                    $sortedUsers = $allUsers;
                    usort($sortedUsers, function ($a, $b) use ($mainRoleOrder) {
                      $pa = $mainRoleOrder[$a['role_name'] ?? ''] ?? 99;
                      $pb = $mainRoleOrder[$b['role_name'] ?? ''] ?? 99;
                      return $pa <=> $pb;
                    });
                    foreach ($sortedUsers as $u):
                  ?>
                    <tr id="user-row-<?= $u['id'] ?>">
                      <td>
                        <div style="display: flex; align-items: center; gap: 10px;">
                          <div
                            style="width: 32px; height: 32px; border-radius: 50%; background: <?= htmlspecialchars($u['avatar_color'] ?? '#650b2b') ?>; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.82rem;">
                            <?= strtoupper(substr($u['username'], 0, 1)) ?>
                          </div>
                          <div>
                            <div style="font-weight: 700; color: #0f172a; font-size: 0.88rem;">
                              <?= htmlspecialchars($u['username']) ?></div>
                          </div>
                        </div>
                      </td>
                      <td>
                        <div style="font-size: 0.84rem; font-weight: 600; color: #1e293b;">
                          <?= htmlspecialchars(!empty($u['location_name']) ? $u['location_name'] : 'All Stations') ?></div>
                        <div style="font-size: 0.74rem; color: #64748b;">
                          <?= htmlspecialchars(!empty($u['location_name']) ? ($u['department'] ?? 'General') : 'All') ?></div>
                      </td>
                      <td>
                        <?php if ($u['role_name'] === 'super_admin'): ?>
                          <span class="badge-super-admin"
                            style="font-size: 0.72rem; padding: 2px 8px; border-radius: 4px; font-weight: 700;"><?= htmlspecialchars($u['role_display_name']) ?></span>
                        <?php else: ?>
                          <span class="desk-badge badge-draft"
                            style="font-size: 0.72rem; font-weight: 700;"><?= htmlspecialchars($u['role_display_name']) ?></span>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="desk-badge <?= ($u['status'] === 'active') ? 'badge-approved' : 'badge-danger' ?>">
                          <?= ucfirst(htmlspecialchars($u['status'])) ?>
                        </span>
                      </td>
                      <td style="color: #64748b; font-size: 0.82rem;"><?= substr($u['created_at'], 0, 10) ?></td>
                      <td style="text-align: right; white-space: nowrap;">
                        <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.openEditUserModal(<?= htmlspecialchars(json_encode([
                          'id' => $u['id'],
                          'full_name' => $u['full_name'],
                          'username' => $u['username'],
                          'email' => $u['email'],
                          'role_id' => $u['role_id'],
                          'location_id' => $u['location_id'] ?? '',
                          'department' => $u['department'] ?? '',
                          'status' => $u['status']
                        ])) ?>)">
                          Edit
                        </button>
                        <?php if ((int) $u['id'] !== (int) Auth::id() && !in_array($u['role_name'] ?? '', ['super_admin', 'code_admin', 'technical_officer'], true)): ?>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteUser(<?= $u['id'] ?>, '<?= addslashes(htmlspecialchars($u['full_name'])) ?>')">
                            Delete
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 4: USER ROLES & CODES -->
        <div id="admin-sub-roles" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Defined User Roles &amp;
                  Operational Designations</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Manage designations, role codes, tab
                  access scopes and assigned staff</div>
              </div>
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm"
                onclick="Desk.openModal('createRoleModal')">
                + Add Role
              </button>
            </div>

            <div class="desk-table-wrapper">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>Role Title / Name</th>
                    <th>Role Code</th>
                    <th>Role Identifier</th>
                    <th>Assigned Station / Dept</th>
                    <th>Tab Access</th>
                    <th>Assigned Staff</th>
                    <th style="text-align: right;">Actions</th>
                  </tr>
                </thead>
                <tbody id="rolesTableBody">
                  <?php
                  $allPermKeys = \App\Models\Permission::getAllPermissionKeys();
                  $totalPerms = count($allPermKeys);
                  foreach ($allRoles as $r):
                    $roleId = (int) $r['id'];
                    $enabledCount = 0;
                    foreach ($allPermKeys as $k) {
                      if (isset($permissionsMatrix[$k][$roleId])) {
                        if ((int) $permissionsMatrix[$k][$roleId] === 1)
                          $enabledCount++;
                      } else {
                        $enabledCount++;
                      }
                    }
                    $roleCodeVal = !empty($r['code']) ? $r['code'] : strtoupper($r['name']);
                    ?>
                    <tr id="role-row-<?= $r['id'] ?>">
                      <td>
                        <strong
                          style="color: #0f172a; font-size: 0.92rem;"><?= htmlspecialchars($r['display_name']) ?></strong>
                        <?php if (!empty($r['description'])): ?>
                          <div style="font-size: 0.76rem; color: #64748b; margin-top: 2px;">
                            <?= htmlspecialchars($r['description']) ?></div>
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="desk-badge"
                          style="font-family: monospace; font-size: 0.82rem; font-weight: 700; background: #650b2b; color: #ffffff; padding: 3px 8px; border-radius: 4px;">
                          <?= htmlspecialchars($roleCodeVal) ?>
                        </span>
                      </td>
                      <td><code><?= htmlspecialchars($r['name']) ?></code></td>
                      <td><span
                          style="font-size: 0.82rem; color: #475569;"><?= htmlspecialchars($r['location_name'] ?? 'All Stations (Global)') ?></span>
                      </td>
                      <td>
                        <button type="button" class="desk-btn desk-btn-default desk-btn-sm"
                          style="font-size: 0.76rem; font-weight: 600;" onclick="Desk.openEditRoleModal(<?= htmlspecialchars(json_encode([
                            'id' => $r['id'],
                            'name' => $r['name'],
                            'code' => $roleCodeVal,
                            'display_name' => $r['display_name'],
                            'description' => $r['description'] ?? '',
                            'location_id' => $r['location_id'] ?? '',
                            'department_id' => $r['department_id'] ?? ''
                          ])) ?>)">
                          <span style="color: #650b2b; font-weight: 700;"><?= $enabledCount ?>/<?= $totalPerms ?></span>
                          Tabs &bull; Configure
                        </button>
                      </td>
                      <td><strong style="color: #650b2b;"><?= (int) ($r['user_count'] ?? 0) ?></strong> Members</td>
                      <td style="text-align: right; white-space: nowrap;">
                        <button class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.openEditRoleModal(<?= htmlspecialchars(json_encode([
                          'id' => $r['id'],
                          'name' => $r['name'],
                          'code' => $roleCodeVal,
                          'display_name' => $r['display_name'],
                          'description' => $r['description'] ?? '',
                          'location_id' => $r['location_id'] ?? '',
                          'department_id' => $r['department_id'] ?? ''
                        ])) ?>)">
                          Edit
                        </button>
                        <?php if ((int)$r['id'] !== 1): ?>
                          <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;"
                            onclick="Desk.deleteRole(<?= $r['id'] ?>, '<?= addslashes(htmlspecialchars($r['display_name'])) ?>')">
                            Delete
                          </button>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 5: PERMISSIONS MATRIX -->
        <div id="admin-sub-matrix" class="admin-sub-pane">
          <div class="desk-card" style="margin-bottom: 24px;">
            <div class="desk-card-header"
              style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
              <div>
                <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">User Permissions &amp; Access
                  Matrix</h2>
                <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Interactive ON/OFF access control across
                  all ERP workspaces, workflow tabs and reports</div>
              </div>
              <div style="display: flex; gap: 8px; align-items: center;">
                <span style="font-size: 0.8rem; color: #64748b; font-weight: 600;">Horizontal Scroll:</span>
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" id="btnScrollMatrixLeft"
                  title="Scroll Matrix Left">
                  &larr; Left
                </button>
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" id="btnScrollMatrixRight"
                  title="Scroll Matrix Right">
                  Right &rarr;
                </button>
              </div>
            </div>

            <!-- Permissions Matrix Table -->
            <div id="usersMatrixWrap" class="matrix-table-wrap">
              <table class="matrix-table">
                <thead>
                  <!-- Tier 1: Station / Location Colspan Headers -->
                  <tr>
                    <th rowspan="2" class="matrix-nav-col"
                      style="vertical-align: middle; background: #f8fafc; border-bottom: 2px solid #cbd5e1; border-right: 1px solid #e2e8f0; font-weight: 700; color: #1e293b;">
                      System Navigation Tab / Sub-Tab
                    </th>
                    <?php if (empty($groupedUsersByStation)): ?>
                      <th
                        style="text-align: center; color: #94a3b8; padding: 16px 20px; font-weight: normal; font-size: 0.82rem;">
                        No operational user accounts created yet. Use the <strong>User Accounts</strong> tab above to create
                        users and configure their tab access matrix.
                      </th>
                    <?php else: ?>
                      <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                        <th colspan="<?= count($stUsers) ?>"
                          style="text-align: center; background: #f1f5f9; color: #334155; font-weight: 700; font-size: 0.74rem; letter-spacing: 0.5px; border-bottom: 1px solid #cbd5e1; border-left: 2px solid #cbd5e1; padding: 6px 8px; white-space: nowrap;">
                          <?= htmlspecialchars($stationName ?: 'All Stations (Global)') ?>
                        </th>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tr>
                  <!-- Tier 2: User Account Headers -->
                  <tr>
                    <?php if (empty($groupedUsersByStation)): ?>
                      <th style="display: none;"></th>
                    <?php else: ?>
                      <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                        <?php foreach ($stUsers as $idx => $u): ?>
                          <th class="matrix-user-col"
                            style="text-align: center; background: #ffffff; padding: 6px 4px; white-space: nowrap; border-bottom: 1px solid #cbd5e1; <?= ($idx === 0) ? 'border-left: 2px solid #cbd5e1;' : '' ?>">
                            <div
                              style="font-size: 0.82rem; font-weight: 700; color: #0f172a; margin-bottom: 2px; text-transform: uppercase;">
                              <?= htmlspecialchars($u['username']) ?>
                            </div>
                            <div>
                              <span class="desk-badge badge-draft" style="font-size: 0.62rem; padding: 1px 4px;">
                                <?= htmlspecialchars($u['role_display_name'] ?? 'User') ?>
                              </span>
                            </div>
                          </th>
                        <?php endforeach; ?>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($permissionCategories as $categoryName => $perms): ?>
                    <tr class="matrix-category-row">
                      <td class="matrix-nav-col"
                        style="background: #fdf2f5 !important; border-right: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;">
                        <strong style="color: #650b2b;"><?= htmlspecialchars($categoryName) ?></strong>
                      </td>
                      <?php if (empty($groupedUsersByStation)): ?>
                        <td style="background: #fdf2f5 !important; border-bottom: 1px solid #e2e8f0;"></td>
                      <?php else: ?>
                        <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                          <?php foreach ($stUsers as $idx => $u): ?>
                            <td class="matrix-user-col"
                              style="background: #fdf2f5 !important; border-bottom: 1px solid #e2e8f0; <?= ($idx === 0) ? 'border-left: 2px solid #cbd5e1;' : 'border-left: 1px solid #f1f5f9;' ?>">
                            </td>
                          <?php endforeach; ?>
                        <?php endforeach; ?>
                      <?php endif; ?>
                    </tr>

                    <?php foreach ($perms as $permKey => $permMeta):
                      $level = $permMeta['level'] ?? 1;
                      $levelClass = 'matrix-level-' . $level;
                      ?>
                      <tr>
                        <td class="<?= $levelClass ?> matrix-nav-col" style="border-right: 1px solid #e2e8f0;">
                          <span class="matrix-perm-title"><?= htmlspecialchars($permMeta['label']) ?></span>
                        </td>
                        <?php if (empty($groupedUsersByStation)): ?>
                          <td style="text-align: center; color: #cbd5e1; font-size: 0.8rem; padding: 4px;">â€”</td>
                        <?php else: ?>
                          <?php foreach ($groupedUsersByStation as $stationName => $stUsers): ?>
                            <?php foreach ($stUsers as $idx => $u):
                              if (isset($userPermissionsMatrix[$permKey][$u['id']])) {
                                $isGranted = ((int) $userPermissionsMatrix[$permKey][$u['id']] === 1);
                              } elseif (isset($permissionsMatrix[$permKey][$u['role_id']])) {
                                $isGranted = ((int) $permissionsMatrix[$permKey][$u['role_id']] === 1);
                              } else {
                                $isGranted = true;
                              }
                              ?>
                              <td class="matrix-user-col"
                                style="text-align: center; padding: 4px 3px; <?= ($idx === 0) ? 'border-left: 2px solid #f1f5f9;' : '' ?>">
                                <label class="matrix-switch"
                                  title="Toggle <?= htmlspecialchars($permMeta['label']) ?> for <?= htmlspecialchars($u['username']) ?>">
                                  <input type="checkbox" class="matrix-perm-toggle" data-user-id="<?= $u['id'] ?>"
                                    data-permission-key="<?= htmlspecialchars($permKey) ?>"
                                    data-target-name="<?= htmlspecialchars($u['username']) ?>"
                                    data-perm-label="<?= htmlspecialchars($permMeta['label']) ?>" <?= $isGranted ? 'checked' : '' ?>>
                                  <span class="matrix-slider"></span>
                                </label>
                              </td>
                            <?php endforeach; ?>
                          <?php endforeach; ?>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- SUB-PANE 6: SECTIONS, SUPPLIERS & COST CENTERS -->
        <div id="admin-sub-lookups" class="admin-sub-pane">
          <div style="margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
              <div style="display: flex; align-items: center; gap: 8px;">
                <label style="font-size: 0.85rem; font-weight: 600; color: #334155; margin: 0;">Power Station:</label>
                <select id="adminLookupsLocationSelect" class="desk-form-control" style="width: auto; min-width: 210px; padding: 6px 12px; font-weight: 600;" onchange="Desk.loadAdminLookups()">
                  <?php foreach (($locations ?? []) as $loc): ?>
                    <option value="<?= (int) $loc['id'] ?>" <?= ((int) $loc['id'] === (int) ($currentUser['location_id'] ?? 1)) ? 'selected' : '' ?>>
                      <?= htmlspecialchars(($loc['code'] ?? '') . ' - ' . ($loc['name'] ?? '')) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div style="display: flex; align-items: center; gap: 8px;">
                <label style="font-size: 0.85rem; font-weight: 600; color: #334155; margin: 0;">Select Category:</label>
                <select id="adminLookupsSubSelect" class="desk-form-control" style="width: auto; min-width: 220px; padding: 6px 12px; font-weight: 600;" onchange="Desk.switchAdminLookupSub(this.value)">
                  <option value="section">Cost Codes</option>
                  <option value="supplier">Predefined Suppliers</option>
                  <option value="dept_id">Cost Center</option>
                  <option value="my_prj_dest_dept">My Project</option>
                  <option value="issue_section">Sections</option>
                </select>
              </div>
            </div>
            <div style="display: flex; align-items: center; gap: 8px; flex: 1; max-width: 380px;">
              <input type="text" id="adminLookupsSearchInput" class="desk-form-control" placeholder="Search added items (code, name, status)..."
                oninput="Desk.filterAdminLookups(this.value)" style="width: 100%; padding: 6px 12px;">
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="const el=document.getElementById('adminLookupsSearchInput'); if(el){el.value=''; Desk.filterAdminLookups('');}" title="Clear search">Clear</button>
            </div>
          </div>

          <div>
            <!-- 1. Cost Codes -->
            <div id="admin-lookup-pane-section" class="desk-card admin-lookup-pane" style="display: block;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Cost Codes</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Material Issues &rarr; Issue To: Section &rarr; Cost Code</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('section')">+ Add Cost Code</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Cost Code Title</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminSectionsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 2. Predefined Suppliers -->
            <div id="admin-lookup-pane-supplier" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Predefined Suppliers</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Get Items From -> Purchase Order</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('supplier')">+ Add Supplier</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Supplier Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminSuppliersTableBody">
                    <tr><td colspan="3" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 3. Cost Centers -->
            <div id="admin-lookup-pane-cost_center" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Cost Centers</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Get Items From -> Cost Center</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('cost_center')">+ Add Cost Center</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminCostCentersTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 4. Dept IDs (Issue To -> Cost Center) -->
            <div id="admin-lookup-pane-dept_id" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Cost Center</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in GRN &rarr; Receipt From: Cost Center &amp; Material Issues &rarr; Issue To: Cost Center (Active items only)</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('dept_id')">+ Add Cost Center</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Cost Center Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminDeptIdsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 5. My Prj Dest Dept (Issue To -> My Project) -->
            <div id="admin-lookup-pane-my_prj_dest_dept" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">My Project</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Material Issues &rarr; Issue To: My Project dropdown (Active items only)</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('my_prj_dest_dept')">+ Add My Project</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>My Project Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminMyPrjDestDeptsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <!-- 6. Sections (Issue To -> Section) -->
            <div id="admin-lookup-pane-issue_section" class="desk-card admin-lookup-pane" style="display: none;">
              <div class="desk-card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <h2 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0;">Sections (Issue To &rarr; Section)</h2>
                  <div style="font-size: 0.8rem; color: #64748b; margin-top: 2px;">Used in Material Issues &rarr; Issue To: Section &rarr; Section dropdown (Active items only)</div>
                </div>
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openAdminLookupModal('issue_section')">+ Add Section</button>
              </div>
              <div class="desk-table-wrapper">
                <table class="desk-table">
                  <thead>
                    <tr>
                      <th>Code</th>
                      <th>Section Name</th>
                      <th>Status</th>
                      <th style="text-align: right;">Actions</th>
                    </tr>
                  </thead>
                  <tbody id="adminIssueSectionsTableBody">
                    <tr><td colspan="4" style="text-align: center; color: #94a3b8; padding: 16px;">Loading...</td></tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>
