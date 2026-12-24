<?php
// アプリ全体で使う固定値

date_default_timezone_set('Asia/Tokyo');
// json_encodeが 99999.99 のような小数を、末尾の長い桁なしで書くようにする（XAMPPのphp.iniは100）
ini_set('serialize_precision', '-1');

const APP_NAME = 'Plumbline by Landever';
const FACILITY_ID = 'FAC001';
const DATA_FILE = __DIR__ . '/../data/data.txt';
const MAX_TEXT_LENGTH = 200;

// 工事区分で選択できる工事種別（この順で表示する）
const WORK_TYPES = ['建築工事', '空調設備工事', '給排水工事', '防災設備工事', '電気設備工事'];

// 工事区分の文字入力欄（キー => 画面の名前）。文字数の上限はすべて MAX_TEXT_LENGTH
const WORK_DIVISION_TEXT_FIELDS = [
    'workItem' => '工事項目',
    'aWork' => 'A工事',
    'bWork' => 'B工事',
    'cWork' => 'C工事',
    'remarks' => '備考',
];

// 施設の文字入力欄（施設名は必須なので別に検証する）
const FACILITY_TEXT_FIELDS = [
    'location' => '所在地',
    'remarks' => '備考',
];

// 区画の文字入力欄（区画番号・面積は別に検証する）
const UNIT_TEXT_FIELDS = [
    'tenantName' => '店舗名称',
    'floor' => '階数',
    'businessType' => '業種',
    'remarks' => '備考',
];

// 面積の上限。0より大きく、小数第2位まで
const MAX_FLOOR_AREA = '99999.99';

// 設計指針書の文字入力欄（適用対象は別に検証する）。文字数の上限はすべて MAX_TEXT_LENGTH
const DESIGN_RULE_TEXT_FIELDS = [
    'category' => '分類',
    'checkItem' => '項目',
    'projectCriteria' => '設計条件・指定仕様',
    'remarks' => '備考',
];

// 適用対象で「全区画」を選んだときの送信値。保存する unitId は null にする
const DESIGN_RULE_ALL_UNITS = 'all';
