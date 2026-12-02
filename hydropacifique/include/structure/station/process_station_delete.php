<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Procédure pour supprimer une station (asynchrone AJAX côté serveur).
Reprend la logique de suppression de suppr_station.php :
une station ne peut être supprimée que si elle ne contient
aucune donnée (META, RA, ETL, JGE, LAB, TOT).
Les corrections (META, ETL) ne bloquent pas la suppression :
elles sont supprimées en cascade avec les tables liées
(photos, accès, tournées, partages, demandes, suivi des imports,
repère piézo,
caractéristiques piézo), ainsi que les fichiers sur disque
(photos et plan d'accès).
----------------------------------------
*/

// Configuration nécessaire
require('../../config.php');
require('../../database_tables.php');
require('../../function/date.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/station_files.php');

// Encodage UTF-8
header('Content-Type: text/html; charset=utf-8');

// Connexion à la base de données
$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE) or die('Impossible de se connecter à la base de données!');
mysqli_query($sql_link, 'SET NAMES UTF8');


// Text for Translate
require('../../text_content_'.LANGUAGE.'.php');

// Récupération des données JSON
$jsonDataInfo = file_get_contents('php://input');
$dataInfo = json_decode($jsonDataInfo, true);

// Extraction des données
$id_station    = isset($dataInfo['id_station'])    ? (int)$dataInfo['id_station']    : 0;

// Identity from the session (posted id_user_agent ignored); deleting a
// station needs the data right and level 2 on it.
require('../ajax_bootstrap.php');
$id_user_agent = $id_user;
if ($gestion_data < 1) { echo json_encode(['msg_info' => TEXT_STATION_MSG_FORBIDDEN, 'del' => false]); exit; }
station_guard_ajax($sql_link, $id_station, true);

// =============================================================================
// INITIALISATION DES VARIABLES
// =============================================================================
$type_action      = 41; // Measurement station - Deleted
$dateheure_action = date("Y-m-d H:i:s");
$msg_info = '';
$del      = false;

// =============================================================================
// SUPPRESSION DE LA STATION
// =============================================================================

// Sécurisation de l'identifiant
$sta_id = mysqli_real_escape_string($sql_link, $id_station);

// Requête pour récupérer les informations de la station
$sql_del = "SELECT DISTINCT id_station, station_type, nom_station, code_station
            FROM ".TABLE_STATION."
            WHERE id_station=".$sta_id;
$del_query = tep_db_query($sql_link, $sql_del);
$del_a     = tep_db_fetch_array($del_query);

