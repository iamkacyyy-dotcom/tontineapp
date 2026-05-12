-- ============================================================
--  PATCH — Table `password_reset_tokens`  |  gestion_tontine
--  À importer UNE SEULE FOIS dans phpMyAdmin
-- ============================================================

USE `gestion_tontine`;

CREATE TABLE IF NOT EXISTS `password_reset_tokens` (
  `id`          int(11)                     NOT NULL AUTO_INCREMENT,
  `user_id`     int(11)                     NOT NULL,
  `token`       varchar(96)                 NOT NULL,
  `type`        enum('reset','magic')       NOT NULL DEFAULT 'reset',
  `expires_at`  datetime                    NOT NULL,
  `used`        tinyint(1)                  NOT NULL DEFAULT 0,
  `ip`          varchar(45)                 DEFAULT NULL,
  `created_at`  timestamp                   NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token` (`token`),
  KEY `user_id`   (`user_id`),
  KEY `type_used` (`type`, `used`),
  CONSTRAINT `prt_ibfk_1`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;