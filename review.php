<?php
// 図面チェック。登録済みの条件を、選んだ区画だけ表示する
require_once __DIR__ . '/includes/functions.php';
startSession();

$requestedUnitId = $_GET['unitId'] ?? null;
$unitId = '';
$unitIdMessage = '';
if ($requestedUnitId === null || $requestedUnitId === '') {
    $unitIdMessage = '区画を選んでください。';
} elseif (!is_string($requestedUnitId) || !preg_match('/^UNIT\d+$/', $requestedUnitId)) {
    $unitIdMessage = '区画が指定されていません。';
} else {
    $unitId = $requestedUnitId;
}

$facilityRecords = readRecords('facility');
$unitRecords = readRecords('unit');
$designRules = readRecords('designRule');
$workDivisions = readRecords('workDivision');
$isDataRead = is_array($facilityRecords) && is_array($unitRecords) && is_array($designRules) && is_array($workDivisions);

$facility = null;
$registeredUnits = [];
$selectedUnit = null;
if ($isDataRead) {
    foreach ($facilityRecords as $record) {
        if (($record['facilityId'] ?? '') === FACILITY_ID) {
            $facility = $record;
            break;
        }
    }
    foreach ($unitRecords as $record) {
        if (($record['facilityId'] ?? '') === FACILITY_ID && is_string($record['unitId'] ?? null)) {
            $registeredUnits[] = $record;
        }
    }
    usort($registeredUnits, function ($a, $b) {
        return strnatcasecmp(
            normalizeUnitNumber($a['unitNumber'] ?? ''),
            normalizeUnitNumber($b['unitNumber'] ?? '')
        );
    });
    if ($unitId !== '') {
        foreach ($registeredUnits as $record) {
            if ($record['unitId'] === $unitId) {
                $selectedUnit = $record;
                break;
            }
        }
        if ($selectedUnit === null && $facility !== null) {
            $unitIdMessage = '区画が見つかりません。';
        }
    }
}

$checkMaster = [];
$commonGroups = [];
$unitGroups = [];
$workGroups = [];
if ($selectedUnit !== null) {
    $checkMaster = require __DIR__ . '/config/check_master.php';
    if (!is_array($checkMaster)) {
        $checkMaster = [];
    }
    $commonGroups = groupByCategory(filterDesignRules($designRules, null));
    $unitGroups = groupByCategory(filterDesignRules($designRules, $selectedUnit['unitId']));
    $workGroups = groupWorkDivisions($workDivisions);
}

// 未入力の文字は「（未入力）」と出す
function reviewText($value)
{
    $text = trim((string) $value);
    return $text === '' ? '未入力' : $text;
}

function countReviewItems($groups)
{
    $count = 0;
    foreach ($groups as $group) {
        $count += count($group['items'] ?? []);
    }
    return $count;
}

// 左の1項目。長い説明は JavaScript があるときだけ隠し、無いときは左で読める
function renderReviewEntry($category, $title, $lines, $detailRows)
{
    ?>
            <li class="review-entry">
              <button type="button" class="review-pick">
                <?php if ($category !== ''): ?><p class="review-item-category"><?= escapeHtml($category) ?></p><?php endif; ?>
                <p class="review-item-name"><?= escapeHtml($title) ?> <span class="review-pick-status">選択中</span><span class="review-pick-arrow" aria-hidden="true"> ›</span></p>
                <?php foreach ($lines as $line): ?>
                  <p class="review-extra"><?= escapeHtml($line) ?></p>
                <?php endforeach; ?>
              </button>
              <div class="review-detail" hidden>
                <?php foreach ($detailRows as $detailRow): ?>
                  <p><?= escapeHtml($detailRow[0]) ?>：<?= escapeHtml($detailRow[1]) ?></p>
                <?php endforeach; ?>
              </div>
            </li>
    <?php
}

// 分類ごとにまとめた設計条件を出す
function renderDesignRuleGroups($groups, $sourceLabel, $targetLabel)
{
    if (count($groups) === 0) {
        echo '<p class="section-note">登録されていません。</p>';
        return;
    }
    foreach ($groups as $group) {
        ?>
        <h4><?= escapeHtml($group['label']) ?></h4>
        <ul class="review-list">
          <?php foreach ($group['items'] as $item): ?>
            <?php
              $title = reviewText($item['checkItem'] ?? '');
              $criteria = reviewText($item['projectCriteria'] ?? '');
              $lines = [$criteria];
              $detailRows = [
                  ['区分', $sourceLabel],
                  ['分類', $group['label']],
                  ['項目', $title],
                  ['適用対象', $targetLabel],
                  ['設計条件・指定仕様', $criteria],
              ];
              $remarks = trim((string) ($item['remarks'] ?? ''));
              if ($remarks !== '') {
                  $lines[] = '備考：' . $remarks;
                  $detailRows[] = ['備考', $remarks];
              }
              renderReviewEntry($group['label'], $title, $lines, $detailRows);
            ?>
          <?php endforeach; ?>
        </ul>
        <?php
    }
}

