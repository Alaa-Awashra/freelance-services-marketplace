<?php


require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$activePage = "orders";
$pdo = getPDO();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }
function currentUserArr(): ?array { return $_SESSION["user"] ?? null; }

function isRole(string $expected): bool {
  $u = currentUserArr();
  $role = (string)($u["role"] ?? "");
  return strcasecmp($role, $expected) === 0;
}

function validateOrderId(string $orderId): bool {
  return (bool)preg_match('/^\d{10}$/', $orderId);
}

function ensureDir(string $dir): bool {
  if (is_dir($dir)) return true;
  return @mkdir($dir, 0775, true);
}

function normalizeExt(string $name): string {
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  return preg_replace('/[^a-z0-9]/', '', $ext);
}

function allowedExt(string $ext): bool {
  $ok = ["pdf","doc","docx","png","jpg","jpeg","gif","zip","rar","txt"];
  return in_array($ext, $ok, true);
}

function fileSizeOk(int $bytes): bool {
  return $bytes > 0 && $bytes <= 50 * 1024 * 1024; // 50MB
}

function detectMime(string $path): string {
  if (function_exists("finfo_open")) {
    $f = finfo_open(FILEINFO_MIME_TYPE);
    if ($f) {
      $m = finfo_file($f, $path);
      finfo_close($f);
      if (is_string($m) && $m !== "") return $m;
    }
  }
  return "application/octet-stream";
}

function insertFileAttachment(PDO $pdo, string $orderId, string $relPath, string $origName, int $size, string $mime, string $fileType): void {
  // Only file_attachments (no order_files)
  $tries = [
    [
      "sql" => "INSERT INTO file_attachments (order_id, file_path, original_filename, file_size, mime_type, file_type, upload_timestamp)
                VALUES (?, ?, ?, ?, ?, ?, NOW())",
      "params" => [$orderId, $relPath, $origName, $size, $mime, $fileType],
    ],
    [
      "sql" => "INSERT INTO file_attachments (order_id, file_path, original_filename, file_size, mime_type, file_type, uploaded_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())",
      "params" => [$orderId, $relPath, $origName, $size, $mime, $fileType],
    ],
    // minimal variants if your table doesn't have size/mime columns
    [
      "sql" => "INSERT INTO file_attachments (order_id, file_path, original_filename, file_type, upload_timestamp)
                VALUES (?, ?, ?, ?, NOW())",
      "params" => [$orderId, $relPath, $origName, $fileType],
    ],
    [
      "sql" => "INSERT INTO file_attachments (order_id, file_path, original_filename, file_type, uploaded_at)
                VALUES (?, ?, ?, ?, NOW())",
      "params" => [$orderId, $relPath, $origName, $fileType],
    ],
  ];

  $last = null;
  foreach ($tries as $t) {
    try {
      $st = $pdo->prepare($t["sql"]);
      $st->execute($t["params"]);
      return;
    } catch (Throwable $ex) {
      $last = $ex;
    }
  }
  if ($last) throw $last;
}

function redirectTo(string $url): void {
  header("Location: " . $url);
  exit;
}

/* Inputs */
$orderId = trim((string)($_GET["id"] ?? ""));
if (!validateOrderId($orderId)) redirectTo("my_orders.php");

$user = currentUserArr();
$userId = (string)($user["user_id"] ?? "");

