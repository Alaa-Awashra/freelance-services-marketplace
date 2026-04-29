<?php

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
  header('Location: browse_services.php');
  exit;
}

header('Location: service-detail.php?id=' . urlencode((string)$id));
exit;
