<?php
// 複数の画面で使う共通処理

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';

// HTMLに出力する前に必ず通す
function escapeHtml($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// 配列から文字列を取り出す（$_POST 全体や、その中の1行）。文字列でなければ空文字
// PHP標準の gettext() と衝突するため getText という名前は使えない
function getInputText($values, $key)
{
    $value = $values[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    $value = trim($value);
    // 全角空白だけの入力も、半角空白と同じく空にする。文字の途中にある空白は残す
    $trimmed = preg_replace('/^　+|　+$/u', '', $value);
    if (!is_string($trimmed)) {
        return $value;
    }
    return $trimmed;
}

// セッションを始める。CookieはJavaScriptから読めないようにする（session_startより前に指定する）
function startSession()
{
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.cookie_httponly', '1');
        session_start();
    }
}

function createCsrfToken()
{
    if (empty($_SESSION['csrfToken'])) {
        $_SESSION['csrfToken'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrfToken'];
}

function isValidCsrfToken($token)
{
    if (!isset($_SESSION['csrfToken']) || !is_string($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrfToken'], $token);
}

// 同じ欄に複数の理由があるときは、続けて1つの文にする
function addFieldMessage(&$fieldMessages, $fieldName, $message)
{
    if (isset($fieldMessages[$fieldName])) {
        $fieldMessages[$fieldName] .= $message;
        return;
    }
    $fieldMessages[$fieldName] = $message;
}

// 未入力の追加行は「新規」。入力途中は「未保存」。誤りのある行は「要修正」
function sheetRowStatus($values, $hasError)
{
    if ($hasError) {
        return '要修正';
    }
    $joined = '';
    foreach ($values as $value) {
        $joined .= (string) $value;
    }
    if ($joined === '') {
        return '新規';
    }
    return '未保存';
}

// 表の上に出す短い件数。欄ごとの文章は、各入力欄の下に出す
function fieldErrorSummary($fieldErrors)
{
    $rowCount = 0;
    $placeCount = 0;
    foreach ($fieldErrors as $rowErrors) {
        if (!is_array($rowErrors) || count($rowErrors) === 0) {
            continue;
        }
        $rowCount++;
        $placeCount += count($rowErrors);
    }
    if ($rowCount === 0) {
        return '';
    }
    return $rowCount . '行に入力エラーがあります。' . $placeCount . 'か所を修正してください。今回は保存されていません。';
}

// 画面表示用の番号を、DBの実IDから作る。1から始まることは前提にしない
function formatDisplayCode($prefix, $id)
{
    $id = (int) $id;
    if ($id < 1) {
        return '';
    }
    return $prefix . sprintf('%03d', $id);
}

// 画面用の番号からDBの整数IDを戻す。形式が違うときは 0
function parseDisplayCode($prefix, $code)
{
    if (!is_string($code) || !preg_match('/^' . $prefix . '(\d+)$/', $code, $matches)) {
        return 0;
    }
    $id = (int) $matches[1];
    if ($id < 1) {
        return 0;
    }
    return $id;
}

// 同じリクエスト内ではPDO接続を使い回す
function getAppDbConnection()
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = getDbConnection();
    return $pdo;
}

// 設定のデモ契約者IDが正の整数で、accounts に存在するときだけ返す
// URL・フォーム・JavaScriptからは受け取らない
function getCurrentAccountId()
{
    static $cachedAccountId = null;
    static $isResolved = false;
    if ($isResolved) {
        return $cachedAccountId;
    }
    $isResolved = true;
    $cachedAccountId = false;

    try {
        $dbConfig = loadDbConfig();
        $demoAccountId = $dbConfig['demoAccountId'] ?? null;
        if (!is_int($demoAccountId) || $demoAccountId < 1) {
            return false;
        }

        $pdo = getAppDbConnection();
        $statement = $pdo->prepare('SELECT id FROM accounts WHERE id = ?');
        $statement->execute([$demoAccountId]);
        $accountRow = $statement->fetch();
        if (!is_array($accountRow)) {
            return false;
        }

        $cachedAccountId = $demoAccountId;
        return $cachedAccountId;
    } catch (Throwable $throwable) {
        return false;
    }
}

function mapFacilityRow($row)
{
    $facilityId = (int) ($row['id'] ?? 0);
    return [
        'facilityId' => formatDisplayCode('FAC', $facilityId),
        'facilityName' => (string) ($row['facility_name'] ?? ''),
        'location' => (string) ($row['location'] ?? ''),
        'remarks' => (string) ($row['remarks'] ?? ''),
        'createdAt' => (string) ($row['created_at'] ?? ''),
    ];
}

function mapUnitRow($row)
{
    $unitId = (int) ($row['id'] ?? 0);
    $facilityId = (int) ($row['facility_id'] ?? 0);
    $floorArea = $row['floor_area'] ?? null;
    if ($floorArea === null || $floorArea === '') {
        $floorArea = null;
    }

    return [
        'unitId' => formatDisplayCode('UNIT', $unitId),
        'facilityId' => formatDisplayCode('FAC', $facilityId),
        'unitNumber' => (string) ($row['unit_number'] ?? ''),
        'tenantName' => (string) ($row['tenant_name'] ?? ''),
        'floor' => (string) ($row['floor'] ?? ''),
        'businessType' => (string) ($row['business_type'] ?? ''),
        'floorArea' => $floorArea,
        'remarks' => (string) ($row['remarks'] ?? ''),
        'createdAt' => (string) ($row['created_at'] ?? ''),
    ];
}

// 現在の契約者の施設だけを返す。0件は空配列、失敗は false
function readFacilityRecords()
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return false;
    }

    try {
        $pdo = getAppDbConnection();
        $statement = $pdo->prepare(
            'SELECT id, facility_name, location, remarks, created_at
             FROM facilities
             WHERE account_id = ?'
        );
        $statement->execute([$accountId]);
        $rows = $statement->fetchAll();
    } catch (Throwable $throwable) {
        return false;
    }

    $records = [];
    foreach ($rows as $row) {
        $records[] = mapFacilityRow($row);
    }
    return $records;
}

// 現在の契約者の施設に属する区画だけを返す。0件は空配列、失敗は false
function readUnitRecords()
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return false;
    }

    try {
        $pdo = getAppDbConnection();
        $statement = $pdo->prepare(
            'SELECT units.id, units.facility_id, units.unit_number, units.tenant_name,
                    units.floor, units.business_type, units.floor_area, units.remarks, units.created_at
             FROM units
             INNER JOIN facilities ON facilities.id = units.facility_id
             WHERE facilities.account_id = ?'
        );
        $statement->execute([$accountId]);
        $rows = $statement->fetchAll();
    } catch (Throwable $throwable) {
        return false;
    }

    $records = [];
    foreach ($rows as $row) {
        $records[] = mapUnitRow($row);
    }
    return $records;
}

