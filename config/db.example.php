<?php
// 接続設定の見本。実際の値は非公開ファイルにだけ書く。
// このファイルのままでは接続しない。デモ契約者IDは未設定のままにする。
//
// ローカル: ホームの .config/plumbline/kadai08-db.php
//   environment は省略するか 'local'。接続先は 127.0.0.1 と 3306 だけ。
// さくら: ホームの private/plumbline/kadai08-db.php
//   environment は 'production'。ホストとポートは管理画面で確認した値を書く。

return [
    'environment' => 'local',
    'host' => '127.0.0.1',
    'port' => 3306,
    'dbName' => 'your_database_name',
    'dbUser' => 'your_database_user',
    'dbPassword' => 'your_database_password',
    'demoAccountId' => null,
];
