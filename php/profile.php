<?php
$activePage = "profile";

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

require_once __DIR__ . '/../includes/db.php.inc';
require_once __DIR__ . '/../includes/auth.php.inc';
$pdo = getPDO();

function e(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, "UTF-8");
}

/* Must be logged in */
if (!isLoggedIn()) {
  header('Location: login.php?error=' . urlencode('Please login to view your profile.'));
  exit;
}

$user = $_SESSION['user'] ?? null;
$currentUserId = (string)($user['user_id'] ?? '');
$currentRole   = (string)($user['role'] ?? '');

if ($currentUserId === '') {
  header('Location: login.php?error=' . urlencode('Please login again.'));
  exit;
}

$profileUserId = (string)($_GET['id'] ?? '');
if ($profileUserId === '') {
  $profileUserId = $currentUserId;
}

$viewingSelf = ($profileUserId === $currentUserId);


if (strcasecmp($currentRole, 'Client') === 0) {
} elseif (strcasecmp($currentRole, 'Freelancer') === 0) {
  if (!$viewingSelf) {
    header('Location: contact-freelancer.php');
    exit;
  }
} else {
  header('Location: contact-freelancer.php');
  exit;
}

$cities = [
  "Nablus", "Ramallah", "Hebron", "Jerusalem", "Bethlehem",
  "Jenin", "Tulkarm", "Jericho", "Qalqilya", "Tubas", "Salfit"
];

$countries = [
  "Palestine", "Jordan", "Egypt", "Saudi Arabia", "United Arab Emirates",
  "Qatar", "Kuwait", "Lebanon", "Turkey", "United States", "United Kingdom"
];

function passwordValid(string $p): bool {
  if (strlen($p) < 8) return false;
  if (!preg_match('/[A-Z]/', $p)) return false;
  if (!preg_match('/[a-z]/', $p)) return false;
  if (!preg_match('/[0-9]/', $p)) return false;
  if (!preg_match('/[^A-Za-z0-9]/', $p)) return false;
  return true;
}

/* Name rules: 2–50 alphabetic */
function nameValid(string $n): bool {
  $n = trim($n);
  if (strlen($n) < 2 || strlen($n) > 50) return false;
  return preg_match('/^[A-Za-z]+$/', $n) === 1;
}

/* Title rules: 10–100 */
function titleValid(string $t): bool {
  $t = trim($t);
  return (strlen($t) >= 10 && strlen($t) <= 100);
}

/* Skills optional: max 200 */
function skillsValid(string $s): bool {
  return strlen(trim($s)) <= 200;
}

/* Years optional: 0–50 */
function yearsValid(string $y): bool {
  if ($y === "") return true;
  if (!preg_match('/^[0-9]+$/', $y)) return false;
  $num = (int)$y;
  return ($num >= 0 && $num <= 50);
}

/* Bio rules: 50–500 for freelancers, <=500 for clients */
function bioValid(string $bio, bool $isFreelancer): bool {
  $len = strlen(trim($bio));
  if ($len > 500) return false;
  if ($isFreelancer && $len < 50) return false;
  return true;
}

