<?php
// ダッシュボードを表示するファイル
// write.php から読み込まれたときは、セッションは開始済み
require_once __DIR__ . '/includes/functions.php';
startSession();

// 送信後の再表示（write.php から読み込まれたとき）だけ、入力内容とエラーが入る
$formErrors = $formErrors ?? [];
$fieldErrors = $fieldErrors ?? [];
$facilityFieldErrors = $facilityFieldErrors ?? [];
$errorRowIndexes = $errorRowIndexes ?? [];
$inputRows = $inputRows ?? [];
$facilityInput = $facilityInput ?? [
    'facilityName' => '',
    'location' => '',
    'remarks' => '',
];

// 入力フォームの初期値を設定する。エラーが発生した時もこの内容を表示する。
$emptyUnitRow = [
    'unitNumber' => '',
    'tenantName' => '',
    'floor' => '',
    'businessType' => '',
    'floorArea' => '',
    'remarks' => '',
];
if (count($inputRows) === 0) {
    $inputRows = [$emptyUnitRow];
}

// $_GETは、GETメソッドで送信されたデータを取得するための変数。
$savedNotice = $_GET['saved'] ?? '';
if (!is_string($savedNotice)) {
    $savedNotice = '';
}

// CSRF対策のトークンを作成する。
$csrfToken = createCsrfToken();

// 施設情報と区画情報を読み込む。
$facilityRecords = readRecords('facility');
$unitRecords = readRecords('unit');
$readFailed = ($facilityRecords === false || $unitRecords === false);

// 施設情報を1件だけ取り出す。
$facility = null;
if (is_array($facilityRecords) && count($facilityRecords) > 0) {
    $facility = $facilityRecords[0];
}

if (!is_array($unitRecords)) {
    $unitRecords = [];
}
usort($unitRecords, function ($a, $b) {
    return strnatcasecmp(
        normalizeUnitNumber($a['unitNumber'] ?? ''),
        normalizeUnitNumber($b['unitNumber'] ?? '')
    );
});

// 保存済みの面積を、末尾の0を除いて表示する
function formatFloorArea($floorArea)
{
    // DBの DECIMAL は文字列で返ることがある
    if (is_string($floorArea) && is_numeric($floorArea)) {
        $floorArea = (float) $floorArea;
    }
    if (!is_int($floorArea) && !is_float($floorArea)) {
        return '';
    }
    $formatted = number_format($floorArea, 2, '.', '');
    return rtrim(rtrim($formatted, '0'), '.');
}

function displayOrEmpty($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return '未入力';
    }
    return $value;
}

