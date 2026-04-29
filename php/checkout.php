<?php
declare(strict_types=1);

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/Service.php";

startSessionWithTimeout();
requireLogin();
requireClient();

$flashMsg = (string)($_SESSION["flash_msg"] ?? "");
unset($_SESSION["flash_msg"]);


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

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }
function money(float $v): string { return "$" . number_format($v, 2); }

/**
 * UTF-8 length WITHOUT mbstring (cPanel-safe).
 * Uses iconv_strlen if available, else regex fallback.
 */
function str_len_utf8(string $s): int {
  if (function_exists("iconv_strlen")) {
    $n = iconv_strlen($s, "UTF-8");
    if ($n !== false) return (int)$n;
  }
  $ok = preg_match_all('/./us', $s, $m);
  if ($ok !== false) return (int)$ok;
  return strlen($s);
}

function cartGet($it, string $key, $default = null) {
  if (is_array($it)) return array_key_exists($key, $it) ? $it[$key] : $default;

  if (is_object($it)) {
    if (isset($it->$key)) return $it->$key;

    $parts = explode("_", $key);
    $method = "get";
    foreach ($parts as $p) {
      $method .= ucfirst($p);
    }
    if (method_exists($it, $method)) return $it->$method();
  }

  return $default;
}

$cart = $_SESSION["cart"] ?? [];
if (!is_array($cart) || count($cart) === 0) {
  $_SESSION["flash_error"] = "Your cart is empty.";
  header("Location: cart.php");
  exit;
}

// (optional) show any flash from place-order.php / earlier steps
$flashError = (string)($_SESSION["flash_error"] ?? "");
$flashSuccess = (string)($_SESSION["flash_success"] ?? "");
unset($_SESSION["flash_error"], $_SESSION["flash_success"]);

// step handling
$step = (int)($_SESSION["checkout_step"] ?? 1);
$errors = $_SESSION["checkout_errors"] ?? [];
unset($_SESSION["checkout_errors"]);

$checkout = $_SESSION["checkout"] ?? [
  "requirements" => [],
  "payment" => [],
  "terms" => false
];

// helpers for fee
function serviceFee(float $price): float { return round($price * 0.05, 2); }
function expectedDeliveryDate(int $days): string {
  $dt = new DateTime("today");
  $dt->modify("+" . max(1, $days) . " day");
  return $dt->format("Y-m-d");
}

// calculate totals
$subtotal = 0.0;
$totalFee = 0.0;

foreach ($cart as $it) {
  $p = (float)cartGet($it, "price", 0);
  $subtotal += $p;
  $totalFee += serviceFee($p);
}
$grandTotal = $subtotal + $totalFee;

