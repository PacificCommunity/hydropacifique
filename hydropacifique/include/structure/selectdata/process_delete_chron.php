<?php
/*  
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Delete Data 
- Ce script permet de supprimer des données sélectionnées
- Seules les chroniques (data_all / data_meta) se suppriment ici.
  Les autres séries de la liste se gèrent depuis leur module : elles
  sont refusées, avec leur nom dans le message. Ce sont les codes
  ra, jge, etl, rep, cte, diac, et les types 55 (LAB) et 58 (TOT),
  stockés dans data_lab / data_tot — même liste que data_chron.php.
- Toute la requête est validée avant la moindre suppression :
  une valeur invalide fait tout refuser, jamais une suppression partielle.
----------------------------------------
*/

// ----------------------------------------------
// nécessaire pour la configuration du script

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');	
require('../../function/database.php');	
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/sql_function.php');

// pour solutionner les pb d'accents
header('Content-Type: text/html; charset=utf-8');

// connexion à la base de données	
$sql_link = mysqli_connect(DB_SERVER,DB_SERVER_USERNAME,DB_SERVER_PASSWORD,DB_DATABASE) or die('Impossible de se connecter à la base de données!');
mysqli_query ($sql_link,'SET NAMES UTF8');


// Récupération des données JSON envoyées depuis la requête AJAX
$jsonDataInfo = file_get_contents('php://input');

// Décoder les données JSON en un tableau associatif PHP
$dataInfo = json_decode($jsonDataInfo, true);

// Accéder aux données du tableau récupérer
$checkedTabData = (array) ($dataInfo['checkedTabData'] ?? []);
$date_1_fr      = (string) ($dataInfo['date_1'] ?? '');
$date_2_fr      = (string) ($dataInfo['date_2'] ?? '');

// Session identity; deleting data needs the expert data right and level 2
// on EVERY station in the selection — checked before anything is deleted.
require('../../text_content_' . LANGUAGE . '.php');
require('../ajax_bootstrap.php');


// ----------------------------------------------
// Refus : réponse JSON avec le motif, et arrêt avant toute suppression

function delete_refuse($code_http, $message)
{
    http_response_code($code_http);
    echo json_encode(['erreur' => true, 'js_text' => $message]);
    exit;
}


// ----------------------------------------------
// VALIDATION — rien n'est supprimé tant que tout n'est pas vérifié

// Droit : expert (niveau 2)
if ($gestion_data < 2)
{
    delete_refuse(403, TEXT_STATION_MSG_FORBIDDEN);
}

// Au moins une chronique
if (empty($checkedTabData))
{
    delete_refuse(400, TEXT_SELECT_AT_LEAST_ONE_CHRONIC);
}

// Dates : format jj-mm-aaaa strict (le reformatage écarte 32-13-2025).
// Sans ce contrôle, une date invalide donnait une date vide et
// deleteDataAndMeta() supprimait alors la chronique ENTIÈRE.
$date_1_obj = DateTime::createFromFormat('!d-m-Y', $date_1_fr);
$date_2_obj = DateTime::createFromFormat('!d-m-Y', $date_2_fr);

if (!$date_1_obj || $date_1_obj->format('d-m-Y') !== $date_1_fr
    || !$date_2_obj || $date_2_obj->format('d-m-Y') !== $date_2_fr)
{
    delete_refuse(400, TEXT_INVALID_DATE_FORMAT);
}
if ($date_1_obj > $date_2_obj)
{
    delete_refuse(400, TEXT_START_BEFORE_END);
}

// Borne de fin incluse : dateheure <= 'Y-m-d' s'arrêtait à minuit et
// laissait toutes les valeurs du dernier jour.
$date_1 = $date_1_obj->format('Y-m-d') . ' 00:00:00';
$date_2 = $date_2_obj->format('Y-m-d') . ' 23:59:59';

// Chroniques : station_eqtype_typedata, trois entiers.
// Une valeur terminée par un code (ra, jge, etl…) ou par 55 / 58 (LAB, TOT,
// qui ne sont pas dans data_all) n'est pas une chronique : refusée, le
// message nomme les séries concernées avec les mêmes libellés que la liste.
// Un code inconnu est refusé aussi, affiché en majuscules.
// Toute autre forme est une requête forgée.
$internal_labels = array(
    'ra'   => TEXT_RA   . ' - ' . TEXT_RA_DESC,
    'jge'  => TEXT_JGE  . ' - ' . TEXT_JGE_DESC,
    'etl'  => TEXT_ETL  . ' - ' . TEXT_ETL_DESC,
    'diac' => TEXT_DIAC . ' - ' . TEXT_DIAC_DESC,
    '55'   => TEXT_LAB_DATA,
    '58'   => TEXT_TOT_DATA,
);

