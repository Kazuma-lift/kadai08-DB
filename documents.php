<?php
// 資料読み込みの仮画面。ファイルの取り込みや解析はしない
require_once __DIR__ . '/includes/functions.php';
startSession();

$documents = [
    ['fileName' => '平面図.dwg', 'fileType' => 'CAD'],
    ['fileName' => '仕様書.pdf', 'fileType' => 'PDF'],
    ['fileName' => '設備リスト.xlsx', 'fileType' => 'Excel'],
];

$currentPage = 'documents.php';
$pageTitle = '資料読み込み';
require __DIR__ . '/includes/header.php';
?>
    <h1 class="page-title">資料読み込み</h1>

    <div class="documents-layout">
      <section class="sheet-section" aria-label="資料一覧">
        <div class="documents-drop">
          <p>ここにファイルを置く（取り込みは未実装）</p>
          <p class="documents-drop-status" aria-live="polite"></p>
        </div>
        <h2 class="sheet-title">サンプル資料一覧</h2>
        <ul class="review-list">
          <?php foreach ($documents as $document): ?>
            <li>
              <p class="review-item-name"><?= escapeHtml($document['fileName']) ?></p>
              <p><?= escapeHtml($document['fileType']) ?></p>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>

      <section class="sheet-section" aria-label="プレビュー例">
        <h2 class="sheet-title">プレビュー例</h2>
        <p class="section-note">表示例です。ファイルの読み込み・外部送信は行いません。</p>
        <img src="img/sample-drawing.svg" alt="架空の図面サンプル" class="review-drawing">
      </section>
    </div>
<?php require __DIR__ . '/includes/footer.php'; ?>
