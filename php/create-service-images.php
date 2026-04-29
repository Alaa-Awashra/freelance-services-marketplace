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

$errors    = $_SESSION["create_service_errors_step2"] ?? [];
$flashType = (string)($_SESSION["create_service_flash_step2_type"] ?? "");
$flashMsg  = (string)($_SESSION["create_service_flash_step2"] ?? "");
unset($_SESSION["create_service_errors_step2"], $_SESSION["create_service_flash_step2_type"], $_SESSION["create_service_flash_step2"]);

$images    = $_SESSION["create_service_images"] ?? [];
$mainIndex = (int)($_SESSION["create_service_main_index"] ?? 0);

include __DIR__ . "/../includes/header.php.inc";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Create Service - Step 2</title>
  <link rel="stylesheet" href="../css/style.css"/>
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page">

        <!-- Breadcrumb (uses CSS .breadcrumb-line + .sep from your stylesheet) -->
        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a><span class="sep"></span>
          <a href="my_services.php">My Services</a><span class="sep"></span>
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

          <div class="uc4-step" data-state="current" data-step="2" data-connector="gray">
            <span class="uc4-icon" aria-hidden="true"></span>
            <div class="uc4-label">Payment Information</div>
          </div>

          <div class="uc4-step" data-state="pending" data-step="3">
            <span class="uc4-icon" aria-hidden="true"></span>
            <div class="uc4-label">Review and Confirmation</div>
          </div>
        </div>

        <?php if ($flashMsg !== ""): ?>
          <div class="alert <?php echo e($flashType !== "" ? $flashType : "info"); ?>">
            <?php echo e($flashMsg); ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="alert error">
            <ul class="error-list">
              <?php foreach ($errors as $k => $msg): ?>
                <li><?php echo e((string)$msg); ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <!-- White Card Container -->
        <div class="uc4-card">
          <div class="uc4-card-head">
            <h2>Step 2: Upload Images</h2>
          </div>

          <div class="uc4-card-body">

            <div class="uc4-upload">
              <div class="uc4-upload-title">Upload Service Images</div>
              <div class="uc4-upload-hint">
                JPG/JPEG/PNG only • Max 5MB each • Minimum size 800×600 • 1–3 images
              </div>

              <form method="POST" action="create-service-step2-handler.php" enctype="multipart/form-data" class="uc4-form">
                <input type="hidden" name="mode" value="upload">
                <div class="uc4-grid">

                  <div class="uc4-field">
                    <label>Service Image 1 (required)</label>
                    <input type="file" name="img1" accept=".jpg,.jpeg,.png" required>
                  </div>

                  <div class="uc4-field">
                    <label>Service Image 2 (optional)</label>
                    <input type="file" name="img2" accept=".jpg,.jpeg,.png">
                  </div>

                  <div class="uc4-field">
                    <label>Service Image 3 (optional)</label>
                    <input type="file" name="img3" accept=".jpg,.jpeg,.png">
                  </div>

                </div>

                <div class="uc4-actions">
                  <button class="btn primary" type="submit">Upload</button>
                </div>
              </form>
            </div>

            <?php if (!empty($images)): ?>
              <h3 class="uc4-section-title">Uploaded Images</h3>

              <!-- Continue / Select main + remove -->
              <form method="POST" action="create-service-step2-handler.php" class="uc4-form">
                <input type="hidden" name="mode" value="continue">

                <div class="uc4-img-grid">
                  <?php foreach ($images as $i => $path): ?>
                    <div class="uc4-img-box <?php echo ((int)$i === (int)$mainIndex) ? "is-main" : ""; ?>">
                      <img
                        class="uc4-thumb"
                        src="<?php echo e("../" . ltrim((string)$path, "/")); ?>"
                        alt="Service Image <?php echo (int)($i + 1); ?>"
                      >

                      <button class="uc4-remove" type="submit" name="remove_index" value="<?php echo (int)$i; ?>" title="Remove">×</button>

                      <label class="uc4-radio">
                        <input type="radio" name="main_index" value="<?php echo (int)$i; ?>" <?php echo ((int)$i === (int)$mainIndex) ? "checked" : ""; ?>>
                        Main image
                      </label>
                    </div>
                  <?php endforeach; ?>
                </div>

                <!-- File-style list (matches your "File Display Styling Requirements") -->
                <h3 class="uc4-section-title">Files</h3>
                <div class="file-list">
                  <?php foreach ($images as $i => $path): ?>
                    <?php
                    $filename = basename((string)$path);
                    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                    $type = in_array($ext, ["pdf","doc","docx","jpg","jpeg","png","gif","zip","rar"], true) ? $ext : "file";

                    // Best-effort server path for size/date
                    $serverPath = __DIR__ . "/../" . ltrim((string)$path, "/");
                    $bytes = is_file($serverPath) ? (int)filesize($serverPath) : 0;

                    $sizeText = "—";
                    if ($bytes > 0) {
                      if ($bytes >= 1024 * 1024) $sizeText = number_format($bytes / (1024 * 1024), 1) . " MB";
                      else $sizeText = number_format($bytes / 1024, 1) . " KB";
                    }

                    $dateText = is_file($serverPath) ? date("M d, Y", (int)filemtime($serverPath)) : date("M d, Y");
                    $href = "../" . ltrim((string)$path, "/");
                    ?>
                    <div class="file-item">
                      <div class="file-type-icon" data-type="<?php echo e($type); ?>"></div>

                      <div class="file-info">
                        <a class="file-name" href="<?php echo e($href); ?>" target="_blank" rel="noopener">
                          <?php echo e($filename); ?>
                        </a>
                        <div class="file-size"><?php echo e($sizeText); ?></div>
                        <div class="file-date"><?php echo e($dateText); ?></div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>

                <div class="uc4-actions">
                  <a class="btn outline" href="create-service.php">Back</a>
                  <button class="btn primary" type="submit">Continue to Step 3</button>
                </div>

              </form>
            <?php else: ?>
              <div class="file-empty">No files uploaded</div>
            <?php endif; ?>

          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