if (isset($del_a['id_station'])) {

    $nom_station  = htmlaccent(html_entity_decode($del_a['nom_station'] ?? ''));
    $code_station = $del_a['code_station'];
    $info_station = $code_station.' - '.$nom_station;

    // -------------------------------------------------------------------------
    // Vérifie qu'aucune donnée n'est rattachée à la station avant de la
    // supprimer. Toutes ces tables sont liées par id_station ; si l'une
    // d'entre elles contient au moins une ligne, la suppression est refusée.
    // Les tables de correction ne sont pas vérifiées : elles sont supprimées
    // avec la station.
    $tables_check = array(
        TABLE_DATA_META,
        TABLE_DATA_RA,
        TABLE_DATA_ETL,
        TABLE_DATA_JGE,
        TABLE_DATA_LAB,
        TABLE_DATA_TOT
    );

    $has_records = false;
    foreach ($tables_check as $table_check) {
        $sql_check   = "SELECT 1 FROM ".$table_check." WHERE id_station=".$sta_id." LIMIT 1";
        $check_query = tep_db_query($sql_link, $sql_check);
        if (tep_db_fetch_array($check_query)) {
            $has_records = true;
            break;
        }
    }

    if (!$has_records) {

        // ---------------------------------------------------------------------
        // Suppression des tables liées, la station en dernier.
        // Les tables de correction sont en MyISAM (pas de transaction) : si une
        // requête échoue en cours de route, la station existe encore et la
        // suppression peut être relancée, au lieu de laisser des orphelins.

        // Corrections META : les valeurs corrigées d'abord (liées par id_meta),
        // puis les en-têtes de correction
        tep_db_query($sql_link, "DELETE ac FROM ".TABLE_DATA_ALL_CORRECTION." ac
                                 JOIN ".TABLE_DATA_META_CORRECTION." mc ON mc.id = ac.id_meta
                                 WHERE mc.id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_DATA_META_CORRECTION."          WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_DATA_CORRECTION."               WHERE id_station=".$sta_id);

        // Corrections ETL
        tep_db_query($sql_link, "DELETE FROM ".TABLE_DATA_ETL_CORRECTION."           WHERE id_station=".$sta_id);

        // Noms des fichiers photos, relevés avant de supprimer les lignes :
        // la colonne file_photo porte le nom réel, ancien ou nouveau format
        // (<code>_<n>.ext ou st<id_station>_<id_photo>.ext).
        $photo_files = array();
        $photo_query = tep_db_query($sql_link, "SELECT file_photo FROM ".TABLE_STATION_PHOTOS."
                                                WHERE id_station=".$sta_id);
        while ($photo_row = tep_db_fetch_array($photo_query)) {
            $photo_files[] = $photo_row['file_photo'];
        }

        // Tables descriptives de la station
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_PHOTOS."                WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_ACCESS."                WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_TO_TOURNEE."            WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_PARTAGE."               WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_DEMANDE."               WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_IMPORT_SUIVI."                  WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_PIEZO_REPERE."          WHERE id_station=".$sta_id);
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION_PIEZO_CARACTERISTIQUE." WHERE id_station=".$sta_id);

        // La station elle-même
        tep_db_query($sql_link, "DELETE FROM ".TABLE_STATION."                       WHERE id_station=".$sta_id);

        // ---------------------------------------------------------------------
        // Fichiers sur disque, une fois la base nettoyée : un fichier resté
        // en trop est sans effet, une ligne pointant vers un fichier absent
        // afficherait « Image not found ».

        // Photos : basename() écarte tout chemin, seul le nom est gardé
        $dossier_photos = '../../../'.DIR_WS_DATA_PHOTOS;
        foreach ($photo_files as $photo_file) {
            $photo_file = basename((string) $photo_file);
            if ($photo_file !== '' && is_file($dossier_photos.$photo_file)) {
                unlink($dossier_photos.$photo_file);
            }
        }

        // Plan d'accès : toutes les variantes (st<id>_access et <code>_access,
        // jpg / jpeg / png) — voir function/station_files.php
        station_plan_delete('../../../'.DIR_WS_STATION_PHOTO_ACCESS, $id_station, $code_station);

        // Message de confirmation avec constantes de traduction
        $msg_info .= "<span style='font-size:16px;'>".TEXT_STATION_DELETE_SUCCESS."</span><br><br>";
        $msg_info .= TEXT_STATION_INFO." : ".$info_station;

        $del = true;

        // Enregistrement de l'action dans la table ACTION
        $info_action = "Suppression Station <br>Station : ".$info_station;
        $info_action = post_secure($sql_link, $info_action);

        $query = "INSERT INTO ".TABLE_ACTIONS." (id_user, type_action, info, dateheure)
                  VALUES (".$id_user_agent.",'".$type_action."','".$info_action."','".$dateheure_action."')";
        tep_db_query($sql_link, $query);

    } else {
        // La station contient des enregistrements : suppression refusée
        $msg_info .= "<span style='font-size:16px;'>".TEXT_STATION_DELETE_HAS_RECORDS."</span>";
    }

} else {
    // La station n'existe pas
    $msg_info .= "<span style='font-size:16px;'>".TEXT_STATION_DELETE_NOT_FOUND."</span>";
}

// =============================================================================
// RÉPONSE AU CLIENT
// =============================================================================
$responseData = array(
    'msg_info' => $msg_info,
    'del'      => $del
);

// Encodage et envoi de la réponse
echo json_encode($responseData);
?>
