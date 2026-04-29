<?php

require_once __DIR__ . "/../includes/auth.php.inc";
startSessionWithTimeout();
requireLogin();

$user = currentUser();
if (($user["role"] ?? "") !== "Freelancer") {
  header("Location: browse_services.php");
  exit;
}

$activePage = "dashboard";
include __DIR__ . "/../includes/header.php.inc";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard</title>
  <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<div class="app-shell">
  <div class="app-body">
    <?php include __DIR__ . "/../includes/nav.php.inc"; ?>
    <main class="main-content">
      <div class="page">
        <div class="card">
          <h1>Dashboard</h1>
          <p>This is the Freelancer landing page after login.</p>
        </div>
      </div>
    </main>
  </div>
</div>

</body>
</html>