$chron_list      = array();
$internal_found  = array();

foreach ($checkedTabData as $value_chron)
{
    $value_chron = (string) $value_chron;

    if (preg_match('/^\d+_\d+_([a-z]+|55|58)$/i', $value_chron, $m))
    {
        $code = strtolower($m[1]);
        $internal_found[$code] = $internal_labels[$code] ?? strtoupper($code);
        continue;
    }

    if (!preg_match('/^(\d+)_(\d+)_(\d+)$/', $value_chron, $m))
    {
        delete_refuse(400, TEXT_STATION_MSG_FORBIDDEN);
    }

    $chron_list[] = array('id_station' => (int) $m[1], 'id_typedata' => (int) $m[3]);
}

if (!empty($internal_found))
{
    delete_refuse(400, sprintf(TEXT_DELETE_DATA_MODULE_ONLY, implode(', ', $internal_found)));
}

// Niveau gestion sur chaque station
foreach ($chron_list as $chron)
{
    station_guard_ajax($sql_link, $chron['id_station'], true);
}


// Chargement de tables nécessaires au traitement de l'algorithme


// TABLE STATION
$sql_station_all = "SELECT DISTINCT id_station, nom_station, code_station, active_station, station_type
				FROM ".TABLE_STATION;
$station_all_query = tep_db_query($sql_link,$sql_station_all);
while ($station_all = tep_db_fetch_array($station_all_query))
{	
	$station_all_array[$station_all['id_station']] = array('nom_station' => $station_all['nom_station'],
													        'code_station' => html_entity_decode($station_all['code_station'] ?? ''),
													        'type_station' => html_entity_decode($station_all['station_type'] ?? '')
                                                        );
}


// TABLE DATA_CHRON (TYPE CHRON - CI,PI, CIE, ...)
$sql_type_chron = "SELECT DISTINCT id_data_type, init_type_data, nom_type_data
				  FROM ".TABLE_TYPE_DATA." 
				  ORDER BY init_type_data ASC";

$type_chron_query = tep_db_query($sql_link,$sql_type_chron);									
while ($type_chron_tab = tep_db_fetch_array($type_chron_query))
{
	$type_chron_array[$type_chron_tab['id_data_type']] = array('init_type_data' => $type_chron_tab['init_type_data'],
															'nom_type_data' => $type_chron_tab['nom_type_data']
															);
}

// Type de chronique inconnu : refus, toujours avant toute suppression
foreach ($chron_list as $chron)
{
    if (!isset($type_chron_array[$chron['id_typedata']]))
    {
        delete_refuse(400, TEXT_STATION_MSG_FORBIDDEN);
    }
}


// ----------------------------------------------
// SUPPRESSION

$detail_delete = "Données supprimées : \n\n";
$detail_action = array();

foreach ($chron_list as $chron)
{
    $id_station  = $chron['id_station'];
    $id_typedata = $chron['id_typedata'];

    $init_station   = $station_all_array[$id_station]['code_station'] ?? '';
    $nom_station    = $station_all_array[$id_station]['nom_station']  ?? '';
    $init_type_data = $type_chron_array[$id_typedata]['init_type_data'];
    $nom_type_data  = $type_chron_array[$id_typedata]['nom_type_data'];

    $rows_deleted = deleteDataAndMeta($sql_link, $id_station, $id_typedata, $date_1, $date_2);

    $ligne = "Station : ".$init_station." ".$nom_station
           . " - ".$init_type_data." : ".$nom_type_data
           . " - Nb Data = ".$rows_deleted;

    $detail_delete  .= $ligne."\n";
    $detail_action[] = $ligne;
}


// ----------------------------------------------
// Enregistrement de l'action dans la table ACTION

$type_action      = 40; // Data time-series - Deleted
$dateheure_action = date("Y-m-d H:i:s");

$info_action = "Suppression de données - Période : ".$date_1_fr." au ".$date_2_fr
             . "<br>".implode("<br>", $detail_action);
$info_action = post_secure($sql_link, $info_action);

$query = "INSERT INTO ".TABLE_ACTIONS." (id_user, type_action, info, dateheure)
          VALUES (".(int) $id_user.",'".$type_action."','".$info_action."','".$dateheure_action."')";
tep_db_query($sql_link, $query);


$responseData = array(
    'erreur'  => false,
    'js_text' => $detail_delete
);

// Encodage du tableau associatif en JSON
$jsonResponse = json_encode($responseData);

// Envoi des données coté Client
echo $jsonResponse;
?>
