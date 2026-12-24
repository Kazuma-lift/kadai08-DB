<?php
// 複数の画面で使う共通処理

require_once __DIR__ . '/../config/config.php';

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

// 開き済み・ロック済みのファイルから、指定した種類のレコードだけを集める
// 壊れた行がある、または最後まで読めなかったときは false（空として扱わない）
function readRecordsFromFile($file, $recordType)
{
    if (!rewind($file)) {
        return false;
    }

    $records = [];
    while (($line = fgets($file)) !== false) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }

        $record = json_decode($line, true);
        if (!is_array($record) || !isset($record['recordType'])) {
            return false;
        }
        if ($record['recordType'] === $recordType) {
            $records[] = $record;
        }
    }

    // 最後まで読み切れていなければ、読み込みエラー
    if (!feof($file)) {
        return false;
    }

    return $records;
}

// 指定した種類のレコードだけを配列で返す
// ファイルがないときは空配列。読めない、または壊れた行があるときは false
function readRecords($recordType)
{
    if (!file_exists(DATA_FILE)) {
        return [];
    }

    $file = fopen(DATA_FILE, 'r');
    if ($file === false) {
        return false;
    }

    // 読み込み中に保存で内容が変わらないよう、共有ロックをかける
    if (!flock($file, LOCK_SH)) {
        fclose($file);
        return false;
    }

    $records = readRecordsFromFile($file, $recordType);

    flock($file, LOCK_UN);
    fclose($file);
    return $records;
}

// 工事区分を複数行まとめて保存する。すべて成功したときだけ true
function saveWorkDivisions($workDivisions)
{
    // 読みながら末尾へ追記できる開き方
    $file = fopen(DATA_FILE, 'a+');
    if ($file === false) {
        return false;
    }

    // IDの作成から書き込み完了までロックを維持する（途中で他の保存が割り込むとIDが重複する）
    if (!flock($file, LOCK_EX)) {
        fclose($file);
        return false;
    }

    $isSaved = false;
    // ロック中のこのハンドルで読む。readRecords() は別のハンドルを開くので、ここで使うとデッドロックする
    $savedRows = readRecordsFromFile($file, 'workDivision');

    if ($savedRows !== false) {
        // 保存済みIDの最大番号の続きから振る（例: WD001）
        $maxNumber = 0;
        foreach ($savedRows as $savedRow) {
            $number = (int) substr($savedRow['workDivisionId'] ?? '', 2);
            if ($number > $maxNumber) {
                $maxNumber = $number;
            }
        }

        $createdAt = date('Y-m-d H:i:s');
        $text = '';
        $isJsonFailed = false;

        foreach ($workDivisions as $workDivision) {
            $maxNumber++;
            $record = [
                'recordType' => 'workDivision',
                'workDivisionId' => sprintf('WD%03d', $maxNumber),
                'facilityId' => FACILITY_ID,
                'workType' => $workDivision['workType'],
                'workItem' => $workDivision['workItem'],
                'aWork' => $workDivision['aWork'],
                'bWork' => $workDivision['bWork'],
                'cWork' => $workDivision['cWork'],
                'remarks' => $workDivision['remarks'],
                'createdAt' => $createdAt,
            ];

            $json = json_encode($record, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                $isJsonFailed = true;
                break;
            }
            $text .= $json . PHP_EOL;
        }

        // 全行のJSON化が成功してから、まとめて書き込む
        if (!$isJsonFailed) {
            $writtenBytes = fwrite($file, $text);
            $isSaved = ($writtenBytes === strlen($text)) && fflush($file);
        }
    }

    flock($file, LOCK_UN);
    fclose($file);
    return $isSaved;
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
    $file = fopen(DATA_FILE, 'a+');
    if ($file === false) {
        return 'failed';
    }

    if (!flock($file, LOCK_EX)) {
        fclose($file);
        return 'failed';
    }

    $result = 'failed';
    $savedFacilities = readRecordsFromFile($file, 'facility');

    if ($savedFacilities !== false) {
        if (count($savedFacilities) > 0) {
            $result = 'duplicate';
        } else {
            $record = [
                'recordType' => 'facility',
                'facilityId' => FACILITY_ID,
                'facilityName' => $facility['facilityName'],
                'location' => $facility['location'],
                'remarks' => $facility['remarks'],
                'createdAt' => date('Y-m-d H:i:s'),
            ];
            $json = json_encode($record, JSON_UNESCAPED_UNICODE);
            if ($json !== false) {
                $text = $json . PHP_EOL;
                $writtenBytes = fwrite($file, $text);
                if ($writtenBytes === strlen($text) && fflush($file)) {
                    $result = 'saved';
                }
            }
        }
    }

    flock($file, LOCK_UN);
    fclose($file);
    return $result;
}