// server-side step actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $action = (string)($_POST["action"] ?? "");

  if ($action === "to_step2") {
    $step1Errors = [];
    $reqData = $checkout["requirements"] ?? [];
    $tmpFiles = $_SESSION["checkout_tmp_files"] ?? [];

    foreach ($cart as $it) {
      $sid = (string)cartGet($it, "service_id", "");
      $deliveryDays = (int)cartGet($it, "delivery_time", 1);

      $req = trim((string)($_POST["req"][$sid] ?? ""));
      $inst = trim((string)($_POST["inst"][$sid] ?? ""));
      $deadline = trim((string)($_POST["deadline"][$sid] ?? ""));

      $reqLen = str_len_utf8($req);
      if ($reqLen < 50 || $reqLen > 1000) {
        $step1Errors[$sid]["req"] = "Service requirements must be 50–1000 characters.";
      }

      if ($inst !== "" && str_len_utf8($inst) > 500) {
        $step1Errors[$sid]["inst"] = "Special instructions must be 0–500 characters.";
      }

      if ($deadline !== "") {
        $min = new DateTime("today");
        $min->modify("+" . max(1, $deliveryDays) . " day");

        $d = DateTime::createFromFormat("Y-m-d", $deadline);
        if (!$d) {
          $step1Errors[$sid]["deadline"] = "Preferred deadline must be a valid date.";
        } else {
          $d->setTime(0, 0, 0);
          if ($d < $min) {
            $step1Errors[$sid]["deadline"] = "Preferred deadline must be at least the service delivery time from today.";
          }
        }
      }

      $reqData[$sid] = [
        "req" => $req,
        "inst" => $inst,
        "deadline" => $deadline
      ];

      // uploads stay as you already have them (no mb usage)
      if (isset($_FILES["files"]["name"][$sid]) && is_array($_FILES["files"]["name"][$sid])) {
        $names = $_FILES["files"]["name"][$sid];
        $tmpNames = $_FILES["files"]["tmp_name"][$sid];
        $sizes = $_FILES["files"]["size"][$sid];
        $errs = $_FILES["files"]["error"][$sid];

        $countUploads = 0;
        for ($i = 0; $i < count($names); $i++) {
          if ((int)$errs[$i] === UPLOAD_ERR_NO_FILE) continue;
          $countUploads++;
        }

        if ($countUploads > 3) {
          $step1Errors[$sid]["files"] = "You can upload a maximum of 3 files per service.";
        } else {
          $allowedExt = ["pdf","doc","docx","txt","zip","jpg","jpeg","png"];
          $tmpDir = __DIR__ . "/../uploads/tmp_checkout/" . currentUserId() . "/" . $sid;
          if (!is_dir($tmpDir)) @mkdir($tmpDir, 0775, true);

          if (!isset($tmpFiles[$sid]) || !is_array($tmpFiles[$sid])) $tmpFiles[$sid] = [];

          for ($i = 0; $i < count($names); $i++) {
            if ((int)$errs[$i] === UPLOAD_ERR_NO_FILE) continue;

            if ((int)$errs[$i] !== UPLOAD_ERR_OK) {
              $step1Errors[$sid]["files"] = "File upload failed. Please try again.";
              continue;
            }

            $orig = (string)$names[$i];
            $size = (int)$sizes[$i];
            if ($size > 10 * 1024 * 1024) {
              $step1Errors[$sid]["files"] = "Each file must be 10MB or less.";
              continue;
            }

            $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
              $step1Errors[$sid]["files"] = "Allowed file types: PDF, DOC, DOCX, TXT, ZIP, JPG, PNG.";
              continue;
            }

            $safe = "req_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $ext;
            $dest = $tmpDir . "/" . $safe;

            if (!move_uploaded_file((string)$tmpNames[$i], $dest)) {
              $step1Errors[$sid]["files"] = "Unable to save uploaded files.";
              continue;
            }

            $tmpFiles[$sid][] = [
              "path" => "uploads/tmp_checkout/" . currentUserId() . "/" . $sid . "/" . $safe,
              "original" => $orig,
              "size" => $size,
              "ext" => $ext,
              "uploaded_at" => date("Y-m-d H:i:s")
            ];
          }
        }
      }
    }

    $checkout["requirements"] = $reqData;
    $_SESSION["checkout"] = $checkout;
    $_SESSION["checkout_tmp_files"] = $tmpFiles;

    if (!empty($step1Errors)) {
      $_SESSION["checkout_errors"] = ["step1" => $step1Errors];
      $_SESSION["checkout_step"] = 1;
      header("Location: checkout.php");
      exit;
    }

    $_SESSION["checkout_step"] = 2;
    header("Location: checkout.php");
    exit;
  }

  if ($action === "to_step3") {
    $payErrors = [];

    $method = (string)($_POST["payment_method"] ?? "Credit Card");
    if ($method === "") $method = "Credit Card";

    $billing = [
      "addr1" => trim((string)($_POST["addr1"] ?? "")),
      "addr2" => trim((string)($_POST["addr2"] ?? "")),
      "city"  => trim((string)($_POST["city"] ?? "")),
      "state" => trim((string)($_POST["state"] ?? "")),
      "postal"=> trim((string)($_POST["postal"] ?? "")),
      "country"=> trim((string)($_POST["country"] ?? ""))
    ];

    foreach (["addr1","city","state","postal","country"] as $k) {
      if ($billing[$k] === "") $payErrors[$k] = "Billing address field is required.";
    }

    $cc = [
      "number" => preg_replace("/\s+/", "", (string)($_POST["card_number"] ?? "")),
      "name"   => trim((string)($_POST["card_name"] ?? "")),
      "exp"    => trim((string)($_POST["card_exp"] ?? "")),
      "cvv"    => trim((string)($_POST["card_cvv"] ?? "")),
    ];

    if ($method === "Credit Card") {
      if (!preg_match("/^\d{16}$/", $cc["number"])) $payErrors["card_number"] = "Card number must be 16 digits.";
      if (!preg_match("/^[A-Za-z ]{2,100}$/", $cc["name"])) $payErrors["card_name"] = "Cardholder name must be 2–100 letters.";
      if (!preg_match("/^(0[1-9]|1[0-2])\/\d{2}$/", $cc["exp"])) $payErrors["card_exp"] = "Expiration must be MM/YY.";
      if (!preg_match("/^\d{3}$/", $cc["cvv"])) $payErrors["card_cvv"] = "CVV must be 3 digits.";

      if (preg_match("/^(0[1-9]|1[0-2])\/(\d{2})$/", $cc["exp"], $m)) {
        $mm = (int)$m[1];
        $yy = 2000 + (int)$m[2];
        $end = DateTime::createFromFormat("Y-n-j", $yy . "-" . $mm . "-1");
        if ($end) {
          $end->modify("last day of this month")->setTime(23,59,59);
          if ($end < new DateTime()) $payErrors["card_exp"] = "Expiration date must be in the future.";
        }
      }
    }

    $masked = "";
    if ($method === "Credit Card" && $cc["number"] !== "" && strlen($cc["number"]) === 16) {
      $masked = "**** **** **** " . substr($cc["number"], 12);
    }

    $checkout["payment"] = [
      "method" => $method,
      "billing" => $billing,
      "masked_card" => $masked
    ];
    $_SESSION["checkout"] = $checkout;

    if (!empty($payErrors)) {
      $_SESSION["checkout_errors"] = ["step2" => $payErrors];
      $_SESSION["checkout_step"] = 2;
      header("Location: checkout.php");
      exit;
    }

    $_SESSION["checkout_step"] = 3;
    header("Location: checkout.php");
    exit;
  }

  if ($action === "edit_cart") { header("Location: cart.php"); exit; }
  if ($action === "edit_payment") { $_SESSION["checkout_step"] = 2; header("Location: checkout.php"); exit; }
  if ($action === "edit_requirements") { $_SESSION["checkout_step"] = 1; header("Location: checkout.php"); exit; }

  if ($action === "toggle_terms") {
    $checkout["terms"] = isset($_POST["terms"]) && $_POST["terms"] === "1";
    $_SESSION["checkout"] = $checkout;
    $_SESSION["checkout_step"] = 3;
    header("Location: checkout.php");
    exit;
  }
}

