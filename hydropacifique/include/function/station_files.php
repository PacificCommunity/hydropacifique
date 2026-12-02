<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
Station file naming — photos, access maps, PDF filenames

Files are named after the station ID, never after code_station:
a code such as "HR78851/HS78851/216302" contains '/', which the
filesystem reads as sub-directories, so the upload silently failed.

The "st" prefix keeps new names apart from legacy ones: a legacy file
named after a numeric code ("1234_1.jpg") can never be overwritten by
a station whose id happens to be 1234.

Legacy access maps (<code>_access.ext) are still found and deleted,
so existing files keep working without any renaming.
----------------------------------------
*/

// Allowed image extensions, in lookup order
define('STATION_IMG_EXTENSIONS', ['jpg', 'jpeg', 'png']);


// -----------------------------------------------
// Station photo filename: st<id_station>_<id_photo>.<ext>
// The photo id comes from the INSERT, so the name is unique by construction.

function station_photo_filename($id_station, $id_photo, $ext)
{
    return 'st' . (int) $id_station . '_' . (int) $id_photo . '.' . strtolower($ext);
}


// -----------------------------------------------
// Access map base names, current first, legacy second.
// The legacy name is only tried when the code is a plain filename —
// a code containing '/' or '\' never produced a file anyway.

function station_plan_basenames($id_station, $code_station)
{
    $bases = ['st' . (int) $id_station . '_access'];

    $code = (string) $code_station;
    if ($code !== '' && $code !== '.' && $code !== '..' && strpbrk($code, '/\\') === false)
    {
        $bases[] = $code . '_access';
    }

    return $bases;
}


// -----------------------------------------------
// Current access map filename: st<id_station>_access.<ext>

function station_plan_filename($id_station, $ext)
{
    return 'st' . (int) $id_station . '_access.' . strtolower($ext);
}


// -----------------------------------------------
// Locate the access map on disk. Returns the full path, or '' if none.

function station_plan_find($dossier, $id_station, $code_station)
{
    foreach (station_plan_basenames($id_station, $code_station) as $base)
    {
        foreach (STATION_IMG_EXTENSIONS as $ext)
        {
            $path = $dossier . $base . '.' . $ext;
            if (is_file($path)) { return $path; }
        }
    }
    return '';
}


// -----------------------------------------------
// Delete every access map variant (current and legacy names, all
// extensions), except $keep when given — used after an upload so that
// an old .jpg does not shadow a new .png.
// Returns true if at least one file was deleted.

function station_plan_delete($dossier, $id_station, $code_station, $keep = '')
{
    $deleted = false;

    foreach (station_plan_basenames($id_station, $code_station) as $base)
    {
        foreach (STATION_IMG_EXTENSIONS as $ext)
        {
            $path = $dossier . $base . '.' . $ext;
            if ($path !== $keep && is_file($path) && unlink($path)) { $deleted = true; }
        }
    }

    return $deleted;
}


// -----------------------------------------------
// Station code made safe for use inside a filename (PDF exports).
// Anything outside letters, digits, dot, dash and underscore becomes '_'.

function station_code_filename($code_station)
{
    $s = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $code_station);
    $s = trim($s, '._');
    return $s !== '' ? $s : 'station';
}
?>