// 未保存の区画1行を出力する。名前は rows[0][unitNumber] のようになる
function renderNewUnitRow($rowIndex, $row, $rowFieldErrors)
{
    $namePrefix = 'rows[' . $rowIndex . ']';
    $hasError = count($rowFieldErrors) > 0;
    $rowClass = $hasError ? 'is-new is-error' : 'is-new';
    $statusText = sheetRowStatus($row, $hasError);
    $textFields = [
        'tenantName' => '店舗名称',
        'floor' => '階数',
        'businessType' => '業種',
    ];
    $unitNumberError = $rowFieldErrors['unitNumber'] ?? '';
    $floorAreaError = $rowFieldErrors['floorArea'] ?? '';
    $remarksError = $rowFieldErrors['remarks'] ?? '';
    ?>
              <tr class="<?= escapeHtml($rowClass) ?>">
                <td class="sheet-status"><?= escapeHtml($statusText) ?></td>
                <td>
                  <input type="text" name="<?= escapeHtml($namePrefix . '[unitNumber]') ?>" class="sheet-input<?= $unitNumberError !== '' ? ' is-invalid' : '' ?>" aria-label="区画番号"<?= $unitNumberError !== '' ? ' aria-invalid="true"' : '' ?> maxlength="<?= MAX_TEXT_LENGTH ?>" value="<?= escapeHtml($row['unitNumber'] ?? '') ?>">
                  <?php if ($unitNumberError !== ''): ?><p class="field-error"><?= escapeHtml($unitNumberError) ?></p><?php endif; ?>
                </td>
                <?php foreach ($textFields as $fieldName => $fieldLabel): ?>
                  <?php $fieldError = $rowFieldErrors[$fieldName] ?? ''; ?>
                  <?php
                    // Safariは autocomplete="off" を無視し、name の Name などを見て連絡先欄と判断する
                    $htmlFieldName = $fieldName;
                    if ($fieldName === 'tenantName') {
                        $htmlFieldName = 'tenant';
                    } elseif ($fieldName === 'businessType') {
                        $htmlFieldName = 'industry';
                    }
                    $autocompleteOff = ($fieldName === 'tenantName' || $fieldName === 'businessType');
                  ?>
                  <td>
                    <input type="text" name="<?= escapeHtml($namePrefix . '[' . $htmlFieldName . ']') ?>" class="sheet-input<?= $fieldError !== '' ? ' is-invalid' : '' ?>" aria-label="<?= escapeHtml($fieldLabel) ?>"<?= $fieldError !== '' ? ' aria-invalid="true"' : '' ?><?= $autocompleteOff ? ' autocomplete="off"' : '' ?> maxlength="<?= MAX_TEXT_LENGTH ?>" value="<?= escapeHtml($row[$fieldName] ?? '') ?>">
                    <?php if ($fieldError !== ''): ?><p class="field-error"><?= escapeHtml($fieldError) ?></p><?php endif; ?>
                  </td>
                <?php endforeach; ?>
                <td>
                  <input type="text" name="<?= escapeHtml($namePrefix . '[floorArea]') ?>" class="sheet-input<?= $floorAreaError !== '' ? ' is-invalid' : '' ?>" aria-label="面積"<?= $floorAreaError !== '' ? ' aria-invalid="true"' : '' ?> inputmode="decimal" maxlength="8" value="<?= escapeHtml($row['floorArea'] ?? '') ?>">
                  <?php if ($floorAreaError !== ''): ?><p class="field-error"><?= escapeHtml($floorAreaError) ?></p><?php endif; ?>
                </td>
                <td>
                  <input type="text" name="<?= escapeHtml($namePrefix . '[remarks]') ?>" class="sheet-input<?= $remarksError !== '' ? ' is-invalid' : '' ?>" aria-label="備考"<?= $remarksError !== '' ? ' aria-invalid="true"' : '' ?> maxlength="<?= MAX_TEXT_LENGTH ?>" value="<?= escapeHtml($row['remarks'] ?? '') ?>">
                  <?php if ($remarksError !== ''): ?><p class="field-error"><?= escapeHtml($remarksError) ?></p><?php endif; ?>
                </td>
              </tr>
    <?php
}

// header.phpを読み込んで共通のヘッダーを表示する。
$currentPage = 'index.php';
$pageTitle = 'ダッシュボード';
require __DIR__ . '/includes/header.php';

