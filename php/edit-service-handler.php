<?php

require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/db.php.inc";

startSessionWithTimeout();
requireLogin();
requireFreelancer();

$pdo = getPDO();
$userId = (int)($_SESSION["user"]["user_id"] ?? 0);

function backToEdit(string $serviceId, array $errors, array $old): void {
  $_SESSION["edit_service_errors"] = $errors;
  $_SESSION["edit_service_old"] = $old;
  header("Location: edit-service.php?id=" . urlencode($serviceId));
  exit;
}

function backToList(string $type, string $msg): void {
  $_SESSION["flash_type"] = (strtolower($type) === "error") ? "error" : "success";
  $_SESSION["flash_msg"]  = $msg;
  header("Location: my_services.php");
  exit;
}

function str_len_chars(string $s): int {
  if (function_exists("iconv_strlen")) {
    $n = iconv_strlen($s, "UTF-8");
    if ($n !== false) return (int)$n;
  }
  $ok = preg_match_all('/./us', $s, $m);
  if ($ok === false) return strlen($s);
  return (int)$ok;
}

function absUploadPathFromDb(string $dbPath): string {
  $p = trim($dbPath);
  $p = ltrim($p, "/");
  $root = dirname(__DIR__); // project root (parent of /php)
  return rtrim($root, "/\\") . "/" . $p;
}

function deleteIfExists(string $dbPath): void {
  $p = trim($dbPath);
  if ($p === "") return;
  $abs = absUploadPathFromDb($p);
  if (is_file($abs)) {
    @unlink($abs);
  }
}

function isValidImageUpload(array $f, array &$errors, string $label): bool {
  if (!isset($f["error"]) || $f["error"] === UPLOAD_ERR_NO_FILE) return false;

  if ($f["error"] !== UPLOAD_ERR_OK) {
    $errors[] = "$label upload failed.";
    return false;
  }

  $max = 5 * 1024 * 1024;
  if (($f["size"] ?? 0) > $max) {
    $errors[] = "$label must be 5MB or less.";
    return false;
  }

  $name = (string)($f["name"] ?? "");
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  $ok = in_array($ext, ["jpg", "jpeg", "png"], true);
  if (!$ok) {
    $errors[] = "$label must be JPG, JPEG, or PNG.";
    return false;
  }

  return true;
}

function moveImage(array $f, string $targetDirAbs, string $targetBaseName, array &$errors): string {
  $name = (string)($f["name"] ?? "");
  $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
  if (!in_array($ext, ["jpg","jpeg","png"], true)) {
    $errors[] = "Invalid image type.";
    return "";
  }

  if (!is_dir($targetDirAbs)) {
    @mkdir($targetDirAbs, 0777, true);
  }

  $fileName = $targetBaseName . "." . $ext;
  $destAbs = rtrim($targetDirAbs, "/\\") . "/" . $fileName;

  if (!move_uploaded_file($f["tmp_name"], $destAbs)) {
    $errors[] = "Failed to save uploaded image.";
    return "";
  }

  // return DB path (relative)
  $root = dirname(__DIR__);
  $relative = str_replace("\\", "/", str_replace($root, "", $destAbs));
  return ltrim($relative, "/");
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  backToList("error", "Invalid request.");
}

$serviceId = trim($_POST["service_id"] ?? "");
if (!preg_match('/^\d{10}$/', $serviceId)) {
  backToList("error", "Invalid service ID.");
}

$stmt = $pdo->prepare("SELECT * FROM services WHERE service_id = ? AND freelancer_id = ?");
$stmt->execute([$serviceId, $userId]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
  backToList("error", "Service not found.");
}

$title = trim($_POST["title"] ?? "");
$category = trim($_POST["category"] ?? "");
$subcategory = trim($_POST["subcategory"] ?? "");
$description = trim($_POST["description"] ?? "");
$price = trim($_POST["price"] ?? "");
$delivery = trim($_POST["delivery_time"] ?? "");
$revisions = trim($_POST["revisions_included"] ?? "");
$status = trim($_POST["status"] ?? "Active");

/**
 * Robust featured parsing:
 * - checkbox commonly sends: "Yes" (if value is set), or "on"/"1" in other forms
 * - select sends: "Yes"/"No"
 */
$rawFeatured = strtolower(trim((string)($_POST["featured_status"] ?? "")));
$attemptFeatured = in_array($rawFeatured, ["yes", "on", "1", "true"], true);
$featuredStatus  = $attemptFeatured ? "Yes" : "No";

/**
 * Your edit form sends main_choice as: img1/img2/img3
 * So the handler must match that.
 */
$mainChoice = trim($_POST["main_choice"] ?? "img1");

$remove2 = isset($_POST["remove2"]) && $_POST["remove2"] === "1";
$remove3 = isset($_POST["remove3"]) && $_POST["remove3"] === "1";

$old = [
  "title" => $title,
  "category" => $category,
  "subcategory" => $subcategory,
  "description" => $description,
  "price" => $price,
  "delivery_time" => $delivery,
  "revisions_included" => $revisions,
  "status" => $status,
  "featured_status" => $featuredStatus,
  "main_choice" => $mainChoice
];

$errors = [];

