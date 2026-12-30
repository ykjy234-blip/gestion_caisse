CREATE TABLE IF NOT EXISTS login_attempts (
    scope VARCHAR(10) NOT NULL,
    identifier VARCHAR(255) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    failed_attempts INT UNSIGNED NOT NULL DEFAULT 0,
    first_attempt_at DATETIME NOT NULL,
    last_attempt_at DATETIME NOT NULL,
    locked_until DATETIME NULL,
    PRIMARY KEY (scope, identifier, ip_address),
    KEY idx_login_attempts_last_attempt (last_attempt_at)
) ENGINE=InnoDB;
