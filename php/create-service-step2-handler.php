<?php
declare(strict_types=1);

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();


if (!function_exists("currentRole")) {
  function currentRole(): string {
    return (string)($_SESSION["user"]["role"] ?? "");
  }
}

if (currentRole() !== "Freelancer") {
  $_SESSION["flash_type"] = "error";
  $_SESSION["flash_msg"]  = "Please login as freelancer to create services.";
  header("Location: login.php");
  exit;
}

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }

$mode = (string)($_POST["mode"] ?? "upload");

$errors = [];


$existing = $_SESSION["create_service_images"] ?? [];
$existingMain = (int)($_SESSION["create_service_main_index"] ?? 0);


if (isset($_POST["remove_index"])) {
  if (empty($existing)) {
    $_SESSION["create_service_errors_step2"] = ["global" => "No images to remove."];
    header("Location: create-service-images.php");
    exit;
  }

  $ri = (int)$_POST["remove_index"];
  if ($ri < 0 || $ri >= count($existing)) {
    $_SESSION["create_service_errors_step2"] = ["global" => "Invalid image selection."];
    header("Location: create-service-images.php");
    exit;
  }

  $rel = (string)$existing[$ri];
  $abs = __DIR__ . "/../" . ltrim($rel, "/");
  if (is_file($abs)) {
    @unlink($abs);
  }

  array_splice($existing, $ri, 1);

  $main = (int)$existingMain;
  if ($main === $ri) {
    $main = 0;
  } elseif ($main > $ri) {
    $main--;
  }

  if (empty($existing)) {
    unset($_SESSION["create_service_images"], $_SESSION["create_service_main_index"]);
  } else {
    $_SESSION["create_service_images"] = $existing;
    $_SESSION["create_service_main_index"] = min(max($main, 0), count($existing) - 1);
  }

  $_SESSION["create_service_flash_step2"] = "Image removed.";
  $_SESSION["create_service_flash_step2_type"] = "success";
  header("Location: create-service-images.php");
  exit;
}


if ($mode === "continue") {
  if (empty($existing)) {
    $errors["global"] = "Please upload at least one image.";
  }

  $mainIndex = isset($_POST["main_index"]) ? (int)$_POST["main_index"] : 0;
  if (!empty($existing) && ($mainIndex < 0 || $mainIndex >= count($existing))) {
    $errors["main_index"] = "Please choose a valid main image.";
  }

  if (!empty($errors)) {
    $_SESSION["create_service_errors_step2"] = $errors;
    header("Location: create-service-images.php");
    exit;
  }

  $_SESSION["create_service_main_index"] = $mainIndex;
  header("Location: create-service-review.php");
  exit;
}

$userId = (int)currentUserId();

$uploadRoot = __DIR__ . "/../uploads/temp_services/" . $userId;
if (!is_dir($uploadRoot)) {
  @mkdir($uploadRoot, 0775, true);
}


$files = [];
$files[] = $_FILES["img1"] ?? null;
$files[] = $_FILES["img2"] ?? null;
$files[] = $_FILES["img3"] ?? null;

$paths = [];
$allowed = ["image/jpeg" => "jpg", "image/png" => "png"];

foreach ($files as $idx => $f) {
  if ($f === null || (int)$f["error"] === UPLOAD_ERR_NO_FILE) {
    if ($idx === 0) {
      $errors["img1"] = "Image 1 is required.";
    }
    continue;
  }

  if ((int)$f["error"] !== UPLOAD_ERR_OK) {
    $errors["global"] = "Upload failed. Please try again.";
    continue;
  }

  $type = (string)($f["type"] ?? "");
  if (!isset($allowed[$type])) {
    $errors["global"] = "Only JPG/JPEG/PNG files are allowed.";
    continue;
  }


  if (isset($f["size"]) && (int)$f["size"] > 5 * 1024 * 1024) {
    $errors["global"] = "Each image must be 5MB or less.";
    continue;
  }

  $ext = $allowed[$type];
  $safeName = "img_" . time() . "_" . $idx . "." . $ext;
  $destAbs = $uploadRoot . "/" . $safeName;

  if (!move_uploaded_file((string)$f["tmp_name"], $destAbs)) {
    $errors["global"] = "Unable to save uploaded files.";
    continue;
  }

  $paths[] = "uploads/temp_services/" . $userId . "/" . $safeName;
}

if (!empty($errors)) {
  $_SESSION["create_service_errors_step2"] = $errors;
  header("Location: create-service-images.php");
  exit;
}

$_SESSION["create_service_images"] = $paths;
$_SESSION["create_service_main_index"] = 0;
$_SESSION["create_service_flash_step2"] = "Images uploaded. Choose a main image and continue.";
$_SESSION["create_service_flash_step2_type"] = "success";
header("Location: create-service-images.php");
exit;
