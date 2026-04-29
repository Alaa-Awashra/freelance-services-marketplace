<?php


require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/header.php.inc";
startSessionWithTimeout();
requireLogin();

$pdo = getPDO();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }
function isNumericId(string $id): bool { return (bool)preg_match('/^\d+$/', $id); }

function setFlash(string $type, string $msg): void {
  $_SESSION["flash_type"] = $type;
  $_SESSION["flash_msg"]  = $msg;
}

function safeFileName(string $name): string {
  $name = basename($name);
  $name = preg_replace('/[^\w\-. ]+/u', '_', $name);
  $name = trim($name);
  if ($name === "") $name = "file";
  return $name;
}

function detectMime(string $tmpPath): string {
  if (function_exists("finfo_open")) {
    $f = finfo_open(FILEINFO_MIME_TYPE);
    if ($f) {
      $m = finfo_file($f, $tmpPath);
      finfo_close($f);
      if (is_string($m) && $m !== "") return $m;
    }
  }
  return "application/octet-stream";
}

function insertAttachment(PDO $pdo, string $orderId, string $relPath, string $origName, int $size, string $mime, string $fileType): void {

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

    // fallback minimal insert if your table doesn't have file_size/mime_type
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

  $lastEx = null;
  foreach ($tries as $t) {
    try {
      $st = $pdo->prepare($t["sql"]);
      $st->execute($t["params"]);
      return;
    } catch (Exception $ex) {
      $lastEx = $ex;
    }
  }
  if ($lastEx) throw $lastEx;
}

function updateOrderDelivered(PDO $pdo, string $orderId): void {
  // Prefer updating an actual delivery date field if present, but don’t crash if not
  $tries = [
    "UPDATE orders SET status='Delivered', actual_delivery_date = NOW() WHERE order_id = ?",
    "UPDATE orders SET status='Delivered', delivered_at = NOW() WHERE order_id = ?",
    "UPDATE orders SET status='Delivered', delivery_date = NOW() WHERE order_id = ?",
    "UPDATE orders SET status='Delivered' WHERE order_id = ?",
  ];

  $lastEx = null;
  foreach ($tries as $sql) {
    try {
      $st = $pdo->prepare($sql);
      $st->execute([$orderId]);
      return;
    } catch (Exception $ex) {
      $lastEx = $ex;
    }
  }
  if ($lastEx) throw $lastEx;
}

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");

if ($role !== "Freelancer") {
  setFlash("error", "Access denied.");
  header("Location: my_orders.php");
  exit;
}

$orderId = trim((string)($_GET["id"] ?? $_GET["order_id"] ?? ""));
if (!isNumericId($orderId)) {
  header("Location: my_orders.php");
  exit;
}

$st = $pdo->prepare("
  SELECT o.order_id, o.status, o.client_id, s.freelancer_id, s.title AS service_title
  FROM orders o
  JOIN services s ON s.service_id = o.service_id
  WHERE o.order_id = ?
  LIMIT 1
");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order || (string)$order["freelancer_id"] !== $userId) {
  setFlash("error", "Access denied.");
  header("Location: my_orders.php");
  exit;
}

