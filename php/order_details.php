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

function fmtDate(?string $raw, string $fmt = "M d, Y"): string {
  if (!$raw) return "—";
  $ts = strtotime($raw);
  if ($ts === false) return "—";
  return date($fmt, $ts);
}

function money($v): string { return "$" . number_format((float)$v, 2, ".", ""); }

function statusBadgeClass(string $status): string {
  switch ($status) {
    case "Pending": return "status-pending";
    case "In Progress": return "status-in-progress";
    case "Delivered": return "status-delivered";
    case "Revision Requested": return "status-revision";
    case "Completed": return "status-completed";
    case "Cancelled": return "status-cancelled";
    default: return "status-default";
  }
}

function avatarUrl(?string $path): string {
  $p = trim((string)$path);
  if ($p === "") return "../img/placeholder.png";
  $p = str_replace("\\", "/", $p);
  if (strpos($p, "/") === 0) return ".." . $p;
  return "../" . ltrim($p, "/");
}

function fileSizeNice($bytes): string {
  $b = (float)$bytes;
  if ($b <= 0) return "—";
  if ($b < 1024) return (string)intval($b) . " B";
  if ($b < 1024 * 1024) return number_format($b / 1024, 1) . " KB";
  return number_format($b / (1024 * 1024), 1) . " MB";
}

function pickId(array $row): string {
  foreach (["id", "file_id", "attachment_id"] as $k) {
    if (isset($row[$k]) && (string)$row[$k] !== "") return (string)$row[$k];
  }
  return "";
}

function loadFiles(PDO $pdo, string $orderId, array $typesWanted): array {
  // Returns a unified list with keys: file_id, order_id, file_path, original_filename, file_size, mime_type, file_type, uploaded_at
  $out = [];

  // 1) Try file_attachments (UC spec)
  try {
    $in = implode(",", array_fill(0, count($typesWanted), "?"));
    $sql = "
      SELECT
        fa.id AS file_id,
        fa.order_id,
        fa.file_path,
        fa.original_filename,
        fa.file_size,
        fa.mime_type,
        fa.file_type,
        COALESCE(fa.upload_timestamp, fa.uploaded_at) AS uploaded_at
      FROM file_attachments fa
      WHERE fa.order_id = ? AND fa.file_type IN ($in)
      ORDER BY COALESCE(fa.upload_timestamp, fa.uploaded_at) DESC
    ";
    $params = array_merge([$orderId], $typesWanted);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
      $out[] = $r;
    }
  } catch (Exception $ex) {

  }


  try {
    $in = implode(",", array_fill(0, count($typesWanted), "?"));
    $sql = "
      SELECT
        of.id AS file_id,
        of.order_id,
        of.file_path,
        of.original_filename,
        of.file_size,
        of.mime_type,
        of.file_type,
        of.uploaded_at
      FROM order_files of
      WHERE of.order_id = ? AND of.file_type IN ($in)
      ORDER BY of.uploaded_at DESC
    ";
    $params = array_merge([$orderId], $typesWanted);
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
      $out[] = $r;
    }
  } catch (Exception $ex) {

  }


  $seen = [];
  $clean = [];
  foreach ($out as $r) {
    $key = (string)($r["file_path"] ?? "") . "|" . (string)($r["original_filename"] ?? "");
    if ($key === "|") continue;
    if (isset($seen[$key])) continue;
    $seen[$key] = true;
    $clean[] = $r;
  }
  return $clean;
}

function getLatestDeliveryMessage(PDO $pdo, string $orderId): string {
  // Optional: if you store a delivery message on orders or elsewhere.
  foreach (["delivery_message", "deliverable_notes"] as $col) {
    try {
      $st = $pdo->prepare("SELECT $col FROM orders WHERE order_id = ? LIMIT 1");
      $st->execute([$orderId]);
      $v = $st->fetchColumn();
      if (is_string($v) && trim($v) !== "") return trim($v);
    } catch (Exception $ex) {}
  }
  return "";
}

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");

$orderId = trim((string)($_GET["id"] ?? ""));
if (!preg_match('/^\d{10}$/', $orderId)) {
  header("Location: my_orders.php");
  exit;
}


