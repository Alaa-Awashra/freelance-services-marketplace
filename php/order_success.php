<?php
declare(strict_types=1);

require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }

$orders = $_SESSION["order_success_orders"] ?? [];
if (!is_array($orders) || count($orders) === 0) {
  $_SESSION["flash_type"] = "warning";
  $_SESSION["flash_msg"]  = "No recent successful orders found.";
  header("Location: my_orders.php");
  exit;
}

$orderCount = count($orders);
$grandTotal = 0.0;
foreach ($orders as $o) { $grandTotal += (float)($o["total"] ?? 0); }

$flashType = (string)($_SESSION["flash_type"] ?? "");
$flashMsg  = (string)($_SESSION["flash_msg"] ?? "");
unset($_SESSION["flash_type"], $_SESSION["flash_msg"]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Order Success</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page">

        <?php if ($flashMsg !== ""): ?>
          <div class="alert <?php echo e($flashType !== "" ? $flashType : "info"); ?>">
            <?php echo e($flashMsg); ?>
          </div>
        <?php endif; ?>

        <section class="order-success-banner">
          <div class="success-icon">✓</div>
          <h1>Orders Placed Successfully!</h1>
          <p>You have placed <?php echo (int)$orderCount; ?> orders</p>
          <div class="success-total">
            Total Amount: $<?php echo number_format((float)$grandTotal, 2); ?>
          </div>
        </section>

        <section class="order-success-list">
          <?php foreach ($orders as $o): ?>
            <div class="order-card">
              <div class="order-card-header">
                <span class="order-id">Order #<?php echo (int)($o["order_id"] ?? 0); ?></span>
                <span class="status-badge pending">Pending</span>
              </div>

              <div class="order-card-body">
                <div class="service-title"><?php echo e((string)($o["service_title"] ?? "")); ?></div>

                <a class="freelancer-link" href="profile.php?id=<?php echo (int)($o["freelancer_id"] ?? 0); ?>">
                  by <?php echo e((string)($o["freelancer_name"] ?? "")); ?>
                </a>

                <div class="order-meta">
                  <div class="order-total">
                    Total: $<?php echo number_format((float)($o["total"] ?? 0), 2); ?>
                  </div>
                  <div class="order-delivery">
                    Expected Delivery: <?php echo e((string)($o["expected_delivery"] ?? "")); ?>
                  </div>
                </div>

                <!-- Uses same button classes as header -->
                <a href="order_details.php?id=<?php echo (int)($o["order_id"] ?? 0); ?>" class="btn btn-primary btn-sm">
                  View Order Details
                </a>
              </div>
            </div>
          <?php endforeach; ?>
        </section>

        <div class="order-success-actions">
          <a href="my_orders.php" class="btn btn-primary">View All Orders</a>
          <a href="browse_services.php" class="btn btn-secondary">Browse More Services</a>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
