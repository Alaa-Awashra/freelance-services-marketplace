<?php

require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/db.php.inc";

startSessionWithTimeout();
requireLogin();
requireFreelancer();

$pdo = getPDO();
$userId = (int)($_SESSION["user"]["user_id"] ?? 0);

function back(string $type, string $msg): void {
  // Session-based flash message (shown once on my_services.php)
  $_SESSION["flash_type"] = (strtolower($type) === "error") ? "error" : "success";
  $_SESSION["flash_msg"]  = $msg;
  header("Location: my_services.php");
  exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  back("error", "Invalid request.");
}

$serviceId = trim($_POST["service_id"] ?? "");
$action    = trim($_POST["action"] ?? "");

if (!preg_match('/^\d{10}$/', $serviceId)) {
  back("error", "Invalid service ID.");
}

$stmt = $pdo->prepare("SELECT service_id, status, featured_status FROM services WHERE service_id = ? AND freelancer_id = ?");
$stmt->execute([$serviceId, $userId]);
$s = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$s) {
  back("error", "Service not found.");
}

$status = (string)($s["status"] ?? "Inactive");

if ($action === "deactivate") {
  $q = $pdo->prepare("UPDATE services SET status='Inactive', featured_status='No' WHERE service_id=? AND freelancer_id=?");
  $q->execute([$serviceId, $userId]);
  back("success", "Service deactivated successfully.");

} elseif ($action === "activate") {
  $q = $pdo->prepare("UPDATE services SET status='Active' WHERE service_id=? AND freelancer_id=?");
  $q->execute([$serviceId, $userId]);
  back("success", "Service activated successfully.");

} elseif ($action === "feature") {
  if ($status !== "Active") {
    back("error", "Only active services can be featured.");
  }

  // Count current featured (excluding this service)
  $cntQ = $pdo->prepare("
    SELECT COUNT(*) AS c
    FROM services
    WHERE freelancer_id = ?
      AND status = 'Active'
      AND featured_status = 'Yes'
      AND service_id <> ?
  ");
  $cntQ->execute([$userId, $serviceId]);
  $cnt = (int)($cntQ->fetchColumn() ?? 0);

  if ($cnt >= 3) {
    back("error", "Featured limit reached (3). Unfeature one of your featured services first.");
  }

  $q = $pdo->prepare("UPDATE services SET featured_status='Yes' WHERE service_id=? AND freelancer_id=?");
  $q->execute([$serviceId, $userId]);
  back("success", "Service marked as featured successfully.");

} elseif ($action === "unfeature") {
  $q = $pdo->prepare("UPDATE services SET featured_status='No' WHERE service_id=? AND freelancer_id=?");
  $q->execute([$serviceId, $userId]);
  back("success", "Service removed from featured successfully.");

} else {
  back("error", "Invalid action.");
}
