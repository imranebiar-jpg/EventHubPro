-- ╔══════════════════════════════════════════════════════════════╗
-- ║  EventHub Pro — database/schema.sql                         ║
-- ║  Schéma complet — CORRIGÉ ET COMPLÉTÉ (Partie 1.1)          ║
-- ╚══════════════════════════════════════════════════════════════╝

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS eventhub_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE eventhub_db;

-- ══════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS mail_logs;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

-- TABLE : users
CREATE TABLE users (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(150)  NOT NULL,
    email        VARCHAR(255)  NOT NULL UNIQUE,
    password     VARCHAR(255)  NOT NULL,
    role         ENUM('organizer', 'participant') NOT NULL DEFAULT 'participant',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLE : categories
CREATE TABLE categories (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug          VARCHAR(50)  NOT NULL UNIQUE,
    label         VARCHAR(100) NOT NULL,
    color_primary VARCHAR(7)   NOT NULL DEFAULT '#2563EB',
    color_light   VARCHAR(7)   NOT NULL DEFAULT '#DBEAFE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLE : events
-- alert_sent : colonne ajoutée (Partie 2.2) pour éviter les doublons d'alertes
CREATE TABLE events (
    id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title            VARCHAR(255)  NOT NULL,
    description      TEXT          NOT NULL,
    event_date       DATETIME      NOT NULL,
    location         VARCHAR(255)  NOT NULL,
    capacity         SMALLINT UNSIGNED NOT NULL CHECK (capacity > 0),
    category         VARCHAR(50)   NOT NULL,
    organizer_email  VARCHAR(255)  NOT NULL,
    organizer_id     INT UNSIGNED  NULL,
    alert_sent       TINYINT(1)    NOT NULL DEFAULT 0,  -- Partie 2.2 : flag anti-doublon
    created_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_events_organizer FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- INDEX DE PERFORMANCE : recherche par date ET catégorie (Partie 1.1)
-- Justification : la fonction searchEvents() filtre fréquemment sur ces deux colonnes
-- combinées (AND). Un index composé permet au moteur MySQL d'éviter un full scan
-- et d'utiliser directement le B-tree sur (event_date, category).
CREATE INDEX idx_events_date_category ON events (event_date, category);

-- TABLE : registrations (Partie 1.1)
-- Structure optimale choisie :
--   - token UNIQUE (64 hex chars = 32 bytes random) pour la désinscription sécurisée
--   - UNIQUE(event_id, email) pour empêcher les doubles inscriptions
--   - ON DELETE CASCADE sur event_id : si l'événement est supprimé, les inscriptions le sont aussi
CREATE TABLE registrations (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id      INT UNSIGNED  NOT NULL,
    name          VARCHAR(150)  NOT NULL,
    email         VARCHAR(255)  NOT NULL,
    token         VARCHAR(64)   NOT NULL UNIQUE,        -- lien de désinscription unique
    registered_at DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_reg_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    UNIQUE KEY uq_event_email (event_id, email)         -- pas de doublon par événement
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TABLE : mail_logs
CREATE TABLE mail_logs (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type          ENUM('confirmation', 'capacity_alert', 'ticket', 'other') NOT NULL,
    recipient     VARCHAR(255) NOT NULL,
    event_id      INT UNSIGNED NULL,
    error_message TEXT         NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ══════════════════════════════════════════════════════════════
-- DONNÉES DE TEST
-- ══════════════════════════════════════════════════════════════

INSERT INTO categories (slug, label, color_primary, color_light) VALUES
    ('tech',     'Tech',     '#2563EB', '#DBEAFE'),
    ('design',   'Design',   '#7C3AED', '#EDE9FE'),
    ('business', 'Business', '#EA580C', '#FEF3C7'),
    ('science',  'Science',  '#16A34A', '#DCFCE7');

-- Mot de passe : "password123"
INSERT INTO users (name, email, password, role) VALUES
    ('Organisateur ENSA',   'orga@ensa.ma',       '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'organizer'),
    ('Yassine El Fassi',    'yassine@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Salma Benali',        'salma@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Mehdi Khalil',        'mehdi@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Zineb Moussaoui',     'zineb@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Karim Tazi',          'karim@example.ma',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant');

INSERT INTO events (title, description, event_date, location, capacity, category, organizer_email, organizer_id, alert_sent) VALUES
    (
        'DevFest Marrakech 2026',
        'La grande conférence tech de Marrakech. Talks, ateliers pratiques et networking.',
        '2026-09-20 09:00:00', 'ENSA Marrakech — Grand Amphi', 5, 'tech', 'orga@ensa.ma', 1, 0
    ),
    (
        'UX Design Workshop',
        'Atelier intensif de design UX : prototypage Figma, tests utilisateurs, design systems.',
        '2026-07-28 14:00:00', 'École Nationale des Arts, Marrakech', 30, 'design', 'orga@ensa.ma', 1, 0
    ),
    (
        'PHP & MVC Day',
        'Journée dédiée à PHP 8.x, architecture MVC native, bonnes pratiques PDO et sécurité.',
        '2026-11-08 09:30:00', 'ENSA Marrakech — Salle TP Informatique', 50, 'tech', 'orga@ensa.ma', 1, 0
    );

-- Données de test pour registrations (5 inscrits sur l'événement 1 et 2)
INSERT INTO registrations (event_id, name, email, token, registered_at) VALUES
    (1, 'Yassine El Fassi',  'yassine@example.ma', 'tok_aabbcc1122334455aabbcc1122334455aabbcc1122334455aabbcc11223344', NOW() - INTERVAL 3 DAY),
    (1, 'Salma Benali',      'salma@example.ma',   'tok_bbccdd2233445566bbccdd2233445566bbccdd2233445566bbccdd22334455', NOW() - INTERVAL 2 DAY),
    (2, 'Mehdi Khalil',      'mehdi@example.ma',   'tok_ccddeeff334455778899ccddeeff334455778899ccddeeff334455778899cc', NOW() - INTERVAL 1 DAY),
    (2, 'Zineb Moussaoui',   'zineb@example.ma',   'tok_ddeeffaa445566889900ddeeffaa445566889900ddeeffaa445566889900dd', NOW()),
    (3, 'Karim Tazi',        'karim@example.ma',   'tok_eeffaabb556677990011eeffaabb556677990011eeffaabb556677990011ee', NOW());

SET FOREIGN_KEY_CHECKS = 1;
