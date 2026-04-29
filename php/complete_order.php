<?php

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$pdo = getPDO();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }

function setFlash(string $type, string $msg): void {
  $_SESSION["flash_type"] = $type;
  $_SESSION["flash_msg"]  = $msg;
}

function pullFlash(): array {
  $type = $_SESSION["flash_type"] ?? "";
  $msg  = $_SESSION["flash_msg"] ?? "";
  unset($_SESSION["flash_type"], $_SESSION["flash_msg"]);
  return [$type, $msg];
}

function isNumericId(string $id): bool { return (bool)preg_match('/^\d+$/', $id); }

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");

$orderId = trim((string)($_GET["id"] ?? $_GET["order_id"] ?? ""));
if (!isNumericId($orderId)) {
  http_response_code(400);
  echo "<p>Order not found.</p>";
  exit;
}

$st = $pdo->prepare("SELECT order_id, client_id, status FROM orders WHERE order_id = ? LIMIT 1");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
  http_response_code(404);
  echo "<p>Order not found.</p>";
  exit;
}

if ($role !== "Client" || (string)$order["client_id"] !== $userId) {
  http_response_code(403);
  echo "<p>Access denied.</p>";
  exit;
}

if ((string)$order["status"] !== "Delivered") {
  setFlash("error", "This action is only available when the order status is Delivered.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $confirmed = isset($_POST["confirm"]) && $_POST["confirm"] === "1";

  if (!$confirmed) {
    setFlash("error", "Please confirm before completing the order.");
    header("Location: complete_order.php?id=" . urlencode($orderId));
    exit;
  }

  // Update status + try completion_date; fall back safely
  try {
    $upd = $pdo->prepare("
      UPDATE orders
      SET status = 'Completed',
          completion_date = NOW()
      WHERE order_id = ? AND status = 'Delivered' AND client_id = ?
    ");
    $upd->execute([$orderId, $userId]);
  } catch (Exception $ex) {
    $upd2 = $pdo->prepare("
      UPDATE orders
      SET status = 'Completed'
      WHERE order_id = ? AND status = 'Delivered' AND client_id = ?
    ");
    $upd2->execute([$orderId, $userId]);
  }

  setFlash("success", "Order marked as Completed.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

[$flashType, $flashMsg] = pullFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Complete Order</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page uc11-complete-page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_orders.php">My Orders</a> <span>›</span>
          <a href="order_details.php?id=<?php echo e($orderId); ?>">Order <?php echo e($orderId); ?></a> <span>›</span>
          <span>Complete</span>
        </div>

        <div class="page-header">
          <h1>Complete Order</h1>
        </div>

        <?php if ($flashMsg !== ""): ?>
          <div class="uc11-alert <?php echo ($flashType === "success") ? "uc11-alert-success" : "uc11-alert-danger"; ?>">
            <div class="uc11-alert-icon">!</div>
            <div class="uc11-alert-text"><?php echo e($flashMsg); ?></div>
          </div>
        <?php endif; ?>

        <div class="uc11-card">
          <p class="uc11-complete-text">
            <strong>Are you sure you want to mark this order as completed?</strong>
            This action cannot be undone.
          </p>

          <form method="post" class="uc11-complete-form">
            <label class="checkbox-line">
              <input type="checkbox" name="confirm" value="1">
              I confirm I want to complete this order.
            </label>

            <div class="form-actions">
              <button type="submit" class="btn btn-primary">Confirm Completion</button>
              <a class="btn btn-outline" href="order_details.php?id=<?php echo e($orderId); ?>">Cancel</a>
            </div>
          </form>
        </div>

      </div>
    </main>
  </div>
</div>

</body>
</html>
