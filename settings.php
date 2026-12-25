<?php
// 基本情報登録画面を表示するファイル。工事区分と設計指針書のみ実装
// write.php から読み込まれたときは、セッションは開始済み
require_once __DIR__ . '/includes/functions.php';
startSession();

// 送信後の再表示（write.php から読み込まれたとき）だけ、入力内容とエラーが入る
$formErrors = $formErrors ?? [];
$fieldErrors = $fieldErrors ?? [];
$errorRowIndexes = $errorRowIndexes ?? [];
$inputRows = $inputRows ?? [];
$designRuleFormErrors = $designRuleFormErrors ?? [];
$designRuleFieldErrors = $designRuleFieldErrors ?? [];
$designRuleErrorRowIndexes = $designRuleErrorRowIndexes ?? [];
$designRuleInputRows = $designRuleInputRows ?? [];

$emptyRow = [
    'workType' => '',
    'workItem' => '',
    'aWork' => '',
    'bWork' => '',
    'cWork' => '',
    'remarks' => '',
];
if (count($inputRows) === 0) {
    $inputRows = [$emptyRow];
}

$emptyDesignRuleRow = [
    'category' => '',
    'checkItem' => '',
    'projectCriteria' => '',
    'targetUnitId' => '',
    'remarks' => '',
];
if (count($designRuleInputRows) === 0) {
    $designRuleInputRows = [$emptyDesignRuleRow];
}

$allowedTabs = [
    'workDivision' => '工事区分',
    'designRule' => '設計指針書',
    'aWork' => 'A工事',
    'bWork' => 'B工事',
    'equipmentCapacity' => '設備容量',
    'designRegulation' => 'デザインレギュレーション',
];
$placeholderTabs = [
    'aWork' => 'A工事',
    'bWork' => 'B工事',
    'equipmentCapacity' => '設備容量',
    'designRegulation' => 'デザインレギュレーション',
];

$activeTab = $activeTab ?? '';
if (!isset($allowedTabs[$activeTab])) {
    $requestedTab = $_GET['tab'] ?? '';
    $activeTab = (is_string($requestedTab) && isset($allowedTabs[$requestedTab])) ? $requestedTab : 'workDivision';
}

$savedCount = 0;
$savedRuleCount = 0;
if ($activeTab === 'designRule') {
    $savedRuleCount = (int) ($_GET['saved'] ?? 0);
} elseif ($activeTab === 'workDivision') {
    $savedCount = (int) ($_GET['saved'] ?? 0);
}

$csrfToken = createCsrfToken();
$workDivisions = readRecords('workDivision');
$facilityRecords = readRecords('facility');
$unitRecords = readRecords('unit');
$designRules = readRecords('designRule');
$hasFacility = is_array($facilityRecords) && count($facilityRecords) > 0;

$registeredUnits = [];
if (is_array($unitRecords)) {
    foreach ($unitRecords as $unit) {
        $unitId = $unit['unitId'] ?? '';
        if (is_string($unitId) && $unitId !== '') {
            $registeredUnits[] = $unit;
        }
    }
    usort($registeredUnits, function ($a, $b) {
        return strnatcasecmp(
            normalizeUnitNumber($a['unitNumber'] ?? ''),
            normalizeUnitNumber($b['unitNumber'] ?? '')
        );
    });
}
$unitsById = [];
foreach ($registeredUnits as $unit) {
    $unitsById[$unit['unitId']] = $unit;
}

if (is_array($designRules)) {
    usort($designRules, function ($a, $b) use ($unitsById) {
        $aIsCommon = array_key_exists('unitId', $a) && $a['unitId'] === null;
        $bIsCommon = array_key_exists('unitId', $b) && $b['unitId'] === null;
        if ($aIsCommon !== $bIsCommon) {
            return $aIsCommon ? -1 : 1;
        }
        $aUnit = $aIsCommon ? null : ($unitsById[$a['unitId']] ?? null);
        $bUnit = $bIsCommon ? null : ($unitsById[$b['unitId']] ?? null);
        $aNumber = is_array($aUnit) ? normalizeUnitNumber($aUnit['unitNumber'] ?? '') : '';
        $bNumber = is_array($bUnit) ? normalizeUnitNumber($bUnit['unitNumber'] ?? '') : '';
        return strnatcasecmp($aNumber, $bNumber);
    });
}

// 保存済みの行を工事種別の順に並べ替える
$sortedWorkDivisions = [];
if ($workDivisions !== false) {
    foreach (WORK_TYPES as $workType) {
        foreach ($workDivisions as $workDivision) {
            if (($workDivision['workType'] ?? '') === $workType) {
                $sortedWorkDivisions[] = $workDivision;
            }
        }
    }
}

