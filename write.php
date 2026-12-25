<?php
// フォームから送られたデータを検証して保存するファイル
require_once __DIR__ . '/includes/functions.php';
startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('このページはフォームから送信してください。');
}

$formErrors = [];
$fieldErrors = [];
$facilityFieldErrors = [];
$errorRowIndexes = [];
$inputRows = [];
$facilityInput = [
    'facilityName' => '',
    'location' => '',
    'remarks' => '',
];
$designRuleFormErrors = [];
$designRuleFieldErrors = [];
$designRuleErrorRowIndexes = [];
$designRuleInputRows = [];
$activeTab = '';

if (!isValidCsrfToken($_POST['csrfToken'] ?? '')) {
    $formErrors[] = '画面の有効期限が切れたか、不正な送信です。登録画面を開き直してください。';
}

// 送られた項目がPHPの上限を超えると、後ろの行だけが欠けた状態で届く。一部だけ保存しない
$lastError = error_get_last();
if (is_array($lastError) && strpos((string) ($lastError['message'] ?? ''), 'Input variables exceeded') !== false) {
    $formErrors[] = '一度に送れる入力が多すぎます。行を分けて保存してください。';
}

$allowedRecordTypes = ['workDivision', 'facility', 'unit', 'designRule'];
$recordType = getInputText($_POST, 'recordType');
if (!in_array($recordType, $allowedRecordTypes, true)) {
    $formErrors[] = '登録の種類が正しくありません。';
}

// エラーのときは、送った画面を再表示する
$redisplayPage = 'settings.php';
if ($recordType === 'facility' || $recordType === 'unit') {
    $redisplayPage = 'index.php';
}

$redirectTo = '';
$statusCode = 200;

// 設計指針書のエラーは、工事区分のエラー一覧に混ぜない
if ($recordType === 'designRule') {
    $activeTab = 'designRule';
    $designRuleFormErrors = $formErrors;
    $formErrors = [];
}

if ($recordType === 'workDivision') {
    // 送られてきた行を、文字の入力だけに揃える
    $postedRows = $_POST['rows'] ?? [];
    if (!is_array($postedRows)) {
        $postedRows = [];
    }

    foreach ($postedRows as $postedRow) {
        if (!is_array($postedRow)) {
            $postedRow = [];
        }

        $inputRow = [
            'workType' => getInputText($postedRow, 'workType'),
        ];
        foreach (WORK_DIVISION_TEXT_FIELDS as $fieldName => $fieldLabel) {
            $inputRow[$fieldName] = getInputText($postedRow, $fieldName);
        }
        $inputRows[] = $inputRow;
    }

    // 空行を除いて全行を検証する。1行でも誤りがあれば、どの行も保存しない
    $workDivisions = [];
    foreach ($inputRows as $rowIndex => $inputRow) {
        // 全項目が空の行だけ保存しない
        if (implode('', $inputRow) === '') {
            continue;
        }

        $rowFieldErrors = [];
        if (!in_array($inputRow['workType'], WORK_TYPES, true)) {
            addFieldMessage($rowFieldErrors, 'workType', '工事種別を一覧から選択してください。');
        }
        if ($inputRow['workItem'] === '') {
            addFieldMessage($rowFieldErrors, 'workItem', '工事項目を入力してください。');
        }
        foreach (WORK_DIVISION_TEXT_FIELDS as $fieldName => $fieldLabel) {
            $value = $inputRow[$fieldName];
            if (!mb_check_encoding($value, 'UTF-8')) {
                addFieldMessage($rowFieldErrors, $fieldName, $fieldLabel . 'に使用できない文字が含まれています。');
            } elseif (mb_strlen($value) > MAX_TEXT_LENGTH) {
                addFieldMessage($rowFieldErrors, $fieldName, $fieldLabel . 'は' . MAX_TEXT_LENGTH . '文字以内で入力してください。');
            }
        }

        if (count($rowFieldErrors) > 0) {
            $errorRowIndexes[] = $rowIndex;
            $fieldErrors[$rowIndex] = $rowFieldErrors;
        } else {
            $workDivisions[] = $inputRow;
        }
    }

    if (count($formErrors) === 0 && count($fieldErrors) === 0 && count($workDivisions) === 0) {
        $formErrors[] = '保存する行がありません。工事種別と工事項目を入力してください。';
    }

    if (count($formErrors) === 0 && count($fieldErrors) === 0) {
        if (saveWorkDivisions($workDivisions)) {
            $redirectTo = 'settings.php?saved=' . count($workDivisions);
        } else {
            $statusCode = 500;
            $formErrors[] = '保存に失敗しました。';
        }
    }
}

