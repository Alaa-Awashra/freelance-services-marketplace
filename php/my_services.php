<?php

require_once __DIR__ . "/../includes/auth.php.inc";
require_once __DIR__ . "/../includes/db.php.inc";

startSessionWithTimeout();
requireLogin();
requireFreelancer();

$activePage = "my_services";

$pdo = getPDO();
$userId = (int)($_SESSION["user"]["user_id"] ?? 0);

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, "UTF-8"); }
function h(string $v): string { return e($v); }


function projectWebRoot(): string {
  $script = (string)($_SERVER["SCRIPT_NAME"] ?? "");
  $dir = str_replace("\\", "/", dirname($script));
  $root = preg_replace('#/(php|pages)$#', '', $dir);
  if (!is_string($root) || $root === "") return "";
  return rtrim($root, "/");
}

function uiAsset($path): string {
  if ($path === null) return "";
  $p = trim((string)$path);
  if ($p === "" || strcasecmp($p, "NULL") === 0) return "";

  // absolute URL
  if (preg_match('#^https?://#i', $p)) return $p;

  $root = projectWebRoot();

  // normalize common upload paths
  if (str_starts_with($p, "/uploads/")) {
    return $root . $p;
  }
  if (str_starts_with($p, "uploads/")) {
    return $root . "/" . $p;
  }


  if ($root !== "" && str_starts_with($p, $root . "/")) {
    return $p;
  }


  if (str_starts_with($p, "/")) {
    return $root . $p;
  }


  return $root . "/" . $p;
}

function formatMoney(float $v): string {
  return "$" . number_format($v, 2);
}
function formatDateNice(string $dt): string {
  $dt = trim($dt);
  if ($dt === "") return "—";
  $ts = strtotime($dt);
  if ($ts === false) return $dt;
  return date("M d, Y", $ts);
}


function tableColumns(PDO $pdo, string $table): array {
  $cols = [];
  try {
    $stmt = $pdo->query("DESCRIBE `$table`");
    $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    foreach ($rows as $r) {
      if (!empty($r["Field"])) $cols[] = (string)$r["Field"];
    }
  } catch (Throwable $t) {}
  return $cols;
}
function pickCol(array $cols, array $candidates, string $fallback): string {
  foreach ($candidates as $c) {
    if (in_array($c, $cols, true)) return $c;
  }
  return $fallback;
}

$cols = tableColumns($pdo, "services");

$colServiceId   = pickCol($cols, ["service_id", "id"], "service_id");
$colFreelancer  = pickCol($cols, ["freelancer_id", "user_id", "owner_id"], "freelancer_id");
$colTitle       = pickCol($cols, ["title", "service_title", "name"], "title");
$colCategory    = pickCol($cols, ["category"], "category");
$colSubcategory = pickCol($cols, ["subcategory", "sub_category"], "subcategory");
$colPrice       = pickCol($cols, ["price"], "price");
$colStatus      = pickCol($cols, ["status", "service_status"], "status");
$colFeatured    = pickCol($cols, ["featured_status", "featured"], "featured_status");
$colCreated     = pickCol($cols, ["created_date", "created_at", "created_on"], "created_date");


$colImage       = pickCol($cols, ["image_1", "main_image_path", "image", "thumbnail"], "image_1");

$sortKey = (string)($_GET["sort"] ?? "created_date");
$sortDir = (string)($_GET["dir"] ?? "desc");
$sortDir = (strtolower($sortDir) === "asc") ? "asc" : "desc";

$sortMap = [
  "title" => $colTitle,
  "category" => $colCategory,
  "price" => $colPrice,
  "status" => $colStatus,
  "featured_status" => $colFeatured,
  "created_date" => $colCreated,
];
if (!isset($sortMap[$sortKey])) $sortKey = "created_date";
$orderBy = "`" . $sortMap[$sortKey] . "` " . strtoupper($sortDir);

