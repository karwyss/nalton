-- ================================================================
--  NALTON WADOWICE – Schemat bazy danych
--  Plik: schema.sql
-- ================================================================
--  LOKALNIE (XAMPP):
--    1. Otwórz http://localhost/phpmyadmin
--    2. Utwórz bazę: nalton_db  (kodowanie: utf8mb4_unicode_ci)
--    3. Wybierz bazę → zakładka SQL → wklej i wykonaj poniższe
--
--  HOSTINGER:
--    1. hPanel → Bazy danych MySQL → utwórz bazę + użytkownika
--    2. Kliknij "Zarządzaj" → phpMyAdmin → SQL → wklej i wykonaj
-- ================================================================

CREATE DATABASE IF NOT EXISTS `nalton_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `nalton_db`;

-- Tabela zgłoszeń z formularza
CREATE TABLE IF NOT EXISTS `zapytania` (
  `id`          INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `imie`        VARCHAR(100)    NOT NULL,
  `telefon`     VARCHAR(30)     NOT NULL,
  `email`       VARCHAR(150)    DEFAULT NULL,
  `usluga`      VARCHAR(60)     NOT NULL,
  `wiadomosc`   TEXT            DEFAULT NULL,
  `ip_address`  VARCHAR(45)     NOT NULL,
  `user_agent`  VARCHAR(300)    DEFAULT NULL,
  `status`      ENUM('nowe','w_trakcie','zakonczone') NOT NULL DEFAULT 'nowe',
  `notatka`     TEXT            DEFAULT NULL,
  `created_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_status`     (`status`),
  INDEX `idx_created_at` (`created_at`),
  INDEX `idx_ip`         (`ip_address`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Zapytania z formularza kontaktowego';

-- Tabela rate-limitingu (ochrona przed spamem)
CREATE TABLE IF NOT EXISTS `rate_limit` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45)  NOT NULL,
  `hits`       INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_ip` (`ip_address`)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci
  COMMENT='Rate limiting formularza';

-- ================================================================
--  Przykładowe dane testowe (usuń przed wdrożeniem produkcyjnym)
-- ================================================================
-- INSERT INTO `zapytania` (`imie`, `telefon`, `email`, `usluga`, `wiadomosc`, `ip_address`)
-- VALUES ('Jan Testowy', '600123456', 'jan@test.pl', 'led', 'Proszę o wycenę oświetlenia salonu 30m².', '127.0.0.1');
