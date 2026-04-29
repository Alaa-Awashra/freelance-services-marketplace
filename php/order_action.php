<?php


require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$pdo = getPDO();

function setFlash(string $type, string $msg): void {
  $_SESSION["flash_type"] = $type;
  $_SESSION["flash_msg"]  = $msg;
}

function isNumericId(string $id): bool {
  return (bool)preg_match('/^\d+$/', $id);
}

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: my_orders.php");
  exit;
}

$action  = trim((string)($_POST["action"] ?? ""));
$orderId = trim((string)($_POST["order_id"] ?? ""));

if (!isNumericId($orderId)) {
  setFlash("error", "Invalid order.");
  header("Location: my_orders.php");
  exit;
}

$st = $pdo->prepare("
  SELECT o.order_id, o.client_id, o.status, o.service_id, s.freelancer_id
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  WHERE o.order_id = ?
  LIMIT 1
");
$st->execute([$orderId]);
$row = $st->fetch(PDO::FETCH_ASSOC);

if (!$row) {
  setFlash("error", "Order not found.");
  header("Location: my_orders.php");
  exit;
}

$status = (string)$row["status"];

if ($action === "start_working") {
  // UC11.3: only assigned freelancer may start working and only when Pending
  if ($role !== "Freelancer" || (string)$row["freelancer_id"] !== $userId) {
    setFlash("error", "Access denied.");
    header("Location: order_details.php?id=" . urlencode($orderId));
    exit;
  }

  if ($status !== "Pending") {
    setFlash("error", "This action is only available when the order status is Pending.");
    header("Location: order_details.php?id=" . urlencode($orderId));
    exit;
  }

  $upd = $pdo->prepare("
    UPDATE orders
    SET status = 'In Progress'
    WHERE order_id = ? AND status = 'Pending'
  ");
  $upd->execute([$orderId]);

  setFlash("success", "Order status updated to In Progress.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

setFlash("error", "Unknown action.");
header("Location: order_details.php?id=" . urlencode($orderId));
exit;
