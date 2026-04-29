<?php


require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$pdo = getPDO();

function setFlash(string $type, string $msg): void {
  $_SESSION["flash_type"] = $type;
  $_SESSION["flash_msg"]  = $msg;
}

function isNumericId(string $id): bool {
  return (bool)preg_match('/^\d+$/', $id);
}

function baseProjectRoot(): string {
  // /php is one level under project root
  $root = realpath(__DIR__ . "/..");
  return $root ?: (__DIR__ . "/..");
}

function safeDownloadName(string $name): string {
  $name = trim($name);
  if ($name === "") return "download";
  // Remove bad characters
  $name = preg_replace('/[^\w\-. ]+/u', '_', $name);
  $name = trim($name);
  if ($name === "") return "download";
  return $name;
}

function findFileRow(PDO $pdo, string $fileId): ?array {
  // Try UC spec table first
  $tries = [
    [
      "sql" => "
        SELECT
          fa.id AS file_id,
          fa.order_id,
          fa.file_path,
          fa.original_filename,
          fa.file_size,
          fa.mime_type,
          fa.file_type
        FROM file_attachments fa
        WHERE fa.id = ?
        LIMIT 1
      "
    ],

    [
      "sql" => "
        SELECT
          of.id AS file_id,
          of.order_id,
          of.file_path,
          of.original_filename,
          of.file_size,
          of.mime_type,
          of.file_type
        FROM order_files of
        WHERE of.id = ?
        LIMIT 1
      "
    ],
  ];

  foreach ($tries as $t) {
    try {
      $st = $pdo->prepare($t["sql"]);
      $st->execute([$fileId]);
      $row = $st->fetch(PDO::FETCH_ASSOC);
      if ($row) return $row;
    } catch (Exception $ex) {
      // ignore and try next
    }
  }
  return null;
}

function canAccessOrderFile(PDO $pdo, string $orderId, string $userId, string $role): bool {
  // Must be client owner OR assigned freelancer
  $st = $pdo->prepare("
    SELECT
      o.order_id,
      o.client_id,
      s.freelancer_id
    FROM orders o
    JOIN services s ON s.service_id = o.service_id
    WHERE o.order_id = ?
    LIMIT 1
  ");
  $st->execute([$orderId]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  if (!$row) return false;

  $clientId = (string)$row["client_id"];
  $freelancerId = (string)$row["freelancer_id"];

  if ($role === "Client" && $clientId === $userId) return true;
  if ($role === "Freelancer" && $freelancerId === $userId) return true;

  return false;
}

$user = currentUser();
$userId = (string)($user["user_id"] ?? "");
$role   = (string)($user["role"] ?? "");

// Accept either ?id= or ?file_id=
$fileId = trim((string)($_GET["id"] ?? $_GET["file_id"] ?? ""));
if (!isNumericId($fileId)) {
  setFlash("error", "Invalid file.");
  header("Location: my_orders.php");
  exit;
}

$fileRow = findFileRow($pdo, $fileId);
if (!$fileRow) {
  setFlash("error", "File not found.");
  header("Location: my_orders.php");
  exit;
}

$orderId = (string)($fileRow["order_id"] ?? "");
if ($orderId === "" || !isNumericId($orderId)) {
  setFlash("error", "Invalid order reference.");
  header("Location: my_orders.php");
  exit;
}

if (!canAccessOrderFile($pdo, $orderId, $userId, $role)) {

  http_response_code(403);
  echo "Access denied.";
  exit;
}

$relPath = (string)($fileRow["file_path"] ?? "");
if ($relPath === "") {
  setFlash("error", "File path missing.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

// Build absolute path safely (must be inside /uploads)
$root = baseProjectRoot();
$uploadsRoot = realpath($root . "/uploads");
if ($uploadsRoot === false) {
  setFlash("error", "Uploads folder not found.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

// Normalize relative path
$relPath = str_replace("\\", "/", $relPath);
$relPath = ltrim($relPath, "/");

// If DB stores "uploads/....", remove leading "uploads/"
if (strpos($relPath, "uploads/") === 0) {
  $relInside = substr($relPath, strlen("uploads/"));
} else {
  $relInside = $relPath;
}

$absPath = realpath($uploadsRoot . "/" . $relInside);
if ($absPath === false || !file_exists($absPath) || !is_file($absPath)) {
  setFlash("error", "File not found on server.");
  header("Location: order_details.php?id=" . urlencode($orderId));
  exit;
}

// Ensure the resolved path stays within uploadsRoot
if (strpos($absPath, $uploadsRoot) !== 0) {
  http_response_code(403);
  echo "Access denied.";
  exit;
}

$origName = (string)($fileRow["original_filename"] ?? "");
if ($origName === "") $origName = basename($absPath);

$downloadName = safeDownloadName($origName);
$mime = (string)($fileRow["mime_type"] ?? "");
if ($mime === "") $mime = "application/octet-stream";


$size = filesize($absPath);
if ($size === false) $size = 0;

// Output download headers
header("Content-Description: File Transfer");
header("Content-Type: " . $mime);
header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"');
header("Content-Length: " . (string)$size);
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Clean buffers if any
while (ob_get_level()) { ob_end_clean(); }

readfile($absPath);
exit;