if ($recordType === 'facility') {
    $facilityInput['facilityName'] = getInputText($_POST, 'facilityName');
    foreach (FACILITY_TEXT_FIELDS as $fieldName => $fieldLabel) {
        $facilityInput[$fieldName] = getInputText($_POST, $fieldName);
    }

    if ($facilityInput['facilityName'] === '') {
        addFieldMessage($facilityFieldErrors, 'facilityName', '施設名を入力してください。');
    }

    $facilityFields = ['facilityName' => '施設名'] + FACILITY_TEXT_FIELDS;
    foreach ($facilityFields as $fieldName => $fieldLabel) {
        $value = $facilityInput[$fieldName];
        if (!mb_check_encoding($value, 'UTF-8')) {
            addFieldMessage($facilityFieldErrors, $fieldName, $fieldLabel . 'に使用できない文字が含まれています。');
        } elseif (mb_strlen($value) > MAX_TEXT_LENGTH) {
            addFieldMessage($facilityFieldErrors, $fieldName, $fieldLabel . 'は' . MAX_TEXT_LENGTH . '文字以内で入力してください。');
        }
    }

    if (count($formErrors) === 0 && count($facilityFieldErrors) === 0) {
        $existingFacilities = readRecords('facility');
        if ($existingFacilities === false) {
            $formErrors[] = 'データを読み込めませんでした。';
        } elseif (count($existingFacilities) > 0) {
            $formErrors[] = '施設はすでに登録されています。';
        }
    }

    if (count($formErrors) === 0 && count($facilityFieldErrors) === 0) {
        $saveResult = saveFacility($facilityInput);
        if ($saveResult === 'saved') {
            $redirectTo = 'index.php?saved=facility';
        } elseif ($saveResult === 'duplicate') {
            $formErrors[] = '施設はすでに登録されています。';
        } else {
            $statusCode = 500;
            $formErrors[] = '保存に失敗しました。';
        }
    }
}

