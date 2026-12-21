<?php
/**
 * Shared Full-Width Top Navigation Bar (used by both index.php and admin/index.php Code Admin view)
 * Expects optional variables:
 *   $topbarBase       (default BASE_PATH)
 *   $topbarHomeUrl    (default $topbarBase . '/index.php')
 *   $topbarIsAdmin    (bool)
 *   $topbarAvatarChar (string, e.g. 'A' or 'C')
 *   $topbarRoleLabel  (string, e.g. 'Admin' or 'Code Admin')
 *   $topbarLocCode    (string, optional station code)
 */
$tbBase = $topbarBase ?? (defined('BASE_PATH') ? BASE_PATH : '');
$tbHome = $topbarHomeUrl ?? ($tbBase . '/index.php');
$tbIsAdmin = $topbarIsAdmin ?? false;
$tbAvatar = $topbarAvatarChar ?? 'A';
$tbRole = $topbarRoleLabel ?? 'Admin';
$tbLoc = $topbarLocCode ?? '';
?>
<header class="desk-navbar" style="position: fixed; top: 0; left: 0; right: 0; height: 56px; background: #ffffff; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between; padding: 0 20px; z-index: 100;">
  <a href="<?= htmlspecialchars($tbHome) ?>" class="desk-navbar-brand" style="display: flex; align-items: center; gap: 12px; text-decoration: none;">
    <img src="<?= htmlspecialchars($tbBase) ?>/assets/images/EGL-NEW.png" alt="EGL Logo" style="height: 32px; width: auto;">
    <div>
      <span class="desk-brand-text" style="font-weight: 700; font-size: 1.05rem; color: #650b2b; letter-spacing: -0.02em;">EGL FIFOERP</span>
    </div>
  </a>

  <div class="desk-navbar-actions" style="display: flex; align-items: center; gap: 12px;">
    <?php if ($tbIsAdmin): ?>
      <div class="user-profile-badge" title="<?= htmlspecialchars($tbRole) ?>" style="display: flex; align-items: center; gap: 10px; padding: 4px 12px 4px 4px; border-radius: 20px; background: #f8fafc; border: 1px solid #e2e8f0;">
        <div class="user-avatar" style="width: 28px; height: 28px; border-radius: 50%; background: #650b2b; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 12px;">
          <?= htmlspecialchars($tbAvatar) ?>
        </div>
        <div style="font-size: 13px; font-weight: 700; color: #0f172a; padding-right: 2px;">
          <?= htmlspecialchars($tbRole) ?>
        </div>
      </div>
    <?php else: ?>
      <div class="user-profile-badge" title="Station &amp; Role">
        <?php if (!empty($tbLoc)): ?>
          <span style="font-family: monospace; font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 10px; background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; letter-spacing: 0.5px;">
            <?= htmlspecialchars($tbLoc) ?>
          </span>
        <?php endif; ?>
        <div style="font-size: 13px; font-weight: 600; color: #0f172a; padding-right: 4px;">
          <?= htmlspecialchars($tbRole) ?>
        </div>
      </div>
    <?php endif; ?>

    <a href="<?= htmlspecialchars($tbBase) ?>/logout.php" class="desk-btn desk-btn-default desk-btn-sm" title="Sign Out" style="display: inline-flex; align-items: center; justify-content: center; padding: 6px 14px; font-size: 12.5px; font-weight: 600; color: #0f172a; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 6px; text-decoration: none;">
      Logout
    </a>
  </div>
</header>
