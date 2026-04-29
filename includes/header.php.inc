<?php
require_once __DIR__ . "/Service.php";

if (session_status() === PHP_SESSION_NONE) {
  session_start();
}

$isAuth = isset($_SESSION["is_auth"]) && $_SESSION["is_auth"] === true && isset($_SESSION["user"]);
$user   = $_SESSION["user"] ?? null;

$role     = (string)($user["role"] ?? "");
$fullName = "";
$photo    = $user["profile_photo"] ?? "";

if ($isAuth && $user) {
  $fullName = trim(($user["first_name"] ?? "") . " " . ($user["last_name"] ?? ""));
}

$active = $activePage ?? "";


$isClient = (strcasecmp($role, "Client") === 0);

$cartCount = 0;
if ($isClient) {
  $cartCount = (isset($_SESSION["cart"]) && is_array($_SESSION["cart"])) ? count($_SESSION["cart"]) : 0;
}


$defaultHeaderPhoto = "../images/default-profile.png";
$photoSrc = $defaultHeaderPhoto;

if (!empty($photo)) {
  $cleanPhoto = trim($photo);


  if (strpos($cleanPhoto, "/") === 0) {
    $photoSrc = ".." . $cleanPhoto;
  } else {
    $photoSrc = "../" . $cleanPhoto;
  }
}

$displayPhoto = !empty($photoSrc) ? $photoSrc : $defaultHeaderPhoto;


$roleClass = $isClient ? "client" : "freelancer";
?>

<header class="header">

  <a href="../php/browse_services.php" class="logo">Freelance Marketplace</a>

  <form class="search" method="get" action="../php/browse_services.php">
    <input type="text" name="q" placeholder="Search services...">
    <button type="submit" class="btn btn-primary">Search</button>
  </form>

  <div class="header-actions">

    <?php if (!$isAuth): ?>

      <a class="btn btn-secondary <?php echo ($active === "login") ? "nav-link-active" : ""; ?>"
         href="../php/login.php">Login</a>

      <a class="btn btn-primary <?php echo ($active === "register") ? "nav-link-active" : ""; ?>"
         href="../php/register.php">Sign Up</a>

    <?php else: ?>

      <?php if ($isClient): ?>
        <a href="../php/cart.php" class="cart-icon" aria-label="Shopping cart">
          <img src="../img/cart.png" alt="Cart">
          <?php if ($cartCount > 0): ?>
            <span class="cart-badge"><?php echo (int)$cartCount; ?></span>
          <?php endif; ?>
        </a>
      <?php endif; ?>

      <a href="../php/profile.php"
         class="profile-card header-profile <?php echo $roleClass; ?>">
        <img src="<?php echo htmlspecialchars($displayPhoto, ENT_QUOTES, "UTF-8"); ?>" alt="User photo">
        <div>
          <div class="name"><?php echo htmlspecialchars($fullName, ENT_QUOTES, "UTF-8"); ?></div>
          <div class="role"><?php echo htmlspecialchars($role, ENT_QUOTES, "UTF-8"); ?></div>
        </div>
      </a>

      <a class="btn btn-secondary" href="../php/logout.php">Logout</a>

    <?php endif; ?>

  </div>

</header>
