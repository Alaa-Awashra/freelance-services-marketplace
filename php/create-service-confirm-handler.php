<?php


$INC_DIR = is_dir(__DIR__ . "/includes") ? __DIR__ . "/includes" : __DIR__ . "/../includes";
require_once $INC_DIR . "/db.php.inc";
require_once $INC_DIR . "/auth.php.inc";

startSessionWithTimeout();
requireLogin();

if (($_SESSION["user"]["role"] ?? "") !== "Freelancer") {
  header("Location: dashboard.php?err=access_denied");
  exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: create-service-review.php");
  exit;
}

$step1 = $_SESSION["create_service_step1"] ?? null;
$images = $_SESSION["create_service_images"] ?? [];
$mainIndex = $_SESSION["create_service_main_index"] ?? 0;

if (!$step1) {
  header("Location: create-service.php");
  exit;
}
if (empty($images)) {
  header("Location: create-service-images.php");
  exit;
}

$pdo = getPDO();

function generateServiceId(PDO $pdo) {
  do {
    $id = "";
    for ($i = 0; $i < 10; $i++) $id .= (string)random_int(0, 9);
    $check = $pdo->prepare("SELECT service_id FROM services WHERE service_id = ?");
    $check->execute([$id]);
    $exists = $check->fetch();
  } while ($exists);
  return $id;
}

function ensureDir($dir) {
  if (!is_dir($dir)) @mkdir($dir, 0777, true);
}

try {
  $pdo->beginTransaction();

  $serviceId = generateServiceId($pdo);
  $freelancerId = $_SESSION["user"]["user_id"];

  $destDir = __DIR__ . "/../uploads/services/" . $serviceId;
  ensureDir($destDir);

  $finalPaths = [];
  foreach ($images as $i => $relTemp) {
    $src = __DIR__ . "/../" . ltrim($relTemp, "/");
    $dstFile = "image_" . str_pad((string)($i + 1), 2, "0", STR_PAD_LEFT) . ".jpg";
    $dst = $destDir . "/" . $dstFile;

    if (!file_exists($src)) {
      throw new Exception("Uploaded image is missing.");
    }

    if (!@rename($src, $dst)) {
      if (!@copy($src, $dst)) {
        throw new Exception("Failed to move uploaded images.");
      }
      @unlink($src);
    }

    $finalPaths[] = "uploads/services/" . $serviceId . "/" . $dstFile;
  }

  $mainIndex = (int)$mainIndex;
  if ($mainIndex < 0 || $mainIndex >= count($finalPaths)) $mainIndex = 0;

  $mainPath = $finalPaths[$mainIndex] ?? $finalPaths[0];
  $img2 = $finalPaths[1] ?? null;
  $img3 = $finalPaths[2] ?? null;

  $stmt = $pdo->prepare("
    INSERT INTO services
      (service_id, freelancer_id, title, category, subcategory, description, price,
       delivery_time, revisions_included, image_1, image_2, image_3,
       status, featured_status, created_date)
    VALUES
      (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', 'No', NOW())
  ");

  $stmt->execute([
    $serviceId,
    $freelancerId,
    $step1["title"],
    $step1["category"],
    $step1["subcategory"],
    $step1["description"],
    $step1["price"],
    $step1["delivery_time"],
    $step1["revisions"],
    $mainPath,
    $img2,
    $img3
  ]);

  $pdo->commit();

  unset($_SESSION["create_service_step1"]);
  unset($_SESSION["create_service_images"]);
  unset($_SESSION["create_service_main_index"]);
  unset($_SESSION["create_service_errors_step1"]);
  unset($_SESSION["create_service_errors_step2"]);
  unset($_SESSION["create_service_errors_confirm"]);

  $_SESSION["flash_type"] = "success";
  $_SESSION["flash_msg"]  = "Service created successfully! Service ID: " . $serviceId;

  header("Location: my_services.php");
  exit;


} catch (Throwable $e) {
  if ($pdo->inTransaction()) $pdo->rollBack();

  $_SESSION["create_service_errors_confirm"] = [
    "global" => "Failed to create service: " . $e->getMessage()
  ];

  header("Location: create-service-review.php");
  exit;
}