if ($recordType === 'unit') {
    $postedRows = $_POST['rows'] ?? [];
    if (!is_array($postedRows)) {
        $postedRows = [];
    }

    foreach ($postedRows as $postedRow) {
        if (!is_array($postedRow)) {
            $postedRow = [];
        }

        $inputRow = [
            'unitNumber' => getInputText($postedRow, 'unitNumber'),
            'floorArea' => getInputText($postedRow, 'floorArea'),
        ];
        foreach (UNIT_TEXT_FIELDS as $fieldName => $fieldLabel) {
            // 画面の送信名。店舗名称と業種は Safari の連絡先判定を避ける別名にする
            $postedFieldName = $fieldName;
            if ($fieldName === 'tenantName') {
                $postedFieldName = 'tenant';
            } elseif ($fieldName === 'businessType') {
                $postedFieldName = 'industry';
            }
            $inputRow[$fieldName] = getInputText($postedRow, $postedFieldName);
        }
        $inputRows[] = $inputRow;
    }

    $existingKeys = [];
    $hasFacility = false;
    $existingFacilities = readRecords('facility');
    $existingUnits = readRecords('unit');
    if ($existingFacilities === false || $existingUnits === false) {
        $formErrors[] = 'データを読み込めませんでした。';
    } else {
        $hasFacility = count($existingFacilities) > 0;
        foreach ($existingUnits as $existingUnit) {
            $existingKey = normalizeUnitNumber($existingUnit['unitNumber'] ?? '');
            if ($existingKey !== '') {
                $existingKeys[$existingKey] = true;
            }
        }
    }

    // 空行を除いて全行を検証する。1行でも誤りがあれば、どの行も保存しない
    $units = [];
    $batchKeys = [];
    foreach ($inputRows as $rowIndex => $inputRow) {
        if (implode('', $inputRow) === '') {
            continue;
        }

        $rowFieldErrors = [];
        if ($inputRow['unitNumber'] === '') {
            addFieldMessage($rowFieldErrors, 'unitNumber', '区画番号を入力してください。');
        }

        $textFields = ['unitNumber' => '区画番号'] + UNIT_TEXT_FIELDS;
        foreach ($textFields as $fieldName => $fieldLabel) {
            $value = $inputRow[$fieldName];
            if (!mb_check_encoding($value, 'UTF-8')) {
                addFieldMessage($rowFieldErrors, $fieldName, $fieldLabel . 'に使用できない文字が含まれています。');
            } elseif (mb_strlen($value) > MAX_TEXT_LENGTH) {
                addFieldMessage($rowFieldErrors, $fieldName, $fieldLabel . 'は' . MAX_TEXT_LENGTH . '文字以内で入力してください。');
            }
        }

        $floorArea = parseFloorArea($inputRow['floorArea']);
        if ($floorArea === false) {
            addFieldMessage($rowFieldErrors, 'floorArea', '面積は0より大きく' . MAX_FLOOR_AREA . '以下の数値で、小数は第2位まで入力してください。');
        }

        if ($inputRow['unitNumber'] !== '' && mb_check_encoding($inputRow['unitNumber'], 'UTF-8')) {
            $unitKey = normalizeUnitNumber($inputRow['unitNumber']);
            if (isset($batchKeys[$unitKey])) {
                addFieldMessage($rowFieldErrors, 'unitNumber', '区画番号「' . $inputRow['unitNumber'] . '」が入力行の中で重複しています。');
            } else {
                $batchKeys[$unitKey] = true;
            }
            if (isset($existingKeys[$unitKey])) {
                addFieldMessage($rowFieldErrors, 'unitNumber', '区画番号「' . $inputRow['unitNumber'] . '」はすでに登録されています。');
            }
        }

        if (count($rowFieldErrors) > 0) {
            $errorRowIndexes[] = $rowIndex;
            $fieldErrors[$rowIndex] = $rowFieldErrors;
        } else {
            $units[] = [
                'unitNumber' => $inputRow['unitNumber'],
                'tenantName' => $inputRow['tenantName'],
                'floor' => $inputRow['floor'],
                'businessType' => $inputRow['businessType'],
                'floorArea' => $floorArea,
                'remarks' => $inputRow['remarks'],
            ];
        }
    }

    if (count($formErrors) === 0 && count($fieldErrors) === 0 && count($units) === 0) {
        $formErrors[] = '保存する行がありません。区画番号を入力してください。';
    }

    if (count($formErrors) === 0 && count($fieldErrors) === 0 && !$hasFacility) {
        $formErrors[] = '区画を登録する前に、施設を登録してください。';
    }

    if (count($formErrors) === 0 && count($fieldErrors) === 0) {
        $saveResult = saveUnits($units);
        if ($saveResult === 'saved') {
            $redirectTo = 'index.php?saved=' . count($units);
        } elseif ($saveResult === 'duplicate') {
            $formErrors[] = '同じ区画番号が直前に登録されました。画面を開き直してください。';
        } elseif ($saveResult === 'noFacility') {
            $formErrors[] = '区画を登録する前に、施設を登録してください。';
        } else {
            $statusCode = 500;
            $formErrors[] = '保存に失敗しました。';
        }
    }
}

