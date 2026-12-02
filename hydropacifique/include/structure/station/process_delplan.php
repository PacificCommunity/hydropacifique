<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Access map delete handler - AJAX server-side process
- Deletes the access map image for the given station id
- Tries jpg, jpeg, png extensions
----------------------------------------
*/

// -----------------------------------------------
// Core dependencies: config, DB tables, functions

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/station_files.php');

// Ensure proper UTF-8 encoding for accented characters
header('Content-Type: text/html; charset=utf-8');

// Database connection
$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die('Impossible de se connecter à la base de données!');
mysqli_query($sql_link, 'SET NAMES UTF8');


// -----------------------------------------------
// Load translation strings for the active language

require('../../text_content_' . LANGUAGE . '.php');


// -----------------------------------------------
// Parse JSON input from AJAX request

$dataInfo   = json_decode(file_get_contents('php://input'), true);
$id_station = isset($dataInfo['id_station']) ? (int) $dataInfo['id_station'] : 0;
require('../ajax_bootstrap.php');
if ($gestion_data < 1) { echo TEXT_STATION_MSG_FORBIDDEN; exit; }
station_guard_ajax($sql_link, $id_station, true);

// Station code, read from the database — only used to find legacy
// access maps named <code>_access.ext. New files are named
// st<id_station>_access.ext (function/station_files.php).
$st_code = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT code_station FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));
$code_station = (string) ($st_code['code_station'] ?? '');


// -----------------------------------------------
// Delete every version of the access map (current and legacy names,
// all extensions) — otherwise a leftover file reappears after deletion.

$dossier_plan = '../../../' . DIR_WS_STATION_PHOTO_ACCESS;
$del_img      = station_plan_delete($dossier_plan, $id_station, $code_station);


// -----------------------------------------------
// Return result message to AJAX caller

echo $del_img ? TEXT_PLAN_DELETE_SUCCESS : TEXT_PLAN_DELETE_FAIL;
?>