// 現在の契約者の工事区分だけを返す。0件は空配列、失敗は false
function readWorkDivisionRecords()
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return false;
    }

    try {
        $pdo = getAppDbConnection();
        $statement = $pdo->prepare(
            'SELECT id, facility_id, work_type, work_item, a_work, b_work, c_work, remarks, created_at
             FROM work_divisions
             WHERE account_id = ?'
        );
        $statement->execute([$accountId]);
        $rows = $statement->fetchAll();
    } catch (Throwable $throwable) {
        return false;
    }

    $records = [];
    foreach ($rows as $row) {
        $facilityId = $row['facility_id'];
        $records[] = [
            'workDivisionId' => formatDisplayCode('WD', $row['id'] ?? 0),
            'facilityId' => ($facilityId === null || $facilityId === '') ? null : formatDisplayCode('FAC', $facilityId),
            'workType' => (string) ($row['work_type'] ?? ''),
            'workItem' => (string) ($row['work_item'] ?? ''),
            'aWork' => (string) ($row['a_work'] ?? ''),
            'bWork' => (string) ($row['b_work'] ?? ''),
            'cWork' => (string) ($row['c_work'] ?? ''),
            'remarks' => (string) ($row['remarks'] ?? ''),
            'createdAt' => (string) ($row['created_at'] ?? ''),
        ];
    }
    return $records;
}

