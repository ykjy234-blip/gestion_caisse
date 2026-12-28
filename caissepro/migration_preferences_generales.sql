-- Préférences générales des utilisateurs, séparées des préférences booléennes de notification.
-- This migration is additive and does not alter or delete existing rows.
CREATE TABLE IF NOT EXISTS caissepro_preference_generale (
    role_utilisateur ENUM('administrateur', 'responsable', 'caissier') NOT NULL,
    id_utilisateur INT(11) NOT NULL,
    format_date ENUM('court', 'jj/mm/aaaa', 'iso') NOT NULL DEFAULT 'court',
    PRIMARY KEY (role_utilisateur, id_utilisateur)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
