<?php

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

$pdo = getPDO();

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }
function currentUserArr(): ?array { return $_SESSION["user"] ?? null; }

function currentUserId(): int {
  $u = currentUserArr();
  if (is_array($u)) {
    if (isset($u["user_id"]) && is_numeric($u["user_id"])) return (int)$u["user_id"];
    if (isset($u["id"]) && is_numeric($u["id"])) return (int)$u["id"];
  }
  return 0;
}

function requireClientRole(): void {
  $u = currentUserArr();
  $role = (string)($u["role"] ?? "");
  if (strcasecmp($role, "Client") !== 0) {
    header("Location: dashboard.php?err=access_denied");
    exit;
  }
}

requireClientRole();

$orderId = 0;
if (isset($_GET["order_id"]) && is_numeric($_GET["order_id"])) $orderId = (int)$_GET["order_id"];
if (isset($_POST["order_id"]) && is_numeric($_POST["order_id"])) $orderId = (int)$_POST["order_id"];

if ($orderId <= 0) {
  header("Location: my_orders.php?err=missing_order");
  exit;
}

$clientId = currentUserId();
$errors = [];
$success = "";


$st = $pdo->prepare("
  SELECT
    o.order_id,
    o.client_id,
    o.freelancer_id,
    o.status
  FROM orders o
  WHERE o.order_id = ?
  LIMIT 1
");
$st->execute([$orderId]);
$order = $st->fetch(PDO::FETCH_ASSOC);

if (!$order) {
  header("Location: my_orders.php?err=order_not_found");
  exit;
}

if ((int)$order["client_id"] !== $clientId) {
  header("Location: order_details.php?order_id=" . urlencode((string)$orderId) . "&err=not_your_order");
  exit;
}

$status = (string)($order["status"] ?? "");
if (strcasecmp($status, "Completed") !== 0) {
  header("Location: order_details.php?order_id=" . urlencode((string)$orderId) . "&err=review_only_after_completed");
  exit;
}

$freelancerId = (int)($order["freelancer_id"] ?? 0);
if ($freelancerId <= 0) {
  header("Location: order_details.php?order_id=" . urlencode((string)$orderId) . "&err=missing_freelancer");
  exit;
}

// 2) Prevent duplicate reviews for same order+client (simple check)
$st = $pdo->prepare("SELECT review_id FROM reviews WHERE order_id = ? AND client_id = ? LIMIT 1");
$st->execute([$orderId, $clientId]);
$already = $st->fetchColumn();
if ($already) {
  header("Location: order_details.php?order_id=" . urlencode((string)$orderId) . "&msg=already_reviewed");
  exit;
}

// 3) Handle submit
if ($_SERVER["REQUEST_METHOD"] === "POST") {
  $rating = isset($_POST["rating"]) ? (int)$_POST["rating"] : 0;
  $comment = trim((string)($_POST["comment"] ?? ""));

  if ($rating < 1 || $rating > 5) $errors[] = "Rating must be between 1 and 5.";
  if (mb_strlen($comment) < 3) $errors[] = "Comment is too short.";

  if (!$errors) {
    $ins = $pdo->prepare("
      INSERT INTO reviews (order_id, client_id, freelancer_id, rating, comment, created_at)
      VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $ins->execute([$orderId, $clientId, $freelancerId, $rating, $comment]);

    header("Location: order_details.php?order_id=" . urlencode((string)$orderId) . "&msg=review_saved");
    exit;
  }
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Leave Review</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>
<?php include __DIR__ . "/../includes/nav.php.inc"; ?>

<main class="main-content">
  <div class="uc11-review-wrap">
    <h1 class="uc11-review-title">Leave Review</h1>
    <p>Order #<?php echo e((string)$orderId); ?></p>

    <?php if ($errors): ?>
      <div class="uc11-review-alert err">
        <?php foreach ($errors as $er): ?>
          <div><?php echo e($er); ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="post" action="leave_review.php">
      <input type="hidden" name="order_id" value="<?php echo e((string)$orderId); ?>">

      <div class="uc11-review-row">
        <label class="uc11-review-label" for="rating">Rating (1–5)</label>
        <select class="uc11-review-input" id="rating" name="rating" required>
          <option value="">Select</option>
          <?php for ($i=1; $i<=5; $i++): ?>
            <option value="<?php echo $i; ?>" <?php echo (isset($_POST["rating"]) && (int)$_POST["rating"] === $i) ? "selected" : ""; ?>>
              <?php echo $i; ?>
            </option>
          <?php endfor; ?>
        </select>
      </div>

      <div class="uc11-review-row">
        <label class="uc11-review-label" for="comment">Comment</label>
        <textarea class="uc11-review-textarea" id="comment" name="comment" rows="5" required><?php
          echo e((string)($_POST["comment"] ?? ""));
          ?></textarea>
      </div>

      <div class="uc11-review-actions">
        <button class="uc11-btn primary" type="submit">Submit Review</button>
        <a class="uc11-btn" href="order_details.php?order_id=<?php echo urlencode((string)$orderId); ?>">Cancel</a>
      </div>
    </form>
  </div>
</main>
</body>
</html>