// 現在の契約者の施設に属する設計指針書だけを返す。0件は空配列、失敗は false
function readDesignRuleRecords()
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return false;
    }

    try {
        $pdo = getAppDbConnection();
        $statement = $pdo->prepare(
            'SELECT design_rules.id, design_rules.facility_id, design_rules.unit_id,
                    design_rules.category, design_rules.check_item, design_rules.project_criteria,
                    design_rules.remarks, design_rules.created_at
             FROM design_rules
             INNER JOIN facilities ON facilities.id = design_rules.facility_id
             WHERE facilities.account_id = ?'
        );
        $statement->execute([$accountId]);
        $rows = $statement->fetchAll();
    } catch (Throwable $throwable) {
        return false;
    }

    $records = [];
    foreach ($rows as $row) {
        $unitId = $row['unit_id'];
        $records[] = [
            'designRuleId' => formatDisplayCode('DR', $row['id'] ?? 0),
            'facilityId' => formatDisplayCode('FAC', $row['facility_id'] ?? 0),
            'unitId' => $unitId === null ? null : formatDisplayCode('UNIT', $unitId),
            'category' => (string) ($row['category'] ?? ''),
            'checkItem' => (string) ($row['check_item'] ?? ''),
            'projectCriteria' => (string) ($row['project_criteria'] ?? ''),
            'remarks' => (string) ($row['remarks'] ?? ''),
            'createdAt' => (string) ($row['created_at'] ?? ''),
        ];
    }
    return $records;
}

// 指定した種類のレコードだけを配列で返す
// 施設、区画、工事区分、設計指針書はDBから読む
// 未知の種類、または読めないときは false
function readRecords($recordType)
{
    if ($recordType === 'facility') {
        return readFacilityRecords();
    }
    if ($recordType === 'unit') {
        return readUnitRecords();
    }
    if ($recordType === 'workDivision') {
        return readWorkDivisionRecords();
    }
    if ($recordType === 'designRule') {
        return readDesignRuleRecords();
    }

    return false;
}

// 工事区分を複数行まとめて保存する。すべて成功したときだけ true
function saveWorkDivisions($workDivisions)
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return false;
    }

    $pdo = null;
    try {
        $pdo = getAppDbConnection();
        $pdo->beginTransaction();

        $lockStatement = $pdo->prepare('SELECT id FROM accounts WHERE id = ? FOR UPDATE');
        $lockStatement->execute([$accountId]);
        $accountRow = $lockStatement->fetch();
        if (!is_array($accountRow)) {
            $pdo->rollBack();
            return false;
        }

        // ロック後に施設の有無を見る。施設がなければ facility_id は NULL
        $facilityStatement = $pdo->prepare('SELECT id FROM facilities WHERE account_id = ?');
        $facilityStatement->execute([$accountId]);
        $facilityRow = $facilityStatement->fetch();
        $facilityId = null;
        if (is_array($facilityRow)) {
            $facilityId = (int) ($facilityRow['id'] ?? 0);
            if ($facilityId < 1) {
                $pdo->rollBack();
                return false;
            }
        }

        $insertStatement = $pdo->prepare(
            'INSERT INTO work_divisions (
                account_id, facility_id, work_type, work_item, a_work, b_work, c_work, remarks
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($workDivisions as $workDivision) {
            $insertStatement->execute([
                $accountId,
                $facilityId,
                $workDivision['workType'],
                $workDivision['workItem'],
                $workDivision['aWork'],
                $workDivision['bWork'],
                $workDivision['cWork'],
                $workDivision['remarks'],
            ]);
        }

        $pdo->commit();
        return true;
    } catch (Throwable $throwable) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false;
    }
}

// 区画番号の重複判定用に揃える。保存する表記は変えない
// 全角の英数字を半角にし、大文字と小文字を区別しない
function normalizeUnitNumber($unitNumber)
{
    $unitNumber = trim((string) $unitNumber);
    if ($unitNumber === '' || !mb_check_encoding($unitNumber, 'UTF-8')) {
        return '';
    }

    $halfWidth = mb_convert_kana($unitNumber, 'a', 'UTF-8');
    return mb_strtolower($halfWidth, 'UTF-8');
}

// 面積を検証する。空欄は null、正しい値は数値、不正な値は false
// 全角数字は半角に直して受け付ける。0より大きく MAX_FLOOR_AREA 以下、小数第2位まで
function parseFloorArea($value)
{
    if ($value === '') {
        return null;
    }
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        return false;
    }

    // 全角数字と全角ピリオドを半角にする（n は「．」を変換しない）
    $value = str_replace('．', '.', mb_convert_kana($value, 'n', 'UTF-8'));
    if (!preg_match('/^(\d{1,5})(?:\.(\d{1,2}))?$/', $value, $matches)) {
        return false;
    }

    // 小数の誤差を避けるため、100倍した整数で比べる（99999.99 → 9999999）
    $fraction = str_pad($matches[2] ?? '', 2, '0');
    $cents = ((int) $matches[1]) * 100 + (int) $fraction;
    if ($cents < 1 || $cents > 9999999) {
        return false;
    }

    return $cents / 100;
}

