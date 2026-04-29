<?php


declare(strict_types=1);

require_once __DIR__ . "/../includes/Service.php";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();

function setFlash(string $type, string $msg): void
{
  $type = strtolower(trim($type)) === "success" ? "success" : "error";

  $_SESSION["flash_type"] = $type;
  $_SESSION["flash_msg"]  = $msg;

  // compatibility with pages that read other keys
  $_SESSION["flash_success"] = ($type === "success") ? $msg : null;
  $_SESSION["flash_error"]   = ($type === "error") ? $msg : null;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: cart.php");
  exit;
}

if (!isLoggedIn()) {
  setFlash("error", "Please login as client to view cart");
  header("Location: login.php?next=" . urlencode("cart.php"));
  exit;
}

$user = currentUser() ?? [];
if ((string)($user["role"] ?? "") !== "Client") {
  setFlash("error", "Please login as client to view cart");
  header("Location: login.php?next=" . urlencode("cart.php"));
  exit;
}

$serviceIdRaw = (string)($_POST["service_id"] ?? "");
$serviceIdRaw = trim($serviceIdRaw);

if ($serviceIdRaw === "" || !ctype_digit($serviceIdRaw)) {
  setFlash("error", "Invalid service.");
  header("Location: cart.php");
  exit;
}

$serviceId = (int)$serviceIdRaw;

if (!isset($_SESSION["cart"]) || !is_array($_SESSION["cart"])) {
  $_SESSION["cart"] = [];
}

$newCart = [];
$removed = false;

foreach ($_SESSION["cart"] as $it) {
  if ($it instanceof Service) {
    // compare as string-safe to avoid int/string mismatch issues
    if ((string)$it->getServiceId() === (string)$serviceId) {
      $removed = true;
      continue;
    }
    $newCart[] = $it;
    continue;
  }


  $newCart[] = $it;
}

$_SESSION["cart"] = $newCart;

if ($removed) {
  setFlash("success", "Service removed from cart.");
} else {
  setFlash("error", "Service not found in cart.");
}

header("Location: cart.php");
exit;
