<?php
$headerFacilityName = '';
$headerFacilities = readRecords('facility');
if (is_array($headerFacilities) && count($headerFacilities) > 0) {
    $headerFacilityName = (string) ($headerFacilities[0]['facilityName'] ?? '');
}
$currentPage = $currentPage ?? basename($_SERVER['SCRIPT_NAME'] ?? '');
?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <title><?= escapeHtml($pageTitle) ?> | <?= escapeHtml(APP_NAME) ?></title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>
  <header class="site-header">
    <a href="index.php" class="site-logo"><img src="img/logo.svg" alt="Plumbline by Landever" class="site-logo-image"></a>
    <?php if ($headerFacilityName !== ''): ?>
      <p class="site-facility" title="<?= escapeHtml($headerFacilityName) ?>"><?= escapeHtml($headerFacilityName) ?></p>
    <?php endif; ?>
    <nav class="site-nav" aria-label="メインメニュー">
      <a href="index.php" class="site-nav-link<?= $currentPage === 'index.php' ? ' is-current' : '' ?>"<?= $currentPage === 'index.php' ? ' aria-current="page"' : '' ?>>ダッシュボード</a>
      <a href="documents.php" class="site-nav-link<?= $currentPage === 'documents.php' ? ' is-current' : '' ?>"<?= $currentPage === 'documents.php' ? ' aria-current="page"' : '' ?>>資料読み込み</a>
      <a href="settings.php" class="site-nav-link<?= $currentPage === 'settings.php' ? ' is-current' : '' ?>"<?= $currentPage === 'settings.php' ? ' aria-current="page"' : '' ?>>基本情報登録</a>
      <a href="review.php" class="site-nav-link<?= $currentPage === 'review.php' ? ' is-current' : '' ?>"<?= $currentPage === 'review.php' ? ' aria-current="page"' : '' ?>>図面チェック</a>
    </nav>
  </header>
  <main class="site-main">