// 施設を1件保存する。'saved' 'duplicate' 'failed' のいずれか
function saveFacility($facility)
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return 'failed';
    }

    $pdo = null;
    try {
        $pdo = getAppDbConnection();
        $pdo->beginTransaction();

        // 同じ契約者への同時登録を防ぐため、先に契約者行をロックする
        $lockStatement = $pdo->prepare('SELECT id FROM accounts WHERE id = ? FOR UPDATE');
        $lockStatement->execute([$accountId]);
        $accountRow = $lockStatement->fetch();
        if (!is_array($accountRow)) {
            $pdo->rollBack();
            return 'failed';
        }

        $existingStatement = $pdo->prepare('SELECT id FROM facilities WHERE account_id = ?');
        $existingStatement->execute([$accountId]);
        if (is_array($existingStatement->fetch())) {
            $pdo->rollBack();
            return 'duplicate';
        }

        $insertStatement = $pdo->prepare(
            'INSERT INTO facilities (account_id, facility_name, location, remarks)
             VALUES (?, ?, ?, ?)'
        );
        $insertStatement->execute([
            $accountId,
            $facility['facilityName'],
            $facility['location'],
            $facility['remarks'],
        ]);

        $facilityId = (int) $pdo->lastInsertId();
        if ($facilityId < 1) {
            $pdo->rollBack();
            return 'failed';
        }

        // 施設登録前に保存した工事区分があれば、同じ契約者の未紐付け行だけを結ぶ
        $linkStatement = $pdo->prepare(
            'UPDATE work_divisions
             SET facility_id = ?
             WHERE account_id = ?
               AND facility_id IS NULL'
        );
        $linkStatement->execute([$facilityId, $accountId]);

        $pdo->commit();
        return 'saved';
    } catch (PDOException $pdoException) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (($pdoException->errorInfo[0] ?? '') === '23000') {
            return 'duplicate';
        }
        return 'failed';
    } catch (Throwable $throwable) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return 'failed';
    }
}

// 区画を複数行まとめて保存する。'saved' 'duplicate' 'noFacility' 'failed' のいずれか
function saveUnits($units)
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return 'failed';
    }

    $pdo = null;
    try {
        $pdo = getAppDbConnection();
        $pdo->beginTransaction();

        $lockStatement = $pdo->prepare('SELECT id FROM accounts WHERE id = ? FOR UPDATE');
        $lockStatement->execute([$accountId]);
        $accountRow = $lockStatement->fetch();
        if (!is_array($accountRow)) {
            $pdo->rollBack();
            return 'failed';
        }

        // 登録先は画面から受け取らず、現在の契約者の施設から決める
        $facilityStatement = $pdo->prepare('SELECT id FROM facilities WHERE account_id = ?');
        $facilityStatement->execute([$accountId]);
        $facilityRow = $facilityStatement->fetch();
        if (!is_array($facilityRow)) {
            $pdo->rollBack();
            return 'noFacility';
        }
        $facilityId = (int) ($facilityRow['id'] ?? 0);
        if ($facilityId < 1) {
            $pdo->rollBack();
            return 'failed';
        }

        $existingStatement = $pdo->prepare(
            'SELECT unit_number_key FROM units WHERE facility_id = ?'
        );
        $existingStatement->execute([$facilityId]);
        $usedKeys = [];
        foreach ($existingStatement->fetchAll() as $existingRow) {
            $existingKey = (string) ($existingRow['unit_number_key'] ?? '');
            if ($existingKey !== '') {
                $usedKeys[$existingKey] = true;
            }
        }

        foreach ($units as $unit) {
            $unitKey = normalizeUnitNumber($unit['unitNumber'] ?? '');
            if ($unitKey === '' || isset($usedKeys[$unitKey])) {
                $pdo->rollBack();
                return 'duplicate';
            }
            $usedKeys[$unitKey] = true;
        }

        $insertStatement = $pdo->prepare(
            'INSERT INTO units (
                facility_id, unit_number, unit_number_key, tenant_name, floor, business_type, floor_area, remarks
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        foreach ($units as $unit) {
            $floorArea = $unit['floorArea'] ?? null;
            $insertStatement->execute([
                $facilityId,
                $unit['unitNumber'],
                normalizeUnitNumber($unit['unitNumber']),
                $unit['tenantName'],
                $unit['floor'],
                $unit['businessType'],
                $floorArea,
                $unit['remarks'],
            ]);
        }

        $pdo->commit();
        return 'saved';
    } catch (PDOException $pdoException) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (($pdoException->errorInfo[0] ?? '') === '23000') {
            return 'duplicate';
        }
        return 'failed';
    } catch (Throwable $throwable) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return 'failed';
    }
}

