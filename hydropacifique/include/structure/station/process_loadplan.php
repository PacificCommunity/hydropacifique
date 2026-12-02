<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Access map display handler - AJAX server-side process
- Looks up the access map image for the given station id
- Returns an HTML snippet with the image (or an actionable placeholder)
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
station_guard_ajax($sql_link, $id_station);

// -----------------------------------------------
// Station code, read from the database — only used to find legacy
// access maps named <code>_access.ext. New files are named
// st<id_station>_access.ext (function/station_files.php).
$st_code = tep_db_fetch_array(tep_db_query($sql_link,
    "SELECT code_station FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));
$code_station = (string) ($st_code['code_station'] ?? '');

// -----------------------------------------------
// Locate the access map file (current name first, then legacy)
$dossier_photos = '../../../' . DIR_WS_STATION_PHOTO_ACCESS;
$filePath       = station_plan_find($dossier_photos, $id_station, $code_station);

$file_found = false;
$tab_html   = '';

if ($filePath !== '')
{
    // ?v=<mtime>: a replaced map keeps the same name, bypass the browser cache
    $tab_html = "
        <p style='float:right;margin-bottom:5px;'>
            [<a onClick='del_plan();'>" . TEXT_PLAN_DELETE_LINK . "</a>]
        </p>
        <img src='" . $filePath . "?v=" . filemtime($filePath) . "'
             onclick='affichePhoto(this.src)'
             title='" . TEXT_PLAN_VIEW_TITLE . "'
             style='cursor:pointer;width:100%;'>
    ";
    $file_found = true;
}

// ---- Placeholder when no plan exists ----
// Clicking it triggers the file_photo_access input from the upload form
if (!$file_found)
{
    $tab_html = "
        <div class='photos-empty plan-empty'
             onclick=\"document.getElementById('file_photo_access').click();\"
             title='" . TEXT_PLAN_ADD . "'>
            <div class='photos-empty-icon'>
                <svg viewBox='0 0 24 24' fill='none' stroke='currentColor'
                     stroke-width='2' stroke-linecap='round' stroke-linejoin='round'>
                    <line x1='12' y1='5' x2='12' y2='19'/>
                    <line x1='5' y1='12' x2='19' y2='12'/>
                </svg>
            </div>
            <div class='photos-empty-label'>" . TEXT_PLAN_ADD . "</div>
        </div>
    ";
}

// -----------------------------------------------
// Return HTML snippet as JSON
echo json_encode(['tab_html' => $tab_html]);
?>