<?php

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$activePage = "orders";


$pdo = getPDO();
function usersNameExpr(PDO $pdo, string $alias): string {
  $cols = [];
  try {
    $st = $pdo->query("SHOW COLUMNS FROM users");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $cols[] = (string)$r["Field"];
  } catch (Exception $ex) {}

  $have = array_flip($cols);
  $parts = [];

  if (isset($have["full_name"])) $parts[] = "NULLIF(TRIM({$alias}.full_name),'')";
  $first = isset($have["first_name"]) ? "NULLIF(TRIM({$alias}.first_name),'')" : "NULL";
  $last  = isset($have["last_name"])  ? "NULLIF(TRIM({$alias}.last_name),'')"  : "NULL";
  if ($first !== "NULL" || $last !== "NULL") {
    $parts[] = "NULLIF(TRIM(CONCAT(COALESCE({$first},''),' ',COALESCE({$last},''))),'')";
  }
  if (isset($have["username"])) $parts[] = "NULLIF(TRIM({$alias}.username),'')";
  if (isset($have["email"])) $parts[] = "NULLIF(TRIM({$alias}.email),'')";

  if (!$parts) return "''";
  return "COALESCE(" . implode(", ", $parts) . ")";
}

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }

function pullFlash(): array {
  $type = $_SESSION["flash_type"] ?? "";
  $msg  = $_SESSION["flash_msg"] ?? "";
  unset($_SESSION["flash_type"], $_SESSION["flash_msg"]);
  return [$type, $msg];
}

function money($v): string { return "$" . number_format((float)$v, 2, ".", ""); }


function computeOrderTotal(array $row): float {

  foreach (["total_amount", "total", "total_price", "grand_total"] as $k) {
    if (isset($row[$k]) && $row[$k] !== null && $row[$k] !== "") return (float)$row[$k];
  }


  $base = null;
  foreach (["price", "service_price", "service_price_locked", "service_price_at_purchase"] as $k) {
    if (isset($row[$k]) && $row[$k] !== null && $row[$k] !== "") { $base = (float)$row[$k]; break; }
  }
  if ($base === null) {
    $base = isset($row["service_price_current"]) ? (float)$row["service_price_current"] : 0.0;
  }


  $fee = null;
  foreach (["service_fee", "fee", "platform_fee"] as $k) {
    if (isset($row[$k]) && $row[$k] !== null && $row[$k] !== "") { $fee = (float)$row[$k]; break; }
  }
  if ($fee === null) $fee = round($base * 0.05, 2);

  return $base + $fee;
}

function fmtDate(?string $raw): string {
  if (!$raw) return "—";
  $ts = strtotime($raw);
  if ($ts === false) return "—";
  return date("M d, Y", $ts);
}


function statusBadgeClass(string $status): string {
  switch ($status) {
    case "Pending": return "status-pending";
    case "In Progress": return "status-in-progress";
    case "Delivered": return "status-delivered";
    case "Completed": return "status-completed";
    case "Cancelled": return "status-cancelled";

    case "Revision Requested": return "status-revision";
    default: return "status-default";
  }
}

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");


$statusFilter = trim((string)($_GET["status"] ?? ""));
$validStatuses = ["Pending", "In Progress", "Delivered", "Completed", "Cancelled"];

$where = [];
$params = [];

if ($role === "Client") {

  $where[] = "o.client_id = ?";
  $params[] = $userId;
} elseif ($role === "Freelancer") {

  $where[] = "s.freelancer_id = ?";
  $params[] = $userId;
} else {
  $_SESSION["flash_type"] = "error";
  $_SESSION["flash_msg"]  = "Access denied.";
  header("Location: dashboard.php");
  exit;
}

if ($statusFilter !== "" && in_array($statusFilter, $validStatuses, true)) {
  $where[] = "o.status = ?";
  $params[] = $statusFilter;
}

$whereClause = implode(" AND ", $where);

$clientNameExpr = usersNameExpr($pdo, "c");
$freeNameExpr   = usersNameExpr($pdo, "f");