if ($recordType === 'designRule') {
    $postedRows = $_POST['rows'] ?? [];
    if (!is_array($postedRows)) {
        $postedRows = [];
    }

    foreach ($postedRows as $postedRow) {
        if (!is_array($postedRow)) {
            $postedRow = [];
        }

        $inputRow = [
            'targetUnitId' => getInputText($postedRow, 'targetUnitId'),
        ];
        foreach (DESIGN_RULE_TEXT_FIELDS as $fieldName => $fieldLabel) {
            $inputRow[$fieldName] = getInputText($postedRow, $fieldName);
        }
        $designRuleInputRows[] = $inputRow;
    }

    $knownUnitIds = [];
    $hasFacility = false;
    $isDataRead = false;
    $existingFacilities = readRecords('facility');
    $existingUnits = readRecords('unit');
    if ($existingFacilities === false || $existingUnits === false) {
        $designRuleFormErrors[] = 'データを読み込めませんでした。';
    } else {
        $isDataRead = true;
        $hasFacility = count($existingFacilities) > 0;
        foreach ($existingUnits as $existingUnit) {
            $unitId = $existingUnit['unitId'] ?? '';
            if (is_string($unitId) && $unitId !== '') {
                $knownUnitIds[$unitId] = true;
            }
        }
    }

    $designRules = [];
    foreach ($designRuleInputRows as $rowIndex => $inputRow) {
        if (implode('', $inputRow) === '') {
            continue;
        }

        $rowFieldErrors = [];
        if ($inputRow['checkItem'] === '') {
            addFieldMessage($rowFieldErrors, 'checkItem', '項目を入力してください。');
        }
        if ($inputRow['projectCriteria'] === '') {
            addFieldMessage($rowFieldErrors, 'projectCriteria', '設計条件・指定仕様を入力してください。');
        }
        foreach (DESIGN_RULE_TEXT_FIELDS as $fieldName => $fieldLabel) {
            $value = $inputRow[$fieldName];
            if (!mb_check_encoding($value, 'UTF-8')) {
                addFieldMessage($rowFieldErrors, $fieldName, $fieldLabel . 'に使用できない文字が含まれています。');
            } elseif (mb_strlen($value) > MAX_TEXT_LENGTH) {
                addFieldMessage($rowFieldErrors, $fieldName, $fieldLabel . 'は' . MAX_TEXT_LENGTH . '文字以内で入力してください。');
            }
        }

        $unitId = null;
        if ($inputRow['targetUnitId'] === '') {
            addFieldMessage($rowFieldErrors, 'targetUnitId', '適用対象を選択してください。');
        } elseif ($inputRow['targetUnitId'] === DESIGN_RULE_ALL_UNITS) {
            $unitId = null;
        } elseif (!isset($knownUnitIds[$inputRow['targetUnitId']])) {
            // データを読めなかったときは区画を確かめられないので、読み込みエラーだけを出す
            if ($isDataRead) {
                addFieldMessage($rowFieldErrors, 'targetUnitId', '適用対象の区画が見つかりません。画面を開き直してください。');
            }
        } else {
            $unitId = $inputRow['targetUnitId'];
        }

        if (count($rowFieldErrors) > 0) {
            $designRuleErrorRowIndexes[] = $rowIndex;
            $designRuleFieldErrors[$rowIndex] = $rowFieldErrors;
        } else {
            $designRules[] = [
                'category' => $inputRow['category'],
                'checkItem' => $inputRow['checkItem'],
                'projectCriteria' => $inputRow['projectCriteria'],
                'remarks' => $inputRow['remarks'],
                'unitId' => $unitId,
            ];
        }
    }

    if (count($designRuleFormErrors) === 0 && count($designRuleFieldErrors) === 0 && count($designRules) === 0) {
        $designRuleFormErrors[] = '保存する行がありません。項目、設計条件・指定仕様、適用対象を入力してください。';
    }

    if (count($designRuleFormErrors) === 0 && count($designRuleFieldErrors) === 0 && !$hasFacility) {
        $designRuleFormErrors[] = '設計指針書を登録する前に、施設を登録してください。';
    }

    if (count($designRuleFormErrors) === 0 && count($designRuleFieldErrors) === 0) {
        $saveResult = saveDesignRules($designRules);
        if ($saveResult === 'saved') {
            $redirectTo = 'settings.php?tab=designRule&saved=' . count($designRules);
        } elseif ($saveResult === 'noFacility') {
            $designRuleFormErrors[] = '設計指針書を登録する前に、施設を登録してください。';
        } elseif ($saveResult === 'missingUnit') {
            $designRuleFormErrors[] = '適用対象の区画が見つかりません。画面を開き直してください。';
        } else {
            $statusCode = 500;
            $designRuleFormErrors[] = '保存に失敗しました。';
        }
    }
}

if ($redirectTo !== '') {
    // 成功したときだけリダイレクトする（再読み込みによる二重保存を防ぐ）
    header('Location: ' . $redirectTo);
    exit;
}

if ($statusCode === 200) {
    $statusCode = 400;
}
http_response_code($statusCode);

// 入力内容とエラーを残したまま登録画面を再表示する（リダイレクトしない）
require __DIR__ . '/' . $redisplayPage;
