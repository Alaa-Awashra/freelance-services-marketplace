<?php
declare(strict_types=1); // Enforce strict types for better type safety - from the IDE

if (!function_exists('startSessionWithTimeout')) { // Making sure in case I included this file multiple times, it won't cause redeclaration errors
  function startSessionWithTimeout(): void
  {
    if (session_status() === PHP_SESSION_NONE) { // Only start session if not already started, to avoid warnings

      $params = session_get_cookie_params(); // This whole part was IDE recommended cuz my browser kept crashing due to some session cookie issues, so I added it to ensure proper session cookie settings
      session_set_cookie_params([
        "lifetime" => $params["lifetime"] ?? 0,
        "path"     => "/",
        "domain"   => $params["domain"] ?? "",
        "secure"   => $params["secure"] ?? false,
        "httponly" => $params["httponly"] ?? true,
        "samesite" => "Lax"
      ]);
      session_start();
    }


    $timeoutSeconds = 24 * 60 * 60;

    if (isset($_SESSION["last_activity"]) && is_numeric($_SESSION["last_activity"])) {
      if ((time() - (int)$_SESSION["last_activity"]) > $timeoutSeconds) {
        session_unset();
        session_destroy();

        // restart session
        session_start();
      }
    }

    $_SESSION["last_activity"] = time();
  }
}

if (!function_exists('isLoggedIn')) {
  function isLoggedIn(): bool
  {
    return isset($_SESSION["is_auth"])
      && $_SESSION["is_auth"] === true
      && isset($_SESSION["user"])
      && is_array($_SESSION["user"]);
  }
}

if (!function_exists('currentUser')) {
  function currentUser(): ?array
  {
    return (isset($_SESSION["user"]) && is_array($_SESSION["user"])) ? $_SESSION["user"] : null;
  }
}

if (!function_exists('requireLogin')) {
  function requireLogin(): void
  {
    if (!isLoggedIn()) {
      header("Location: login.php");
      exit;
    }
  }
}

if (!function_exists('requireFreelancer')) {
  function requireFreelancer(): void
  {
    $u = currentUser();
    $isAuth = isset($_SESSION['is_auth']) && $_SESSION['is_auth'] === true && is_array($u);
    $role = (string)($u['role'] ?? '');

    if (!$isAuth || strcasecmp($role, 'Freelancer') !== 0) {
      $_SESSION['flash_error'] = 'Please login as freelancer.';
      header('Location: login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'dashboard.php'));
      exit;
    }
  }
}

if (!function_exists('requireClient')) {
  function requireClient(): void {
    $u = currentUser();
    $isAuth = isset($_SESSION['is_auth']) && $_SESSION['is_auth'] === true && is_array($u);
    $role = (string)($u['role'] ?? '');

    if (!$isAuth || strcasecmp($role, 'Client') !== 0) {
      $_SESSION['flash_error'] = 'Please login as client to checkout.';
      header('Location: login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'checkout.php'));
      exit;
    }
  }
}
if (!function_exists('currentUserId')) {
  function currentUserId(): int
  {
    $u = currentUser();

    if (is_array($u)) {
      if (isset($u['user_id']) && is_numeric($u['user_id'])) {
        return (int)$u['user_id'];
      }
      if (isset($u['id']) && is_numeric($u['id'])) {
        return (int)$u['id'];
      }
      if (isset($u['ssn']) && is_numeric($u['ssn'])) {
        return (int)$u['ssn'];
      }
    }

    return 0;
  }
}

if (!function_exists('currentRole')) {
  function currentRole(): string
  {
    $u = currentUser();
    return is_array($u) ? (string)($u['role'] ?? '') : '';
  }
}
