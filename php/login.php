<?php


$activePage = "login";

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();

if (!isset($_SESSION["login_attempts"])) {
  $_SESSION["login_attempts"] = [];
}

$errors = [];
$emailValue = "";

function e(string $v): string {
  return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

function attemptKey(string $email): string {
  return strtolower(trim($email));
}

function cleanupAttempts(string $key): void {
  $window = 15 * 60; // 15 minutes
  $now = time();

  if (!isset($_SESSION["login_attempts"][$key])) return;

  $timestamps = $_SESSION["login_attempts"][$key]["timestamps"] ?? [];
  $filtered = [];

  foreach ($timestamps as $ts) {
    if (($now - $ts) <= $window) {
      $filtered[] = $ts;
    }
  }

  $_SESSION["login_attempts"][$key]["timestamps"] = $filtered;
}

function isLocked(string $key): array {
  // returns [bool locked, int minutesLeft]
  if (!isset($_SESSION["login_attempts"][$key])) return [false, 0];

  $lockUntil = $_SESSION["login_attempts"][$key]["lock_until"] ?? 0;
  $now = time();

  if ($lockUntil > $now) {
    $mins = (int) ceil(($lockUntil - $now) / 60);
    return [true, $mins];
  }

  return [false, 0];
}

function recordFailure(string $key): void {
  $now = time();

  if (!isset($_SESSION["login_attempts"][$key])) {
    $_SESSION["login_attempts"][$key] = [
      "timestamps" => [],
      "lock_until" => 0
    ];
  }

  $_SESSION["login_attempts"][$key]["timestamps"][] = $now;

  cleanupAttempts($key);

  $count = count($_SESSION["login_attempts"][$key]["timestamps"]);

  if ($count >= 5) {
    $_SESSION["login_attempts"][$key]["lock_until"] = $now + (30 * 60); // 30 minutes
  }
}

function resetFailures(string $key): void {
  unset($_SESSION["login_attempts"][$key]);
}

$submitted = ($_SERVER["REQUEST_METHOD"] === "POST");

if ($submitted) {

  $emailValue = trim($_POST["email"] ?? "");
  $password = (string) ($_POST["password"] ?? "");

  // Email: required + valid format
  // Password: required (no format validation on login)
  if ($emailValue === "") {
    $errors["email"] = "Email is required.";
  } elseif (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
    $errors["email"] = "Invalid email format.";
  }

  if ($password === "") {
    $errors["password"] = "Password is required.";
  }

  if (empty($errors)) {

    $key = attemptKey($emailValue);
    cleanupAttempts($key);

    // Lock check
    [$locked, $minutesLeft] = isLocked($key);
    if ($locked) {

      $errors["general"] = "Account temporarily locked. Please try again in {$minutesLeft} minutes.";

    } else {

      // Fetch user by email
      $stmt = $pdo->prepare("
        SELECT user_id, first_name, last_name, email, password, role, status, profile_photo
        FROM users
        WHERE email = ?
      ");
      $stmt->execute([$emailValue]);
      $user = $stmt->fetch();

      $valid = false;

      if ($user) {
        $isPassOk = password_verify($password, $user["password"]);
        $isActive = (($user["status"] ?? "") === "Active");
        if ($isPassOk && $isActive) {
          $valid = true;
        }
      }

      if (!$valid) {

        recordFailure($key);
        cleanupAttempts($key);

        $attemptCount = count($_SESSION["login_attempts"][$key]["timestamps"] ?? []);
        $remaining = 5 - $attemptCount;

        // Generic error message required
        if ($attemptCount >= 3 && $remaining > 0) {
          $errors["general"] = "Invalid email or password. Remaining attempts: {$remaining}";
        } else {
          $errors["general"] = "Invalid email or password";
        }

      } else {


        resetFailures($key);

        $_SESSION["is_auth"] = true;


        $_SESSION["user"] = [
          "user_id" => $user["user_id"],
          "first_name" => $user["first_name"],
          "last_name" => $user["last_name"],
          "email" => $user["email"],
          "role" => $user["role"],
          "profile_photo" => $user["profile_photo"]
        ];


        if ($user["role"] === "Client") {
          if (!isset($_SESSION["cart"])) {
            $_SESSION["cart"] = [];
          }
        }


        if ($user["role"] === "Client") {
          header("Location: browse_services.php");
          exit;
        } else {
          header("Location: dashboard.php");
          exit;
        }
      }
    }
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <?php include __DIR__ . "/../includes/header.php.inc"; ?>
  <div class="app-body">

    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>

    <main class="main-content main-center">
      <div class="container">

        <div class="card card-small">
        <h1>Login to Your Account</h1>

          <?php if (isset($errors["general"])): ?>
            <div class="alert alert-danger"><?php echo e($errors["general"]); ?></div>
          <?php endif; ?>

          <form class="auth-form" method="post" action="login.php">

            <div class="form-field">
              <label for="email">Email *</label>
              <input
                id="email"
                type="text"
                name="email"
                value="<?php echo e($emailValue); ?>"
                placeholder="name@example.com"
                autocomplete="email"
              >
              <?php if ($submitted && isset($errors["email"])): ?>
                <div class="error-text"><?php echo e($errors["email"]); ?></div>
              <?php endif; ?>
            </div>

            <div class="form-field">
              <label for="password">Password *</label>
              <input
                id="password"
                type="password"
                name="password"
                placeholder="At least 8 characters"
                autocomplete="current-password"
              >
              <?php if ($submitted && isset($errors["password"])): ?>
                <div class="error-text"><?php echo e($errors["password"]); ?></div>
              <?php endif; ?>
            </div>

            <div class="form-row">
              <label class="remember">
                <input type="checkbox" name="remember_me">
                Remember Me
              </label>
              <a class="link" href="#">Forgot password?</a>
            </div>

            <div class="buttons-single">
              <button class="btn btn-primary btn-block" type="submit">Login</button>
            </div>

          </form>

          <p class="helper-text">
            Don't have an account? <a class="link" href="register.php">Sign up</a>
          </p>
        </div>

      </div>
    </main>
  </div>

  <?php require_once __DIR__ . "/../includes/footer.php.inc"; ?>
</div>

</body>
</html>

