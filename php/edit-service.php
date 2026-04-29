<?php


require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/db.php.inc";

startSessionWithTimeout();
requireLogin();
requireFreelancer();

$activePage = "my_services";

$pdo = getPDO();
$userId = (int)($_SESSION["user"]["user_id"] ?? 0);

function e(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, "UTF-8");
}

function assetUrl(string $path): string {
  $path = trim($path);
  if ($path === "") return "";

  $webDir = str_replace("\\", "/", dirname($_SERVER["SCRIPT_NAME"] ?? "/"));
  $root = preg_replace('#/(php|pages)$#', '', $webDir);
  if ($root === null) $root = "";

  return rtrim($root, "/") . "/" . ltrim($path, "/");
}

function addCacheBust(string $url): string {
  if ($url === "") return "";
  $sep = (strpos($url, "?") !== false) ? "&" : "?";
  return $url . $sep . "v=" . time();
}

$serviceId = trim($_GET["id"] ?? "");
if (!preg_match('/^\d{10}$/', $serviceId)) {
  header("Location: my_services.php");
  exit;
}

$stmt = $pdo->prepare("
  SELECT *
  FROM services
  WHERE service_id = ? AND freelancer_id = ?
");
$stmt->execute([$serviceId, $userId]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
  header("Location: my_services.php");
  exit;
}

/* Read once, then unset once */
$errors = $_SESSION["edit_service_errors"] ?? [];
$old    = $_SESSION["edit_service_old"] ?? [];
unset($_SESSION["edit_service_errors"], $_SESSION["edit_service_old"]);

function field(string $key, $fallback) {
  global $old;
  return array_key_exists($key, $old) ? $old[$key] : $fallback;
}

$title       = (string)field("title", $service["title"] ?? "");
$category    = (string)field("category", $service["category"] ?? "");
$subcategory = (string)field("subcategory", $service["subcategory"] ?? "");
$description = (string)field("description", $service["description"] ?? "");
$price       = (string)field("price", (string)($service["price"] ?? ""));
$delivery    = (string)field("delivery_time", (string)($service["delivery_time"] ?? ""));
$revisions   = (string)field("revisions_included", (string)($service["revisions_included"] ?? ""));

$status         = (string)field("status", (string)($service["status"] ?? "Active"));
$featuredStatus = (string)field("featured_status", (string)($service["featured_status"] ?? "No"));

/* main_choice in this page is img1/img2/img3 */
$mainChoice = (string)field("main_choice", "img1");

/* Cache-bust previews so updated files show immediately */
$img1Preview = addCacheBust(assetUrl((string)($service["image_1"] ?? "")));
$img2Preview = addCacheBust(assetUrl((string)($service["image_2"] ?? "")));
$img3Preview = addCacheBust(assetUrl((string)($service["image_3"] ?? "")));

$imgs = [
  "img1" => $img1Preview,
  "img2" => $img2Preview,
  "img3" => $img3Preview
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Service</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">

    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="page edit-service-page">

        <div class="breadcrumb-line">
          <a href="dashboard.php">Home</a> <span>›</span>
          <a href="my_services.php">My Services</a> <span>›</span>
          <span>Edit Service</span>
        </div>

        <div class="ms-card es-card">

          <div class="es-header">
            <h1 class="es-title">Edit Service</h1>
          </div>

          <?php if (!empty($errors)): ?>
            <div class="alert error es-alert">
              <ul class="error-list" style="margin:0; padding-left:18px;">
                <?php foreach ($errors as $er): ?>
                  <li><?php echo e((string)$er); ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <form class="service-form es-form" method="post" action="edit-service-handler.php" enctype="multipart/form-data">
            <input type="hidden" name="service_id" value="<?php echo e($serviceId); ?>">

            <!-- Basic Info -->

              <div class="card-header"><h2>Basic Info</h2></div>
              <div class="card-body">

                <div class="form-grid">
                  <div class="form-field">
                    <label>Service Title</label>
                    <input class="es-input" type="text" name="title" maxlength="100" value="<?php echo e($title); ?>" required>
                  </div>

                  <div class="form-field">
                    <label>Category</label>
                    <select class="es-select" name="category" required>
                      <option value="">-- Select Category --</option>
                      <?php
                      $cats = [
                        "Web Development","Graphic Design","Writing & Translation",
                        "Digital Marketing","Video & Animation","Music & Audio",
                        "Business Consulting","Tutoring & Education"
                      ];
                      foreach ($cats as $c) {
                        $sel = ($category === $c) ? "selected" : "";
                        echo "<option value=\"" . e($c) . "\" $sel>" . e($c) . "</option>";
                      }
                      ?>
                    </select>
                  </div>

                  <div class="form-field">
                    <label>Subcategory</label>
                    <input class="es-input" type="text" name="subcategory" value="<?php echo e($subcategory); ?>" required>
                  </div>

                  <div class="form-field form-span">
                    <label>Description</label>
                    <textarea class="es-textarea" name="description" rows="6" maxlength="2000" required><?php echo e($description); ?></textarea>
                  </div>
                </div>

              </div>


            <!-- Pricing -->

              <div class="card-header"><h2>Pricing & Delivery</h2></div>
              <div class="card-body">

                <div class="form-grid">
                  <div class="form-field">
                    <label>Price (USD)</label>
                    <input class="es-input" type="number" name="price" step="0.01" min="5" value="<?php echo e($price); ?>" required>
                  </div>

                  <div class="form-field">
                    <label>Delivery Time (days)</label>
                    <input class="es-input" type="number" name="delivery_time" min="1" max="90" value="<?php echo e($delivery); ?>" required>
                  </div>

                  <div class="form-field">
                    <label>Revisions Included</label>
                    <input class="es-input" type="number" name="revisions_included" min="0" max="999" value="<?php echo e($revisions); ?>" required>
                  </div>
                </div>

              </div>


            <!-- Images -->

              <div class="card-header"><h2>Images</h2></div>
              <div class="card-body">

                <div class="es-thumb-grid">
                  <?php foreach ($imgs as $key => $src): ?>
                    <div class="es-thumb">

                      <?php if ($src): ?>
                        <img class="es-thumb-img" src="<?php echo e($src); ?>" alt="<?php echo e($key); ?>">
                      <?php else: ?>
                        <div class="es-thumb-placeholder">No image</div>
                      <?php endif; ?>

                      <div class="es-thumb-meta">
                        <label class="es-main-choice">
                          <input type="radio" name="main_choice" value="<?php echo e($key); ?>" <?php echo ($mainChoice === $key) ? "checked" : ""; ?>>
                          Main
                        </label>

                        <?php if ($mainChoice === $key): ?>
                          <span class="es-main-badge featured-indicator">Main</span>
                        <?php endif; ?>
                      </div>

                      <!-- IMPORTANT: names must match handler: img1/img2/img3 -->
                      <input class="es-file" type="file" name="<?php echo e($key); ?>" accept=".jpg,.jpeg,.png">
                    </div>
                  <?php endforeach; ?>
                </div>

                <p class="es-help">Upload JPG/JPEG/PNG only (max 5MB).</p>

              </div>


            <!-- Status -->

              <div class="card-header"><h2>Status & Featured</h2></div>
              <div class="card-body">

                <div class="form-grid es-status-grid">

                  <div class="form-field">
                    <label>Service Status</label>
                    <div class="es-inline">
                      <label class="es-radio">
                        <input type="radio" name="status" value="Active" <?php echo ($status === "Active") ? "checked" : ""; ?>>
                        <span class="es-pill es-pill-active">Active</span>
                      </label>

                      <label class="es-radio">
                        <input type="radio" name="status" value="Inactive" <?php echo ($status === "Inactive") ? "checked" : ""; ?>>
                        <span class="es-pill es-pill-inactive">Inactive</span>
                      </label>
                    </div>
                  </div>

                  <div class="form-field">
                    <label class="es-check">
                      <input type="checkbox" name="featured_status" value="Yes"
                        <?php echo ($featuredStatus === "Yes" && $status === "Active") ? "checked" : ""; ?>>
                      Featured (max 3)
                    </label>
                    <div class="es-note">
                      Only Active services can be featured. If set to Inactive, featured will be removed.
                    </div>
                  </div>

                </div>

              </div>


            <div class="buttons-row es-buttons">
              <button class="btn primary es-btn" type="submit">Update Service</button>
              <a class="btn outline es-btn-outline" href="my_services.php">Cancel</a>
            </div>

          </form>

        </div>

      </div>
    </main>
  </div>

  <?php include __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