// 区画を複数行まとめて保存する。'saved' 'duplicate' 'noFacility' 'failed' のいずれか
function saveUnits($units)
{
    $file = fopen(DATA_FILE, 'a+');
    if ($file === false) {
        return 'failed';
    }

    // 施設の有無、区画番号の重複、IDの採番まで、同じロックの中で行う
    if (!flock($file, LOCK_EX)) {
        fclose($file);
        return 'failed';
    }

    $result = 'failed';
    $savedFacilities = readRecordsFromFile($file, 'facility');
    $savedUnits = readRecordsFromFile($file, 'unit');

    if ($savedFacilities !== false && $savedUnits !== false) {
        if (count($savedFacilities) === 0) {
            $result = 'noFacility';
        } else {
            $usedKeys = [];
            $maxNumber = 0;
            foreach ($savedUnits as $savedUnit) {
                $key = normalizeUnitNumber($savedUnit['unitNumber'] ?? '');
                if ($key !== '') {
                    $usedKeys[$key] = true;
                }
                $number = (int) substr($savedUnit['unitId'] ?? '', strlen('UNIT'));
                if ($number > $maxNumber) {
                    $maxNumber = $number;
                }
            }

            $isDuplicate = false;
            foreach ($units as $unit) {
                $key = normalizeUnitNumber($unit['unitNumber']);
                if ($key === '' || isset($usedKeys[$key])) {
                    $isDuplicate = true;
                    break;
                }
                $usedKeys[$key] = true;
            }

            if ($isDuplicate) {
                $result = 'duplicate';
            } else {
                $createdAt = date('Y-m-d H:i:s');
                $text = '';
                $isJsonFailed = false;

                foreach ($units as $unit) {
                    $maxNumber++;
                    $record = [
                        'recordType' => 'unit',
                        'unitId' => sprintf('UNIT%03d', $maxNumber),
                        'facilityId' => FACILITY_ID,
                        'unitNumber' => $unit['unitNumber'],
                        'tenantName' => $unit['tenantName'],
                        'floor' => $unit['floor'],
                        'businessType' => $unit['businessType'],
                        'floorArea' => $unit['floorArea'],
                        'remarks' => $unit['remarks'],
                        'createdAt' => $createdAt,
                    ];

                    $json = json_encode($record, JSON_UNESCAPED_UNICODE);
                    if ($json === false) {
                        $isJsonFailed = true;
                        break;
                    }
                    $text .= $json . PHP_EOL;
                }

                if (!$isJsonFailed) {
                    $writtenBytes = fwrite($file, $text);
                    if ($writtenBytes === strlen($text) && fflush($file)) {
                        $result = 'saved';
                    }
                }
            }
        }
    }

    flock($file, LOCK_UN);
    fclose($file);
    return $result;
}

// 設計指針書を複数行まとめて保存する。'saved' 'noFacility' 'missingUnit' 'failed' のいずれか
function saveDesignRules($designRules)
{
    $file = fopen(DATA_FILE, 'a+');
    if ($file === false) {
        return 'failed';
    }

    // 施設の有無、区画の存在、IDの採番まで、同じロックの中で行う
    if (!flock($file, LOCK_EX)) {
        fclose($file);
        return 'failed';
    }

    $result = 'failed';
    $savedFacilities = readRecordsFromFile($file, 'facility');
    $savedUnits = readRecordsFromFile($file, 'unit');
    $savedRules = readRecordsFromFile($file, 'designRule');

    if ($savedFacilities !== false && $savedUnits !== false && $savedRules !== false) {
        if (count($savedFacilities) === 0) {
            $result = 'noFacility';
        } else {
            $unitIds = [];
            foreach ($savedUnits as $savedUnit) {
                $unitId = $savedUnit['unitId'] ?? '';
                if (is_string($unitId) && $unitId !== '') {
                    $unitIds[$unitId] = true;
                }
            }

            $isMissingUnit = false;
            foreach ($designRules as $designRule) {
                $unitId = $designRule['unitId'];
                if ($unitId !== null && !isset($unitIds[$unitId])) {
                    $isMissingUnit = true;
                    break;
                }
            }

            if ($isMissingUnit) {
                $result = 'missingUnit';
            } else {
                $maxNumber = 0;
                foreach ($savedRules as $savedRule) {
                    $number = (int) substr($savedRule['designRuleId'] ?? '', strlen('DR'));
                    if ($number > $maxNumber) {
                        $maxNumber = $number;
                    }
                }

                $createdAt = date('Y-m-d H:i:s');
                $text = '';
                $isJsonFailed = false;

                foreach ($designRules as $designRule) {
                    $maxNumber++;
                    $record = [
                        'recordType' => 'designRule',
                        'designRuleId' => sprintf('DR%03d', $maxNumber),
                        'facilityId' => FACILITY_ID,
                        'unitId' => $designRule['unitId'],
                        'category' => $designRule['category'],
                        'checkItem' => $designRule['checkItem'],
                        'projectCriteria' => $designRule['projectCriteria'],
                        'remarks' => $designRule['remarks'],
                        'createdAt' => $createdAt,
                    ];

                    $json = json_encode($record, JSON_UNESCAPED_UNICODE);
                    if ($json === false) {
                        $isJsonFailed = true;
                        break;
                    }
                    $text .= $json . PHP_EOL;
                }

                if (!$isJsonFailed) {
                    $writtenBytes = fwrite($file, $text);
                    if ($writtenBytes === strlen($text) && fflush($file)) {
                        $result = 'saved';
                    }
                }
            }
        }
    }

    flock($file, LOCK_UN);
    fclose($file);
    return $result;
}

// 設計指針書を、施設共通か、指定した区画だけに絞る
// 施設共通は unitId が明示的に null の行だけ。空文字やキーの欠落は含めない
function filterDesignRules($designRules, $unitId)
{
    $matched = [];
    foreach ($designRules as $designRule) {
        if (($designRule['facilityId'] ?? '') !== FACILITY_ID) {
            continue;
        }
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
            if (($workDivision['facilityId'] ?? '') !== FACILITY_ID) {
                continue;
            }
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