// 未保存の1行を出力する。名前は rows[0][workType] のようになる
function renderNewRow($rowIndex, $row, $rowFieldErrors)
{
    $namePrefix = 'rows[' . $rowIndex . ']';
    $hasError = count($rowFieldErrors) > 0;
    $rowClass = $hasError ? 'is-new is-error' : 'is-new';
    $statusText = sheetRowStatus($row, $hasError);
    $workTypeError = $rowFieldErrors['workType'] ?? '';
    ?>
              <tr class="<?= escapeHtml($rowClass) ?>">
                <td class="sheet-status"><?= escapeHtml($statusText) ?></td>
                <td>
                  <select name="<?= escapeHtml($namePrefix . '[workType]') ?>" class="sheet-input<?= $workTypeError !== '' ? ' is-invalid' : '' ?>" aria-label="工事種別"<?= $workTypeError !== '' ? ' aria-invalid="true"' : '' ?>>
                    <option value="">選択</option>
                    <?php foreach (WORK_TYPES as $workType): ?>
                      <option value="<?= escapeHtml($workType) ?>"<?= $workType === $row['workType'] ? ' selected' : '' ?>><?= escapeHtml($workType) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php if ($workTypeError !== ''): ?><p class="field-error"><?= escapeHtml($workTypeError) ?></p><?php endif; ?>
                </td>
                <?php foreach (WORK_DIVISION_TEXT_FIELDS as $fieldName => $fieldLabel): ?>
                  <?php $fieldError = $rowFieldErrors[$fieldName] ?? ''; ?>
                  <td>
                    <input type="text" name="<?= escapeHtml($namePrefix . '[' . $fieldName . ']') ?>" class="sheet-input<?= $fieldError !== '' ? ' is-invalid' : '' ?>" aria-label="<?= escapeHtml($fieldLabel) ?>"<?= $fieldError !== '' ? ' aria-invalid="true"' : '' ?> maxlength="<?= MAX_TEXT_LENGTH ?>" value="<?= escapeHtml($row[$fieldName] ?? '') ?>">
                    <?php if ($fieldError !== ''): ?><p class="field-error"><?= escapeHtml($fieldError) ?></p><?php endif; ?>
                  </td>
                <?php endforeach; ?>
              </tr>
    <?php
}

function designRuleTargetLabel($unitId, $unitsById)
{
    if ($unitId === null) {
        return '全区画（施設共通）';
    }
    if (!is_string($unitId) || !isset($unitsById[$unitId])) {
        return '（不明な区画）';
    }
    $label = trim((string) ($unitsById[$unitId]['unitNumber'] ?? ''));
    $tenantName = trim((string) ($unitsById[$unitId]['tenantName'] ?? ''));
    if ($tenantName !== '') {
        $label .= ' ' . $tenantName;
    }
    return $label === '' ? $unitId : $label;
}

// 未保存の設計指針書1行を出力する
function renderNewDesignRuleRow($rowIndex, $row, $rowFieldErrors, $units)
{
    $namePrefix = 'rows[' . $rowIndex . ']';
    $hasError = count($rowFieldErrors) > 0;
    $rowClass = $hasError ? 'is-new is-error' : 'is-new';
    $statusText = sheetRowStatus($row, $hasError);
    $leadingFields = [
        'category' => '分類',
        'checkItem' => '項目',
        'projectCriteria' => '設計条件・指定仕様',
    ];
    $selectedTarget = $row['targetUnitId'] ?? '';
    $targetError = $rowFieldErrors['targetUnitId'] ?? '';
    ?>
              <tr class="<?= escapeHtml($rowClass) ?>">
                <td class="sheet-status"><?= escapeHtml($statusText) ?></td>
                <?php foreach ($leadingFields as $fieldName => $fieldLabel): ?>
                  <?php $fieldError = $rowFieldErrors[$fieldName] ?? ''; ?>
                  <td>
                    <input type="text" name="<?= escapeHtml($namePrefix . '[' . $fieldName . ']') ?>" class="sheet-input<?= $fieldError !== '' ? ' is-invalid' : '' ?>" aria-label="<?= escapeHtml($fieldLabel) ?>"<?= $fieldError !== '' ? ' aria-invalid="true"' : '' ?> maxlength="<?= MAX_TEXT_LENGTH ?>" value="<?= escapeHtml($row[$fieldName] ?? '') ?>">
                    <?php if ($fieldError !== ''): ?><p class="field-error"><?= escapeHtml($fieldError) ?></p><?php endif; ?>
                  </td>
                <?php endforeach; ?>
                <td>
                  <select name="<?= escapeHtml($namePrefix . '[targetUnitId]') ?>" class="sheet-input<?= $targetError !== '' ? ' is-invalid' : '' ?>" aria-label="適用対象"<?= $targetError !== '' ? ' aria-invalid="true"' : '' ?>>
                    <option value="">選択</option>
                    <option value="<?= escapeHtml(DESIGN_RULE_ALL_UNITS) ?>"<?= $selectedTarget === DESIGN_RULE_ALL_UNITS ? ' selected' : '' ?>>全区画（施設共通）</option>
                    <?php foreach ($units as $unit): ?>
                      <?php
                        $optionLabel = trim((string) ($unit['unitNumber'] ?? ''));
                        $tenantName = trim((string) ($unit['tenantName'] ?? ''));
                        if ($tenantName !== '') {
                            $optionLabel .= ' ' . $tenantName;
                        }
                      ?>
                      <option value="<?= escapeHtml($unit['unitId']) ?>"<?= $selectedTarget === $unit['unitId'] ? ' selected' : '' ?>><?= escapeHtml($optionLabel === '' ? $unit['unitId'] : $optionLabel) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <?php if ($targetError !== ''): ?><p class="field-error"><?= escapeHtml($targetError) ?></p><?php endif; ?>
                </td>
                <?php $remarksError = $rowFieldErrors['remarks'] ?? ''; ?>
                <td>
                  <input type="text" name="<?= escapeHtml($namePrefix . '[remarks]') ?>" class="sheet-input<?= $remarksError !== '' ? ' is-invalid' : '' ?>" aria-label="備考"<?= $remarksError !== '' ? ' aria-invalid="true"' : '' ?> maxlength="<?= MAX_TEXT_LENGTH ?>" value="<?= escapeHtml($row['remarks'] ?? '') ?>">
                  <?php if ($remarksError !== ''): ?><p class="field-error"><?= escapeHtml($remarksError) ?></p><?php endif; ?>
                </td>
              </tr>
    <?php
}

