<?php
declare(strict_types=1);

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/Service.php";

startSessionWithTimeout();
requireLogin();
requireClient();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }

if (!function_exists("currentUserId")) {
  function currentUserId(): int {
    $u = currentUser();
    if (is_array($u)) {
      if (isset($u["user_id"]) && is_numeric($u["user_id"])) return (int)$u["user_id"];
      if (isset($u["id"]) && is_numeric($u["id"])) return (int)$u["id"];
    }
    return 0;
  }
}

function cartGet($it, string $key, $default = null) {
  if (is_array($it)) return array_key_exists($key, $it) ? $it[$key] : $default;

  if (is_object($it)) {
    if (isset($it->$key)) return $it->$key;

    $parts = explode("_", $key);
    $method = "get";
    foreach ($parts as $p) { $method .= ucfirst($p); }
    if (method_exists($it, $method)) return $it->$method();
  }

  return $default;
}

function serviceFee(float $price): float { return round($price * 0.05, 2); }

function tableExists(PDO $pdo, string $table): bool {
  $st = $pdo->prepare("SHOW TABLES LIKE ?");
  $st->execute([$table]);
  return (bool)$st->fetchColumn();
}

function tableColumns(PDO $pdo, string $table): array {
  $st = $pdo->prepare("
    SELECT COLUMN_NAME
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
  ");
  $st->execute([$table]);
  $cols = $st->fetchAll(PDO::FETCH_COLUMN);
  if (!is_array($cols)) return [];
  $out = [];
  foreach ($cols as $c) $out[] = strtolower((string)$c);
  return array_values(array_unique($out));
}

function expectedDeliveryDate(int $days): string {
  $dt = new DateTime("today");
  $dt->modify("+" . max(1, $days) . " day");
  return $dt->format("Y-m-d");
}

function orderIdExists(PDO $pdo, string $ordersTable, string $orderId): bool {
  $st = $pdo->prepare("SELECT 1 FROM `{$ordersTable}` WHERE `order_id` = ? LIMIT 1");
  $st->execute([$orderId]);
  return (bool)$st->fetchColumn();
}

function generateOrderId(PDO $pdo, string $ordersTable): string {
  // 10 digits, matches your DB schema (varchar(10))
  for ($i = 0; $i < 30; $i++) {
    $id = (string)random_int(1000000000, 9999999999);
    if (!orderIdExists($pdo, $ordersTable, $id)) return $id;
  }

  // fallback: time-based (still 10 digits) + uniqueness check
  for ($i = 0; $i < 30; $i++) {
    $ms = (string)((int)round(microtime(true) * 1000));
    $id = substr($ms, -10);
    if (strlen($id) < 10) $id = str_pad($id, 10, "0", STR_PAD_LEFT);
    if (!orderIdExists($pdo, $ordersTable, $id)) return $id;
  }

  throw new RuntimeException("Could not generate a unique order id.");
}

// Only allow POST from checkout step 3
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  $_SESSION["flash_error"] = "Invalid request.";
  header("Location: checkout.php");
  exit;
}

$cart = $_SESSION["cart"] ?? [];
if (!is_array($cart) || count($cart) === 0) {
  $_SESSION["flash_error"] = "Your cart is empty.";
  header("Location: cart.php");
  exit;
}

$checkout = $_SESSION["checkout"] ?? null;
if (!is_array($checkout)) {
  $_SESSION["flash_error"] = "Checkout session missing. Please try again.";
  header("Location: checkout.php");
  exit;
}

// Terms: step-3 form posts directly here, so read it here and store it
$termsFromPost = isset($_POST["terms"]) && (string)$_POST["terms"] === "1";
$checkout["terms"] = $termsFromPost;
$_SESSION["checkout"] = $checkout;

if (!$termsFromPost) {
  $_SESSION["flash_error"] = "Please accept the Terms before placing the order.";
  $_SESSION["checkout_step"] = 3;
  header("Location: checkout.php");
  exit;
}

$reqSaved = is_array($checkout["requirements"] ?? null) ? $checkout["requirements"] : [];
$payment  = is_array($checkout["payment"] ?? null) ? $checkout["payment"] : [];
$pmethod  = (string)($payment["method"] ?? "Credit Card");

$pdo = getPDO();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$ordersTable = "orders";
if (!tableExists($pdo, $ordersTable)) {
  $_SESSION["flash_error"] = "Orders table not found.";
  header("Location: checkout.php");
  exit;
}
$oCols = tableColumns($pdo, $ordersTable);

$fileTable = null;
if (tableExists($pdo, "order_files")) $fileTable = "order_files";
elseif (tableExists($pdo, "orders_files")) $fileTable = "orders_files";

$fCols = $fileTable ? tableColumns($pdo, $fileTable) : [];

