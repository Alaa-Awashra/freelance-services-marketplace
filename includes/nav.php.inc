<?php

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

$isAuth = isset($_SESSION["is_auth"]) && $_SESSION["is_auth"] === true && isset($_SESSION["user"]);
$user = $_SESSION["user"] ?? null;
$role = $user["role"] ?? "";

// active page value comes from the page before include
$active = $activePage ?? "";

function navActive(string $current, string $active): string {
  return ($current === $active) ? "nav-link nav-link-active" : "nav-link";
}
?>
<nav class="navigation">
  <ul>

    <!-- Guest navigation -->
    <?php if (!$isAuth): ?>
      <li><a class="sidebar-link <?php echo navActive('home', $active); ?>" href="../php/browse_services.php">Home</a></li>
      <li><a class="sidebar-link <?php echo navActive('browse', $active); ?>" href="../php/browse_services.php">Browse Services</a></li>
      <li><a class="sidebar-link <?php echo navActive('login', $active); ?>" href="../php/login.php">Login</a></li>
      <li><a class="sidebar-link <?php echo navActive('register', $active); ?>" href="../php/register.php">Sign Up</a></li>

    <?php else: ?>

      <!-- Client navigation -->
      <?php if ($role === "Client"): ?>
        <li><a class="sidebar-link <?php echo navActive('home', $active); ?>" href="../php/browse_services.php">Home</a></li>
        <li><a class="sidebar-link <?php echo navActive('browse', $active); ?>" href="../php/browse_services.php">Browse Services</a></li>
        <li><a class="sidebar-link <?php echo navActive('cart', $active); ?>" href="../php/cart.php">Shopping Cart</a></li>
        <li><a class="sidebar-link <?php echo navActive('orders', $active); ?>" href="../php/my_orders.php">My Orders</a></li>
        <li><a class="sidebar-link <?php echo navActive('profile', $active); ?>" href="../php/profile.php">My Profile</a></li>
        <li><a class="sidebar-link <?php echo navActive('logout', $active); ?>" href="../php/logout.php">Logout</a></li>
      <?php endif; ?>

      <!-- Freelancer navigation -->
      <?php if ($role === "Freelancer"): ?>
        <li><a class="sidebar-link <?php echo navActive('home', $active); ?>" href="../php/browse_services.php">Home</a></li>
        <li><a class="sidebar-link <?php echo navActive('browse', $active); ?>" href="../php/browse_services.php">Browse Services</a></li>
        <li><a class="sidebar-link <?php echo navActive('my_services', $active); ?>" href="../php/my_services.php">My Services</a></li>
        <li><a class="sidebar-link <?php echo navActive('orders', $active); ?>" href="../php/my_orders.php">My Orders</a></li>
        <li><a class="sidebar-link <?php echo navActive('profile', $active); ?>" href="../php/profile.php">My Profile</a></li>
        <li><a class="sidebar-link <?php echo navActive('logout', $active); ?>" href="../php/logout.php">Logout</a></li>
      <?php endif; ?>

    <?php endif; ?>

  </ul>
</nav>
