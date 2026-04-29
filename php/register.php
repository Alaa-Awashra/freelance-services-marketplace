<?php
require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";


startSessionWithTimeout();

$activePage = "register";

$errors = [];
$success = "";

$cities = [
  "Nablus", "Ramallah", "Hebron", "Jerusalem", "Bethlehem",
  "Jenin", "Tulkarm", "Jericho", "Qalqilya", "Tubas", "Salfit"
];

$fullName = "";
$email = "";
$phone = "";
$country = "";
$city = "";
$role = "";
$bio = "";
$ageOk = false;

function e(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}


function fullNameValid(string $name): bool {
  if (strlen($name) < 2 || strlen($name) > 50) return false;
  if (!preg_match('/^[A-Za-z ]+$/', $name)) return false;
  $name = trim(preg_replace('/\s+/', ' ', $name));
  return strpos($name, " ") !== false;
}


function passwordValid(string $p): bool {
  if (strlen($p) < 8) return false;
  if (!preg_match('/[A-Z]/', $p)) return false;
  if (!preg_match('/[a-z]/', $p)) return false;
  if (!preg_match('/[0-9]/', $p)) return false;
  if (!preg_match('/[^A-Za-z0-9]/', $p)) return false;
  return true;
}

function splitName(string $name): array {
  $name = trim(preg_replace("/\s+/", " ", $name));
  $parts = explode(" ", $name);

  $first = $parts[0] ?? "";
  $last = $parts[count($parts) - 1] ?? "";

  return [$first, $last];
}