try {
  $pdo->beginTransaction();

  $successOrders = [];

  foreach ($cart as $it) {
    $serviceId = (string)cartGet($it, "service_id", "");
    if ($serviceId === "" || $serviceId === "0") continue;

    $clientId = (string)currentUserId();
    $freelancerId = (string)cartGet($it, "freelancer_id", "");

    $title = (string)cartGet($it, "title", "");
    $price = (float)cartGet($it, "price", 0);
    $deliveryTime = (int)cartGet($it, "delivery_time", 1);
    $revisions = (int)cartGet($it, "revisions", (int)cartGet($it, "revisions_included", 0));

    $saved = isset($reqSaved[(string)$serviceId]) && is_array($reqSaved[(string)$serviceId])
      ? $reqSaved[(string)$serviceId]
      : ["req" => "", "inst" => "", "deadline" => ""];

    $requirements = trim((string)($saved["req"] ?? ""));
    $notes = trim((string)($saved["inst"] ?? ""));

    // IMPORTANT: order_id is VARCHAR(10) PRIMARY KEY in your DB, so generate it
    $orderId = generateOrderId($pdo, $ordersTable);

    $fields = [];
    $vals = [];
    $params = [];

    $map = [
      "order_id" => $orderId,
      "client_id" => $clientId,
      "freelancer_id" => $freelancerId,
      "service_id" => $serviceId,
      "service_title" => $title,
      "price" => $price,
      "delivery_time" => $deliveryTime,
      "revisions_included" => $revisions,
      "requirements" => $requirements,
      "deliverable_notes" => $notes,
      "status" => "Pending",
      "payment_method" => $pmethod,
      "order_date" => date("Y-m-d H:i:s"),
      "expected_delivery" => expectedDeliveryDate($deliveryTime),
      "completion_date" => null
    ];

    foreach ($map as $col => $val) {
      if (in_array($col, $oCols, true)) {
        $fields[] = $col;
        $vals[] = "?";
        $params[] = $val;
      }
    }

    if (empty($fields)) {
      throw new RuntimeException("Orders table columns do not match expected schema.");
    }

    $sql = "INSERT INTO `{$ordersTable}` (`" . implode("`,`", $fields) . "`) VALUES (" . implode(",", $vals) . ")";
    $st = $pdo->prepare($sql);
    $st->execute($params);

    // Move tmp files (if any) and insert order_files rows
    $tmpFilesAll = $_SESSION["checkout_tmp_files"] ?? [];
    $filesForService = (is_array($tmpFilesAll) && isset($tmpFilesAll[(string)$serviceId]) && is_array($tmpFilesAll[(string)$serviceId]))
      ? $tmpFilesAll[(string)$serviceId]
      : [];

    if ($fileTable && !empty($filesForService)) {
      $finalDir = __DIR__ . "/../uploads/order_files/" . $orderId . "/" . $serviceId;
      if (!is_dir($finalDir)) @mkdir($finalDir, 0775, true);

      foreach ($filesForService as $f) {
        if (!is_array($f)) continue;

        $rel = (string)($f["path"] ?? "");
        $orig = (string)($f["original"] ?? "");
        $size = (int)($f["size"] ?? 0);
        $ext  = (string)($f["ext"] ?? "");
        $uploadedAt = (string)($f["uploaded_at"] ?? date("Y-m-d H:i:s"));

        if ($rel === "") continue;

        $srcAbs = __DIR__ . "/../" . ltrim($rel, "/");
        if (!is_file($srcAbs)) continue;

        $base = basename($srcAbs);
        $dstAbs = $finalDir . "/" . $base;

        $moved = @rename($srcAbs, $dstAbs);
        if (!$moved) {
          if (@copy($srcAbs, $dstAbs)) @unlink($srcAbs);
        }
        if (!is_file($dstAbs)) continue;

        $newRel = "uploads/order_files/" . $orderId . "/" . $serviceId . "/" . $base;

        $fileMap = [
          "order_id" => $orderId,
          "service_id" => $serviceId,
          "file_path" => $newRel,
          "original_name" => $orig,
          "file_size" => $size,
          "file_ext" => $ext,
          "uploaded_at" => $uploadedAt
        ];

        $ff = [];
        $vv = [];
        $pp = [];
        foreach ($fileMap as $col => $val) {
          if (in_array($col, $fCols, true)) {
            $ff[] = $col;
            $vv[] = "?";
            $pp[] = $val;
          }
        }

        if (!empty($ff)) {
          $fsql = "INSERT INTO `{$fileTable}` (`" . implode("`,`", $ff) . "`) VALUES (" . implode(",", $vv) . ")";
          $fst = $pdo->prepare($fsql);
          $fst->execute($pp);
        }
      }
    }

    $freelancerName = (string)cartGet($it, "freelancer_name", "");
    $total = $price + serviceFee($price);

    $successOrders[] = [
      "order_id" => $orderId,
      "service_title" => $title,
      "freelancer_id" => $freelancerId,
      "freelancer_name" => $freelancerName,
      "total" => $total,
      "expected_delivery" => expectedDeliveryDate($deliveryTime)
    ];
  }

  $pdo->commit();

  $_SESSION["order_success_orders"] = $successOrders;

  // clear cart + checkout data
  $_SESSION["cart"] = [];
  unset($_SESSION["checkout"], $_SESSION["checkout_tmp_files"], $_SESSION["checkout_step"], $_SESSION["checkout_errors"]);

  header("Location: order_success.php");
  exit;

} catch (Throwable $ex) {
  if ($pdo->inTransaction()) $pdo->rollBack();
  $_SESSION["flash_error"] = "Failed to place order. " . $ex->getMessage();
  $_SESSION["checkout_step"] = 3;
  header("Location: checkout.php");
  exit;
}