/* Only Freelancer can respond */
if (!isRole("Freelancer")) {
  redirectTo("order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("Access denied") . "&type=error");
}

/* Load order + verify ownership */
$st = $pdo->prepare("
  SELECT o.order_id, o.status, o.service_id, s.title AS service_title, s.freelancer_id
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  WHERE o.order_id = ?
  LIMIT 1
");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) redirectTo("my_orders.php?msg=" . urlencode("Order not found"));

$freelancerId = (string)($order["freelancer_id"] ?? "");
$status = (string)($order["status"] ?? "");

if ($freelancerId !== $userId) {
  redirectTo("order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("Access denied") . "&type=error");
}

if ($status !== "Revision Requested") {
  redirectTo("order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("No revision request to respond to") . "&type=error");
}

/* Load latest pending revision */
$st = $pdo->prepare("
  SELECT revision_id, order_id, revision_notes, revision_file, request_status, request_date
  FROM revision_requests
  WHERE order_id = ? AND request_status = 'Pending'
  ORDER BY request_date DESC, revision_id DESC
  LIMIT 1
");
$st->execute([$orderId]);
$revision = $st->fetch(PDO::FETCH_ASSOC);

if (!$revision) {
  redirectTo("order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("No open revision request found") . "&type=error");
}

$revisionId = (string)$revision["revision_id"];
$reqDateText = "";
if (!empty($revision["request_date"])) {
  $ts = strtotime((string)$revision["request_date"]);
  $reqDateText = $ts ? date("M d, Y", $ts) : "";
}

/* Handle actions */
$errors = [];
$action = "";

$deliveryMessageUI = trim((string)($_POST["delivery_message"] ?? ""));
$responseUI = trim((string)($_POST["response"] ?? ""));

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $action = trim((string)($_POST["action"] ?? ""));

  if (!in_array($action, ["accept","reject"], true)) {
    $errors["general"] = "Invalid action.";
  }

  if ($action === "accept" && empty($errors)) {
    $deliveryMessage = trim((string)($_POST["delivery_message"] ?? ""));
    if (mb_strlen($deliveryMessage) < 50 || mb_strlen($deliveryMessage) > 500) {
      $errors["delivery_message"] = "Delivery message must be 50–500 characters.";
    }

    $files = $_FILES["delivery_files"] ?? null;
    if (!$files || !isset($files["name"]) || !is_array($files["name"])) {
      $errors["files"] = "Please upload 1–5 revised files.";
    } else {
      $count = 0;
      for ($i = 0; $i < count($files["name"]); $i++) {
        if ((int)$files["error"][$i] === UPLOAD_ERR_NO_FILE) continue;
        $count++;
      }
      if ($count < 1 || $count > 5) {
        $errors["files"] = "Upload 1–5 files only.";
      } else {
        for ($i = 0; $i < count($files["name"]); $i++) {
          if ((int)$files["error"][$i] === UPLOAD_ERR_NO_FILE) continue;

          if ((int)$files["error"][$i] !== UPLOAD_ERR_OK) { $errors["files"] = "One or more files failed to upload."; break; }
          $size = (int)$files["size"][$i];
          if (!fileSizeOk($size)) { $errors["files"] = "Each file must be 50MB or less."; break; }

          $ext = normalizeExt((string)$files["name"][$i]);
          if ($ext === "" || !allowedExt($ext)) { $errors["files"] = "Unsupported file type uploaded."; break; }
        }
      }
    }

    if (empty($errors)) {
      $baseDir = realpath(__DIR__ . "/..");
      if ($baseDir === false) $baseDir = __DIR__ . "/..";

      $targetDir = $baseDir . "/uploads/orders/" . $orderId . "/revisions/" . $revisionId;
      if (!ensureDir($targetDir)) {
        $errors["general"] = "Failed to create uploads directory.";
      } else {
        try {
          $pdo->beginTransaction();

          // Store uploaded files + record in file_attachments
          $files = $_FILES["delivery_files"];
          for ($i = 0; $i < count($files["name"]); $i++) {
            if ((int)$files["error"][$i] === UPLOAD_ERR_NO_FILE) continue;

            $orig = (string)$files["name"][$i];
            $ext = normalizeExt($orig);

            $safeBase = preg_replace('/[^a-zA-Z0-9\-\.]+/', '-', pathinfo($orig, PATHINFO_FILENAME));
            $safeBase = trim($safeBase, "-");
            if ($safeBase === "") $safeBase = "file";

            $newName = $safeBase . "-" . time() . "-" . bin2hex(random_bytes(4)) . ($ext ? "." . $ext : "");
            $fullPath = $targetDir . "/" . $newName;

            if (!move_uploaded_file((string)$files["tmp_name"][$i], $fullPath)) {
              throw new Exception("Upload move failed");
            }

            $relPath = "uploads/orders/" . $orderId . "/revisions/" . $revisionId . "/" . $newName;
            $mime = detectMime($fullPath);

            insertFileAttachment($pdo, $orderId, $relPath, $orig, (int)$files["size"][$i], $mime, "revision_deliverable");
          }

          // Update revision row
          $upd = $pdo->prepare("
            UPDATE revision_requests
            SET request_status = 'Accepted',
                freelancer_response = ?,
                response_date = NOW()
            WHERE revision_id = ? AND order_id = ?
          ");
          $upd->execute([$deliveryMessage, $revisionId, $orderId]);

          // Update order back to Delivered
          $updO = $pdo->prepare("UPDATE orders SET status = 'Delivered' WHERE order_id = ?");
          $updO->execute([$orderId]);

          $pdo->commit();

          redirectTo("order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("Revision accepted and uploaded") . "&type=success");
        } catch (Throwable $ex) {
          if ($pdo->inTransaction()) $pdo->rollBack();
          $errors["general"] = "Failed to accept revision: " . $ex->getMessage();
        }
      }
    }
  }

  if ($action === "reject" && empty($errors)) {
    $response = trim((string)($_POST["response"] ?? ""));
    if (mb_strlen($response) < 50 || mb_strlen($response) > 500) {
      $errors["response"] = "Rejection reason must be 50–500 characters.";
    }

    if (empty($errors)) {
      try {
        $pdo->beginTransaction();

        $upd = $pdo->prepare("
          UPDATE revision_requests
          SET request_status = 'Rejected',
              freelancer_response = ?,
              response_date = NOW()
          WHERE revision_id = ? AND order_id = ?
        ");
        $upd->execute([$response, $revisionId, $orderId]);

        $updO = $pdo->prepare("UPDATE orders SET status = 'Delivered' WHERE order_id = ?");
        $updO->execute([$orderId]);

        $pdo->commit();

        redirectTo("order_details.php?id=" . urlencode($orderId) . "&msg=" . urlencode("Revision request rejected") . "&type=success");
      } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $errors["general"] = "Failed to reject revision: " . $ex->getMessage();
      }
    }
  }
}

/* UI values */
$descText = (string)($revision["revision_notes"] ?? "");
$revFile = (string)($revision["revision_file"] ?? "");
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Respond to Revision</title>
  <link rel="stylesheet" href="../css/style.css" />
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="breadcrumb-line">
        <a href="dashboard.php">Home</a> <span>›</span>
        <a href="my_orders.php">My Orders</a> <span>›</span>
        <a href="order_details.php?id=<?php echo e($orderId); ?>">Order <?php echo e($orderId); ?></a> <span>›</span>
        <span>Respond to Revision</span>
      </div>

      <div class="page-header">
        <h1>Respond to Revision Request</h1>
      </div>

      <div class="card form-card" style="max-width: 800px; margin: 0 auto;">
        <div class="order-info-box">
          <h3>Order Information</h3>
          <div class="info-row"><span class="info-label">Order ID:</span> <span><?php echo e($orderId); ?></span></div>
          <div class="info-row"><span class="info-label">Service:</span> <span><?php echo e((string)($order["service_title"] ?? "—")); ?></span></div>
        </div>

        <div class="revision-request-box">
          <h3>Revision Request</h3>
          <?php if ($reqDateText !== ""): ?>
            <div class="revision-request-date">Requested on <?php echo e($reqDateText); ?></div>
          <?php endif; ?>

          <?php if (trim($descText) !== ""): ?>
            <div class="revision-request-description"><?php echo nl2br(e($descText)); ?></div>
          <?php else: ?>
            <div class="revision-request-description"><?php echo e("No description provided."); ?></div>
          <?php endif; ?>

          <?php if ($revFile !== ""): ?>
            <div style="margin-top:10px;">
              <strong>Client file:</strong>
              <a href="../<?php echo e($revFile); ?>" target="_blank" rel="noopener">Download</a>
            </div>
          <?php endif; ?>
        </div>

        <?php if (!empty($errors["general"])): ?>
          <div class="alert alert-error"><?php echo e((string)$errors["general"]); ?></div>
        <?php endif; ?>

        <div class="revision-response-section">
          <h3>Accept & Upload Revised Work</h3>
          <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="accept" />

            <label>Delivery Message <span class="required">*</span></label>
            <p class="field-help">Explain the changes (50–500 characters)</p>
            <textarea name="delivery_message" rows="4" maxlength="500"><?php echo e($deliveryMessageUI); ?></textarea>
            <?php if (!empty($errors["delivery_message"])): ?>
              <div class="error"><?php echo e((string)$errors["delivery_message"]); ?></div>
            <?php endif; ?>

            <label>Revised Files <span class="required">*</span></label>
            <p class="field-help">Upload 1–5 files (max 50MB each)</p>
            <input type="file" name="delivery_files[]" multiple />
            <?php if (!empty($errors["files"])): ?>
              <div class="error"><?php echo e((string)$errors["files"]); ?></div>
            <?php endif; ?>

            <button type="submit" class="btn btn-success">Accept & Upload</button>
          </form>
        </div>

        <div class="divider-or">OR</div>

        <div class="revision-response-section">
          <h3>Reject Revision Request</h3>
          <form method="post">
            <input type="hidden" name="action" value="reject" />

            <label>Rejection Reason <span class="required">*</span></label>
            <p class="field-help">Explain why it’s out of scope (50–500 characters)</p>
            <textarea name="response" rows="4" maxlength="500"><?php echo e($responseUI); ?></textarea>
            <?php if (!empty($errors["response"])): ?>
              <div class="error"><?php echo e((string)$errors["response"]); ?></div>
            <?php endif; ?>

            <button type="submit" class="btn btn-danger">Reject</button>
          </form>
        </div>

        <div class="buttons-row">
          <a class="btn btn-secondary" href="order_details.php?id=<?php echo e($orderId); ?>">Cancel</a>
        </div>

      </div>
    </main>
  </div>
</div>

<?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</body>
</html>
