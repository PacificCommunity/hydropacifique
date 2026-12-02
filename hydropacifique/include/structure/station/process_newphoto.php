<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
Station photo upload handler
- Saves a station photo uploaded from form_station_photos.php
- Validates date format, file extension and file size before saving
- Registers the new photo in TABLE_STATION_PHOTOS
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
// Read POST input

$id_station = (int) $_POST['id_station'];
$desc_photo = post_secure($sql_link, $_POST['desc_photo'] ?? '');
$date_photo = $_POST['date_photo'] ?? '';
require('../ajax_bootstrap.php');
if ($gestion_data < 1) { echo json_encode(['success' => false, 'message_info' => TEXT_STATION_MSG_FORBIDDEN]); exit; }
station_guard_ajax($sql_link, $id_station, true);


// -----------------------------------------------
// Initialize variables

$upload_valid     = true;
$message_info     = '';
$date_photo_us    = '';
$date_format      = 'd-m-Y';
$valid_extensions = ['jpeg', 'jpg', 'png'];
$max_file_size    = 4 * 1024 * 1024; // 4 MB in bytes — kept low on purpose to spare the server
$chemin_dossier   = '../../../' . DIR_WS_DATA_PHOTOS;


// Filename: st<id_station>_<id_photo>.<ext> — see function/station_files.php.
// No longer built from code_station, which may contain '/'.


// -----------------------------------------------
// Validate date format (dd-mm-yyyy) if provided

if (tep_not_null($date_photo))
{
    $date_photo_format = DateTime::createFromFormat($date_format, $date_photo);

    if ($date_photo_format && $date_photo_format->format($date_format) === $date_photo)
    {
        $date_photo_us = $date_photo_format->format('Y-m-d'); // Convert to DB format
    }
    else
    {
        $upload_valid  = false;
        $message_info .= TEXT_PHOTO_ERR_DATE;
    }
}


// -----------------------------------------------
// File upload validation and save

if ($upload_valid)
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_photo']))
    {
        $file_name      = $_FILES['file_photo']['name'];
        $file_tmp       = $_FILES['file_photo']['tmp_name'];
        $file_size      = $_FILES['file_photo']['size'];
        $file_error     = $_FILES['file_photo']['error'];
        $file_extension = pathinfo($file_name, PATHINFO_EXTENSION);

        // ---- Validate file extension ----
        if (!in_array(strtolower($file_extension), $valid_extensions))
        {
            $upload_valid  = false;
            if (tep_not_null($message_info)) { $message_info .= '<br>'; }
            $message_info .= TEXT_PHOTO_ACCESS_ERR_FORMAT;
        }

        // ---- Validate file size ----
        // PHP may have refused the file before this script saw it
        // (upload_max_filesize / post_max_size): report it as too large too.
        if ($file_size > $max_file_size
            || $file_error === UPLOAD_ERR_INI_SIZE || $file_error === UPLOAD_ERR_FORM_SIZE)
        {
            $upload_valid  = false;
            if (tep_not_null($message_info)) { $message_info .= '<br>'; }
            $message_info .= TEXT_PHOTO_ACCESS_ERR_SIZE;
        }

        // ---- Register in database, then move the file ----
        // The record is inserted first: its id names the file. If the file
        // cannot be written, the record is removed — no orphan row, and no
        // success message for a photo that is not on disk.
        if ($upload_valid && $file_error === UPLOAD_ERR_OK)
        {
            $query_newphoto = "INSERT INTO " . TABLE_STATION_PHOTOS
                            . " (id_station, date_photo, description_photo, file_photo)"
                            . " VALUES ('$id_station', '$date_photo_us', '$desc_photo', '')";
            tep_db_query($sql_link, $query_newphoto);
            $id_photo = (int) mysqli_insert_id($sql_link);

            $file_name_new = station_photo_filename($id_station, $id_photo, $file_extension);
            $destination   = $chemin_dossier . $file_name_new;

            if ($id_photo > 0 && move_uploaded_file($file_tmp, $destination))
            {
                tep_db_query($sql_link, "UPDATE " . TABLE_STATION_PHOTOS
                                      . " SET file_photo = '" . $file_name_new . "'"
                                      . " WHERE id = " . $id_photo);

                if (tep_not_null($message_info)) { $message_info .= '<br>'; }
                $message_info .= TEXT_PHOTO_ACCESS_SUCCESS;
            }
            else
            {
                if ($id_photo > 0)
                {
                    tep_db_query($sql_link, "DELETE FROM " . TABLE_STATION_PHOTOS . " WHERE id = " . $id_photo);
                }
                $upload_valid = false;
                if (tep_not_null($message_info)) { $message_info .= '<br>'; }
                $message_info .= TEXT_PHOTO_ACCESS_ERR_UPLOAD;
            }
        }
        else
        {
            $upload_valid = false;
            if (tep_not_null($message_info)) { $message_info .= '<br>-<br>'; }
            $message_info .= TEXT_PHOTO_ACCESS_ERR_UPLOAD;
        }
    }
    else
    {
        // No file uploaded or wrong request method
        $upload_valid = false;
        if (tep_not_null($message_info)) { $message_info .= '<br>'; }
        $message_info .= TEXT_PHOTO_ACCESS_ERR_NO_FILE;
    }
}

// Return a JSON payload so the client can pick the right border colour
// (green on success, red on error). $upload_valid is true only when the
// file passed every check and was saved.
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'success'      => $upload_valid,
    'message_info' => $message_info,
]);
?>