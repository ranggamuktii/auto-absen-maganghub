CREATE TABLE reports (
    participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    work_date DATE NOT NULL,
    clock_time TIME NOT NULL,
    payload MEDIUMTEXT NOT NULL,
    state ENUM('draft','queued','processing','sent','recorded','missed','failed','unknown') NOT NULL,
    credential TEXT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (participant, work_date),
    INDEX due (state, work_date, clock_time)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_limits (
    bucket CHAR(64) PRIMARY KEY,
    expires BIGINT NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    INDEX (expires)
) ENGINE=InnoDB;

-- Tabel users dan run_logs dibuat otomatis oleh portal/auto.php.
