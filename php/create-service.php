<?php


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

/* Restore old values */
$old = $_SESSION["create_service_step1"] ?? [];
$errors = $_SESSION["create_service_errors_step1"] ?? [];
$flashType = (string)($_SESSION["create_service_flash_step1_type"] ?? "");
$flashMsg  = (string)($_SESSION["create_service_flash_step1"] ?? "");

unset($_SESSION["create_service_errors_step1"], $_SESSION["create_service_flash_step1_type"], $_SESSION["create_service_flash_step1"]);

function v(array $old, string $k, string $fallback=""): string {
  return isset($old[$k]) ? (string)$old[$k] : $fallback;
}


$cats = [
  "Web Development" => ["Frontend Development","Backend Development","Full Stack Development","WordPress Development","E-commerce Development","Bug Fixes"],
  "Graphic Design" => ["Logo Design","Brand Identity","Web Design","Graphic Design","Illustration","UI/UX Design","Print Design"],
  "Writing & Translation" => ["Article Writing","Copywriting","Proofreading","Translation","Technical Writing"],
  "Digital Marketing" => ["SEO","Social Media Marketing","Email Marketing","Content Marketing","PPC Advertising"],
  "Video & Animation" => ["Video Editing","Animation","Whiteboard Animation","Video Production"],
  "Music & Audio" => ["Voice Over","Mixing & Mastering","Podcast Editing","Sound Design"],
  "Business Consulting" => ["Business Planning","Financial Consulting","Legal Consulting","HR Consulting"],
  "Tutoring & Education" => ["Academic Tutoring","Language Learning","Test Prep","Programming Tutoring"]
];

$selectedCategory = v($old, "category");
$selectedSubcat   = v($old, "subcategory");

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>Create Service - Step 1</title>
  <link rel="stylesheet" href="../css/style.css"/>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_services.php">My Services</a> <span>›</span>
          <span>Create New Service</span>
        </div>


        <div class="uc4-progress" aria-label="Progress">
          <div class="uc4-step" data-state="current" data-step="1" data-connector="gray">
            <span class="uc4-icon" aria-hidden="true"></span>
            <div class="uc4-label">Service Requirements</div>
          </div>

          <div class="uc4-step" data-state="pending" data-step="2" data-connector="gray">
            <span class="uc4-icon" aria-hidden="true"></span>
            <div class="uc4-label">Payment Information</div>
          </div>

          <div class="uc4-step" data-state="pending" data-step="3">
            <span class="uc4-icon" aria-hidden="true"></span>
            <div class="uc4-label">Review and Confirmation</div>
          </div>
        </div>

        <?php if ($flashMsg !== ""): ?>
          <div class="alert <?php echo e($flashType !== "" ? $flashType : "info"); ?>"><?php echo e($flashMsg); ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="alert error">
            <ul class="alert error-box">
              <?php foreach ($errors as $k => $msg): ?>
                <li><?php echo e((string)$msg); ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>


        <div class="uc4-card">
          <div class="uc4-card-head">
            <h2>Step 1: Basic Information</h2>
          </div>

          <div class="uc4-card-body">
            <form method="POST" action="create-service-step1-handler.php" class="uc4-form">
              <div class="uc4-grid">

                <div class="uc4-field">
                  <label>Service Title</label>
                  <input type="text" name="title" minlength="10" maxlength="100"
                         value="<?php echo e(v($old,"title")); ?>" required>
                </div>

                <div class="uc4-field">
                  <label>Category</label>
                  <select name="category" required>
                    <option value="">-- Select Category --</option>
                    <?php foreach (array_keys($cats) as $c): ?>
                      <option value="<?php echo e($c); ?>" <?php echo ($selectedCategory === $c) ? "selected" : ""; ?>>
                        <?php echo e($c); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="uc4-field">
                  <label>Subcategory</label>
                  <select name="subcategory" required>
                    <option value="">-- Select Subcategory --</option>
                    <?php foreach ($cats as $group => $options): ?>
                      <optgroup label="<?php echo e($group); ?>">
                        <?php foreach ($options as $opt): ?>
                          <option value="<?php echo e($opt); ?>" <?php echo ($selectedSubcat === $opt) ? "selected" : ""; ?>>
                            <?php echo e($opt); ?>
                          </option>
                        <?php endforeach; ?>
                      </optgroup>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="uc4-field uc4-span">
                  <label>Description</label>
                  <textarea name="description" minlength="100" maxlength="2000" rows="7" required><?php echo e(v($old,"description")); ?></textarea>
                </div>


                <div class="uc4-field">
                  <label>Delivery Time (days)</label>
                  <input type="number" name="delivery_time" min="1" max="90" step="1"
                         value="<?php echo e(v($old,"delivery_time","1")); ?>" required>
                </div>

                <div class="uc4-field">
                  <label>Revisions Included</label>
                  <input type="number" name="revisions" min="0" max="999" step="1"
                         value="<?php echo e(v($old,"revisions","0")); ?>" required>
                </div>

                <div class="uc4-field">
                  <label>Price (USD)</label>
                  <input type="number" name="price" min="5" max="10000" step="0.01"
                         value="<?php echo e(v($old,"price","5")); ?>" required>
                </div>

              </div>

              <div class="uc4-actions">
                <button class="btn primary" type="submit">Continue to Step 2</button>
                <a class="btn btn-secondary" href="my_services.php">Cancel</a>
              </div>

            </form>
          </div>
        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