$stmt = $pdo->prepare("
  SELECT
 o.*,
    s.title AS service_title,
    s.category AS service_category,
    s.delivery_time AS service_delivery_days,
    s.revisions_included,
    s.freelancer_id,
    s.price AS service_price_current,
    {$clientNameExpr} AS client_name,
    c.profile_photo AS client_photo,
    {$freeNameExpr} AS freelancer_name,
    f.profile_photo AS freelancer_photo
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  JOIN users c ON c.user_id = o.client_id
  JOIN users f ON f.user_id = s.freelancer_id
  WHERE $whereClause
  ORDER BY o.order_date DESC, o.order_id DESC
");
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

[$flashType, $flashMsg] = pullFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Orders</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="main-center">

        <div class="ms-page">
          <div class="ms-card">

            <!-- Header (match My Services layout) -->
            <div class="ms-header">
              <div class="ms-title-wrap">
                <h1 class="ms-title">My Orders</h1>
                <div class="ms-sub">Track and manage your orders.</div>
              </div>

              <div class="ms-actions">
                <form method="get" action="my_orders.php" class="uc11-myorders-filter">
                  <label for="status" class="uc11-myorders-filter-label">Status</label>
                  <select id="status" name="status" onchange="this.form.submit()" class="uc11-myorders-filter-select" style="border:1px solid #DEE2E6;border-radius:10px;padding:10px 12px;background:#FFFFFF;color:#212529;font-weight:600;min-width:170px;>
                    <option value="">All</option>
                    <?php foreach ($validStatuses as $st): ?>
                      <option value="<?php echo e($st); ?>" <?php echo ($statusFilter === $st) ? "selected" : ""; ?>>
                        <?php echo e($st); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <noscript><button type="submit" class="btn primary">Apply</button></noscript>
                </form>
              </div>
            </div>

            <?php if ($flashMsg !== ""): ?>
              <div class="ms-alert <?php echo e(strtolower($flashType) === 'error' ? 'ms-alert-error' : 'ms-alert-success'); ?>">
                <?php echo e($flashMsg); ?>
              </div>
            <?php endif; ?>


            <section class="ms-table-section">
              <div class="ms-table-wrap">
                <table class="ms-table">
                  <thead>
                  <tr>
                    <th>Order ID</th>
                    <th>Service</th>
                    <th><?php echo ($role === "Client") ? "Freelancer" : "Client"; ?></th>
                    <th>Price</th>
                    <th>Status</th>
                    <th>Order Date</th>
                    <th>Expected Delivery</th>
                    <th>Actions</th>
                  </tr>
                  </thead>

                  <tbody>
                  <?php if (!$orders): ?>
                    <tr>
                      <td colspan="8" class="ms-empty">No orders found.</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($orders as $order): ?>
                      <?php
                      $orderId = (string)($order["order_id"] ?? "");
                      $title   = (string)($order["service_title"] ?? "—");
                      $status  = (string)($order["status"] ?? "Pending");

                      $otherParty = ($role === "Client")
                        ? (string)($order["freelancer_name"] ?? "—")
                        : (string)($order["client_name"] ?? "—");

                      $total = computeOrderTotal($order);

                      $orderDate = fmtDate((string)($order["order_date"] ?? ""));
                      $expected  = fmtDate((string)($order["expected_delivery"] ?? ""));

                      // keep your existing badge classes
                      $badgeClass = statusBadgeClass($status);
                      ?>
                      <tr>
                        <td>
                          <a class="ms-title-link" href="order_details.php?id=<?php echo urlencode($orderId); ?>">
                            <?php echo e($orderId); ?>
                          </a>
                        </td>

                        <td class="ms-left"><?php echo e($title); ?></td>
                        <td class="ms-left"><?php echo e($otherParty ?: "—"); ?></td>
                        <td><?php echo e(money($total)); ?></td>

                        <td>
                          <span class="status-badge <?php echo e($badgeClass); ?>">
                            <?php echo e($status); ?>
                          </span>
                        </td>

                        <td><?php echo e($orderDate); ?></td>
                        <td><?php echo e($expected); ?></td>

                        <td>
                          <div class="ms-actions-col">
                            <a class="btn small" href="order_details.php?id=<?php echo urlencode($orderId); ?>">View Details</a>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </section>

          </div>
        </div>

      </div>
    </main>
  </div>
</div>
</body>
</html>
