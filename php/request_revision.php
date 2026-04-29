<?php

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$activePage = "orders";
$pdo = getPDO();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }
function isNumeric10(string $id): bool { return (bool)preg_match('/^\d{10}$/', $id); }

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");

if ($role !== "Client") {
  header("Location: my_orders.php?msg=" . urlencode("Only clients can request revisions"));
  exit;
}

$orderId = trim((string)($_GET["id"] ?? ""));
if (!isNumeric10($orderId)) {
  header("Location: my_orders.php?msg=" . urlencode("Invalid order ID"));
  exit;
}

/* Load order */
$st = $pdo->prepare("
  SELECT o.*, s.title AS service_title, s.revisions_included
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  WHERE o.order_id = ? AND o.client_id = ?
  LIMIT 1
");
$st->execute([$orderId, $userId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
  header("Location: my_orders.php?msg=" . urlencode("Order not found"));
  exit;
}

$status = (string)($order["status"] ?? "");
if ($status !== "Delivered") {
  header("Location: order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("You can only request a revision when the order is Delivered.") . "&type=error");
  exit;
}

/* Count used revisions (Accepted + Rejected) */
$revisionsIncluded = (int)($order["revisions_included"] ?? 0);
$unlimited = ($revisionsIncluded === 999);

$used = 0;
try {
  // Your actual table (based on screenshot) is likely: revisions
  $rs = $pdo->prepare("SELECT request_status FROM revision_requests WHERE order_id = ?");
  $rs->execute([$orderId]);
  $rows = $rs->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rows as $r) {
    $s = (string)($r["request_status"] ?? "");
    if ($s === "Accepted" || $s === "Rejected") $used++;
  }
} catch (Exception $ex) {
  $used = 0;
}

$remaining = $unlimited ? 999 : max(0, $revisionsIncluded - $used);

if (!$unlimited && $remaining <= 0) {
  header("Location: order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("You have used all {$revisionsIncluded} revision requests for this order.") . "&type=error");
  exit;
}

$errors = [];
$notes = "";
$confirmed = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $notes = trim((string)($_POST["description"] ?? "")); // keep form field name unchanged
  $confirmed = isset($_POST["confirm"]) && $_POST["confirm"] === "1";

  $len = mb_strlen($notes);
  if ($len < 50 || $len > 500) {
    $errors["description"] = "Description must be 50–500 characters.";
  }
  if (!$confirmed) {
    $errors["confirm"] = "You must acknowledge that this request counts toward your revision limit.";
  }

  if (!$unlimited && $remaining <= 0) {
    $errors["general"] = "No revisions remaining for this order.";
  }

  // Optional file upload (store path in revision_file)
  $revisionFilePath = null;
  if (isset($_FILES["file"]) && is_array($_FILES["file"]) && (string)($_FILES["file"]["name"] ?? "") !== "") {
    $err = (int)($_FILES["file"]["error"] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_OK) {

      $baseDir = realpath(__DIR__ . "/..");
      if ($baseDir === false) $baseDir = __DIR__ . "/..";

      $destDir = $baseDir . "/uploads/orders/" . $orderId . "/revisions";
      if (!is_dir($destDir)) {
        if (!mkdir($destDir, 0775, true) && !is_dir($destDir)) {
          $errors["file"] = "Failed to create upload directory.";
        }
      }

      if (empty($errors["file"])) {
        $orig = basename((string)$_FILES["file"]["name"]);
        $orig = preg_replace('/[^\w\-. ]+/u', '_', $orig);
        if ($orig === "") $orig = "revision_file";

        $tmp = (string)$_FILES["file"]["tmp_name"];
        if (!is_uploaded_file($tmp)) {
          $errors["file"] = "Invalid upload.";
        } else {
          $final = time() . "_" . $orig;
          $full = $destDir . "/" . $final;

          if (!move_uploaded_file($tmp, $full)) {
            $errors["file"] = "Failed to move uploaded file.";
          } else {
            $revisionFilePath = "uploads/orders/" . $orderId . "/revisions/" . $final;
          }
        }
      }
    } elseif ($err !== UPLOAD_ERR_NO_FILE) {
      $errors["file"] = "File upload failed.";
    }
  }

  if (!$errors) {
    try {
      $pdo->beginTransaction();

      // Insert into YOUR table/columns:
      // revisions(order_id, revision_notes, revision_file, request_status, request_date, response_date, freelancer_response)
      $ins = $pdo->prepare("
        INSERT INTO revision_requests (order_id, revision_notes, revision_file, request_status, request_date)
        VALUES (?, ?, ?, 'Pending', NOW())
      ");
      $ins->execute([$orderId, $notes, $revisionFilePath]);

      $upd = $pdo->prepare("UPDATE orders SET status = 'Revision Requested' WHERE order_id = ?");
      $upd->execute([$orderId]);

      $pdo->commit();

      header("Location: order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("Revision request submitted successfully.") . "&type=success");
      exit;

    } catch (Exception $ex) {
      if ($pdo->inTransaction()) $pdo->rollBack();
      $errors["general"] = "Failed to submit revision request: " . $ex->getMessage();
    }
  }
}

include __DIR__ . "/../includes/header.php.inc";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Request Revision</title>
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
          <a href="order_details.php?id=<?php echo e($orderId); ?>">Order <?php echo e($orderId); ?></a> <span>›</span>
          <span>Request Revision</span>
        </div>

        <div class="page-header">
          <h1>Request Revision</h1>
        </div>

        <?php if (!empty($errors["general"])): ?>
          <div class="uc11-alert uc11-alert-danger">
            <div class="uc11-alert-icon">!</div>
            <div class="uc11-alert-text"><?php echo e((string)$errors["general"]); ?></div>
          </div>
        <?php endif; ?>

        <div class="uc11-card" style="max-width: 760px; margin: 0 auto;">

          <div class="uc11-alert uc11-alert-warning">
            <div class="uc11-alert-icon">!</div>
            <div class="uc11-alert-text">
              This request counts toward your revision limit.
              <?php if ($unlimited): ?>
                (Unlimited)
              <?php else: ?>
                (<?php echo e((string)$remaining); ?> remaining)
              <?php endif; ?>
            </div>
          </div>

          <div class="uc11-muted" style="margin-bottom:10px;">
            <strong>Order:</strong> <?php echo e($orderId); ?> •
            <strong>Service:</strong> <?php echo e((string)($order["service_title"] ?? "—")); ?>
          </div>

          <form method="post" enctype="multipart/form-data">
            <label for="description"><strong>Description</strong> (required, 50–500)</label>
            <textarea id="description" name="description" rows="6" maxlength="500" required><?php echo e($notes); ?></textarea>
            <?php if (!empty($errors["description"])): ?>
              <div class="uc11-form-error"><?php echo e((string)$errors["description"]); ?></div>
            <?php endif; ?>

            <label for="file" style="margin-top:12px;"><strong>Optional file</strong> (optional)</label>
            <input id="file" type="file" name="file">
            <?php if (!empty($errors["file"])): ?>
              <div class="uc11-form-error"><?php echo e((string)$errors["file"]); ?></div>
            <?php endif; ?>

            <div style="margin-top:12px;">
              <label class="checkbox-line">
                <input type="checkbox" name="confirm" value="1" <?php echo $confirmed ? "checked" : ""; ?>>
                I understand this counts toward my revision limit.
              </label>
              <?php if (!empty($errors["confirm"])): ?>
                <div class="uc11-form-error"><?php echo e((string)$errors["confirm"]); ?></div>
              <?php endif; ?>
            </div>

            <div class="form-actions" style="margin-top:14px;">
              <button type="submit" class="btn btn-primary">Submit Request</button>
              <a class="btn btn-outline" href="order_details.php?id=<?php echo e($orderId); ?>">Cancel</a>
            </div>
          </form>

        </div>

      </div>
    </main>
  </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</body>
</html>
