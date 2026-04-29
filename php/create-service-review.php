<?php
declare(strict_types=1);

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

if (!function_exists('currentRole')) {
  function currentRole(): string {
    return (string)($_SESSION['user']['role'] ?? '');
  }
}

if (currentRole() !== "Freelancer") {
  $_SESSION["flash_type"] = "error";
  $_SESSION["flash_msg"]  = "Please login as freelancer to create services.";
  header("Location: login.php");
  exit;
}

$activePage = "create_service";

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }

if (empty($_SESSION["create_service_step1"])) {
  $_SESSION["create_service_flash_step1_type"] = "error";
  $_SESSION["create_service_flash_step1"] = "Please complete Step 1 first.";
  header("Location: create-service.php");
  exit;
}
if (empty($_SESSION["create_service_images"])) {
  $_SESSION["create_service_errors_step2"] = ["global" => "Please upload at least one image in Step 2."];
  header("Location: create-service-images.php");
  exit;
}

$step1 = $_SESSION["create_service_step1"];
$images = $_SESSION["create_service_images"];
$mainIndex = (int)($_SESSION["create_service_main_index"] ?? 0);

$flashType = (string)($_SESSION["create_service_flash_review_type"] ?? "");
$flashMsg  = (string)($_SESSION["create_service_flash_review"] ?? "");
unset($_SESSION["create_service_flash_review_type"], $_SESSION["create_service_flash_review"]);

include __DIR__ . "/../includes/header.php.inc";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Create Service - Step 3</title>
  <link rel="stylesheet" href="../css/style.css"/>
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_services.php">My Services</a> <span>›</span>
          <span>Create New Service</span>
        </div>

        <!-- UC4 Progress -->
        <div class="uc4-progress" aria-label="Progress">
          <div class="uc4-step" data-state="completed" data-step="1" data-connector="green">
            <a class="uc4-step-link" href="create-service.php">
              <span class="uc4-icon" aria-hidden="true"></span>
              <div class="uc4-label">Service Requirements</div>
            </a>
          </div>

          <div class="uc4-step" data-state="completed" data-step="2" data-connector="green">
            <a class="uc4-step-link" href="create-service-images.php">
              <span class="uc4-icon" aria-hidden="true"></span>
              <div class="uc4-label">Payment Information</div>
            </a>
          </div>

          <div class="uc4-step" data-state="current" data-step="3">
            <span class="uc4-icon" aria-hidden="true"></span>
            <div class="uc4-label">Review and Confirmation</div>
          </div>
        </div>

        <?php if ($flashMsg !== ""): ?>
          <div class="alert <?php echo e($flashType !== "" ? $flashType : "info"); ?>"><?php echo e($flashMsg); ?></div>
        <?php endif; ?>

        <!-- White Card Container -->
        <div class="uc4-card">
          <div class="uc4-card-head">
            <h2>Step 3: Review & Confirm</h2>
          </div>

          <div class="uc4-card-body">

            <div class="uc4-review">
              <div class="uc4-review-item">
                <div class="uc4-review-label">Title</div>
                <div class="uc4-review-value"><?php echo e((string)$step1["title"]); ?></div>
              </div>

              <div class="uc4-review-item">
                <div class="uc4-review-label">Category</div>
                <div class="uc4-review-value"><?php echo e((string)$step1["category"]); ?> — <?php echo e((string)$step1["subcategory"]); ?></div>
              </div>

              <div class="uc4-review-item uc4-span">
                <div class="uc4-review-label">Description</div>
                <div class="uc4-review-value"><?php echo nl2br(e((string)$step1["description"])); ?></div>
              </div>

              <div class="uc4-review-item">
                <div class="uc4-review-label">Price</div>
                <div class="uc4-review-value">$<?php echo e(number_format((float)$step1["price"], 2)); ?></div>
              </div>

              <div class="uc4-review-item">
                <div class="uc4-review-label">Delivery Time</div>
                <div class="uc4-review-value"><?php echo e((string)$step1["delivery_time"]); ?> days</div>
              </div>

              <div class="uc4-review-item">
                <div class="uc4-review-label">Revisions</div>
                <div class="uc4-review-value"><?php echo e((string)$step1["revisions"]); ?></div>
              </div>
            </div>

            <h3 class="uc4-section-title">Images</h3>
            <div class="uc4-img-grid">
              <?php foreach ($images as $i => $path): ?>
                <div class="uc4-img-box <?php echo ((int)$i === (int)$mainIndex) ? "is-main" : ""; ?>">
                  <img class="uc4-thumb" src="<?php echo e("../" . ltrim((string)$path, "/")); ?>" alt="Service Image <?php echo (int)($i + 1); ?>">
                  <?php if ((int)$i === (int)$mainIndex): ?>
                    <div class="uc4-main-pill">Main</div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="uc4-actions">
              <a class="btn btn-secondary" href="create-service-images.php">Back</a>
              <form method="POST" action="create-service-confirm-handler.php" style="display:inline;">
                <button class="btn primary" type="submit">Confirm & Create Service</button>
              </form>
            </div>

          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