$status = (string)$order["status"];
if ($status !== "In Progress" && $status !== "Revision Requested") {
  setFlash("error", "Upload is only allowed when the order status is In Progress or Revision Requested.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

$errors = [];
$message = "";
$notes = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $message = trim((string)($_POST["delivery_message"] ?? ""));
  $notes   = trim((string)($_POST["notes"] ?? ""));

  $len = mb_strlen($message);
  if ($len < 50 || $len > 500) {
    $errors["delivery_message"] = "Delivery message must be 50–500 characters.";
  }

  $files = $_FILES["files"] ?? null;
  if (!$files || !isset($files["name"]) || !is_array($files["name"])) {
    $errors["files"] = "Please upload at least one file.";
  }

  $validUploads = [];
  if (empty($errors["files"])) {
    $count = 0;

    for ($i = 0; $i < count($files["name"]); $i++) {
      $name = (string)$files["name"][$i];
      $tmp  = (string)$files["tmp_name"][$i];
      $err  = (int)$files["error"][$i];
      $size = (int)$files["size"][$i];

      if ($name === "" && $tmp === "") continue;

      if ($err !== UPLOAD_ERR_OK) {
        $errors["files"] = "One or more files failed to upload.";
        break;
      }

      $count++;
      if ($count > 5) {
        $errors["files"] = "You can upload a maximum of 5 files.";
        break;
      }

      if ($size <= 0) {
        $errors["files"] = "Uploaded file is empty.";
        break;
      }

      if ($size > 50 * 1024 * 1024) {
        $errors["files"] = "Each file must be 50MB or less.";
        break;
      }

      if (!is_uploaded_file($tmp)) {
        $errors["files"] = "Invalid upload.";
        break;
      }

      $validUploads[] = [
        "orig" => $name,
        "tmp"  => $tmp,
        "size" => $size,
      ];
    }

    if ($count === 0) $errors["files"] = "Please upload at least one file.";
  }

  if (empty($errors)) {

    $baseDir = realpath(__DIR__ . "/..");
    $uploadRoot = $baseDir . DIRECTORY_SEPARATOR . "uploads";
    $destDir = $uploadRoot . DIRECTORY_SEPARATOR . "orders" . DIRECTORY_SEPARATOR . $orderId . DIRECTORY_SEPARATOR . "deliverables";

    if (!is_dir($destDir)) {
      if (!mkdir($destDir, 0775, true) && !is_dir($destDir)) {
        $errors["files"] = "Failed to create upload directory.";
      }
    }

    if (empty($errors)) {
      $pdo->beginTransaction();
      try {
        foreach ($validUploads as $u) {
          $orig = (string)$u["orig"];
          $tmp  = (string)$u["tmp"];
          $size = (int)$u["size"];

          $safe = safeFileName($orig);
          $ext  = pathinfo($safe, PATHINFO_EXTENSION);
          $stem = pathinfo($safe, PATHINFO_FILENAME);

          $finalName = $safe;
          $fullPath  = $destDir . DIRECTORY_SEPARATOR . $finalName;

          // prevent overwrite
          $n = 1;
          while (file_exists($fullPath)) {
            $finalName = $stem . "_" . $n . ($ext ? "." . $ext : "");
            $fullPath  = $destDir . DIRECTORY_SEPARATOR . $finalName;
            $n++;
          }

          if (!move_uploaded_file($tmp, $fullPath)) {
            throw new Exception("Failed to move upload.");
          }

          $relPath = "uploads/orders/" . $orderId . "/deliverables/" . $finalName;
          $mime = detectMime($fullPath);

          // UC spec wants file_type = 'deliverable'
          insertAttachment($pdo, $orderId, $relPath, $orig, $size, $mime, "deliverable");
        }


        updateOrderDelivered($pdo, $orderId);

        $pdo->commit();

        setFlash("success", "Delivery uploaded successfully. Order status updated to Delivered.");
        header("Location: order_details.php?id=" . urlencode($orderId));
        exit;

      } catch (Exception $ex) {
        $pdo->rollBack();
        $errors["general"] = "Upload failed. Please try again.";
      }
    }
  }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Upload Delivery</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page uc11-upload-page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_orders.php">My Orders</a> <span>›</span>
          <a href="order_details.php?id=<?php echo e($orderId); ?>">Order <?php echo e($orderId); ?></a> <span>›</span>
          <span>Upload Delivery</span>
        </div>

        <div class="page-header">
          <h1>Upload Delivery</h1>
          <p class="uc11-muted">Order <?php echo e($orderId); ?> — <?php echo e((string)$order["service_title"]); ?></p>
        </div>

        <?php if (!empty($errors["general"])): ?>
          <div class="uc11-alert uc11-alert-danger">
            <div class="uc11-alert-icon">!</div>
            <div class="uc11-alert-text"><?php echo e((string)$errors["general"]); ?></div>
          </div>
        <?php endif; ?>

        <div class="uc11-card">
          <form method="post" enctype="multipart/form-data" class="uc11-upload-form">

            <label for="delivery_message">Delivery message (required, 50–500)</label>
            <textarea id="delivery_message" name="delivery_message" rows="4" required><?php echo e($message); ?></textarea>
            <?php if (!empty($errors["delivery_message"])): ?>
              <div class="uc11-form-error"><?php echo e((string)$errors["delivery_message"]); ?></div>
            <?php endif; ?>

            <label for="files">Delivery files (1–5, max 50MB each)</label>
            <input id="files" type="file" name="files[]" multiple required>
            <?php if (!empty($errors["files"])): ?>
              <div class="uc11-form-error"><?php echo e((string)$errors["files"]); ?></div>
            <?php endif; ?>

            <label for="notes">Notes (optional)</label>
            <textarea id="notes" name="notes" rows="3"><?php echo e($notes); ?></textarea>

            <div class="form-actions">
              <button type="submit" class="btn btn-primary">Upload Delivery</button>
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