function generateUserId(PDO $pdo): string {
  do {
    $id = (string) random_int(1000000000, 9999999999);
    $check = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ?");
    $check->execute([$id]);
    $exists = $check->fetchColumn();
  } while ($exists);

  return $id;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

  $fullName = trim($_POST["full_name"] ?? "");
  $email    = trim($_POST["email"] ?? "");
  $pass     = (string)($_POST["password"] ?? "");
  $confirm  = (string)($_POST["confirm_password"] ?? "");
  $phone    = trim($_POST["phone"] ?? "");
  $country  = trim($_POST["country"] ?? "");
  $city     = trim($_POST["city"] ?? "");
  $role     = isset($_POST["role"]) ? trim((string)$_POST["role"]) : "";
  $bio      = trim($_POST["bio"] ?? "");
  $ageOk    = isset($_POST["age_ok"]);

  // Full Name
  if ($fullName === "") {
    $errors["full_name"] = "Full Name is required.";
  } elseif (!fullNameValid($fullName)) {
    $errors["full_name"] = "Full Name must be 2–50 letters/spaces only and include first and last name.";
  }

  // Email
  if ($email === "") {
    $errors["email"] = "Email is required.";
  } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors["email"] = "Invalid email format.";
  }

  // Password
  if ($pass === "") {
    $errors["password"] = "Password is required.";
  } elseif (!passwordValid($pass)) {
    $errors["password"] = "Password must be 8+ and include uppercase, lowercase, number, and special character.";
  }

  // Confirm Password
  if ($confirm === "") {
    $errors["confirm_password"] = "Confirm Password is required.";
  } elseif ($pass !== "" && $confirm !== $pass) {
    $errors["confirm_password"] = "Passwords do not match.";
  }

  // Phone
  if ($phone === "") {
    $errors["phone"] = "Phone Number is required.";
  } elseif (!preg_match("/^[0-9]{10}$/", $phone)) {
    $errors["phone"] = "Phone Number must be exactly 10 digits (numbers only).";
  }

  // Country
  if ($country === "") {
    $errors["country"] = "Country is required.";
  }

  // City dropdown validation
  if ($city === "") {
    $errors["city"] = "City is required.";
  } elseif (!in_array($city, $cities, true)) {
    $errors["city"] = "Invalid city selection.";
  }

  // Role
  if ($role === "") {
    $errors["role"] = "Account Type is required.";
  } elseif ($role !== "Client" && $role !== "Freelancer") {
    $errors["role"] = "Invalid account type selection.";
  }

  // Bio rules
  if (strlen($bio) > 500) {
    $errors["bio"] = "Bio must be 500 characters or less.";
  } elseif ($role === "Freelancer" && $bio === "") {
    $errors["bio"] = "Bio is required for Freelancer accounts.";
  }

  // Age checkbox required
  if (!$ageOk) {
    $errors["age_ok"] = "You must confirm you are 18+ years old.";
  }

  // Unique email check
  if (empty($errors)) {
    $stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
      $errors["email"] = "This email is already registered.";
    }
  }

  if (empty($errors)) {

    [$firstName, $lastName] = splitName($fullName);
    $userId = generateUserId($pdo);
    $hash = password_hash($pass, PASSWORD_DEFAULT);

    $rating = 0.0;

    $insert = $pdo->prepare("
      INSERT INTO users
      (user_id, first_name, last_name, email, password, phone, country, city, role, status, profile_photo, bio, rating)
      VALUES
      (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', NULL, ?, ?)
    ");

    $insert->execute([
      $userId,
      $firstName,
      $lastName,
      $email,
      $hash,
      $phone,
      $country,
      $city,
      $role,
      $bio,
      $rating
    ]);

    $success = "Account created successfully! Please login.";
    header("Refresh:2; url=login.php");

    $fullName = $email = $phone = $country = $city = $role = $bio = "";
    $ageOk = false;
  }
}
$roleValue = $role;
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Register</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">

    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content main-center">

      <div class="card card-small">
        <h1>Create Your Account</h1>

        <?php if ($success !== ""): ?>
          <div class="alert alert-success"><?php echo e($success); ?></div>
          <p class="helper-text">Redirecting to login...</p>
        <?php endif; ?>

        <form class="auth-form" method="post" action="register.php">

          <h2 class="section-title">Personal Information</h2>

          <div class="form-field">
            <label for="full_name">Full Name *</label>
            <input
              id="full_name"
              type="text"
              name="full_name"
              value="<?php echo e($fullName); ?>"
              placeholder="e.g., Alaa Awashra"
              class="<?php echo isset($errors['full_name']) ? 'input-error' : ''; ?>"
            >
            <?php if (isset($errors["full_name"])): ?>
              <div class="error-text"><?php echo e($errors["full_name"]); ?></div>
            <?php endif; ?>
          </div>

          <div class="form-field">
            <label for="email">Email *</label>
            <input
              id="email"
              type="text"
              name="email"
              value="<?php echo e($email); ?>"
              placeholder="e.g., Alaa@example.com"
              class="<?php echo isset($errors['email']) ? 'input-error' : ''; ?>"
            >
            <?php if (isset($errors["email"])): ?>
              <div class="error-text"><?php echo e($errors["email"]); ?></div>
            <?php endif; ?>
          </div>

          <div class="form-field">
            <label for="phone">Phone Number *</label>
            <input
              id="phone"
              type="text"
              name="phone"
              value="<?php echo e($phone); ?>"
              placeholder="10 digits only"
              class="<?php echo isset($errors['phone']) ? 'input-error' : ''; ?>"
            >
            <?php if (isset($errors["phone"])): ?>
              <div class="error-text"><?php echo e($errors["phone"]); ?></div>
            <?php endif; ?>
          </div>

          <div class="form-field">
            <label for="country">Country *</label>
            <input
              id="country"
              type="text"
              name="country"
              value="<?php echo e($country); ?>"
              placeholder="e.g., Palestine"
              class="<?php echo isset($errors['country']) ? 'input-error' : ''; ?>"
            >
            <?php if (isset($errors["country"])): ?>
              <div class="error-text"><?php echo e($errors["country"]); ?></div>
            <?php endif; ?>
          </div>

          <div class="form-field">
            <label for="city">City *</label>
            <select
              id="city"
              name="city"
              class="<?php echo isset($errors['city']) ? 'input-error' : ''; ?>"
            >
              <option value="">Select City</option>
              <?php foreach ($cities as $c): ?>
                <option value="<?php echo e($c); ?>" <?php echo ($city === $c) ? "selected" : ""; ?>>
                  <?php echo e($c); ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (isset($errors["city"])): ?>
              <div class="error-text"><?php echo e($errors["city"]); ?></div>
            <?php endif; ?>
          </div>

          <h2 class="section-title">Account Security</h2>

          <div class="form-field">
            <label for="password">Password *</label>
            <input
              id="password"
              type="password"
              name="password"
              placeholder="Min 8 + upper/lower/number/special"
              class="<?php echo isset($errors['password']) ? 'input-error' : ''; ?>"
            >
            <?php if (isset($errors["password"])): ?>
              <div class="error-text"><?php echo e($errors["password"]); ?></div>
            <?php endif; ?>
          </div>

          <div class="form-field">
            <label for="confirm_password">Confirm Password *</label>
            <input
              id="confirm_password"
              type="password"
              name="confirm_password"
              class="<?php echo isset($errors['confirm_password']) ? 'input-error' : ''; ?>"
            >
            <?php if (isset($errors["confirm_password"])): ?>
              <div class="error-text"><?php echo e($errors["confirm_password"]); ?></div>
            <?php endif; ?>
          </div>

          <h2 class="section-title">Account Type</h2>

          <div class="form-field">
            <label>Role *</label>

            <div class="role-radio-group">
              <label class="role-radio-option">
                <input
                  type="radio"
                  name="role"
                  value="Client"
                  <?php echo (($role ?? '') === 'Client') ? 'checked' : ''; ?>
                  required
                >
                <span class="role-radio-text">Client</span>
              </label>

              <label class="role-radio-option">
                <input
                  type="radio"
                  name="role"
                  value="Freelancer"
                  <?php echo (($role ?? '') === 'Freelancer') ? 'checked' : ''; ?>
                  required
                >
                <span class="role-radio-text">Freelancer</span>
              </label>
            </div>

            <?php if (isset($errors['role'])): ?>
              <div class="error-text"><?php echo e($errors['role']); ?></div>
            <?php endif; ?>

          </div>

          <div class="form-field">
            <label for="bio">Bio/About (Freelancer required)</label>
            <textarea
              id="bio"
              name="bio"
              maxlength="500"
              placeholder="Write about yourself..."
              class="<?php echo isset($errors['bio']) ? 'input-error' : ''; ?>"
            ><?php echo e($bio); ?></textarea>
            <?php if (isset($errors["bio"])): ?>
              <div class="error-text"><?php echo e($errors["bio"]); ?></div>
            <?php endif; ?>
          </div>

          <div class="checkbox-row">
            <label class="remember">
              <input type="checkbox" name="age_ok" <?php echo $ageOk ? "checked" : ""; ?>>
              I am 18+ years old *
            </label>
          </div>
          <?php if (isset($errors["age_ok"])): ?>
            <div class="error-text"><?php echo e($errors["age_ok"]); ?></div>
          <?php endif; ?>

          <div class="buttons-row">
            <a class="btn btn-secondary" href="../php/browse_services.php">Cancel</a>
            <button class="btn btn-primary" type="submit">Create Account</button>
          </div>

        </form>
      </div>

    </main>
  </div>

  <?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>