$stepErrors1 = $errors["step1"] ?? [];
$stepErrors2 = $errors["step2"] ?? [];

$reqSaved = $checkout["requirements"] ?? [];
$tmpFiles = $_SESSION["checkout_tmp_files"] ?? [];

$payment = $checkout["payment"] ?? ["method"=>"Credit Card","billing"=>[],"masked_card"=>""];
$termsChecked = (bool)($checkout["terms"] ?? false);

$pm = (string)($payment["method"] ?? "Credit Card");
$bill = $payment["billing"] ?? [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Checkout</title>
  <link rel="stylesheet" href="../css/style.css"/>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page">

        <!-- Breadcrumb -->
        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="cart.php">Cart</a> <span>›</span>
          <span>Checkout</span>
        </div>

        <!-- Flash (success/error/info) -->
        <?php if (!empty($flashMsg)): ?>
          <?php
          // expects $flashType like: success | error | info
          $ft = trim((string)($flashType ?? ""));
          if ($ft === "") $ft = "info";
          ?>
          <div class="alert <?php echo e($ft); ?>">
            <?php echo e((string)$flashMsg); ?>
          </div>
        <?php endif; ?>

        <!-- PROGRESS -->
        <div class="checkout-progress uc4-progress" aria-label="Checkout progress">
          <div class="checkout-step uc4-step"
               data-state="<?php echo $step > 1 ? "completed" : ($step === 1 ? "current" : "pending"); ?>"
               data-step="1"
               data-connector="<?php echo $step > 1 ? "green" : "gray"; ?>">
            <?php if ($step > 1): ?>
              <form method="post" class="inline">
                <button type="submit" class="step-link uc4-step-link" name="action" value="edit_requirements">
                  <span class="step-icon uc4-icon" data-step="1"></span>
                  <span class="step-label uc4-label">Service Requirements</span>
                </button>
              </form>
            <?php else: ?>
              <span class="step-icon uc4-icon" data-step="1"></span>
              <span class="step-label uc4-label">Service Requirements</span>
            <?php endif; ?>
          </div>

          <div class="checkout-step uc4-step"
               data-state="<?php echo $step > 2 ? "completed" : ($step === 2 ? "current" : "pending"); ?>"
               data-step="2"
               data-connector="<?php echo $step > 2 ? "green" : "gray"; ?>">
            <?php if ($step > 2): ?>
              <form method="post" class="inline">
                <button type="submit" class="step-link uc4-step-link" name="action" value="edit_payment">
                  <span class="step-icon uc4-icon" data-step="2"></span>
                  <span class="step-label uc4-label">Payment Information</span>
                </button>
              </form>
            <?php else: ?>
              <span class="step-icon uc4-icon" data-step="2"></span>
              <span class="step-label uc4-label">Payment Information</span>
            <?php endif; ?>
          </div>

          <div class="checkout-step uc4-step"
               data-state="<?php echo $step === 3 ? "current" : "pending"; ?>"
               data-step="3">
            <span class="step-icon uc4-icon" data-step="3"></span>
            <span class="step-label uc4-label">Review and Confirmation</span>
          </div>
        </div>

        <!-- STEP 1 -->
        <?php if ($step === 1): ?>
          <div class="checkout-card uc4-card">
            <div class="checkout-card-head uc4-card-head">
              <h2>Step 1: Service Requirements</h2>
            </div>

            <div class="checkout-card-body uc4-card-body">
              <form method="post" enctype="multipart/form-data" class="uc4-form">
                <?php foreach ($cart as $it): ?>
                  <?php
                  $sid = (string)cartGet($it, "service_id", "");
                  $deliveryDays = (int)cartGet($it, "delivery_time", 1);
                  $saved = $reqSaved[$sid] ?? ["req"=>"","inst"=>"","deadline"=>""];
                  $errs = $stepErrors1[$sid] ?? [];
                  $minDate = (new DateTime("today"))->modify("+" . max(1, $deliveryDays) . " day")->format("Y-m-d");
                  $filesForService = $tmpFiles[$sid] ?? [];
                  ?>

                  <div class="uc4-card" style="margin: 0 0 14px;">
                    <div class="uc4-card-head">
                      <h2 style="font-size: 16px; margin: 0;">
                        <?php echo e((string)cartGet($it, "title", "")); ?>
                      </h2>
                      <div class="service-req-sub" style="margin-top: 6px;">
                        by <a class="link" href="profile.php?id=<?php echo (int)cartGet($it, "freelancer_id", 0); ?>"><?php echo e((string)cartGet($it, "freelancer_name", "")); ?></a>
                        <span class="muted">•</span>
                        <span class="muted"><?php echo money((float)cartGet($it, "price", 0)); ?></span>
                        <span class="muted">•</span>
                        <span class="muted">Delivery: <?php echo (int)$deliveryDays; ?> days</span>
                      </div>
                    </div>

                    <div class="uc4-card-body">
                      <div class="uc4-grid">
                        <div class="uc4-field uc4-span">
                          <label>Service Requirements (Required)</label>
                          <textarea name="req[<?php echo e($sid); ?>]" minlength="50" maxlength="1000" required><?php echo e((string)$saved["req"]); ?></textarea>
                          <?php if (isset($errs["req"])): ?><div class="field-error"><?php echo e($errs["req"]); ?></div><?php endif; ?>
                        </div>

                        <div class="uc4-field uc4-span">
                          <label>Special Instructions (Optional)</label>
                          <textarea name="inst[<?php echo e($sid); ?>]" maxlength="500"><?php echo e((string)$saved["inst"]); ?></textarea>
                          <?php if (isset($errs["inst"])): ?><div class="field-error"><?php echo e($errs["inst"]); ?></div><?php endif; ?>
                        </div>

                        <div class="uc4-field">
                          <label>Preferred Deadline (Optional)</label>
                          <input type="date" name="deadline[<?php echo e($sid); ?>]" min="<?php echo e($minDate); ?>" value="<?php echo e((string)$saved["deadline"]); ?>">
                          <div class="hint">Minimum: <?php echo e($minDate); ?></div>
                          <?php if (isset($errs["deadline"])): ?><div class="field-error"><?php echo e($errs["deadline"]); ?></div><?php endif; ?>
                        </div>

                        <div class="uc4-field">
                          <label>Requirement Files (Optional, max 3)</label>

                          <div class="uc4-upload">
                            <div class="uc4-upload-title">Upload Files</div>
                            <div class="uc4-upload-hint">Max 10MB each • PDF, DOC, DOCX, TXT, ZIP, JPG, PNG</div>
                            <input type="file" name="files[<?php echo e($sid); ?>][]" multiple>
                          </div>

                          <?php if (isset($errs["files"])): ?><div class="field-error"><?php echo e($errs["files"]); ?></div><?php endif; ?>

                          <!-- File Display Styling Hooks -->
                          <?php if (!empty($filesForService)): ?>
                            <div class="uc-files">
                              <?php foreach ($filesForService as $f): ?>
                                <?php
                                $orig = (string)($f["original"] ?? "");
                                $ext  = strtolower((string)($f["ext"] ?? ""));
                                $sizeBytes = (int)($f["size"] ?? 0);
                                $sizeKB = $sizeBytes > 0 ? ($sizeBytes / 1024) : 0;
                                $sizeText = ($sizeKB >= 1024)
                                  ? number_format($sizeKB / 1024, 1) . " MB"
                                  : number_format($sizeKB, 1) . " KB";
                                $uploadedAt = (string)($f["uploaded_at"] ?? "");
                                ?>
                                <div class="file-row" data-ext="<?php echo e($ext); ?>">
                                  <div class="file-icon" data-ext="<?php echo e($ext); ?>"></div>
                                  <div class="file-info">
                                    <a class="file-name" href="#" onclick="return false;"><?php echo e($orig); ?></a>
                                    <div class="file-size"><?php echo e($sizeText); ?></div>
                                    <div class="file-date"><?php echo e($uploadedAt); ?></div>
                                  </div>
                                </div>
                              <?php endforeach; ?>
                            </div>
                          <?php else: ?>
                            <div class="files-empty">No files uploaded</div>
                          <?php endif; ?>

                        </div>
                      </div>
                    </div>
                  </div>

                <?php endforeach; ?>

                <div class="checkout-actions uc4-actions">
                  <button class="btn outline" type="submit" name="action" value="edit_cart" formnovalidate>Edit Cart</button>
                  <button class="btn primary" type="submit" name="action" value="to_step2">Continue to Payment</button>
                </div>
              </form>
            </div>
          </div>
        <?php endif; ?>

        <!-- STEP 2 -->
        <?php if ($step === 2): ?>
          <div class="checkout-card uc4-card">
            <div class="checkout-card-head uc4-card-head">
              <h2>Step 2: Payment Information</h2>
            </div>

            <div class="checkout-card-body uc4-card-body">
              <form method="post" class="uc4-form">
                <div class="checkout-grid uc4-grid">
                  <div class="field uc4-field">
                    <label>Payment Method</label>
                    <select name="payment_method" required>
                      <?php
                      $opts = ["Credit Card","PayPal","Bank Transfer"];
                      foreach ($opts as $o) {
                        $sel = ($pm === $o) ? "selected" : "";
                        echo '<option ' . $sel . '>' . e($o) . '</option>';
                      }
                      ?>
                    </select>
                  </div>

                  <div class="field uc4-field">
                    <label>Card Number (Credit Card)</label>
                    <input type="text" name="card_number" inputmode="numeric" maxlength="16" value="">
                    <?php if (isset($stepErrors2["card_number"])): ?><div class="field-error"><?php echo e($stepErrors2["card_number"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>Cardholder Name (Credit Card)</label>
                    <input type="text" name="card_name" maxlength="100" value="">
                    <?php if (isset($stepErrors2["card_name"])): ?><div class="field-error"><?php echo e($stepErrors2["card_name"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>Expiration (MM/YY)</label>
                    <input type="text" name="card_exp" placeholder="MM/YY" maxlength="5" value="">
                    <?php if (isset($stepErrors2["card_exp"])): ?><div class="field-error"><?php echo e($stepErrors2["card_exp"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>CVV</label>
                    <input type="text" name="card_cvv" inputmode="numeric" maxlength="3" value="">
                    <?php if (isset($stepErrors2["card_cvv"])): ?><div class="field-error"><?php echo e($stepErrors2["card_cvv"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>Address Line 1</label>
                    <input type="text" name="addr1" value="<?php echo e((string)($bill["addr1"] ?? "")); ?>" required>
                    <?php if (isset($stepErrors2["addr1"])): ?><div class="field-error"><?php echo e($stepErrors2["addr1"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>Address Line 2 (Optional)</label>
                    <input type="text" name="addr2" value="<?php echo e((string)($bill["addr2"] ?? "")); ?>">
                  </div>

                  <div class="field uc4-field">
                    <label>City</label>
                    <input type="text" name="city" value="<?php echo e((string)($bill["city"] ?? "")); ?>" required>
                    <?php if (isset($stepErrors2["city"])): ?><div class="field-error"><?php echo e($stepErrors2["city"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>State/Province</label>
                    <input type="text" name="state" value="<?php echo e((string)($bill["state"] ?? "")); ?>" required>
                    <?php if (isset($stepErrors2["state"])): ?><div class="field-error"><?php echo e($stepErrors2["state"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>Postal Code</label>
                    <input type="text" name="postal" value="<?php echo e((string)($bill["postal"] ?? "")); ?>" required>
                    <?php if (isset($stepErrors2["postal"])): ?><div class="field-error"><?php echo e($stepErrors2["postal"]); ?></div><?php endif; ?>
                  </div>

                  <div class="field uc4-field">
                    <label>Country</label>
                    <input type="text" name="country" value="<?php echo e((string)($bill["country"] ?? "")); ?>" required>
                    <?php if (isset($stepErrors2["country"])): ?><div class="field-error"><?php echo e($stepErrors2["country"]); ?></div><?php endif; ?>
                  </div>
                </div>

                <div class="checkout-actions uc4-actions">
                  <button class="btn outline" type="submit" name="action" value="edit_requirements" formnovalidate>Edit Service Requirements</button>
                  <button class="btn primary" type="submit" name="action" value="to_step3">Continue to Review</button>
                </div>
              </form>
            </div>
          </div>
        <?php endif; ?>

        <!-- STEP 3 -->
        <?php if ($step === 3): ?>
          <div class="checkout-layout">
            <div class="checkout-main">
              <div class="checkout-card uc4-card">
                <div class="checkout-card-head uc4-card-head">
                  <h2>Step 3: Review and Confirmation</h2>
                </div>

                <div class="checkout-card-body uc4-card-body">

                  <?php foreach ($cart as $it): ?>
                    <?php
                    $sid = (string)cartGet($it, "service_id", "");
                    $saved = $reqSaved[$sid] ?? ["req"=>"","inst"=>"","deadline"=>""];
                    $filesForService = $tmpFiles[$sid] ?? [];
                    ?>
                    <details class="review-block uc4-card" open style="margin: 0 0 14px;">
                      <summary class="review-summary uc4-card-head" style="cursor:pointer;">
                        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:12px; width:100%;">
                          <div style="min-width:0;">
                            <div class="review-title" style="font-size:16px; font-weight:800; margin:0;">
                              <?php echo e((string)cartGet($it, "title", "")); ?>
                            </div>
                            <div class="review-sub" style="margin-top:6px;">
                              by <a class="link" href="profile.php?id=<?php echo (int)cartGet($it, "freelancer_id", 0); ?>"><?php echo e((string)cartGet($it, "freelancer_name", "")); ?></a>
                              <span class="muted">•</span>
                              <span class="muted"><?php echo money((float)cartGet($it, "price", 0)); ?></span>
                            </div>
                          </div>
                          <div class="muted" style="font-size:13px; white-space:nowrap; align-self:center;">Click to expand</div>
                        </div>
                      </summary>

                      <div class="review-body uc4-card-body">
                        <div class="uc4-review">
                          <div class="uc4-review-item">
                            <div class="uc4-review-label">Service Requirements</div>
                            <div class="uc4-review-value"><?php echo nl2br(e((string)$saved["req"])); ?></div>
                          </div>

                          <div class="uc4-review-item">
                            <div class="uc4-review-label">Special Instructions</div>
                            <div class="uc4-review-value">
                              <?php echo $saved["inst"] !== "" ? nl2br(e((string)$saved["inst"])) : '<span class="muted">None</span>'; ?>
                            </div>
                          </div>

                          <div class="uc4-review-item">
                            <div class="uc4-review-label">Preferred Deadline</div>
                            <div class="uc4-review-value">
                              <?php echo $saved["deadline"] !== "" ? e((string)$saved["deadline"]) : '<span class="muted">None</span>'; ?>
                            </div>
                          </div>

                          <div class="uc4-review-item">
                            <div class="uc4-review-label">Requirement Files</div>

                            <?php if (!empty($filesForService)): ?>
                              <div class="uc-files">
                                <?php foreach ($filesForService as $f): ?>
                                  <?php
                                  $orig = (string)($f["original"] ?? "");
                                  $ext  = strtolower((string)($f["ext"] ?? ""));
                                  $sizeBytes = (int)($f["size"] ?? 0);
                                  $sizeKB = $sizeBytes > 0 ? ($sizeBytes / 1024) : 0;
                                  $sizeText = ($sizeKB >= 1024)
                                    ? number_format($sizeKB / 1024, 1) . " MB"
                                    : number_format($sizeKB, 1) . " KB";
                                  $uploadedAt = (string)($f["uploaded_at"] ?? "");
                                  ?>
                                  <div class="file-row" data-ext="<?php echo e($ext); ?>">
                                    <div class="file-icon" data-ext="<?php echo e($ext); ?>"></div>
                                    <div class="file-info">
                                      <a class="file-name" href="#" onclick="return false;"><?php echo e($orig); ?></a>
                                      <div class="file-size"><?php echo e($sizeText); ?></div>
                                      <div class="file-date"><?php echo e($uploadedAt); ?></div>
                                    </div>
                                  </div>
                                <?php endforeach; ?>
                              </div>
                            <?php else: ?>
                              <div class="files-empty">No files uploaded</div>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    </details>
                  <?php endforeach; ?>

                  <div class="checkout-card uc4-card" style="margin: 0 0 14px;">
                    <div class="checkout-card-head uc4-card-head">
                      <h2 style="font-size:16px; margin:0;">Payment Information</h2>
                    </div>

                    <div class="checkout-card-body uc4-card-body">
                      <div class="uc4-review">
                        <div class="uc4-review-item">
                          <div class="uc4-review-label">Method</div>
                          <div class="uc4-review-value"><?php echo e((string)($payment["method"] ?? "")); ?></div>
                        </div>

                        <div class="uc4-review-item">
                          <div class="uc4-review-label">Billing Address</div>
                          <div class="uc4-review-value">
                            <?php echo e((string)($bill["addr1"] ?? "")); ?>
                            <?php if (!empty($bill["addr2"])): ?>, <?php echo e((string)$bill["addr2"]); ?><?php endif; ?><br>
                            <?php echo e((string)($bill["city"] ?? "")); ?>, <?php echo e((string)($bill["state"] ?? "")); ?> <?php echo e((string)($bill["postal"] ?? "")); ?><br>
                            <?php echo e((string)($bill["country"] ?? "")); ?>
                          </div>
                        </div>

                        <?php if (!empty($payment["masked_card"])): ?>
                          <div class="uc4-review-item">
                            <div class="uc4-review-label">Card</div>
                            <div class="uc4-review-value"><?php echo e((string)$payment["masked_card"]); ?></div>
                          </div>
                        <?php endif; ?>
                      </div>
                    </div>
                  </div>

                  <form method="post" action="place-order.php" class="checkout-actions uc4-actions checkout-actions-top">
                    <label class="terms-line">
                      <input type="checkbox" name="terms" value="1" required>
                      I agree to the <a class="link" href="terms.html">Terms of Service</a> and <a class="link" href="privacy.html">Privacy Policy</a>
                    </label>
                    <button class="btn primary" type="submit">Place Order</button>
                  </form>

                  <div class="checkout-actions uc4-actions">
                    <form method="post" class="inline">
                      <button class="btn outline" type="submit" name="action" value="edit_payment">Edit Payment Information</button>
                    </form>

                    <form method="post" class="inline">
                      <button class="btn outline" type="submit" name="action" value="edit_requirements">Edit Service Requirements</button>
                    </form>
                  </div>

                </div>
              </div>
            </div>

            <aside class="checkout-side">
              <div class="side-sticky uc4-card">
                <div class="uc4-card-head">
                  <h2 style="font-size:16px; margin:0;">Order Summary</h2>
                  <div class="muted" style="margin-top:6px;">You will place <?php echo count($cart); ?> orders</div>
                </div>

                <div class="uc4-card-body">
                  <div class="side-cards">
                    <?php foreach ($cart as $it): ?>
                      <?php
                      $p = (float)cartGet($it, "price", 0);
                      $fee = serviceFee($p);
                      $tot = $p + $fee;
                      ?>
                      <div class="side-card">
                        <div class="side-ok">✓</div>
                        <div class="side-card-main">
                          <div class="side-service"><?php echo e((string)cartGet($it, "title", "")); ?></div>
                          <div class="side-freelancer">
                            by <a class="link" href="profile.php?id=<?php echo (int)cartGet($it, "freelancer_id", 0); ?>"><?php echo e((string)cartGet($it, "freelancer_name", "")); ?></a>
                          </div>

                          <div class="side-lines">
                            <div class="line"><span>Price:</span><span><?php echo money($p); ?></span></div>
                            <div class="line"><span>Service Fee:</span><span><?php echo money($fee); ?></span></div>
                            <div class="line total"><span>Total:</span><span><?php echo money($tot); ?></span></div>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>

                  <div class="side-totals">
                    <div class="line"><span>Services Subtotal:</span><span><?php echo money($subtotal); ?></span></div>
                    <div class="line"><span>Total Service Fee (5%):</span><span><?php echo money($totalFee); ?></span></div>
                    <div class="grand"><span>GRAND TOTAL:</span><span><?php echo money($grandTotal); ?></span></div>
                  </div>


                  <div class="hint center">You must accept the terms before placing the order.</div>
                </div>
              </div>
            </aside>
          </div>
        <?php endif; ?>

      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
