-- Plumbline by Landever
-- 空の開発用DBへ一度だけ適用するテーブル定義。
-- phpMyAdminで対象DBを選んでから実行する。DB名は書かない。

-- 契約者。ログイン情報は持たない。
CREATE TABLE accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_name VARCHAR(200) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='契約者';

-- 施設。1契約者につき最大1件。
CREATE TABLE facilities (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED NOT NULL,
    facility_name VARCHAR(200) NOT NULL,
    location VARCHAR(200) NOT NULL DEFAULT '',
    remarks VARCHAR(200) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_facilities_account_id (account_id),
    UNIQUE KEY uq_facilities_account_id_id (account_id, id),
    CONSTRAINT fk_facilities_account
        FOREIGN KEY (account_id) REFERENCES accounts (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='施設';

-- 区画。1施設に複数件。
CREATE TABLE units (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    facility_id INT UNSIGNED NOT NULL,
    unit_number VARCHAR(200) NOT NULL,
    unit_number_key VARCHAR(200) COLLATE utf8mb4_bin NOT NULL,
    tenant_name VARCHAR(200) NOT NULL DEFAULT '',
    floor VARCHAR(200) NOT NULL DEFAULT '',
    business_type VARCHAR(200) NOT NULL DEFAULT '',
    floor_area DECIMAL(7,2) NULL DEFAULT NULL,
    remarks VARCHAR(200) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_units_facility_unit_number_key (facility_id, unit_number_key),
    UNIQUE KEY uq_units_facility_id_id (facility_id, id),
    CONSTRAINT fk_units_facility
        FOREIGN KEY (facility_id) REFERENCES facilities (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='区画';

-- 工事区分。施設登録前は facility_id を NULL にできる。
CREATE TABLE work_divisions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED NOT NULL,
    facility_id INT UNSIGNED NULL DEFAULT NULL,
    work_type VARCHAR(20) NOT NULL,
    work_item VARCHAR(200) NOT NULL,
    a_work VARCHAR(200) NOT NULL DEFAULT '',
    b_work VARCHAR(200) NOT NULL DEFAULT '',
    c_work VARCHAR(200) NOT NULL DEFAULT '',
    remarks VARCHAR(200) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_work_divisions_account
        FOREIGN KEY (account_id) REFERENCES accounts (id),
    CONSTRAINT fk_work_divisions_account_facility
        FOREIGN KEY (account_id, facility_id) REFERENCES facilities (account_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='工事区分';

-- 設計指針書。施設共通のときだけ unit_id を NULL にする。
CREATE TABLE design_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    facility_id INT UNSIGNED NOT NULL,
    unit_id INT UNSIGNED NULL DEFAULT NULL,
    category VARCHAR(200) NOT NULL DEFAULT '',
    check_item VARCHAR(200) NOT NULL,
    project_criteria VARCHAR(200) NOT NULL,
    remarks VARCHAR(200) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_design_rules_facility
        FOREIGN KEY (facility_id) REFERENCES facilities (id),
    CONSTRAINT fk_design_rules_facility_unit
        FOREIGN KEY (facility_id, unit_id) REFERENCES units (facility_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='設計指針書';