// 設計指針書を複数行まとめて保存する。'saved' 'noFacility' 'missingUnit' 'failed' のいずれか
function saveDesignRules($designRules)
{
    $accountId = getCurrentAccountId();
    if ($accountId === false) {
        return 'failed';
    }

    $pdo = null;
    try {
        $pdo = getAppDbConnection();
        $pdo->beginTransaction();

        $lockStatement = $pdo->prepare('SELECT id FROM accounts WHERE id = ? FOR UPDATE');
        $lockStatement->execute([$accountId]);
        $accountRow = $lockStatement->fetch();
        if (!is_array($accountRow)) {
            $pdo->rollBack();
            return 'failed';
        }

        $facilityStatement = $pdo->prepare('SELECT id FROM facilities WHERE account_id = ?');
        $facilityStatement->execute([$accountId]);
        $facilityRow = $facilityStatement->fetch();
        if (!is_array($facilityRow)) {
            $pdo->rollBack();
            return 'noFacility';
        }
        $facilityId = (int) ($facilityRow['id'] ?? 0);
        if ($facilityId < 1) {
            $pdo->rollBack();
            return 'failed';
        }

        $unitStatement = $pdo->prepare(
            'SELECT id FROM units WHERE id = ? AND facility_id = ?'
        );
        $insertStatement = $pdo->prepare(
            'INSERT INTO design_rules (
                facility_id, unit_id, category, check_item, project_criteria, remarks
             ) VALUES (?, ?, ?, ?, ?, ?)'
        );

        foreach ($designRules as $designRule) {
            $unitDbId = null;
            $postedUnitId = $designRule['unitId'];
            if ($postedUnitId !== null) {
                $unitDbId = parseDisplayCode('UNIT', $postedUnitId);
                $unitStatement->execute([$unitDbId, $facilityId]);
                $unitRow = $unitStatement->fetch();
                if (!is_array($unitRow)) {
                    $pdo->rollBack();
                    return 'missingUnit';
                }
            }

            $insertStatement->execute([
                $facilityId,
                $unitDbId,
                $designRule['category'],
                $designRule['checkItem'],
                $designRule['projectCriteria'],
                $designRule['remarks'],
            ]);
        }

        $pdo->commit();
        return 'saved';
    } catch (Throwable $throwable) {
        if ($pdo instanceof PDO && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return 'failed';
    }
}

// 設計指針書を、施設共通か、指定した区画だけに絞る
// 施設共通は unitId が明示的に null の行だけ。空文字やキーの欠落は含めない
function filterDesignRules($designRules, $unitId)
{
    $matched = [];
    foreach ($designRules as $designRule) {
        $hasUnitId = array_key_exists('unitId', $designRule);
        if ($unitId === null) {
            if ($hasUnitId && $designRule['unitId'] === null) {
                $matched[] = $designRule;
            }
        } elseif ($hasUnitId && $designRule['unitId'] === $unitId) {
            $matched[] = $designRule;
        }
    }
    return $matched;
}

// 分類ごとにまとめる。空の分類は「分類なし」として最後に置く
function groupByCategory($records)
{
    $groups = [];
    foreach ($records as $record) {
        $category = trim((string) ($record['category'] ?? ''));
        if ($category === '') {
            $category = '分類なし';
        }
        if (!isset($groups[$category])) {
            $groups[$category] = [];
        }
        $groups[$category][] = $record;
    }

    $grouped = [];
    foreach ($groups as $label => $items) {
        if ($label === '分類なし') {
            continue;
        }
        $grouped[] = [
            'label' => $label,
            'items' => $items,
        ];
    }
    if (isset($groups['分類なし'])) {
        $grouped[] = [
            'label' => '分類なし',
            'items' => $groups['分類なし'],
        ];
    }
    return $grouped;
}

// 工事区分を、工事種別の順にまとめる
function groupWorkDivisions($workDivisions)
{
    $grouped = [];
    foreach (WORK_TYPES as $workType) {
        $items = [];
        foreach ($workDivisions as $workDivision) {
            if (($workDivision['workType'] ?? '') === $workType) {
                $items[] = $workDivision;
            }
        }
        if (count($items) > 0) {
            $grouped[] = [
                'label' => $workType,
                'items' => $items,
            ];
        }
    }
    return $grouped;
}
