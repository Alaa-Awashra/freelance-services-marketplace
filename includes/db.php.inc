<?php
define("DB_HOST", "localhost");
define("DB_NAME", "freelance_marketplace");
define("DB_USER", "root");
define("DB_PASS", "");

$host = DB_HOST;
$dbname = DB_NAME;
$user = DB_USER;
$pass = DB_PASS;

try {
  $pdo = new PDO(
    "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
    $user,
    $pass,
    array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
} catch (PDOException $e) {
  die("Database connection failed: " . $e->getMessage());
}

if (!function_exists("getPDO")) {
  function getPDO(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;


    $host = defined("DB_HOST") ? DB_HOST : "localhost";
    $db = defined("DB_NAME") ? DB_NAME : "webFinal";
    $user = defined("DB_USER") ? DB_USER : "root";
    $pass = defined("DB_PASS") ? DB_PASS : "";


    $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";


    $pdo = new PDO($dsn, $user, $pass, [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);


    return $pdo;
  }
}

