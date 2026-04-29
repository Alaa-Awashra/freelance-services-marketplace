<?php

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

if (function_exists("startSessionWithTimeout")) {
  startSessionWithTimeout();
} else {
  if (session_status() === PHP_SESSION_NONE) {
    session_start();
  }
}

$activePage = "browse";

$pdo = getPDO();

function e(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, "UTF-8");
}

function assetUrl(string $path): string
{
  $path = trim($path);
  if ($path === "") return "";

  $webDir = str_replace("\\", "/", dirname($_SERVER["SCRIPT_NAME"] ?? "/"));

  $root = preg_replace('#/(php|pages)$#', '', $webDir);
  if ($root === null) $root = "";

  $path = ltrim($path, "/");

  return rtrim($root, "/") . "/" . $path;
}

$q        = trim($_GET["q"] ?? "");
$category = trim($_GET["category"] ?? "");
$sort     = trim($_GET["sort"] ?? "newest");

$perPage = (int)($_GET["per"] ?? 12);
if (!in_array($perPage, [12, 15, 20], true)) $perPage = 12;

$page = (int)($_GET["page"] ?? 1);
if ($page < 1) $page = 1;

$orderBy = "s.created_date DESC";
if ($sort === "oldest")     $orderBy = "s.created_date ASC";
if ($sort === "price_low")  $orderBy = "s.price ASC";
if ($sort === "price_high") $orderBy = "s.price DESC";

$where  = ["s.status = 'Active'"];
$params = [];

if ($q !== "") {
  $where[] = "(s.title LIKE ? OR s.description LIKE ?)";
  $like = "%" . $q . "%";
  $params[] = $like;
  $params[] = $like;
}

if ($category !== "") {
  $where[] = "s.category = ?";
  $params[] = $category;
}

$whereSql = implode(" AND ", $where);

$categories = [];
try {
  $stmt = $pdo->query("SELECT DISTINCT category FROM services WHERE status = 'Active' ORDER BY category ASC");
  $categories = $stmt->fetchAll();
} catch (Throwable $t) {
  $categories = [];
}

$total = 0;
try {
  $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM services s WHERE $whereSql");
  $stmt->execute($params);
  $total = (int)($stmt->fetch()["c"] ?? 0);
} catch (Throwable $t) {
  $total = 0;
}

$totalPages = (int)ceil($total / $perPage);
if ($totalPages < 1) $totalPages = 1;
if ($page > $totalPages) $page = $totalPages;

$offset = ($page - 1) * $perPage;

$services = [];
try {
  $sql = "
    SELECT
      s.service_id, s.title, s.category, s.subcategory, s.price, s.created_date,
      s.featured_status, s.image_1,
      u.user_id AS freelancer_id,
      u.first_name, u.last_name, u.profile_photo
    FROM services s
    JOIN users u ON u.user_id = s.freelancer_id
    WHERE $whereSql
    ORDER BY $orderBy
    LIMIT $perPage OFFSET $offset
  ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $services = $stmt->fetchAll();
} catch (Throwable $t) {
  $services = [];
}

$featuredServices = [];
try {
  $sqlF = "
    SELECT
      s.service_id, s.title, s.category, s.subcategory, s.price, s.created_date,
      s.featured_status, s.image_1,
      u.user_id AS freelancer_id,
      u.first_name, u.last_name, u.profile_photo
    FROM services s
    JOIN users u ON u.user_id = s.freelancer_id
    WHERE $whereSql AND s.featured_status = 'Yes'
    ORDER BY s.created_date DESC
    LIMIT 4
  ";
  $stmt = $pdo->prepare($sqlF);
  $stmt->execute($params);
  $featuredServices = $stmt->fetchAll();
} catch (Throwable $t) {
  $featuredServices = [];
}

function buildUrl(array $overrides = []): string {
  $base = "browse_services.php";
  $current = [
    "q" => $_GET["q"] ?? "",
    "category" => $_GET["category"] ?? "",
    "sort" => $_GET["sort"] ?? "newest",
    "per" => $_GET["per"] ?? 12,
    "page" => $_GET["page"] ?? 1,
  ];
  foreach ($overrides as $k => $v) {
    $current[$k] = $v;
  }
  foreach ($current as $k => $v) {
    if ($v === "" || $v === null) unset($current[$k]);
  }
  return $base . (empty($current) ? "" : "?" . http_build_query($current));
}