// PHPでhtmlを表示する。htmlを書くときは、PHPのコードを<?phpタグで囲む。<?=は、PHPのコードをhtmlに変換することが出来、htmlの中に組み込むことができる。
?>
    <h1 class="page-title">ダッシュボード</h1>

    <?php if ($savedNotice === 'facility'): ?>
      <p class="message is-success">施設を登録しました。</p>
    <?php elseif ((int) $savedNotice > 0): ?>
      <p class="message is-success"><?= (int) $savedNotice ?>件の区画を保存しました。</p>
    <?php endif; ?>

    <?php $fieldErrorSummary = fieldErrorSummary($fieldErrors); ?>
    <?php if ($fieldErrorSummary !== ''): ?>
      <p class="message is-error"><?= escapeHtml($fieldErrorSummary) ?></p>
    <?php endif; ?>

    <?php if (count($formErrors) > 0): ?>
      <ul class="message is-error">
        <?php foreach ($formErrors as $errorMessage): ?>
          <li><?= escapeHtml($errorMessage) ?></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($readFailed): ?>
      <p class="message is-error">データを読み込めませんでした。</p>
    <?php endif; ?>

    <?php if (!$readFailed && $facility === null): ?>
      <section class="sheet-section">
        <h2 class="sheet-title">施設登録</h2>
        <p class="section-note">施設は1件だけ登録できます。登録後はこの画面から編集できません。＊は必須です。</p>

        <!-- フォームを表示する。write.phpに送信先を指定し、POST方式で送信する。 -->
        <form action="write.php" method="post" class="facility-form">
          <input type="hidden" name="recordType" value="facility">
          <input type="hidden" name="csrfToken" value="<?= escapeHtml($csrfToken) ?>">
          <div class="facility-fields">
            <?php $facilityNameError = $facilityFieldErrors['facilityName'] ?? ''; ?>
            <label class="field-label">施設名＊
              <input type="text" name="facilityName" class="sheet-input<?= $facilityNameError !== '' ? ' is-invalid' : '' ?>" maxlength="<?= MAX_TEXT_LENGTH ?>"<?= $facilityNameError !== '' ? ' aria-invalid="true"' : '' ?> value="<?= escapeHtml($facilityInput['facilityName']) ?>">
              <?php if ($facilityNameError !== ''): ?><span class="field-error"><?= escapeHtml($facilityNameError) ?></span><?php endif; ?>
            </label>
            <?php $locationError = $facilityFieldErrors['location'] ?? ''; ?>
            <label class="field-label">所在地
              <input type="text" name="location" class="sheet-input<?= $locationError !== '' ? ' is-invalid' : '' ?>" maxlength="<?= MAX_TEXT_LENGTH ?>"<?= $locationError !== '' ? ' aria-invalid="true"' : '' ?> value="<?= escapeHtml($facilityInput['location']) ?>">
              <?php if ($locationError !== ''): ?><span class="field-error"><?= escapeHtml($locationError) ?></span><?php endif; ?>
            </label>
            <?php $facilityRemarksError = $facilityFieldErrors['remarks'] ?? ''; ?>
            <label class="field-label">備考
              <input type="text" name="remarks" class="sheet-input<?= $facilityRemarksError !== '' ? ' is-invalid' : '' ?>" maxlength="<?= MAX_TEXT_LENGTH ?>"<?= $facilityRemarksError !== '' ? ' aria-invalid="true"' : '' ?> value="<?= escapeHtml($facilityInput['remarks']) ?>">
              <?php if ($facilityRemarksError !== ''): ?><span class="field-error"><?= escapeHtml($facilityRemarksError) ?></span><?php endif; ?>
            </label>
          </div>
          <div class="sheet-actions">
            <button type="submit" class="button-primary facility-save-button">施設を登録する</button>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <?php if (!$readFailed && $facility !== null): ?>
      <section class="sheet-section">
        <h2 class="sheet-title">施設概要</h2>
        <dl class="facility-summary">
          <div>
            <dt>施設名</dt>
            <dd><?= escapeHtml(displayOrEmpty($facility['facilityName'] ?? '')) ?></dd>
          </div>
          <div>
            <dt>所在地</dt>
            <dd><?= escapeHtml(displayOrEmpty($facility['location'] ?? '')) ?></dd>
          </div>
          <div>
            <dt>備考</dt>
            <dd><?= escapeHtml(displayOrEmpty($facility['remarks'] ?? '')) ?></dd>
          </div>
        </dl>
      </section>

      <section class="sheet-section">
        <h2 class="sheet-title">区画登録</h2>
        <p class="section-note">＊は必須です。空の行は保存されません。店舗名称は任意です。</p>
        <form action="write.php" method="post" class="unit-form">
          <input type="hidden" name="recordType" value="unit">
          <input type="hidden" name="csrfToken" value="<?= escapeHtml($csrfToken) ?>">

          <div class="sheet-scroll">
            <table class="sheet-table sheet-table-unit">
              <thead>
                <tr>
                  <th class="sheet-status">状態</th>
                  <th class="sheet-col-number">区画番号＊</th>
                  <th class="sheet-col-tenant">店舗名称</th>
                  <th class="sheet-col-floor">階数</th>
                  <th class="sheet-col-business">業種</th>
                  <th class="sheet-col-area">面積（㎡）</th>
                  <th class="sheet-col-remarks">備考</th>
                </tr>
              </thead>
              <tbody class="unit-body">
                <?php foreach ($inputRows as $rowIndex => $inputRow): ?>
                  <?php renderNewUnitRow($rowIndex, $inputRow, $fieldErrors[$rowIndex] ?? []); ?>
                <?php endforeach; ?>
              </tbody>
            </table>
            <?php // JavaScriptが行を増やすときのひな型（画面には出さない） ?>
            <template id="new-unit-template"><?php renderNewUnitRow('__INDEX__', $emptyUnitRow, []); ?></template>
          </div>

          <div class="sheet-actions">
            <button type="button" class="button-secondary add-unit-button">行を追加</button>
            <button type="submit" class="button-primary unit-save-button">保存する</button>
          </div>
        </form>
      </section>

      <section class="sheet-section">
        <h2 class="sheet-title">区画一覧（<?= count($unitRecords) ?>件）</h2>
        <?php if (count($unitRecords) === 0): ?>
          <p class="section-note">区画を登録すると、ここから図面チェックを開始できます。</p>
        <?php else: ?>
          <div class="sheet-scroll">
            <table class="sheet-table sheet-table-unit-list">
              <thead>
                <tr>
                  <th class="sheet-col-number">区画番号</th>
                  <th class="sheet-col-tenant">店舗名称</th>
                  <th class="sheet-col-floor">階数</th>
                  <th class="sheet-col-business">業種</th>
                  <th class="sheet-col-area">面積（㎡）</th>
                  <th class="sheet-col-remarks">備考</th>
                  <th class="sheet-col-link">図面チェック</th>
                </tr>
              </thead>
              <tbody>
                <!-- 区画情報を1件ずつ取り出して1行ずつ表示する処理を繰り返す。foreach() -->
                <?php foreach ($unitRecords as $unit): ?>
                  <?php
                    $unitId = $unit['unitId'] ?? '';
                    $areaText = formatFloorArea($unit['floorArea'] ?? null);
                  ?>
                  <tr class="is-saved">
                    <td><?= escapeHtml(displayOrEmpty($unit['unitNumber'] ?? '')) ?></td>
                    <td><?= escapeHtml(displayOrEmpty($unit['tenantName'] ?? '')) ?></td>
                    <td><?= escapeHtml(displayOrEmpty($unit['floor'] ?? '')) ?></td>
                    <td><?= escapeHtml(displayOrEmpty($unit['businessType'] ?? '')) ?></td>
                    <td><?= escapeHtml($areaText === '' ? '未入力' : $areaText) ?></td>
                    <td><?= escapeHtml(displayOrEmpty($unit['remarks'] ?? '')) ?></td>
                    <td>
                      <?php if (is_string($unitId) && preg_match('/^UNIT\d+$/', $unitId)): ?>
                        <a class="sheet-link" href="review.php?unitId=<?= escapeHtml($unitId) ?>">図面チェック（<?= escapeHtml(displayOrEmpty($unit['unitNumber'] ?? '')) ?>）</a>
                      <?php else: ?>
                        （未設定）
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    <?php endif; ?>
 <!-- footer.php を読み込んで共通フッターを表示 -->
<?php require __DIR__ . '/includes/footer.php'; ?>