$st = $pdo->prepare("
  SELECT
    o.*,
    s.title AS service_title,
    s.category AS service_category,
    s.delivery_time AS service_delivery_days,
    s.revisions_included,
    s.freelancer_id,
    s.price AS service_price_current,
   CONCAT(c.first_name, ' ', c.last_name) AS client_name,
    c.profile_photo AS client_photo,
    CONCAT(f.first_name, ' ', f.last_name) AS freelancer_name,
    f.profile_photo AS freelancer_photo
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  JOIN users c ON c.user_id = o.client_id
  JOIN users f ON f.user_id = s.freelancer_id
  WHERE o.order_id = ?
  LIMIT 1
");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
  header("Location: my_orders.php?msg=" . urlencode("Order not found"));
  exit;
}

$clientId = (string)($order["client_id"] ?? "");
$freelancerId = (string)($order["freelancer_id"] ?? "");
$status = (string)($order["status"] ?? "Pending");


if ($role === "Client" && $userId !== $clientId) {
  header("Location: my_orders.php?msg=" . urlencode("Access denied"));
  exit;
}
if ($role === "Freelancer" && $userId !== $freelancerId) {
  header("Location: my_orders.php?msg=" . urlencode("Access denied"));
  exit;
}


$requirementFiles = loadFiles($pdo, $orderId, ["requirement"]);
$deliveryFiles = loadFiles($pdo, $orderId, ["delivery", "deliverable"]);


