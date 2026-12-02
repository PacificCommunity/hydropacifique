<?php
/*
----------------------------------------
Copyright (c) 2024 - Vai-Natura
----------------------------------------
File download endpoint
Receives file_download (basename) and file_extension via POST,
constructs the full path under DIR_WS_DATA_EXPORT, and streams the
file to the browser as an attachment.
Returns an error message if the file does not exist.
----------------------------------------
*/


// Included by data_chron.php after application_top.php: $id_user is set.
// Only an archive of THIS user's exports, .tar or .zip — no path, no
// other file of the export folder.
$file_download  = basename((string) ($_POST['file_download'] ?? ''));
$file_extension = ((string) ($_POST['file_extension'] ?? '') === 'zip') ? 'zip' : 'tar';

if (!preg_match('/^\d{12}_csv_' . (int) $id_user . '$/', $file_download))
{
    echo TEXT_EX_FILE_NOT_FOUND;
    exit;
}

$chemin_folder = DIR_WS_DATA_EXPORT . $file_download . '.' . $file_extension;

if (file_exists($chemin_folder))
{
    // Stream the file as a downloadable attachment
    header('Content-Type: application/"' . $file_extension . '"');
    header('Content-Disposition: attachment; filename="' . $file_download . '.' . $file_extension . '"');
    header('Content-Length: ' . filesize($chemin_folder));
    readfile($chemin_folder);
    exit;
}
else
{
    echo TEXT_EX_FILE_NOT_FOUND;
    exit;
}
?>