function buildSortUrl(string $key, string $currentKey, string $currentDir): string {
  $dir = "asc";
  if ($key === $currentKey) $dir = (strtolower($currentDir) === "asc") ? "desc" : "asc";
  $q = $_GET;
  $q["sort"] = $key;
  $q["dir"] = $dir;
  return "my_services.php?" . http_build_query($q);
}
function sortIcon(string $key, string $currentKey, string $currentDir): string {
  if ($key !== $currentKey) return "";
  return (strtolower($currentDir) === "asc") ? "↑" : "↓";
}


$flashSuccess = "";
$flashError   = "";

$ft = (string)($_SESSION["flash_type"] ?? "");
$fm = (string)($_SESSION["flash_msg"] ?? "");
if ($fm !== "") {
  if (strtolower($ft) === "error") $flashError = $fm;
  else $flashSuccess = $fm;
  unset($_SESSION["flash_type"], $_SESSION["flash_msg"]);
}


$totalServices = 0;
$activeServices = 0;
$inactiveServices = 0;
$featuredServices = 0;

try {
  $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM services WHERE `$colFreelancer` = ?");
  $stmt->execute([$userId]);
  $totalServices = (int)($stmt->fetch()["c"] ?? 0);

  $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM services WHERE `$colFreelancer` = ? AND `$colStatus` = 'Active'");
  $stmt->execute([$userId]);
  $activeServices = (int)($stmt->fetch()["c"] ?? 0);

  $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM services WHERE `$colFreelancer` = ? AND `$colStatus` = 'Inactive'");
  $stmt->execute([$userId]);
  $inactiveServices = (int)($stmt->fetch()["c"] ?? 0);

  $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM services WHERE `$colFreelancer` = ? AND `$colFeatured` = 'Yes' AND `$colStatus` = 'Active'");
  $stmt->execute([$userId]);
  $featuredServices = (int)($stmt->fetch()["c"] ?? 0);
} catch (Throwable $t) {}