/* basic validation (aligned with Create Service rules) */
if ($title === "" || str_len_chars($title) > 100) $errors[] = "Title is required (max 100).";
if ($category === "") $errors[] = "Category is required.";
if ($subcategory === "") $errors[] = "Subcategory is required.";
if ($description === "" || str_len_chars($description) > 1000) $errors[] = "Description is required (max 1000).";

if (!is_numeric($price) || (float)$price < 1) $errors[] = "Price must be at least 1.";
if (!ctype_digit((string)$delivery) || (int)$delivery < 1 || (int)$delivery > 365) $errors[] = "Delivery time must be 1–365 days.";
if (!ctype_digit((string)$revisions) || (int)$revisions < 0 || (int)$revisions > 99) $errors[] = "Revisions must be 0–99.";

if ($status !== "Active" && $status !== "Inactive") $errors[] = "Invalid status.";

/* If user tried to feature while setting status to Inactive -> show error */
if ($status === "Inactive" && $attemptFeatured) {
  $errors[] = "Only active services can be featured.";
}

/* Rule: inactive cannot be featured (always enforce) */
if ($status === "Inactive") {
  $featuredStatus = "No";
  $old["featured_status"] = "No";
}

/* featured limit (only relevant if still Yes) */
if ($featuredStatus === "Yes") {
  $q = $pdo->prepare("
    SELECT COUNT(*) AS c
    FROM services
    WHERE freelancer_id = ?
      AND status = 'Active'
      AND featured_status = 'Yes'
      AND service_id <> ?
  ");
  $q->execute([$userId, $serviceId]);
  $cnt = (int)($q->fetchColumn() ?? 0);
  if ($cnt >= 3) {
    $errors[] = "You can only have 3 featured services.";
  }
}

$dbImg1 = (string)($service["image_1"] ?? "");
$dbImg2 = (string)($service["image_2"] ?? "");
$dbImg3 = (string)($service["image_3"] ?? "");

if ($remove2 && $dbImg2 !== "") { deleteIfExists($dbImg2); $dbImg2 = ""; }
if ($remove3 && $dbImg3 !== "") { deleteIfExists($dbImg3); $dbImg3 = ""; }

$dirAbs = dirname(__DIR__) . "/uploads/services/" . $serviceId;

/* File input names in your form are: img1/img2/img3 */
if (isValidImageUpload($_FILES["img1"] ?? [], $errors, "Image 1")) {
  if ($dbImg1 !== "") deleteIfExists($dbImg1);
  $new = moveImage($_FILES["img1"], $dirAbs, "image_01", $errors);
  if ($new !== "") $dbImg1 = $new;
}
if (isValidImageUpload($_FILES["img2"] ?? [], $errors, "Image 2")) {
  if ($dbImg2 !== "") deleteIfExists($dbImg2);
  $new = moveImage($_FILES["img2"], $dirAbs, "image_02", $errors);
  if ($new !== "") $dbImg2 = $new;
}
if (isValidImageUpload($_FILES["img3"] ?? [], $errors, "Image 3")) {
  if ($dbImg3 !== "") deleteIfExists($dbImg3);
  $new = moveImage($_FILES["img3"], $dirAbs, "image_03", $errors);
  if ($new !== "") $dbImg3 = $new;
}

/* at least one image */
$remaining = 0;
if (trim($dbImg1) !== "") $remaining++;
if (trim($dbImg2) !== "") $remaining++;
if (trim($dbImg3) !== "") $remaining++;
if ($remaining < 1) {
  $errors[] = "At least one image is required.";
}

/* main choice validation (img1/img2/img3) */
if (!in_array($mainChoice, ["img1","img2","img3"], true)) $mainChoice = "img1";

if ($mainChoice === "img2" && trim($dbImg2) === "") $errors[] = "Main image cannot be empty.";
if ($mainChoice === "img3" && trim($dbImg3) === "") $errors[] = "Main image cannot be empty.";

if (!empty($errors)) {
  backToEdit($serviceId, $errors, $old);
}

/* swap chosen main into image_1 */
if ($mainChoice === "img2") {
  $tmp = $dbImg1; $dbImg1 = $dbImg2; $dbImg2 = $tmp;
}
if ($mainChoice === "img3") {
  $tmp = $dbImg1; $dbImg1 = $dbImg3; $dbImg3 = $tmp;
}

$upd = $pdo->prepare("
  UPDATE services
  SET
    title = ?,
    category = ?,
    subcategory = ?,
    description = ?,
    price = ?,
    delivery_time = ?,
    revisions_included = ?,
    status = ?,
    featured_status = ?,
    image_1 = ?,
    image_2 = ?,
    image_3 = ?
  WHERE service_id = ? AND freelancer_id = ?
");

$ok = $upd->execute([
  $title,
  $category,
  $subcategory,
  $description,
  (float)$price,
  (int)$delivery,
  (int)$revisions,
  $status,
  $featuredStatus,
  $dbImg1,
  $dbImg2,
  $dbImg3,
  $serviceId,
  $userId
]);

if (!$ok) {
  backToEdit($serviceId, ["Update failed."], $old);
}

backToList("success", "Service updated successfully.");