$currentPage = 'review.php';
$pageTitle = '図面チェック';
require __DIR__ . '/includes/header.php';
?>
    <?php if (!$isDataRead): ?>
      <h1 class="page-title">図面チェック</h1>
      <p class="message is-error">データファイルを読み込めませんでした。data/data.txt の内容を確認してください。</p>
    <?php elseif ($facility === null): ?>
      <h1 class="page-title">図面チェック</h1>
      <p class="section-note">図面チェックの前に、<a href="index.php">施設登録へ進む</a></p>
    <?php else: ?>
      <div class="review-toolbar">
        <h1 class="page-title">図面チェック</h1>
        <p class="review-facility">施設：<?= escapeHtml(reviewText($facility['facilityName'] ?? '')) ?></p>
        <form class="review-switch" action="review.php" method="get">
        <label class="field-label" for="unit-select">区画
          <select id="unit-select" name="unitId" class="sheet-input">
            <option value="">選択してください</option>
            <?php foreach ($registeredUnits as $unit): ?>
              <?php
                $optionLabel = trim((string) ($unit['unitNumber'] ?? ''));
                $tenantName = trim((string) ($unit['tenantName'] ?? ''));
                if ($tenantName !== '') {
                    $optionLabel .= ' ' . $tenantName;
                }
                if ($optionLabel === '') {
                    $optionLabel = $unit['unitId'];
                }
              ?>
              <option value="<?= escapeHtml($unit['unitId']) ?>"<?= $selectedUnit !== null && $unit['unitId'] === $selectedUnit['unitId'] ? ' selected' : '' ?>><?= escapeHtml($optionLabel) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button type="submit" class="button-primary">表示</button>
        </form>
      </div>

      <?php if ($unitIdMessage !== ''): ?>
        <p class="message"><?= escapeHtml($unitIdMessage) ?></p>
      <?php endif; ?>

      <?php if ($selectedUnit !== null): ?>
        <div class="review-panes">
          <section class="review-pane" aria-label="確認項目">
            <h2>確認項目</h2>
            <nav class="review-jumps" aria-label="確認項目のグループ">
              <a href="#review-master">共通マスター（<?= count($checkMaster) ?>件）</a>
              <a href="#review-work">工事区分（<?= countReviewItems($workGroups) ?>件）</a>
              <a href="#review-common">施設共通（<?= countReviewItems($commonGroups) ?>件）</a>
              <a href="#review-unit">区画固有（<?= countReviewItems($unitGroups) ?>件）</a>
            </nav>

            <h3 id="review-master">共通マスター</h3>
            <?php foreach (groupByCategory($checkMaster) as $group): ?>
              <h4><?= escapeHtml($group['label']) ?></h4>
              <ul class="review-list">
                <?php foreach ($group['items'] as $item): ?>
                  <?php
                    $title = reviewText($item['checkItem'] ?? '');
                    $criteria = reviewText($item['designCriteria'] ?? '');
                    renderReviewEntry($group['label'], $title, [$criteria], [
                        ['区分', 'チェック項目マスター'],
                        ['分類', $group['label']],
                        ['項目', $title],
                        ['確認内容', $criteria],
                    ]);
                  ?>
                <?php endforeach; ?>
              </ul>
            <?php endforeach; ?>

            <h3 id="review-work">工事区分</h3>
            <?php if (count($workGroups) === 0): ?>
              <p class="section-note">登録されていません。</p>
            <?php else: ?>
              <?php foreach ($workGroups as $group): ?>
                <h4><?= escapeHtml($group['label']) ?></h4>
                <ul class="review-list">
                  <?php foreach ($group['items'] as $item): ?>
                    <?php
                      $title = reviewText($item['workItem'] ?? '');
                      $aWork = reviewText($item['aWork'] ?? '');
                      $bWork = reviewText($item['bWork'] ?? '');
                      $cWork = reviewText($item['cWork'] ?? '');
                      $lines = ['A工事：' . $aWork, 'B工事：' . $bWork, 'C工事：' . $cWork];
                      $detailRows = [
                          ['区分', '工事区分'],
                          ['工事種別', $group['label']],
                          ['工事項目', $title],
                          ['A工事', $aWork],
                          ['B工事', $bWork],
                          ['C工事', $cWork],
                      ];
                      $remarks = trim((string) ($item['remarks'] ?? ''));
                      if ($remarks !== '') {
                          $lines[] = '備考：' . $remarks;
                          $detailRows[] = ['備考', $remarks];
                      }
                      renderReviewEntry($group['label'], $title, $lines, $detailRows);
                    ?>
                  <?php endforeach; ?>
                </ul>
              <?php endforeach; ?>
            <?php endif; ?>

            <h3 id="review-common">施設共通の設計条件</h3>
            <?php renderDesignRuleGroups($commonGroups, '施設共通の設計条件', '全区画（施設共通）'); ?>

            <h3 id="review-unit">この区画の設計条件</h3>
            <?php renderDesignRuleGroups($unitGroups, 'この区画の設計条件', reviewText($selectedUnit['unitNumber'] ?? '')); ?>
          </section>

          <section class="review-pane" aria-label="図面">
            <h2>図面</h2>
            <div class="review-stage">
              <img src="img/sample-drawing.svg" alt="架空の図面サンプル" class="review-drawing">
              <p class="section-note">サンプル図面｜選択した区画とは連動しません</p>
            </div>
            <div class="review-viewer-actions">
              <button type="button" class="button-secondary" disabled>拡大</button>
              <button type="button" class="button-secondary" disabled>縮小</button>
              <button type="button" class="button-secondary" disabled>全体表示</button>
            </div>
          </section>

          <section class="review-pane" aria-label="確認内容">
            <h2>確認内容</h2>
            <div class="review-detail-view">
              <p class="review-detail-empty">左の項目を選ぶと、ここに確認内容が表示されます。</p>
            </div>
            <h3>AI解析</h3>
            <p class="review-mock">AI解析は未実装です</p>
            <button type="button" class="button-primary" disabled>解析する</button>
          </section>
        </div>
      <?php endif; ?>
    <?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