$revisions = [];
try {
  $rst = $pdo->prepare("
    SELECT *
    FROM revision_requests
    WHERE order_id = ?
    ORDER BY request_date DESC
  ");
  $rst->execute([$orderId]);
  $revisions = $rst->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $ex) {
  $revisions = [];
}


$totalRevisions = count($revisions);
$accepted = 0;
$rejected = 0;
$pending  = 0;

foreach ($revisions as $r) {
  $stt = (string)($r["status"] ?? "");
  if ($stt === "Accepted") $accepted++;
  elseif ($stt === "Rejected") $rejected++;
  elseif ($stt === "New" || $stt === "Pending") $pending++;
}

$revisionsIncluded = (int)($order["revisions_included"] ?? 0);
$unlimited = ($revisionsIncluded === 999);

$used = $accepted + $rejected;
$remaining = $unlimited ? 999 : max(0, $revisionsIncluded - $used);

$canRequestRevision = ($role === "Client" && $status === "Delivered" && ($unlimited || $remaining > 0));
$canComplete = ($role === "Client" && $status === "Delivered");
$canCancel = ($role === "Client" && $status === "Pending");
$canStartWorking = ($role === "Freelancer" && $status === "Pending");
$canUploadDelivery = ($role === "Freelancer" && ($status === "In Progress" || $status === "Revision Requested"));

// Order dates and totals
$orderDate = fmtDate((string)($order["order_date"] ?? ""));
$expectedDelivery = fmtDate((string)($order["expected_delivery"] ?? ""));
$completionDate = fmtDate((string)($order["completion_date"] ?? ""));
$cancelDate = fmtDate((string)($order["cancellation_date"] ?? ""));
$cancelReason = (string)($order["cancellation_reason"] ?? "");


$basePrice = null;
foreach (["price", "service_price", "service_price_locked", "service_price_at_purchase"] as $k) {
  if (isset($order[$k]) && $order[$k] !== null && $order[$k] !== "") { $basePrice = (float)$order[$k]; break; }
}
if ($basePrice === null) $basePrice = (float)($order["service_price_current"] ?? 0);

$fee = null;
foreach (["service_fee", "fee", "platform_fee"] as $k) {
  if (isset($order[$k]) && $order[$k] !== null && $order[$k] !== "") { $fee = (float)$order[$k]; break; }
}
if ($fee === null) $fee = round($basePrice * 0.05, 2);

$total = $basePrice + $fee;


$otherName  = ($role === "Client") ? (string)($order["freelancer_name"] ?? "") : (string)($order["client_name"] ?? "");
$otherPhoto = ($role === "Client") ? (string)($order["freelancer_photo"] ?? "") : (string)($order["client_photo"] ?? "");



$requirementsText = "";
foreach (["requirements", "requirements_text", "special_instructions"] as $k) {
  if (isset($order[$k]) && is_string($order[$k]) && trim($order[$k]) !== "") { $requirementsText = trim($order[$k]); break; }
}
$deliverableNotes = "";
foreach (["deliverable_notes", "notes"] as $k) {
  if (isset($order[$k]) && is_string($order[$k]) && trim($order[$k]) !== "") { $deliverableNotes = trim($order[$k]); break; }
}

$message = trim((string)($_GET["msg"] ?? ""));
$type = trim((string)($_GET["type"] ?? "success"));


$timeline = [];
$timeline[] = ["label" => "Order Placed", "time" => $orderDate, "done" => true];
$timeline[] = ["label" => "In Progress", "time" => "—", "done" => in_array($status, ["In Progress", "Delivered", "Revision Requested", "Completed"], true)];
$timeline[] = ["label" => "Delivered", "time" => fmtDate((string)($order["actual_delivery_date"] ?? $order["delivered_at"] ?? $order["delivery_date"] ?? "")), "done" => in_array($status, ["Delivered", "Revision Requested", "Completed"], true)];

if ($status === "Cancelled") {
  $timeline[] = ["label" => "Cancelled", "time" => $cancelDate, "done" => true];
} else {
  $timeline[] = ["label" => "Completed", "time" => ($status === "Completed" ? $completionDate : "—"), "done" => ($status === "Completed")];
}

include __DIR__ . "/../includes/header.php.inc";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order Details</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_orders.php">My Orders</a> <span>›</span>
          <span>Order <?php echo e($orderId); ?></span>
        </div>

        <div class="page-header">
          <h1>Order Details</h1>
        </div>

        <?php if ($message !== ""): ?>
          <div class="uc11-alert <?php echo ($type === "error") ? "uc11-alert-danger" : "uc11-alert-success"; ?>">
            <div class="uc11-alert-icon">!</div>
            <div class="uc11-alert-text"><?php echo e($message); ?></div>
          </div>
        <?php endif; ?>

        <div class="uc11-order-layout">

          <!-- Left -->
          <div>

            <div class="uc11-card">
              <div class="uc11-header-row">
                <div>
                  <div class="uc11-muted">Order ID</div>
                  <div style="font-weight:900; font-size:20px;"><?php echo e($orderId); ?></div>
                </div>
                <div>
                  <span class="status-badge <?php echo e(statusBadgeClass($status)); ?>">
                    <?php echo e($status); ?>
                  </span>
                </div>
              </div>

              <div class="uc11-muted" style="margin-top:8px;">
                <strong><?php echo e((string)($order["service_title"] ?? "—")); ?></strong>
                <?php if ((string)($order["service_category"] ?? "") !== ""): ?>
                  • <?php echo e((string)$order["service_category"]); ?>
                <?php endif; ?>
              </div>

              <div style="margin-top:10px; display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:10px;">
                <div class="uc11-muted"><strong>Order date:</strong> <?php echo e($orderDate); ?></div>
                <div class="uc11-muted"><strong>Expected delivery:</strong> <?php echo e($expectedDelivery); ?></div>
                <div class="uc11-muted"><strong>Delivery time:</strong> <?php echo e((string)($order["service_delivery_days"] ?? "—")); ?> days</div>
                <div class="uc11-muted"><strong>Revisions:</strong> <?php echo $unlimited ? "Unlimited" : e((string)$revisionsIncluded); ?></div>
              </div>

              <div style="margin-top:12px; display:grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap:10px;">
                <div class="uc11-muted"><strong>Service price:</strong> <?php echo e(money($basePrice)); ?></div>
                <div class="uc11-muted"><strong>Fee (5%):</strong> <?php echo e(money($fee)); ?></div>
                <div class="uc11-muted"><strong>Total:</strong> <?php echo e(money($total)); ?></div>
              </div>

              <?php if ($status === "Cancelled"): ?>
                <div style="margin-top:14px;" class="uc11-alert uc11-alert-warning">
                  <div class="uc11-alert-icon">!</div>
                  <div class="uc11-alert-text">
                    <strong>Cancelled</strong><br>
                    Date: <?php echo e($cancelDate); ?><br>
                    <?php if (trim($cancelReason) !== ""): ?>
                      Reason: <?php echo e($cancelReason); ?>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <div class="uc11-actions" style="margin-top:14px;">
                <?php if ($canCancel): ?>
                  <a class="btn btn-danger" href="cancel_order.php?order_id=<?php echo e($orderId); ?>">Cancel Order</a>
                <?php endif; ?>

                <?php if ($canStartWorking): ?>
                  <form method="post" action="order_action.php" style="margin:0;">
                    <input type="hidden" name="order_id" value="<?php echo e($orderId); ?>">
                    <input type="hidden" name="action" value="start_working">
                    <button type="submit" class="btn btn-primary">Start Working</button>
                  </form>
                <?php endif; ?>

                <?php if ($canUploadDelivery): ?>
                  <a class="btn btn-primary" href="upload_delivery.php?id=<?php echo e($orderId); ?>">Upload Delivery</a>
                <?php endif; ?>

                <?php if ($canComplete): ?>
                  <a class="btn btn-primary" href="complete_order.php?id=<?php echo e($orderId); ?>">Mark as Completed</a>
                <?php endif; ?>

                <?php if ($canRequestRevision): ?>
                  <a class="btn btn-outline" href="request_revision.php?id=<?php echo e($orderId); ?>">Request Revision</a>
                <?php elseif ($role === "Client" && $status === "Delivered" && !$unlimited && $remaining <= 0): ?>
                  <span class="uc11-muted">You have used all <?php echo e((string)$revisionsIncluded); ?> revision requests for this order.</span>
                <?php endif; ?>
              </div>

            </div>

            <!-- Timeline -->
            <div class="uc11-timeline">
              <?php foreach ($timeline as $idx => $t): ?>
                <div class="uc11-timeline-item">
                  <div class="uc11-timeline-icon <?php echo $t["done"] ? "is-complete" : ""; ?>">
                    <?php echo $t["done"] ? "✓" : ($idx + 1); ?>
                  </div>
                  <div class="uc11-timeline-connector"></div>
                  <div class="uc11-timeline-content">
                    <div class="uc11-timeline-title"><?php echo e((string)$t["label"]); ?></div>
                    <div class="uc11-timeline-time"><?php echo e((string)$t["time"]); ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <!-- Requirements -->
            <div class="uc11-card">
              <h2 style="margin:0 0 10px;">Service Requirements</h2>

              <?php if ($requirementsText !== ""): ?>
                <div class="uc11-muted" style="white-space:pre-wrap;"><?php echo e($requirementsText); ?></div>
              <?php else: ?>
                <div class="uc11-muted">No requirements text provided.</div>
              <?php endif; ?>

              <?php if ($requirementFiles): ?>
                <div style="margin-top:14px;">
                  <h3 style="margin:0 0 8px;">Uploaded Files</h3>

                  <?php foreach ($requirementFiles as $f): ?>
                    <?php
                    $fid = (string)($f["file_id"] ?? pickId($f));
                    $name = (string)($f["original_filename"] ?? "File");
                    $size = fileSizeNice($f["file_size"] ?? 0);
                    $dt = fmtDate((string)($f["uploaded_at"] ?? ""));
                    $path = (string)($f["file_path"] ?? "");
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    $tag = "FILE";
                    if ($ext === "pdf") $tag = "PDF";
                    elseif (in_array($ext, ["doc", "docx"], true)) $tag = "DOC";
                    elseif (in_array($ext, ["jpg","jpeg","png","gif"], true)) $tag = "IMG";
                    elseif (in_array($ext, ["zip","rar","7z"], true)) $tag = "ZIP";
                    ?>
                    <div class="file-row">
                      <div class="file-icon file-icon-<?php echo e($tag); ?>"><?php echo e($tag); ?></div>
                      <div class="file-info">
                        <a class="uc11-file-name-link" href="download_order_file.php?id=<?php echo urlencode($fid); ?>">
                          <?php echo e($name); ?>
                        </a>
                        <div class="uc11-muted"><?php echo e($size); ?> • <?php echo e($dt); ?></div>
                      </div>
                      <a class="uc11-file-action" href="download_order_file.php?id=<?php echo urlencode($fid); ?>">Download</a>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Delivery files -->
            <div class="uc11-card">
              <h2 style="margin:0 0 10px;">Delivery Files</h2>

              <?php if (!$deliveryFiles): ?>
                <div class="uc11-muted">No delivery files yet.</div>
              <?php else: ?>
                <?php foreach ($deliveryFiles as $f): ?>
                  <?php
                  $fid = (string)($f["file_id"] ?? pickId($f));
                  $name = (string)($f["original_filename"] ?? "File");
                  $size = fileSizeNice($f["file_size"] ?? 0);
                  $dt = fmtDate((string)($f["uploaded_at"] ?? ""));
                  ?>
                  <div class="file-row">
                    <div class="file-icon file-icon-FILE">FILE</div>
                    <div class="file-info">
                      <a class="uc11-file-name-link" href="download_order_file.php?id=<?php echo urlencode($fid); ?>">
                        <?php echo e($name); ?>
                      </a>
                      <div class="uc11-muted"><?php echo e($size); ?> • <?php echo e($dt); ?></div>
                    </div>
                    <a class="uc11-file-action" href="download_order_file.php?id=<?php echo urlencode($fid); ?>">Download</a>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>

            </div>

            <!-- Revision history (UC11.10) -->
            <div class="uc11-revision-card">
              <h2 style="margin:0 0 12px;">Revision History</h2>

              <div class="uc11-revision-stats">
                <div class="uc11-stat">
                  <div class="uc11-stat-num"><?php echo e((string)$totalRevisions); ?></div>
                  <div class="uc11-stat-label">Total requests</div>
                </div>
                <div class="uc11-stat is-accepted">
                  <div class="uc11-stat-num"><?php echo e((string)$accepted); ?></div>
                  <div class="uc11-stat-label">Accepted</div>
                </div>
                <div class="uc11-stat is-rejected">
                  <div class="uc11-stat-num"><?php echo e((string)$rejected); ?></div>
                  <div class="uc11-stat-label">Rejected</div>
                </div>
                <div class="uc11-stat is-pending">
                  <div class="uc11-stat-num"><?php echo e((string)$pending); ?></div>
                  <div class="uc11-stat-label">Pending</div>
                </div>
                <div class="uc11-stat">
                  <div class="uc11-stat-num"><?php echo $unlimited ? "∞" : e((string)$remaining); ?></div>
                  <div class="uc11-stat-label">Remaining</div>
                </div>
              </div>

              <div class="uc11-table-wrap">
                <table class="data-table">
                  <thead>
                  <tr>
                    <th>#</th>
                    <th>Request date</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>Response</th>
                    <th>Response date</th>
                    <?php if ($role === "Freelancer" && $status === "Revision Requested"): ?>
                      <th>Action</th>
                    <?php endif; ?>
                  </tr>
                  </thead>
                  <tbody>
                  <?php if (!$revisions): ?>
                    <tr><td colspan="<?php echo ($role === "Freelancer" && $status === "Revision Requested") ? "7" : "6"; ?>" style="text-align:center; padding:14px;">No revision requests.</td></tr>
                  <?php else: ?>
                    <?php $n=0; foreach ($revisions as $r): $n++; ?>
                      <?php
                      $rid = (string)($r["revision_id"] ?? $r["id"] ?? "");
                      $rStatus = (string)($r["status"] ?? "");
                      if ($rStatus === "Pending") $rStatus = "New";
                      $rDesc = (string)($r["description"] ?? "");
                      $rReqDt = fmtDate((string)($r["request_date"] ?? ""), "M d, Y");
                      $rResp = (string)($r["response"] ?? "");
                      $rRespDt = fmtDate((string)($r["response_date"] ?? ""), "M d, Y");
                      $isNew = ((string)($r["status"] ?? "") === "New" || (string)($r["status"] ?? "") === "Pending");
                      ?>
                      <tr>
                        <td><?php echo e((string)$n); ?></td>
                        <td><?php echo e($rReqDt); ?></td>
                        <td style="max-width:360px; white-space:pre-wrap;"><?php echo e($rDesc); ?></td>
                        <td><?php echo e($rStatus); ?></td>
                        <td style="max-width:300px; white-space:pre-wrap;"><?php echo e($rResp !== "" ? $rResp : "—"); ?></td>
                        <td><?php echo e($rRespDt); ?></td>
                        <?php if ($role === "Freelancer" && $status === "Revision Requested"): ?>
                          <td>
                            <?php if ($isNew && $rid !== ""): ?>
                              <a class="btn btn-sm btn-primary" href="respond_revision.php?id=<?php echo e($orderId); ?>&rev_id=<?php echo e($rid); ?>">
                                Respond
                              </a>
                            <?php else: ?>
                              —
                            <?php endif; ?>
                          </td>
                        <?php endif; ?>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                  </tbody>
                </table>
              </div>

            </div>

          </div>

          <!-- Right -->
          <div>

            <div class="uc11-card">
              <h2 style="margin:0 0 10px;">Other Party</h2>
              <div style="display:flex; align-items:center; gap:12px;">
                <img src="<?php echo e(avatarUrl($otherPhoto)); ?>" alt="Profile photo" style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:1px solid #DEE2E6;">
                <div>
                  <div style="font-weight:800;"><?php echo e($otherName !== "" ? $otherName : "—"); ?></div>
                  <div class="uc11-muted"><?php echo e($role === "Client" ? "Freelancer" : "Client"); ?></div>
                </div>
              </div>
            </div>

            <?php if ($deliverableNotes !== ""): ?>
              <div class="uc11-card">
                <h2 style="margin:0 0 10px;">Notes</h2>
                <div class="uc11-muted" style="white-space:pre-wrap;"><?php echo e($deliverableNotes); ?></div>
              </div>
            <?php endif; ?>

          </div>

        </div>

      </div>
    </main>
  </div>
</div>
<?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</body>
</html>
