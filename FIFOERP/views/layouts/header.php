<?php
use App\Core\Auth;
use App\Helpers\Icon;

$currentUser = Auth::user();
$isSuperAdmin = ($currentUser['role_name'] ?? '') === 'super_admin';

// Power station code and role display
$locationCode = $currentUser['location_code'] ?? null;
if (!$locationCode && !empty($currentUser['location_id']) && !$isSuperAdmin) {
    try {
        $db = \App\Config\Database::getConnection();
        $stmt = $db->prepare("SELECT code FROM locations WHERE id = :lid LIMIT 1");
        $stmt->execute([':lid' => $currentUser['location_id']]);
        $locationCode = $stmt->fetchColumn() ?: '';
    } catch (\Throwable $e) {}
}

$roleDisplay = $currentUser['role_display'] ?? $currentUser['role_display_name'] ?? $currentUser['role_name'] ?? 'User';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= APP_SHORT_NAME ?> | <?= APP_SYSTEM_NAME ?> - Enterprise FIFO Portal</title>
  <meta name="csrf-token" content="<?= htmlspecialchars(\App\Core\Session::csrfToken()) ?>">
  <meta name="base-url" content="<?= BASE_PATH ?>">
  <link rel="stylesheet" href="<?= BASE_PATH ?>/assets/css/erp-desk.css?v=<?= APP_VERSION ?>">
  <link rel="icon" type="image/png" href="<?= BASE_PATH ?>/assets/images/EGL-NEW.png">
</head>
<body>

<!-- Desk Top Navbar -->
<?php
$topbarBase = BASE_PATH;
$topbarHomeUrl = BASE_PATH . '/index.php';
$topbarIsAdmin = $isSuperAdmin;
$topbarAvatarChar = 'A';
$topbarRoleLabel = $isSuperAdmin ? 'Admin' : $roleDisplay;
$topbarLocCode = $locationCode ?? '';
require __DIR__ . '/desk_topbar.php';
?>
