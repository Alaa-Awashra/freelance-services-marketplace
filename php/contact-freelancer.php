<?php
// php/contact-freelancer.php (placeholder)

require_once __DIR__ . '/../includes/db.php.inc';
require_once __DIR__ . '/../includes/auth.php.inc';

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

function h(string $s): string {
  return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

$serviceId = filter_input(INPUT_GET, 'service_id', FILTER_VALIDATE_INT);
if (!$serviceId) {
  header('Location: browse_services.php');
  exit;
}

// Require login (so it's not public)
if (!isLoggedIn()) {
  $return = 'contact-freelancer.php?service_id=' . urlencode((string)$serviceId);
  header('Location: login.php?redirect=' . urlencode($return));
  exit;
}

$pdo = getPDO();

// Get service + freelancer name (only if Active)
$st = $pdo->prepare("
  SELECT s.title, s.status,
         u.user_id AS freelancer_id,
         u.first_name, u.last_name
  FROM services s
  JOIN users u ON u.user_id = s.freelancer_id
  WHERE s.service_id = ?
  LIMIT 1
");
$st->execute([$serviceId]);
$row = $st->fetch(PDO::FETCH_ASSOC);

if (!$row || strcasecmp((string)$row['status'], 'Active') !== 0) {
  header('Location: browse_services.php');
  exit;
}

$freelancerName = trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''));
$serviceTitle   = (string)($row['title'] ?? '');

// Block freelancer from "contacting" themselves (optional but makes sense)
$user = $_SESSION['user'] ?? null;
$currentUserId = (string)($user['user_id'] ?? '');
if ($currentUserId !== '' && $currentUserId === (string)($row['freelancer_id'] ?? '')) {
  header('Location: service-detail.php?id=' . urlencode((string)$serviceId));
  exit;
}

$pageTitle = 'Contact Freelancer';
include __DIR__ . '/../includes/header.php.inc';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= h($pageTitle) ?></title>
  <link rel="stylesheet" href="../css/style.css" />
</head>
<body>
<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . '/../includes/nav.php.inc'; ?>

    <main class="page">
      <div class="card" style="max-width: 720px; width:100%;">
        <h1 style="margin-top:0;">Contact Freelancer (Placeholder)</h1>

        <p><strong>Freelancer:</strong> <?= h($freelancerName) ?></p>
        <p><strong>Service:</strong> <?= h($serviceTitle) ?></p>

        <div class="alert alert-warning" style="margin-top:16px;">
          Messaging is not part of the current project scope. This page is a placeholder.
        </div>

        <div style="margin-top:16px;">
          <a class="btn btn-primary" href="service-detail.php?id=<?= urlencode((string)$serviceId) ?>">
            Back to Service
          </a>
        </div>
      </div>
    </main>
  </div>
</div>
</body>
</html>
