<?php
// php/create-service-step1-handler.php

require_once __DIR__ . "/../includes/db.php.inc";
require_once __DIR__ . "/../includes/auth.php.inc";

startSessionWithTimeout();
requireLogin();

if (($_SESSION["user"]["role"] ?? "") !== "Freelancer") {
  header("Location: dashboard.php?err=access_denied");
  exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
  header("Location: create-service.php");
  exit;
}

$pdo = getPDO();

function clean($v): string {
  return trim((string)$v);
}

$title        = clean($_POST["title"] ?? "");
$category     = clean($_POST["category"] ?? "");
$subcategory  = clean($_POST["subcategory"] ?? "");
$description  = clean($_POST["description"] ?? "");
$price        = clean($_POST["price"] ?? "");
$deliveryTime = clean($_POST["delivery_time"] ?? "");
$revisions    = clean($_POST["revisions"] ?? "");

$errors = [];

$validCategories = [
  "Web Development",
  "Graphic Design",
  "Writing & Translation",
  "Digital Marketing",
  "Video & Animation",
  "Music & Audio",
  "Business Consulting",
  "Tutoring & Education"
];

$subcatMap = [
  "Web Development" => ["Frontend Development","Backend Development","Full Stack Development","WordPress Development"],
  "Graphic Design" => ["Logo Design","Brand Identity","Print Design","Illustration"],
  "Writing & Translation" => ["Article Writing","Copywriting","Proofreading","Translation","Technical Writing"],
  "Digital Marketing" => ["SEO","Social Media Marketing","Email Marketing","Content Marketing","PPC Advertising"],
  "Video & Animation" => ["Video Editing","Animation","Whiteboard Animation","Video Production"],
  "Music & Audio" => ["Voice Over","Audio Editing","Mixing & Mastering","Podcast Production"],
  "Business Consulting" => ["Business Planning","Financial Consulting","Legal Consulting","HR Consulting"],
  "Tutoring & Education" => ["Math Tutoring","Programming Tutoring","Language Tutoring","Academic Writing Help"]
];

/* ===== Validation ===== */

if ($title === "") {
  $errors["title"] = "Service title is required.";
} elseif (strlen($title) < 10 || strlen($title) > 100) {
  $errors["title"] = "Service title must be 10-100 characters.";
}

if ($category === "") {
  $errors["category"] = "Category is required.";
} elseif (!in_array($category, $validCategories, true)) {
  $errors["category"] = "Invalid category selection.";
}

if ($subcategory === "") {
  $errors["subcategory"] = "Subcategory is required.";
} else {
  if (!isset($subcatMap[$category]) || !in_array($subcategory, $subcatMap[$category], true)) {
    $errors["subcategory"] = "Subcategory must be valid for the selected category.";
  }
}

if ($description === "") {
  $errors["description"] = "Description is required.";
} elseif (strlen($description) < 100 || strlen($description) > 2000) {
  $errors["description"] = "Description must be 100-2000 characters.";
}

if ($deliveryTime === "") {
  $errors["delivery_time"] = "Delivery time is required.";
} elseif (!ctype_digit($deliveryTime)) {
  $errors["delivery_time"] = "Delivery time must be an integer.";
} else {
  $d = (int)$deliveryTime;
  if ($d < 1 || $d > 90) {
    $errors["delivery_time"] = "Delivery time must be 1-90 days.";
  }
}

if ($revisions === "") {
  $errors["revisions"] = "Number of revisions is required.";
} elseif (!ctype_digit($revisions)) {
  $errors["revisions"] = "Revisions must be an integer.";
} else {
  $r = (int)$revisions;
  if ($r < 0 || $r > 999) {
    $errors["revisions"] = "Revisions must be 0-999.";
  }
}

if ($price === "") {
  $errors["price"] = "Price is required.";
} elseif (!is_numeric($price)) {
  $errors["price"] = "Price must be a number.";
} else {
  $p = (float)$price;
  if ($p < 5 || $p > 10000) {
    $errors["price"] = "Price must be between $5 and $10,000.";
  }
}

$userId = $_SESSION["user"]["user_id"] ?? null;

if (empty($errors) && $userId) {

  // Max active services check
  $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM services WHERE freelancer_id = ? AND status = 'Active'");
  $stmt->execute([$userId]);
  $row = $stmt->fetch(PDO::FETCH_ASSOC);
  $count = (int)($row["c"] ?? 0);

  if ($count >= 50) {
    $errors["global"] = "You reached the maximum number of active services (50).";
  }

  // Unique title per freelancer
  if ($title !== "") {
    $chk = $pdo->prepare("SELECT service_id FROM services WHERE freelancer_id = ? AND title = ? LIMIT 1");
    $chk->execute([$userId, $title]);
    if ($chk->fetch(PDO::FETCH_ASSOC)) {
      $errors["title"] = "Service title must be unique for this freelancer.";
    }
  }
}

/* Save old data */
$_SESSION["create_service_step1"] = [
  "title" => $title,
  "category" => $category,
  "subcategory" => $subcategory,
  "description" => $description,
  "price" => $price,
  "delivery_time" => $deliveryTime,
  "revisions" => $revisions
];

if (!empty($errors)) {
  $_SESSION["create_service_errors_step1"] = $errors;
  header("Location: create-service.php");
  exit;
}

header("Location: create-service-images.php");
exit;