$currentPage = 'settings.php';
$pageTitle = '基本情報登録';
require __DIR__ . '/includes/header.php';
?>
    <h1 class="page-title">基本情報登録</h1>

    <nav class="sheet-tabs" aria-label="登録の種類">
      <a href="settings.php" class="sheet-tab<?= $activeTab === 'workDivision' ? ' is-current' : '' ?>" data-tab="workDivision"<?= $activeTab === 'workDivision' ? ' aria-current="page"' : '' ?>>工事区分</a>
      <a href="settings.php?tab=designRule" class="sheet-tab<?= $activeTab === 'designRule' ? ' is-current' : '' ?>" data-tab="designRule"<?= $activeTab === 'designRule' ? ' aria-current="page"' : '' ?>>設計指針書</a>
      <?php foreach ($placeholderTabs as $tabKey => $tabLabel): ?>
        <a href="settings.php?tab=<?= escapeHtml($tabKey) ?>" class="sheet-tab<?= $activeTab === $tabKey ? ' is-current' : '' ?>" data-tab="<?= escapeHtml($tabKey) ?>"<?= $activeTab === $tabKey ? ' aria-current="page"' : '' ?>><?= escapeHtml($tabLabel) ?></a>
      <?php endforeach; ?>
    </nav>

    <section class="sheet-section sheet-panel" data-tab="workDivision"<?= $activeTab === 'workDivision' ? '' : ' hidden' ?>>
      <h2 class="sheet-title is-tab-name">工事区分</h2>
      <p class="section-note">＊は必須です。空の行は保存されません。</p>

      <?php if ($savedCount > 0): ?>
        <p class="message is-success"><?= $savedCount ?>行を保存しました。</p>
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

      <?php if ($workDivisions === false): ?>
        <p class="message is-error">データを読み込めませんでした。</p>
      <?php endif; ?>

      <?php if ($workDivisions !== false): ?>
      <form action="write.php" method="post" class="work-division-form">
        <input type="hidden" name="recordType" value="workDivision">
        <input type="hidden" name="csrfToken" value="<?= escapeHtml($csrfToken) ?>">

        <div class="sheet-scroll">
          <table class="sheet-table sheet-table-work">
            <thead>
              <tr>
                <th class="sheet-status">状態</th>
                <th class="sheet-col-type">工事種別＊</th>
                <th class="sheet-col-item">工事項目＊</th>
                <th class="sheet-col-work">A工事</th>
                <th class="sheet-col-work">B工事</th>
                <th class="sheet-col-work">C工事</th>
                <th class="sheet-col-remarks">備考</th>
              </tr>
            </thead>
            <tbody class="work-division-body">
              <?php foreach ($sortedWorkDivisions as $workDivision): ?>
                <tr class="is-saved">
                  <td class="sheet-status">保存済み</td>
                  <td><?= escapeHtml($workDivision['workType'] ?? '') ?></td>
                  <?php foreach (WORK_DIVISION_TEXT_FIELDS as $fieldName => $fieldLabel): ?>
                    <td><?= escapeHtml($workDivision[$fieldName] ?? '') ?></td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>

              <?php foreach ($inputRows as $rowIndex => $inputRow): ?>
                <?php renderNewRow($rowIndex, $inputRow, $fieldErrors[$rowIndex] ?? []); ?>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php // JavaScriptが行を増やすときのひな型（画面には出さない） ?>
          <template id="new-row-template"><?php renderNewRow('__INDEX__', $emptyRow, []); ?></template>
        </div>

        <div class="sheet-actions">
          <button type="button" class="button-secondary add-row-button">行を追加</button>
          <button type="submit" class="button-primary save-button">保存する</button>
        </div>
        </form>
      <?php endif; ?>
    </section>

    <section class="sheet-section sheet-panel" data-tab="designRule"<?= $activeTab === 'designRule' ? '' : ' hidden' ?>>
      <h2 class="sheet-title is-tab-name">設計指針書</h2>
      <p class="section-note">施設や区画ごとの設計条件です。＊は必須です。空の行は保存されません。</p>

      <?php if ($savedRuleCount > 0): ?>
        <p class="message is-success"><?= $savedRuleCount ?>行を保存しました。</p>
      <?php endif; ?>

      <?php $designRuleErrorSummary = fieldErrorSummary($designRuleFieldErrors); ?>
      <?php if ($designRuleErrorSummary !== ''): ?>
        <p class="message is-error"><?= escapeHtml($designRuleErrorSummary) ?></p>
      <?php endif; ?>

      <?php if (count($designRuleFormErrors) > 0): ?>
        <ul class="message is-error">
          <?php foreach ($designRuleFormErrors as $errorMessage): ?>
            <li><?= escapeHtml($errorMessage) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ($facilityRecords === false || $unitRecords === false || $designRules === false): ?>
        <p class="message is-error">データを読み込めませんでした。</p>
      <?php elseif (!$hasFacility): ?>
        <p class="section-note">設計指針書を登録する前に、<a href="index.php">施設登録へ進む</a></p>
      <?php else: ?>
        <form action="write.php" method="post" class="design-rule-form">
          <input type="hidden" name="recordType" value="designRule">
          <input type="hidden" name="csrfToken" value="<?= escapeHtml($csrfToken) ?>">

          <div class="sheet-scroll">
          <table class="sheet-table sheet-table-design">
            <thead>
              <tr>
                <th class="sheet-status">状態</th>
                <th class="sheet-col-category">分類</th>
                <th class="sheet-col-check">項目＊</th>
                <th class="sheet-col-criteria">設計条件・指定仕様＊</th>
                <th class="sheet-col-target">適用対象＊</th>
                <th class="sheet-col-remarks">備考</th>
              </tr>
            </thead>
              <tbody class="design-rule-body">
                <?php if (is_array($designRules)): ?>
                  <?php foreach ($designRules as $designRule): ?>
                    <tr class="is-saved">
                      <td class="sheet-status">保存済み</td>
                      <?php $categoryText = trim((string) ($designRule['category'] ?? '')); ?>
                      <td><?= escapeHtml($categoryText === '' ? '分類なし' : $categoryText) ?></td>
                      <td><?= escapeHtml($designRule['checkItem'] ?? '') ?></td>
                      <td><?= escapeHtml($designRule['projectCriteria'] ?? '') ?></td>
                      <td><?= escapeHtml(designRuleTargetLabel($designRule['unitId'] ?? null, $unitsById)) ?></td>
                      <td><?= escapeHtml($designRule['remarks'] ?? '') ?></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>

                <?php foreach ($designRuleInputRows as $rowIndex => $inputRow): ?>
                  <?php renderNewDesignRuleRow($rowIndex, $inputRow, $designRuleFieldErrors[$rowIndex] ?? [], $registeredUnits); ?>
                <?php endforeach; ?>
              </tbody>
            </table>
            <?php // JavaScriptが行を増やすときのひな型（画面には出さない） ?>
            <template id="new-design-rule-template"><?php renderNewDesignRuleRow('__INDEX__', $emptyDesignRuleRow, [], $registeredUnits); ?></template>
          </div>

          <div class="sheet-actions">
            <button type="button" class="button-secondary add-design-rule-button">行を追加</button>
            <button type="submit" class="button-primary design-rule-save-button">保存する</button>
          </div>
        </form>
      <?php endif; ?>
    </section>

    <?php foreach ($placeholderTabs as $tabKey => $tabLabel): ?>
      <section class="sheet-section sheet-panel" data-tab="<?= escapeHtml($tabKey) ?>"<?= $activeTab === $tabKey ? '' : ' hidden' ?>>
        <h2 class="sheet-title is-tab-name"><?= escapeHtml($tabLabel) ?></h2>
        <p class="section-note">この帳票は未実装です。登録や保存はできません。</p>
      </section>
    <?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
