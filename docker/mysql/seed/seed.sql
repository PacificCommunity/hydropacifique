-- Seed for objects introduced after the 2025-09 demo dump.
SET NAMES utf8mb4;

-- ---- Service (multi-tenant owner of users / stations / agents) ----
INSERT INTO ad_service (id_service, `first`, `local`, name, description, type_service, visibilite, nomad, contact, contact_mail)
VALUES (1, 1, 1, 'SPC', 'Pacific Community - demo service', 1, 1, 0, 'Admin', 'admin@example.org')
ON DUPLICATE KEY UPDATE name = VALUES(name);

UPDATE ad_user SET id_service = 1 WHERE id_service = 0;
UPDATE station SET id_service = 1 WHERE id_service = 0;
UPDATE agent   SET id_service = 1 WHERE id_service = 0;

-- ---- Module catalogue (codes used by module_actif() / TEXT_MOD_LIB_*) ----
INSERT INTO ad_module (id_module, code, id_parent, ordre, disponible, groupe) VALUES
 (1, 'STREAM_GAUGING',      NULL, 10, 1, 1),
 (2, 'SG_GAUGING',          1,    11, 1, 0),
 (3, 'SG_RATING_CURVE',     1,    12, 1, 0),
 (4, 'WELL_LOG',            NULL, 20, 1, 0),
 (5, 'STATS',               NULL, 30, 1, 1),
 (6, 'STATS_ADV',           5,    31, 1, 1),
 (7, 'STATS_LOW_FLOW',      6,    32, 1, 0),
 (8, 'STATS_RETURN_PERIOD', 6,    33, 1, 0),
 (9, 'STATS_MONTANA',       6,    34, 0, 0),
 (10,'OUVRAGE',             NULL, 40, 0, 0),
 (11,'TELEM',               NULL, 50, 1, 0);

INSERT INTO ad_service_module (id_service, id_module, actif, date_maj, id_user_maj)
SELECT 1, id_module, 1, NOW(), 1 FROM ad_module WHERE groupe = 0;

-- ---- Telemetry drivers (include/structure/telem/pilote_<code>.php) ----
INSERT INTO telem_pilote (id_pilote, code, disponible) VALUES (1, 'neon', 1);

-- ---- Page permissions for pages added since the demo dump ----
INSERT INTO ad_autorisation (var, module, file) VALUES
 ('admin',        NULL,    'gestion_modules.php'),
 ('config',       NULL,    'gestion_plateform.php'),
 ('config',       NULL,    'gestion_services.php'),
 ('config',       'TELEM', 'gestion_telem.php'),
 ('config',       NULL,    'list_demandes.php'),
 ('gestion_data', NULL,    'modif_etl_encorrection.php'),
 ('gestion_data', NULL,    'sync.php');

-- ---- Platform admin login: anuj / anuj!Ocean2 ----
INSERT INTO ad_user (id_service, admin, id_statut, login, nom, prenom, email, info, lang, password, group_id, date_creation, active)
VALUES (1, 1, 1, 'anuj', 'Anuj', 'Anuj', '', '', 'en', '$2y$10$LxonLfCcNAK6jbJtlj80ZuSkUgZpMHZ10SDGdo4i4.GxwZ6thluuW', 1, NOW(), 1);
INSERT INTO ad_user_acces (id, gestion_data, gestion_data_expert, parametre, config)
VALUES (LAST_INSERT_ID(), 2, 1, 1, 1);

-- ---- Territory: Fiji (matches INIT_T = 'FJI' in config_plateform.php; bounds lon 172.5..184, lat -25.5..-9.5) ----
DELETE FROM geo_region;
INSERT INTO geo_region (id_region, nom_region, id_territoire) VALUES
 (1, 'Central',  6),
 (2, 'Western',  6),
 (3, 'Northern', 6),
 (4, 'Eastern',  6),
 (5, 'Rotuma',   6);
UPDATE geo_territoire
   SET nom_territoire = 'Fiji', init_territoire = 'FJI', theme_region = 'Division',
       region_default = 1, timezone_php = 'Pacific/Fiji', lang = 'en',
       mapLong = 178.7, mapLat = -17.6, mapZoom = 8, mapMinZoom = 5
 WHERE id_territoire = 6;