$filtersLabel = "";
if ($q !== "" && $category !== "") {
  $filtersLabel = "Search results for '" . $q . "' in " . $category;
} elseif ($q !== "") {
  $filtersLabel = "Search results for '" . $q . "'";
} elseif ($category !== "") {
  $filtersLabel = "Category: " . $category;
} else {
  $filtersLabel = "All Services";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Browse Services</title>
  <link rel="stylesheet" href="../css/style.css" />
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . "/../includes/header.php.inc"; ?>

  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content browse-page">
      <div class="browse-card">


      <div class="browse-container">

        <h1 class="heading-primary">Browse Services</h1>

        <!-- Filters -->
        <div class="form-container">
          <div class="form-section">
            <div class="form-section-title">Filters</div>

            <form class="filters-form" method="get" action="browse_services.php">

              <div class="form-group">
                <label class="form-label" for="q">Search</label>
                <input
                  class="form-input"
                  id="q"
                  type="text"
                  name="q"
                  placeholder="Search by title or description..."
                  value="<?php echo e($q); ?>"
                />
              </div>

              <div class="form-group">
                <label class="form-label" for="category">Category</label>
                <select class="form-select" id="category" name="category">
                  <option value="">All Categories</option>
                  <?php foreach ($categories as $c): ?>
                    <?php $catOpt = (string)($c["category"] ?? ""); ?>
                    <?php if ($catOpt !== ""): ?>
                      <option value="<?php echo e($catOpt); ?>" <?php echo ($category === $catOpt) ? "selected" : ""; ?>>
                        <?php echo e($catOpt); ?>
                      </option>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="form-group">
                <label class="form-label" for="sort">Sort</label>
                <select class="form-select" id="sort" name="sort">
                  <option value="newest" <?php echo ($sort === "newest") ? "selected" : ""; ?>>Newest</option>
                  <option value="oldest" <?php echo ($sort === "oldest") ? "selected" : ""; ?>>Oldest</option>
                  <option value="price_low" <?php echo ($sort === "price_low") ? "selected" : ""; ?>>Price: Low to High</option>
                  <option value="price_high" <?php echo ($sort === "price_high") ? "selected" : ""; ?>>Price: High to Low</option>
                </select>
              </div>

              <div class="form-group">
                <label class="form-label" for="per">Per Page</label>
                <select class="form-select" id="per" name="per">
                  <option value="12" <?php echo ($perPage === 12) ? "selected" : ""; ?>>12</option>
                  <option value="15" <?php echo ($perPage === 15) ? "selected" : ""; ?>>15</option>
                  <option value="20" <?php echo ($perPage === 20) ? "selected" : ""; ?>>20</option>
                </select>
              </div>

              <input type="hidden" name="page" value="1" />

              <div class="form-actions">
                <button class="btn btn-primary" type="submit">Apply</button>
                <a class="btn btn-secondary" href="browse_services.php">Show All Services</a>

                <?php if ($category !== ""): ?>
                  <a class="btn btn-secondary" href="<?php echo e(buildUrl(["category" => "", "page" => 1])); ?>">
                    Show All Categories
                  </a>
                <?php endif; ?>
              </div>

            </form>
          </div>
        </div>

        <!-- Featured services -->
        <?php if (!empty($featuredServices)): ?>
          <section class="services-section featured-services">
            <h2 class="heading-secondary">Featured Services</h2>

            <div class="service-grid">
              <?php foreach ($featuredServices as $s): ?>
                <?php
                $sid   = (string)($s["service_id"] ?? "");
                $img   = assetUrl((string)($s["image_1"] ?? ""));
                $fn    = trim((string)($s["first_name"] ?? "") . " " . (string)($s["last_name"] ?? ""));
                $photo = assetUrl((string)($s["profile_photo"] ?? ""));
                $avatar = ($photo !== "" && $photo !== "/") ? $photo : assetUrl("img/default-avatar.png");
                $cat   = (string)($s["category"] ?? "");
                $price = number_format((float)($s["price"] ?? 0), 2);

                $fallbackImg = "../assets/images/no-image.png";
                $finalImg = ($img !== "" && $img !== "/") ? $img : $fallbackImg;
                ?>

                <a class="service-card-link" href="service-details.php?id=<?php echo e($sid); ?>">
                  <div class="service-card service-card-featured">

                    <?php if ((string)($s["featured_status"] ?? "") === "Yes"): ?>
                      <span class="featured-badge">Featured</span>
                    <?php endif; ?>

                    <img src="<?php echo e($finalImg); ?>" alt="Service image" />

                    <div class="service-body">
                      <div class="service-title"><?php echo e((string)($s["title"] ?? "")); ?></div>

                      <div class="service-freelancer">
                        <img class="avatar" src="<?php echo e($avatar); ?>" alt="Profile photo">
                        <span><?php echo e($fn !== "" ? $fn : "Freelancer"); ?></span>
                      </div>


                      <div class="service-category"><?php echo e($cat); ?></div>

                      <div class="service-price">Starting at $<?php echo e($price); ?></div>
                    </div>

                  </div>
                </a>

              <?php endforeach; ?>
            </div>
          </section>


          <div class="services-divider"></div>
        <?php endif; ?>

        <!-- All services -->
        <section class="services-section all-services">
          <h2 class="heading-secondary">
            All Services <span class="text-muted">(<?php echo (int)$total; ?>)</span>
          </h2>

          <?php if (empty($services)): ?>

            <div class="message-info">
              No services found. Try changing your search or filters.
              <div class="form-actions">
                <a class="btn btn-secondary" href="browse_services.php">Show All Services</a>
              </div>
            </div>

          <?php else: ?>

            <div class="service-grid">
              <?php foreach ($services as $s): ?>
                <?php
                $sid   = (string)($s["service_id"] ?? "");
                $img   = assetUrl((string)($s["image_1"] ?? ""));
                $fn    = trim((string)($s["first_name"] ?? "") . " " . (string)($s["last_name"] ?? ""));
                $photo = assetUrl((string)($s["profile_photo"] ?? ""));
                $avatar = ($photo !== "" && $photo !== "/") ? $photo : assetUrl("img/default-avatar.png");
                $cat   = (string)($s["category"] ?? "");
                $price = number_format((float)($s["price"] ?? 0), 2);

                $fallbackImg = "../assets/images/no-image.png";
                $finalImg = ($img !== "" && $img !== "/") ? $img : $fallbackImg;
                ?>

                <a class="service-card-link" href="service-details.php?id=<?php echo e($sid); ?>">
                  <div class="service-card">

                    <?php if ((string)($s["featured_status"] ?? "") === "Yes"): ?>
                      <span class="featured-badge">Featured</span>
                    <?php endif; ?>

                    <img src="<?php echo e($finalImg); ?>" alt="Service image" />

                    <div class="service-body">
                      <div class="service-title"><?php echo e((string)($s["title"] ?? "")); ?></div>

                      <div class="service-freelancer">
                        <img class="avatar" src="<?php echo e($avatar); ?>" alt="Profile photo">
                        <span><?php echo e($fn !== "" ? $fn : "Freelancer"); ?></span>
                      </div>


                      <div class="service-category"><?php echo e($cat); ?></div>

                      <div class="service-price">Starting at $<?php echo e($price); ?></div>
                    </div>

                  </div>
                </a>

              <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
              <div class="pagination">
                <?php
                $prevDisabled = ($page <= 1);
                $nextDisabled = ($page >= $totalPages);
                ?>

                <?php if ($prevDisabled): ?>
                  <span class="pagination-btn pagination-disabled">Previous</span>
                <?php else: ?>
                  <a class="pagination-btn" href="<?php echo e(buildUrl(["page" => $page - 1])); ?>">Previous</a>
                <?php endif; ?>

                <?php
                $start = max(1, $page - 3);
                $end   = min($totalPages, $page + 3);

                if ($start > 1) {
                  echo '<a class="pg-num" href="' . e(buildUrl(["page" => 1])) . '">1</a>';
                  if ($start > 2) echo '<span class="text-muted">…</span>';
                }

                for ($i = $start; $i <= $end; $i++) {
                  if ($i === $page) {
                    echo '<span class="pg-num pg-active">' . (int)$i . '</span>';
                  } else {
                    echo '<a class="pg-num" href="' . e(buildUrl(["page" => $i])) . '">' . (int)$i . '</a>';
                  }
                }

                if ($end < $totalPages) {
                  if ($end < $totalPages - 1) echo '<span class="text-muted">…</span>';
                  echo '<a class="pg-num" href="' . e(buildUrl(["page" => $totalPages])) . '">' . (int)$totalPages . '</a>';
                }
                ?>

                <?php if ($nextDisabled): ?>
                  <span class="pagination-btn pagination-disabled">Next</span>
                <?php else: ?>
                  <a class="pagination-btn" href="<?php echo e(buildUrl(["page" => $page + 1])); ?>">Next</a>
                <?php endif; ?>
              </div>
            <?php endif; ?>

          <?php endif; ?>
        </section>

      </div>
      </div>
    </main>
  </div>

  <?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>

</div>

</body>
</html>