/* Load target profile user from DB */
$stmt = $pdo->prepare("
  SELECT user_id, first_name, last_name, email, phone, country, city, role,
         profile_photo, registration_date,
         bio, professional_title, skills, years_experience
  FROM users
  WHERE user_id = ?
");
$stmt->execute([$profileUserId]);
$dbUser = $stmt->fetch();

if (!$dbUser) {
  header('Location: contact-freelancer.php');
  exit;
}

/* If client is viewing someone else, ensure target is Freelancer */
if (!$viewingSelf && strcasecmp($currentRole, 'Client') === 0) {
  if (strcasecmp((string)$dbUser["role"], 'Freelancer') !== 0) {
    header('Location: contact-freelancer.php');
    exit;
  }
}

$isFreelancer = ((string)$dbUser["role"] === "Freelancer");

$errors = [];
$success = "";

/* Defaults for form values */
$emailValue   = $dbUser["email"] ?? "";
$firstValue   = $dbUser["first_name"] ?? "";
$lastValue    = $dbUser["last_name"] ?? "";
$phoneValue   = $dbUser["phone"] ?? "";
$countryValue = $dbUser["country"] ?? "";
$cityValue    = $dbUser["city"] ?? "";

$bioValue    = $dbUser["bio"] ?? "";
$titleValue  = $dbUser["professional_title"] ?? "";
$skillsValue = $dbUser["skills"] ?? "";
$yearsValue  = ($dbUser["years_experience"] === null) ? "" : (string)$dbUser["years_experience"];

/* Only allow updates when viewing own profile */
$submitted = ($_SERVER["REQUEST_METHOD"] === "POST");
if ($submitted && !$viewingSelf) {
  header('Location: profile.php?id=' . urlencode($profileUserId));
  exit;
}

if ($submitted && $viewingSelf) {

  // Account fields
  $emailValue = trim($_POST["email"] ?? "");

  $currentPass = (string)($_POST["current_password"] ?? "");
  $newPass     = (string)($_POST["new_password"] ?? "");
  $confirmPass = (string)($_POST["confirm_new_password"] ?? "");

  // Personal fields
  $firstValue   = trim($_POST["first_name"] ?? "");
  $lastValue    = trim($_POST["last_name"] ?? "");
  $phoneValue   = trim($_POST["phone"] ?? "");
  $countryValue = trim($_POST["country"] ?? "");
  $cityValue    = trim($_POST["city"] ?? "");

  // Professional (freelancer only)
  $bioValue    = trim($_POST["bio"] ?? "");
  $titleValue  = trim($_POST["professional_title"] ?? "");
  $skillsValue = trim($_POST["skills"] ?? "");
  $yearsValue  = trim($_POST["years_experience"] ?? "");

  /* ===== Validation ===== */

  // Email
  if ($emailValue === "") {
    $errors["email"] = "Email is required.";
  } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
    $errors["email"] = "Invalid email format.";
  } else {
    $chk = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND user_id <> ?");
    $chk->execute([$emailValue, $profileUserId]);
    if ($chk->fetch()) {
      $errors["email"] = "This email is already registered.";
    }
  }

  // Names
  if ($firstValue === "") {
    $errors["first_name"] = "First Name is required.";
  } elseif (!nameValid($firstValue)) {
    $errors["first_name"] = "First Name must be 2–50 letters only.";
  }

  if ($lastValue === "") {
    $errors["last_name"] = "Last Name is required.";
  } elseif (!nameValid($lastValue)) {
    $errors["last_name"] = "Last Name must be 2–50 letters only.";
  }

  // Phone
  if ($phoneValue === "") {
    $errors["phone"] = "Phone Number is required.";
  } elseif (!preg_match("/^[0-9]{10}$/", $phoneValue)) {
    $errors["phone"] = "Phone Number must be exactly 10 digits (numbers only).";
  }

  // Country
  if ($countryValue === "") {
    $errors["country"] = "Country is required.";
  } elseif (!in_array($countryValue, $countries, true)) {
    $errors["country"] = "Invalid country selection.";
  }

  // City
  if ($cityValue === "") {
    $errors["city"] = "City is required.";
  } elseif (!in_array($cityValue, $cities, true)) {
    $errors["city"] = "Invalid city selection.";
  }

  // Professional fields
  if ($isFreelancer) {

    if ($titleValue === "") {
      $errors["professional_title"] = "Professional Title is required.";
    } elseif (!titleValid($titleValue)) {
      $errors["professional_title"] = "Professional Title must be 10–100 characters.";
    }

    if (!bioValid($bioValue, true)) {
      $errors["bio"] = "Bio must be 50–500 characters for Freelancer.";
    }

    if (!skillsValid($skillsValue)) {
      $errors["skills"] = "Skills must be 200 characters or less.";
    }

    if (!yearsValid($yearsValue)) {
      $errors["years_experience"] = "Years of Experience must be an integer from 0 to 50.";
    }

  } else {
    if (!bioValid($bioValue, false)) {
      $errors["bio"] = "Bio must be 500 characters or less.";
    }
    $titleValue = "";
    $skillsValue = "";
    $yearsValue = "";
  }

  // Password change
  $changingPassword = ($newPass !== "" || $confirmPass !== "");

  if ($changingPassword) {
    if ($currentPass === "") {
      $errors["current_password"] = "Current Password is required to change password.";
    } else {
      $passStmt = $pdo->prepare("SELECT password FROM users WHERE user_id = ?");
      $passStmt->execute([$profileUserId]);
      $hash = $passStmt->fetchColumn();
      if (!$hash || !password_verify($currentPass, $hash)) {
        $errors["current_password"] = "Current Password is incorrect.";
      }
    }

    if ($newPass === "") {
      $errors["new_password"] = "New Password is required.";
    } elseif (!passwordValid($newPass)) {
      $errors["new_password"] = "New Password must be 8+ and include uppercase, lowercase, number, and special character.";
    }

    if ($confirmPass === "") {
      $errors["confirm_new_password"] = "Confirm New Password is required.";
    } elseif ($newPass !== "" && $confirmPass !== $newPass) {
      $errors["confirm_new_password"] = "Passwords do not match.";
    }
  }

  /* Photo upload (optional) */
  $newPhotoPath = $dbUser["profile_photo"];
  $photoVersionToken = null;
  $photoUpdating = (isset($_FILES["profile_photo"]) && $_FILES["profile_photo"]["error"] !== UPLOAD_ERR_NO_FILE);

  if ($photoUpdating) {

    $file = $_FILES["profile_photo"];

    if ($file["error"] !== UPLOAD_ERR_OK) {
      $errors["profile_photo"] = "Photo upload failed. Please try again.";
    } else {
      $maxSize = 2 * 1024 * 1024; // 2MB
      if ($file["size"] > $maxSize) {
        $errors["profile_photo"] = "Photo must be 2MB or less.";
      } else {
        $tmp = $file["tmp_name"];
        $info = getimagesize($tmp);

        if ($info === false) {
          $errors["profile_photo"] = "Invalid image file.";
        } else {
          $width = $info[0];
          $height = $info[1];
          $mime = $info["mime"] ?? "";

          if ($width < 300 || $height < 300) {
            $errors["profile_photo"] = "Photo must be at least 300x300 pixels.";
          } elseif (!in_array($mime, ["image/jpeg", "image/png"], true)) {
            $errors["profile_photo"] = "Only JPG, JPEG, or PNG files are allowed.";
          } else {

            $dir = __DIR__ . "/../uploads/profiles/" . $profileUserId;
            if (!is_dir($dir)) {
              mkdir($dir, 0777, true);
            }

            $dest = $dir . "/profile_photo.jpg";
            $publicPath = "/uploads/profiles/" . $profileUserId . "/profile_photo.jpg";

            if ($mime === "image/jpeg") {
              if (!move_uploaded_file($tmp, $dest)) {
                $errors["profile_photo"] = "Failed to save uploaded photo.";
              } else {
                $newPhotoPath = $publicPath;
                $photoVersionToken = time();
              }
            } else {
              $img = imagecreatefrompng($tmp);
              if (!$img) {
                $errors["profile_photo"] = "Failed to process PNG file.";
              } else {
                $bg = imagecreatetruecolor(imagesx($img), imagesy($img));
                $white = imagecolorallocate($bg, 255, 255, 255);
                imagefill($bg, 0, 0, $white);
                imagecopy($bg, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
                if (!imagejpeg($bg, $dest, 90)) {
                  $errors["profile_photo"] = "Failed to save photo as JPG.";
                } else {
                  $newPhotoPath = $publicPath;
                  $photoVersionToken = time();
                }
                imagedestroy($bg);
                imagedestroy($img);
              }
            }
          }
        }
      }
    }
  }

  /* ===== Update if no errors ===== */
  if (empty($errors)) {

    $params = [];
    $sql = "UPDATE users
            SET email = ?, first_name = ?, last_name = ?, phone = ?, country = ?, city = ?, profile_photo = ?, bio = ?";

    $params[] = $emailValue;
    $params[] = $firstValue;
    $params[] = $lastValue;
    $params[] = $phoneValue;
    $params[] = $countryValue;
    $params[] = $cityValue;
    $params[] = $newPhotoPath;
    $params[] = $bioValue;

    if ($isFreelancer) {
      $sql .= ", professional_title = ?, skills = ?, years_experience = ?";
      $params[] = $titleValue;
      $params[] = $skillsValue;
      $params[] = ($yearsValue === "") ? null : (int)$yearsValue;
    }

    if ($changingPassword) {
      $sql .= ", password = ?";
      $params[] = password_hash($newPass, PASSWORD_DEFAULT);
    }

    $sql .= " WHERE user_id = ?";
    $params[] = $profileUserId;

    $upd = $pdo->prepare($sql);
    $upd->execute($params);

    $_SESSION["user"]["first_name"] = $firstValue;
    $_SESSION["user"]["last_name"]  = $lastValue;
    $_SESSION["user"]["email"]      = $emailValue;
    $_SESSION["user"]["profile_photo"] = $newPhotoPath;
    if ($photoVersionToken !== null) {
      $_SESSION["profile_photo_v"] = $photoVersionToken;
    }

    $success = "Profile updated successfully.";

    // Reload user data
    $stmt->execute([$profileUserId]);
    $dbUser = $stmt->fetch();

    $isFreelancer = ((string)$dbUser["role"] === "Freelancer");

    $emailValue   = $dbUser["email"] ?? "";
    $firstValue   = $dbUser["first_name"] ?? "";
    $lastValue    = $dbUser["last_name"] ?? "";
    $phoneValue   = $dbUser["phone"] ?? "";
    $countryValue = $dbUser["country"] ?? "";
    $cityValue    = $dbUser["city"] ?? "";

    $bioValue    = $dbUser["bio"] ?? "";
    $titleValue  = $dbUser["professional_title"] ?? "";
    $skillsValue = $dbUser["skills"] ?? "";
    $yearsValue  = ($dbUser["years_experience"] === null) ? "" : (string)$dbUser["years_experience"];
  }
}

$totalServices = $activeServices = $featuredServices = $totalOrders = 0;

if ($isFreelancer) {

  $q1 = $pdo->prepare("SELECT COUNT(*) FROM services WHERE freelancer_id = ?");
  $q1->execute([$profileUserId]);
  $totalServices = (int)$q1->fetchColumn();

  $q2 = $pdo->prepare("SELECT COUNT(*) FROM services WHERE freelancer_id = ? AND status = 'Active'");
  $q2->execute([$profileUserId]);
  $activeServices = (int)$q2->fetchColumn();

  $q3 = $pdo->prepare("SELECT COUNT(*) FROM services WHERE freelancer_id = ? AND featured_status = 'Yes'");
  $q3->execute([$profileUserId]);
  $featuredServices = (int)$q3->fetchColumn();

  $q4 = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE freelancer_id = ? AND status = 'Completed'");
  $q4->execute([$profileUserId]);
  $totalOrders = (int)$q4->fetchColumn();
}

/* Profile photo display */
$photo = (string)($dbUser["profile_photo"] ?? "");
$defaultPhoto = "../img/default-avatar.png";
$photoSrc = $defaultPhoto;

if ($photo !== "" && trim($photo) !== "") {


  $clean = trim($photo);
  if (strpos($clean, "/") !== 0) {
    $clean = "/" . ltrim($clean, "/");
  }

  $photoSrc = ".." . $clean;


  $vSession = ($viewingSelf && isset($_SESSION["profile_photo_v"])) ? (int)$_SESSION["profile_photo_v"] : 0;


  $projectRoot = realpath(__DIR__ . "/..");
  $fsPath = $projectRoot . $clean;
  $vFs = (is_file($fsPath)) ? (int)filemtime($fsPath) : 0;

  $v = max($vSession, $vFs);

  if ($v > 0) {
    $photoSrc .= "?v=" . $v;
  }
}

$fullName = trim(($dbUser["first_name"] ?? "") . " " . ($dbUser["last_name"] ?? ""));
$role = $dbUser["role"] ?? "Client";
$memberSince = $dbUser["registration_date"] ?? "";
$memberSinceText = $memberSince ? date("Y-m-d", strtotime($memberSince)) : "-";

$roleClass = ($role === "Freelancer") ? "badge-freelancer" : "badge-client";

/* View-only mode when client views another freelancer */
$viewOnly = (!$viewingSelf && strcasecmp($currentRole, 'Client') === 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo $viewOnly ? "Freelancer Profile" : "My Profile"; ?></title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">

  <?php include __DIR__ . "/../includes/header.php.inc"; ?>

  <div class="app-body">

    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content">

      <div class="profile-grid">

        <!-- LEFT -->
        <section class="profile-left">

          <div class="card profile-card">
            <div class="profile-photo-wrap">

              <img
                class="profile-photo-lg"
                src="<?php echo e($photoSrc); ?>"
                alt="Profile photo"
                onerror="this.onerror=null; this.src='<?php echo e($defaultPhoto); ?>';"
              />

            </div>

            <div class="profile-info">
              <h2 class="profile-name"><?php echo e($fullName); ?></h2>
              <div class="role-badge <?php echo ($role === "Freelancer") ? "badge-freelancer" : "badge-client"; ?>">
                <?php echo e($role); ?>
              </div>
              <p class="profile-email"><?php echo e($dbUser["email"] ?? ""); ?></p>
              <p class="profile-since">Member Since: <?php echo e($memberSinceText); ?></p>
            </div>
          </div>

          <?php if ($isFreelancer): ?>
            <div class="card stats-card">
              <h3 class="stats-title">My Statistics</h3>

              <div class="stats-grid">

                <div class="stat-box">
                  <div class="stat-number"><?php echo (int)$totalServices; ?></div>
                  <div class="stat-label">Total Services</div>
                </div>

                <div class="stat-box stat-active">
                  <div class="stat-number"><?php echo (int)$activeServices; ?></div>
                  <div class="stat-label">Active Services</div>
                </div>

                <div class="stat-box stat-featured <?php echo ($featuredServices >= 3) ? "limit-reached" : ""; ?>">
                  <div class="stat-number"><?php echo (int)$featuredServices; ?>/3</div>
                  <div class="stat-label">Featured Services</div>
                </div>

                <div class="stat-box">
                  <div class="stat-number"><?php echo (int)$totalOrders; ?></div>
                  <div class="stat-label">Total Orders</div>
                </div>

              </div>
            </div>
          <?php endif; ?>

        </section>

        <!-- RIGHT -->
        <section class="profile-right">

          <div class="card profile-form-card">
            <?php if ($viewOnly): ?>

              <h1>Profile Details</h1>

              <?php if (($dbUser["professional_title"] ?? "") !== ""): ?>
                <h2 class="section-title">Professional Title</h2>
                <p><?php echo e((string)$dbUser["professional_title"]); ?></p>
              <?php endif; ?>

              <h2 class="section-title"><?php echo $isFreelancer ? "Bio" : "About"; ?></h2>
              <p><?php echo nl2br(e((string)($dbUser["bio"] ?? ""))); ?></p>

              <?php if ($isFreelancer && ($dbUser["skills"] ?? "") !== ""): ?>
                <h2 class="section-title">Skills</h2>
                <p><?php echo e((string)$dbUser["skills"]); ?></p>
              <?php endif; ?>

              <?php if ($isFreelancer && $dbUser["years_experience"] !== null): ?>
                <h2 class="section-title">Years of Experience</h2>
                <p><?php echo (int)$dbUser["years_experience"]; ?></p>
              <?php endif; ?>

            <?php else: ?>

              <h1>Edit Profile</h1>

              <?php if ($success !== ""): ?>
                <div class="alert success"><?php echo e($success); ?></div>
              <?php endif; ?>

              <form method="post" action="profile.php?id=<?php echo e($profileUserId); ?>" enctype="multipart/form-data">

                <h2 class="section-title">Account Information</h2>

                <label>Email *</label>
                <input type="text" name="email" value="<?php echo e($emailValue); ?>">
                <?php if (isset($errors["email"])): ?>
                  <div class="error"><?php echo e($errors["email"]); ?></div>
                <?php endif; ?>

                <label>Current Password</label>
                <input type="password" name="current_password">
                <?php if (isset($errors["current_password"])): ?>
                  <div class="error"><?php echo e($errors["current_password"]); ?></div>
                <?php endif; ?>

                <label>New Password</label>
                <input type="password" name="new_password">
                <?php if (isset($errors["new_password"])): ?>
                  <div class="error"><?php echo e($errors["new_password"]); ?></div>
                <?php endif; ?>

                <label>Confirm New Password</label>
                <input type="password" name="confirm_new_password">
                <?php if (isset($errors["confirm_new_password"])): ?>
                  <div class="error"><?php echo e($errors["confirm_new_password"]); ?></div>
                <?php endif; ?>

                <h2 class="section-title">Personal Information</h2>

                <label>First Name *</label>
                <input type="text" name="first_name" value="<?php echo e($firstValue); ?>">
                <?php if (isset($errors["first_name"])): ?>
                  <div class="error"><?php echo e($errors["first_name"]); ?></div>
                <?php endif; ?>

                <label>Last Name *</label>
                <input type="text" name="last_name" value="<?php echo e($lastValue); ?>">
                <?php if (isset($errors["last_name"])): ?>
                  <div class="error"><?php echo e($errors["last_name"]); ?></div>
                <?php endif; ?>

                <label>Phone Number *</label>
                <input type="text" name="phone" value="<?php echo e($phoneValue); ?>">
                <?php if (isset($errors["phone"])): ?>
                  <div class="error"><?php echo e($errors["phone"]); ?></div>
                <?php endif; ?>

                <label>Country *</label>
                <select name="country">
                  <option value="">Select Country</option>
                  <?php foreach ($countries as $co): ?>
                    <option value="<?php echo e($co); ?>" <?php echo (trim($countryValue) === $co) ? "selected" : ""; ?>>
                      <?php echo e($co); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <?php if (isset($errors["country"])): ?>
                  <div class="error"><?php echo e($errors["country"]); ?></div>
                <?php endif; ?>

                <label>City *</label>
                <select name="city">
                  <option value="">Select City</option>
                  <?php foreach ($cities as $c): ?>
                    <option value="<?php echo e($c); ?>" <?php echo (trim($cityValue) === $c) ? "selected" : ""; ?>>
                      <?php echo e($c); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <?php if (isset($errors["city"])): ?>
                  <div class="error"><?php echo e($errors["city"]); ?></div>
                <?php endif; ?>

                <label>Profile Photo (JPG/PNG, max 2MB, min 300x300)</label>
                <input type="file" name="profile_photo" accept=".jpg,.jpeg,.png">
                <?php if (isset($errors["profile_photo"])): ?>
                  <div class="error"><?php echo e($errors["profile_photo"]); ?></div>
                <?php endif; ?>

                <?php if ($isFreelancer): ?>
                  <h2 class="section-title">Professional Information</h2>

                  <label>Professional Title *</label>
                  <input type="text" name="professional_title" value="<?php echo e($titleValue); ?>">
                  <?php if (isset($errors["professional_title"])): ?>
                    <div class="error"><?php echo e($errors["professional_title"]); ?></div>
                  <?php endif; ?>

                  <label>Bio / Description *</label>
                  <textarea name="bio" rows="5"><?php echo e($bioValue); ?></textarea>
                  <?php if (isset($errors["bio"])): ?>
                    <div class="error"><?php echo e($errors["bio"]); ?></div>
                  <?php endif; ?>

                  <label>Skills (optional, comma-separated)</label>
                  <input type="text" name="skills" value="<?php echo e($skillsValue); ?>">
                  <?php if (isset($errors["skills"])): ?>
                    <div class="error"><?php echo e($errors["skills"]); ?></div>
                  <?php endif; ?>

                  <label>Years of Experience (optional)</label>
                  <input type="text" name="years_experience" value="<?php echo e($yearsValue); ?>">
                  <?php if (isset($errors["years_experience"])): ?>
                    <div class="error"><?php echo e($errors["years_experience"]); ?></div>
                  <?php endif; ?>

                <?php else: ?>
                  <h2 class="section-title">About</h2>
                  <label>Bio (optional)</label>
                  <textarea name="bio" rows="4"><?php echo e($bioValue); ?></textarea>
                  <?php if (isset($errors["bio"])): ?>
                    <div class="error"><?php echo e($errors["bio"]); ?></div>
                  <?php endif; ?>
                <?php endif; ?>

                <div class="buttons-single">
                  <button class="btn btn-primary full" type="submit">Save Changes</button>
                </div>

              </form>

            <?php endif; ?>
          </div>

        </section>

      </div>

    </main>
  </div>

  <?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>
