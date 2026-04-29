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

$orderId = trim((string)($_GET["order_id"] ?? $_GET["id"] ?? ""));
if (!isNumericId($orderId)) {
  header("Location: my_orders.php");
  exit;
}

// NOTE: removed o.cancellation_reason from SELECT
$st = $pdo->prepare("
  SELECT o.order_id, o.client_id, o.status, s.title AS service_title
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  WHERE o.order_id = ?
  LIMIT 1
");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
  setFlash("error", "Order not found.");
  header("Location: my_orders.php");
  exit;
}

if ($role !== "Client" || (string)$order["client_id"] !== $userId) {
  setFlash("error", "Access denied.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

if ((string)$order["status"] !== "Pending") {
  setFlash("error", "Cancellation is only allowed when the order status is Pending.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

$confirmed = false;
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $confirmed = isset($_POST["confirm"]) && $_POST["confirm"] === "1";
  if (!$confirmed) $errors["confirm"] = "You must confirm cancellation.";

  if (empty($errors)) {

    try {
      $upd = $pdo->prepare("
        UPDATE orders
        SET status = 'Cancelled',
            cancellation_date = NOW()
        WHERE order_id = ? AND status = 'Pending' AND client_id = ?
      ");
      $upd->execute([$orderId, $userId]);
    } catch (Exception $ex) {
      $upd2 = $pdo->prepare("
        UPDATE orders
        SET status = 'Cancelled'
        WHERE order_id = ? AND status = 'Pending' AND client_id = ?
      ");
      $upd2->execute([$orderId, $userId]);
    }

    setFlash("success", "Order cancelled successfully.");
    header("Location: my_orders.php");
    exit;
  }
}

[$flashType, $flashMsg] = pullFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Cancel Order</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page uc11-cancel-page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_orders.php">My Orders</a> <span>›</span>
          <a href="order_details.php?id=<?php echo e($orderId); ?>">Order <?php echo e($orderId); ?></a> <span>›</span>
          <span>Cancel</span>
        </div>

        <div class="page-header">
          <h1>Cancel Order</h1>
        </div>

        <?php if ($flashMsg !== ""): ?>
          <div class="uc11-alert <?php echo ($flashType === "success") ? "uc11-alert-success" : "uc11-alert-danger"; ?>">
            <div class="uc11-alert-icon">!</div>
            <div class="uc11-alert-text"><?php echo e($flashMsg); ?></div>
          </div>
        <?php endif; ?>

        <div class="uc11-card">
          <div class="uc11-cancel-warning">
            <strong>Warning:</strong> Cancelling will stop this order immediately. This action is allowed only while the order is <strong>Pending</strong>.
          </div>

          <p class="uc11-cancel-orderline">
            Order <strong><?php echo e($orderId); ?></strong> — <?php echo e((string)$order["service_title"]); ?>
          </p>

          <form method="post" class="uc11-cancel-form">

            <div class="uc11-confirm-row">
              <label class="checkbox-line">
                <input type="checkbox" name="confirm" value="1" <?php echo $confirmed ? "checked" : ""; ?>>
                I confirm I want to cancel this order.
              </label>
              <?php if (!empty($errors["confirm"])): ?>
                <div class="uc11-form-error"><?php echo e((string)$errors["confirm"]); ?></div>
              <?php endif; ?>
            </div>

            <div class="form-actions">
              <button type="submit" class="btn btn-danger">Cancel Order</button>
              <a class="btn btn-outline" href="order_details.php?id=<?php echo e($orderId); ?>">Back</a>
            </div>
          </form>
        </div>

      </div>
    </main>
  </div>
</div>

</body>
</html>