$services = [];
try {
  $sql = "
    SELECT
      `$colServiceId`   AS service_id,
      `$colTitle`       AS title,
      `$colCategory`    AS category,
      " . (in_array($colSubcategory, $cols, true) ? "`$colSubcategory` AS subcategory," : "'' AS subcategory,") . "
      `$colPrice`       AS price,
      `$colStatus`      AS status,
      `$colFeatured`    AS featured_status,
      `$colCreated`     AS created_date,
      `$colImage`       AS image_1
    FROM services
    WHERE `$colFreelancer` = ?
    ORDER BY $orderBy
  ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute([$userId]);
  $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $t) {
  $services = [];
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>My Services</title>
  <link rel="stylesheet" href="../css/style.css"/>
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">

    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">
      <div class="main-center">

        <div class="ms-page">
          <div class="ms-card">

            <!-- Header -->
            <div class="ms-header">
              <div class="ms-title-wrap">
                <h1 class="ms-title">My Services</h1>
                <div class="ms-sub">Manage your listings: edit, activate/deactivate, and feature.</div>
              </div>
              <div class="ms-actions">
                <a class="btn primary" href="create-service.php">+ Create Service</a>
              </div>
            </div>


            <?php if ($flashSuccess !== ""): ?>
              <div class="ms-alert ms-alert-success"><?php echo e($flashSuccess); ?></div>
            <?php endif; ?>
            <?php if ($flashError !== ""): ?>
              <div class="ms-alert ms-alert-error"><?php echo e($flashError); ?></div>
            <?php endif; ?>


            <section class="ms-stats">
              <div class="ms-stat-card">
                <div class="ms-stat-value"><?php echo (int)$totalServices; ?></div>
                <div class="ms-stat-label">Total Services</div>
                <div class="ms-stat-sub">All owned</div>
              </div>

              <div class="ms-stat-card is-active">
                <div class="ms-stat-value"><?php echo (int)$activeServices; ?></div>
                <div class="ms-stat-label">Active Services</div>
                <div class="ms-stat-sub">Visible & purchasable</div>
              </div>

              <div class="ms-stat-card is-featured <?php echo ((int)$featuredServices >= 3) ? 'is-limit' : ''; ?>">
                <div class="ms-stat-value"><?php echo (int)$featuredServices; ?>/3</div>
                <div class="ms-stat-label">Featured Services</div>
                <div class="ms-stat-sub">Gold when at limit</div>
              </div>

              <div class="ms-stat-card">
                <div class="ms-stat-value"><?php echo (int)$featuredServices; ?></div>
                <div class="ms-stat-label">Total Orders</div>
                <div class="ms-stat-sub">Completed only</div>
              </div>
            </section>

            <!-- Table -->
            <section class="ms-table-section">
              <div class="ms-table-wrap">
                <table class="ms-table">
                  <thead>
                  <tr>
                    <th>Image</th>

                    <th>
                      <a class="ms-sort <?php echo ($sortKey === 'title') ? 'is-active' : ''; ?>"
                         href="<?php echo h(buildSortUrl('title', $sortKey, $sortDir)); ?>">
                        Service Title
                        <span class="ms-sort-icon <?php echo ($sortKey === 'title') ? 'is-active' : ''; ?>">
                          <?php echo h(sortIcon('title', $sortKey, $sortDir)); ?>
                        </span>
                      </a>
                    </th>

                    <th>
                      <a class="ms-sort <?php echo ($sortKey === 'category') ? 'is-active' : ''; ?>"
                         href="<?php echo h(buildSortUrl('category', $sortKey, $sortDir)); ?>">
                        Category
                        <span class="ms-sort-icon <?php echo ($sortKey === 'category') ? 'is-active' : ''; ?>">
                          <?php echo h(sortIcon('category', $sortKey, $sortDir)); ?>
                        </span>
                      </a>
                    </th>

                    <th>
                      <a class="ms-sort <?php echo ($sortKey === 'price') ? 'is-active' : ''; ?>"
                         href="<?php echo h(buildSortUrl('price', $sortKey, $sortDir)); ?>">
                        Price
                        <span class="ms-sort-icon <?php echo ($sortKey === 'price') ? 'is-active' : ''; ?>">
                          <?php echo h(sortIcon('price', $sortKey, $sortDir)); ?>
                        </span>
                      </a>
                    </th>

                    <th>
                      <a class="ms-sort <?php echo ($sortKey === 'status') ? 'is-active' : ''; ?>"
                         href="<?php echo h(buildSortUrl('status', $sortKey, $sortDir)); ?>">
                        Status
                        <span class="ms-sort-icon <?php echo ($sortKey === 'status') ? 'is-active' : ''; ?>">
                          <?php echo h(sortIcon('status', $sortKey, $sortDir)); ?>
                        </span>
                      </a>
                    </th>

                    <th>
                      <a class="ms-sort <?php echo ($sortKey === 'featured_status') ? 'is-active' : ''; ?>"
                         href="<?php echo h(buildSortUrl('featured_status', $sortKey, $sortDir)); ?>">
                        Featured
                        <span class="ms-sort-icon <?php echo ($sortKey === 'featured_status') ? 'is-active' : ''; ?>">
                          <?php echo h(sortIcon('featured_status', $sortKey, $sortDir)); ?>
                        </span>
                      </a>
                    </th>

                    <th>
                      <a class="ms-sort <?php echo ($sortKey === 'created_date') ? 'is-active' : ''; ?>"
                         href="<?php echo h(buildSortUrl('created_date', $sortKey, $sortDir)); ?>">
                        Created Date
                        <span class="ms-sort-icon <?php echo ($sortKey === 'created_date') ? 'is-active' : ''; ?>">
                          <?php echo h(sortIcon('created_date', $sortKey, $sortDir)); ?>
                        </span>
                      </a>
                    </th>

                    <th>Actions</th>
                  </tr>
                  </thead>

                  <tbody>
                  <?php if (empty($services)): ?>
                    <tr>
                      <td colspan="8" class="ms-empty">You have no services yet.</td>
                    </tr>
                  <?php else: ?>
                    <?php foreach ($services as $s): ?>
                      <?php
                      $sid      = (string)($s["service_id"] ?? "");
                      $title    = (string)($s["title"] ?? "");
                      $category = (string)($s["category"] ?? "");
                      $subcat   = (string)($s["subcategory"] ?? "");
                      $price    = (float)($s["price"] ?? 0);
                      $status   = (string)($s["status"] ?? "Inactive");
                      $featured = (string)($s["featured_status"] ?? "No");
                      $created  = (string)($s["created_date"] ?? "");

                      // FIX: now maps "/uploads/.." into "/project/project1/uploads/.."
                      $img = uiAsset($s["image_1"] ?? "");
                      ?>
                      <tr>
                        <td>
                          <?php if ($img !== ""): ?>
                            <img class="ms-thumb" src="<?php echo e($img); ?>" alt="Service image" />
                          <?php else: ?>
                            <div class="ms-thumb-fallback">No image</div>
                          <?php endif; ?>
                        </td>

                        <td class="ms-left">
                          <a class="ms-title-link" href="service-details.php?id=<?php echo e($sid); ?>">
                            <?php echo e($title); ?>
                          </a>
                        </td>

                        <td class="ms-left">
                          <?php echo e($category); ?>
                          <?php if ($subcat !== ""): ?>
                            <div class="ms-muted"><?php echo e($subcat); ?></div>
                          <?php endif; ?>
                        </td>

                        <td><?php echo e(formatMoney($price)); ?></td>

                        <td>
                          <span class="ms-badge <?php echo ($status === 'Active') ? 'is-active' : 'is-inactive'; ?>">
                            <?php echo e($status); ?>
                          </span>
                        </td>

                        <td>
                          <?php if ($featured === "Yes" && $status === "Active"): ?>
                            <span class="ms-featured">Featured</span>
                          <?php else: ?>
                            —
                          <?php endif; ?>
                        </td>

                        <td><?php echo e(formatDateNice($created)); ?></td>

                        <td>
                          <div class="ms-actions-col">
                            <a class="btn small" href="edit-service.php?id=<?php echo e($sid); ?>">Edit</a>

                            <?php if ($status === "Active"): ?>
                              <form class="ms-inline" method="post" action="my_services_action.php">
                                <input type="hidden" name="action" value="deactivate">
                                <input type="hidden" name="service_id" value="<?php echo e($sid); ?>">
                                <button class="btn small danger" type="submit">Deactivate</button>
                              </form>
                            <?php else: ?>
                              <form class="ms-inline" method="post" action="my_services_action.php">
                                <input type="hidden" name="action" value="activate">
                                <input type="hidden" name="service_id" value="<?php echo e($sid); ?>">
                                <button class="btn small success" type="submit">Activate</button>
                              </form>
                            <?php endif; ?>

                            <?php if ($status === "Active"): ?>
                              <?php if ($featured === "Yes"): ?>
                                <form class="ms-inline" method="post" action="my_services_action.php">
                                  <input type="hidden" name="action" value="unfeature">
                                  <input type="hidden" name="service_id" value="<?php echo e($sid); ?>">
                                  <button class="btn small outline" type="submit">Unfeature</button>
                                </form>
                              <?php else: ?>
                                <form class="ms-inline" method="post" action="my_services_action.php">
                                  <input type="hidden" name="action" value="feature">
                                  <input type="hidden" name="service_id" value="<?php echo e($sid); ?>">
                                  <button class="btn small outline" type="submit">Feature</button>
                                </form>
                              <?php endif; ?>
                            <?php endif; ?>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  <?php endif; ?>
                  </tbody>

                </table>
              </div>
            </section>

          </div>
        </div>

      </div>
    </main>

  </div>
</div>

</body>
</html>
