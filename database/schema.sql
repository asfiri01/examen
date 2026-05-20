SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS eventhub_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eventhub_db;

DROP TABLE IF EXISTS mail_logs;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('organizer', 'participant') NOT NULL DEFAULT 'participant',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(50) NOT NULL UNIQUE,
    label VARCHAR(100) NOT NULL,
    color_primary VARCHAR(7) NOT NULL DEFAULT '#2563EB',
    color_light VARCHAR(7) NOT NULL DEFAULT '#DBEAFE'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    event_date DATETIME NOT NULL,
    location VARCHAR(255) NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL CHECK (capacity > 0),
    category VARCHAR(50) NOT NULL,
    organizer_email VARCHAR(255) NOT NULL,
    organizer_id INT UNSIGNED NULL,
    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_events_organizer FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_events_category FOREIGN KEY (category) REFERENCES categories(slug) ON UPDATE CASCADE,
    INDEX idx_events_date_category (event_date, category),
    INDEX idx_events_category_date (category, event_date),
    FULLTEXT KEY ft_events_search (title, description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE registrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_registrations_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY uq_registration_event_email (event_id, email),
    INDEX idx_registrations_event_date (event_id, registered_at),
    INDEX idx_registrations_registered_at (registered_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE mail_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM('confirmation', 'capacity_alert', 'ticket', 'other') NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    event_id INT UNSIGNED NULL,
    error_message TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mail_logs_event_type (event_id, type),
    CONSTRAINT fk_mail_logs_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO categories (slug, label, color_primary, color_light) VALUES
    ('tech', 'Tech', '#2563EB', '#DBEAFE'),
    ('design', 'Design', '#7C3AED', '#EDE9FE'),
    ('business', 'Business', '#EA580C', '#FEF3C7'),
    ('science', 'Science', '#16A34A', '#DCFCE7');

-- Mot de passe de test: password123
INSERT INTO users (name, email, password, role) VALUES
    ('Organisateur ENSA', 'walid.bouarifi@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'organizer'),
    ('Yassine El Fassi', 'yassine@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Salma Benali', 'salma@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Mehdi Khalil', 'mehdi@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Zineb Moussaoui', 'zineb@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant'),
    ('Noura Ait Said', 'noura@example.ma', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'participant');

INSERT INTO events (title, description, event_date, location, capacity, category, organizer_email, organizer_id, alert_sent) VALUES
    ('DevFest Marrakech 2026', 'Conference tech avec talks, ateliers pratiques et networking.', '2026-09-20 09:00:00', 'ENSA Marrakech - Grand Amphi', 5, 'tech', 'walid.bouarifi@gmail.com', 1, 1),
    ('UX Design Workshop', 'Atelier intensif UX: prototypage, tests utilisateurs et design systems.', '2026-07-28 14:00:00', 'Ecole Nationale des Arts, Marrakech', 30, 'design', 'walid.bouarifi@gmail.com', 1, 0),
    ('PHP & MVC Day', 'Journee dediee a PHP 8, MVC natif, PDO et securite web.', '2026-11-08 09:30:00', 'ENSA Marrakech - Salle TP Informatique', 40, 'tech', 'walid.bouarifi@gmail.com', 1, 0),
    ('AI Business Meetup', 'Rencontre autour des usages IA pour les startups et PME marocaines.', '2026-10-10 18:00:00', 'M Avenue, Marrakech', 60, 'business', 'walid.bouarifi@gmail.com', 1, 0);

INSERT INTO registrations (event_id, name, email, token, registered_at) VALUES
    (1, 'Yassine El Fassi', 'yassine@example.ma', SHA2(CONCAT('yassine', NOW()), 256), DATE_SUB(NOW(), INTERVAL 4 DAY)),
    (1, 'Salma Benali', 'salma@example.ma', SHA2(CONCAT('salma', NOW()), 256), DATE_SUB(NOW(), INTERVAL 3 DAY)),
    (1, 'Mehdi Khalil', 'mehdi@example.ma', SHA2(CONCAT('mehdi', NOW()), 256), DATE_SUB(NOW(), INTERVAL 1 DAY)),
    (1, 'Zineb Moussaoui', 'zineb@example.ma', SHA2(CONCAT('zineb', NOW()), 256), NOW()),
    (2, 'Noura Ait Said', 'noura@example.ma', SHA2(CONCAT('noura', NOW()), 256), DATE_SUB(NOW(), INTERVAL 2 DAY));

SET FOREIGN_KEY_CHECKS = 1;
