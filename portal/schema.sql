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

CREATE TABLE IF NOT EXISTS users (
        participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin PRIMARY KEY,
        settings MEDIUMTEXT NOT NULL,
        auto_absen TINYINT(1) NOT NULL DEFAULT 0,
        clock_time TIME NOT NULL,
        credential TEXT NULL,
        run_date DATE NULL,
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS run_logs (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
        status VARCHAR(16) NOT NULL,
        message VARCHAR(500) NOT NULL,
        created_at DATETIME NOT NULL,
        INDEX (participant, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS participant_sessions (
    token_hash BINARY(32) PRIMARY KEY,
    participant VARCHAR(128) NOT NULL,
    credential TEXT NOT NULL,
    expires BIGINT NOT NULL,
    INDEX (expires)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS legacy_attendance (
    legacy_log_id BIGINT PRIMARY KEY,
    username VARBINARY(254) NOT NULL,
    log_date DATE NOT NULL,
    status VARCHAR(16) NOT NULL,
    message VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL,
    participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    INDEX pending (username, participant)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS leave_days (
    participant VARCHAR(128) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    leave_date DATE NOT NULL,
    PRIMARY KEY (participant, leave_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
