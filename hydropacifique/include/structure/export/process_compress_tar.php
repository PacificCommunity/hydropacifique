<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Folder compression - TAR format (no compression) for download
----------------------------------------
*/

// -----------------------------------------------
// Load translation strings for the active language
require('../../config.php');
require('../../database_tables.php');
require('../../function/database.php');
require('../../function/general.php');
require('../../text_content_' . LANGUAGE . '.php');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die('Cannot connect to the database');
mysqli_query($sql_link, 'SET NAMES UTF8');


// -----------------------------------------------
// Parse incoming JSON payload from AJAX request

$jsonDataCompress = file_get_contents('php://input');
$dataCompress     = json_decode($jsonDataCompress, true);

// Identity from the session; the folder must be the one built for THIS
// user by data_chron_export_csv.php. The path is rebuilt here, never
// taken from the payload.
require('../ajax_bootstrap.php');

$folder = (string) ($dataCompress['folder_download'] ?? '');
if (!preg_match('/^\d{12}_csv_' . $id_user . '$/', $folder))
{
    http_response_code(403);
    echo json_encode(TEXT_AC_ERR_REQUEST, JSON_UNESCAPED_UNICODE);
    exit;
}
$chemin_folder_compress = '../../../' . DIR_WS_DATA_EXPORT . $folder;


// -----------------------------------------------
// Build TAR archive if the source folder exists

$resultTar_text = '';

if (is_dir($chemin_folder_compress))
{
    // Count files in the source folder
    $fichiers    = scandir($chemin_folder_compress);
    $total_files = sizeof($fichiers);

    // -----------------------------------------------
    // Create a TAR archive (no compression) from the folder contents

    $tarFilename = '../../../' . DIR_WS_DATA_EXPORT . $folder . '.tar';

    $phar = new PharData($tarFilename);

    $startTime = microtime(true);

    $phar->buildFromDirectory($chemin_folder_compress); // Add all folder contents to the archive

    $endTime    = microtime(true);
    $total_time = number_format($endTime - $startTime, 1);

    // Compute archive file size in MB
    $fileSize   = filesize($tarFilename);
    $fileSizeMb = round($fileSize / (1024 * 1024), 2);

    // Build the result message returned to the JS progress log
    $resultTar_text .= "\n\n" . TEXT_COMPRESS_READY;
    $resultTar_text .= "\n" . TEXT_COMPRESS_FILE . " : " . $folder . ".tar - " . TEXT_COMPRESS_SIZE . " : " . $fileSizeMb . " " . TEXT_COMPRESS_SIZE_UNIT;

    echo json_encode($resultTar_text, JSON_UNESCAPED_UNICODE);
}
?>