-- Base de données : gestion_tontine
CREATE DATABASE IF NOT EXISTS gestion_tontine CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE gestion_tontine;

-- Table des membres
CREATE TABLE IF NOT EXISTS membres (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(100) NOT NULL,
    prenom VARCHAR(100) NOT NULL,
    telephone VARCHAR(20),
    email VARCHAR(150),
    date_inscription DATE DEFAULT (CURRENT_DATE),
    statut ENUM('actif', 'inactif') DEFAULT 'actif',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table des tontines
CREATE TABLE IF NOT EXISTS tontines (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom VARCHAR(150) NOT NULL,
    montant_cotisation DECIMAL(10,2) NOT NULL,
    frequence ENUM('hebdomadaire', 'mensuel', 'bimensuel') DEFAULT 'mensuel',
    date_debut DATE NOT NULL,
    description TEXT,
    statut ENUM('active', 'terminee', 'suspendue') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table des participations (lien membre <-> tontine)
CREATE TABLE IF NOT EXISTS participations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    membre_id INT NOT NULL,
    tontine_id INT NOT NULL,
    date_adhesion DATE DEFAULT (CURRENT_DATE),
    FOREIGN KEY (membre_id) REFERENCES membres(id) ON DELETE CASCADE,
    FOREIGN KEY (tontine_id) REFERENCES tontines(id) ON DELETE CASCADE,
    UNIQUE KEY unique_participation (membre_id, tontine_id)
);

-- Table des cotisations
CREATE TABLE IF NOT EXISTS cotisations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    membre_id INT NOT NULL,
    tontine_id INT NOT NULL,
    montant DECIMAL(10,2) NOT NULL,
    date_paiement DATE DEFAULT (CURRENT_DATE),
    statut ENUM('payee', 'en_attente', 'retard') DEFAULT 'payee',
    remarque TEXT,
    FOREIGN KEY (membre_id) REFERENCES membres(id) ON DELETE CASCADE,
    FOREIGN KEY (tontine_id) REFERENCES tontines(id) ON DELETE CASCADE
);

-- Table des tours de paiement
CREATE TABLE IF NOT EXISTS tours (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tontine_id INT NOT NULL,
    membre_id INT NOT NULL,
    numero_tour INT NOT NULL,
    date_prevue DATE,
    date_reelle DATE,
    montant_recu DECIMAL(10,2),
    statut ENUM('en_attente', 'effectue', 'reporte') DEFAULT 'en_attente',
    FOREIGN KEY (tontine_id) REFERENCES tontines(id) ON DELETE CASCADE,
    FOREIGN KEY (membre_id) REFERENCES membres(id) ON DELETE CASCADE
);

-- Données de démonstration
INSERT INTO membres (nom, prenom, telephone, email) VALUES
('Mbarga', 'Sophie', '655001122', 'sophie.mbarga@email.com'),
('Nkomo', 'Alain', '677334455', 'alain.nkomo@email.com'),
('Essomba', 'Marie', '699887766', 'marie.essomba@email.com'),
('Biya', 'Jean-Claude', '655443322', 'jc.biya@email.com'),
('Onana', 'Clarisse', '677112233', 'clarisse.onana@email.com');

INSERT INTO tontines (nom, montant_cotisation, frequence, date_debut, description) VALUES
('Tontine du Quartier Bonapriso', 25000, 'mensuel', '2025-01-01', 'Tontine mensuelle des résidents du quartier'),
('Tontine Femmes Actives', 10000, 'hebdomadaire', '2025-03-01', 'Groupe d entraide hebdomadaire');

INSERT INTO participations (membre_id, tontine_id) VALUES
(1,1),(2,1),(3,1),(4,1),(5,1),
(1,2),(3,2),(5,2);
