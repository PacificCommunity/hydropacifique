<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/function/station_acces.php
Purpose : Station access for the current user (stations by service).
Spec    : spec_partage_stations.md v4

Level of the connected user on a station:
    2  gestion   — station of his own service, or admin 1 / 2
    1  lecture   — owning service is OPEN (ad_service.visibilite = 2),
                   OR the station is SHARED with the user's service
                   (ad_station_partage, actif = 1)
    0  fiche     — owning service is VISIBLE (visibilite = 1): sheet only
   -1  invisible — owning service is HIDDEN (visibilite = 0), or unknown

At level 1, time series whose type is RAW (data_type.raw_data = 1) do not
exist for the user: not listed, not drawn, not exported. See
serie_lisible() and series_where_lisibles().

The classic rights (gestion_data, parametre, config) still apply on top:
level 2 with gestion_data = 0 reads and does not write.

admin = 1 (super-admin) and admin = 2 (data manager, every service) are
level 2 everywhere, without a query.

Loaded once per request by application_top.php, and by ajax_bootstrap.php
for the process_*.php endpoints. Expects $id_service_user and $admin.

Usage:
    station_guard($sql_link, $id);                 // read page  (level >= 1)
    station_guard_gestion($sql_link, $id);         // write page (level == 2)
    station_guard_ajax($sql_link, $id);            // read endpoint
    station_guard_ajax($sql_link, $id, true);      // write endpoint
    if (station_geree($sql_link, $id)) { ...edit buttons... }
    station_guard_gestion($sql_link, station_de_jaugeage($sql_link, $ref));
----------------------------------------
*/


// -----------------------------------------------
function station_niveau($sql_link, $id_station)
{
    global $id_service_user, $admin, $station_niveau_memo;

    $id_station = (int) $id_station;

    if ($id_station < 1)
    {
        return -1;
    }

    if (isset($station_niveau_memo[$id_station]))
    {
        return $station_niveau_memo[$id_station];
    }

    // admin 1 (master account): level 2 everywhere.
    // admin 2 (global reader): level 2 on his own service, 1 elsewhere —
    // resolved through the ordinary path below with a floor of 1.
    if ((int) ($admin ?? 0) === 1)
    {
        return $station_niveau_memo[$id_station] = 2;
    }

    $query = tep_db_query($sql_link,
        "SELECT s.id_service, sv.visibilite,
                (SELECT COUNT(*) FROM " . TABLE_STATION_PARTAGE . " p
                  WHERE p.id_station = s.id_station
                    AND p.id_service = " . (int) ($id_service_user ?? 0) . "
                    AND p.actif = 1) AS partage
           FROM " . TABLE_STATION . " s
           JOIN " . TABLE_SERVICE . " sv ON sv.id_service = s.id_service
          WHERE s.id_station = " . $id_station . "
          LIMIT 1"
    );
    $row = tep_db_fetch_array($query);

    if (!$row)
    {
        $niveau = -1;                                   // unknown station: fail closed
    }
    elseif ((int) ($id_service_user ?? 0) > 0
         && (int) $row['id_service'] === (int) $id_service_user)
    {
        $niveau = 2;                                    // mine
    }
    elseif ((int) $row['partage'] > 0)
    {
        $niveau = 1;                                    // shared with my service: read
    }
    else
    {
        switch ((int) $row['visibilite'])
        {
            case 2:  $niveau = 1;  break;               // open service: read
            case 1:  $niveau = 0;  break;               // visible service: sheet only
            default: $niveau = -1;                      // hidden service
        }
    }

    // admin 2 reads every existing station
    if ((int) ($admin ?? 0) === 2 && $row && $niveau < 1) { $niveau = 1; }

    return $station_niveau_memo[$id_station] = $niveau;
}


function station_geree($sql_link, $id_station)   { return station_niveau($sql_link, $id_station) === 2; }
function station_lisible($sql_link, $id_station) { return station_niveau($sql_link, $id_station) >= 1;  }
function station_visible($sql_link, $id_station) { return station_niveau($sql_link, $id_station) >= 0;  }


// -----------------------------------------------
// Page guards — call BEFORE any output. Same exit as the page-level
// check in application_top.php.

function station_guard($sql_link, $id_station)
{
    if (!station_lisible($sql_link, $id_station))
    {
        station_guard_sortie($sql_link);
    }
}

function station_guard_gestion($sql_link, $id_station)
{
    if (!station_geree($sql_link, $id_station))
    {
        station_guard_sortie($sql_link);
    }
}

function station_guard_sortie($sql_link)
{
    tep_redirect('noaccess.html');
    tep_db_close($sql_link);
    die();
}


// -----------------------------------------------
// Endpoint guard — JSON error envelope, HTTP 403, then stop. No redirect:
// a redirect inside an XHR response means nothing to the caller.

function station_guard_ajax($sql_link, $id_station, $gestion = false)
{
    $ok = $gestion ? station_geree($sql_link, $id_station)
                   : station_lisible($sql_link, $id_station);

    if (!$ok)
    {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'erreur'   => true,
            'msg_info' => defined('TEXT_STATION_MSG_FORBIDDEN')
                            ? TEXT_STATION_MSG_FORBIDDEN
                            : 'Station not available.',
        ]);
        exit;
    }
}


// -----------------------------------------------
// WHERE fragments for queries that do NOT go through the shared filter
// (filtre_stations_var.php already fences the lists via $where_and_from).

// Stations whose DATA the user can read: own service + open services.
function station_where_lisible($alias = 's')
{
    global $id_service_user, $admin;

    if (in_array((int) ($admin ?? 0), [1, 2], true))
    {
        return '1';
    }

    return "(" . $alias . ".id_service = " . (int) ($id_service_user ?? 0)
         . " OR " . $alias . ".id_service IN (SELECT id_service FROM " . TABLE_SERVICE . " WHERE visibilite = 2)"
         . " OR " . station_exists_partage($alias) . ")";
}

// Stations the user can SEE (discovery): own service + visible or open.
function station_where_visible($alias = 's')
{
    global $id_service_user, $admin;

    if (in_array((int) ($admin ?? 0), [1, 2], true))
    {
        return '1';
    }

    return "(" . $alias . ".id_service = " . (int) ($id_service_user ?? 0)
         . " OR " . $alias . ".id_service IN (SELECT id_service FROM " . TABLE_SERVICE . " WHERE visibilite >= 1)"
         . " OR " . station_exists_partage($alias) . ")";
}

// EXISTS(...) : the station is shared with the user's service. A share
// makes the station readable, hence visible, even under a hidden service.
function station_exists_partage($alias = 's')
{
    global $id_service_user;

    return "EXISTS (SELECT 1 FROM " . TABLE_STATION_PARTAGE . " p"
         . " WHERE p.id_station = " . $alias . ".id_station"
         . " AND p.id_service = " . (int) ($id_service_user ?? 0)
         . " AND p.actif = 1)";
}

// Ids of the stations shared with the user's service (for the filter's
// Data Owner block and for callers that need the list rather than a WHERE).
function stations_partagees($sql_link)
{
    global $id_service_user;

    $ids   = [];
    $query = tep_db_query($sql_link,
        "SELECT id_station FROM " . TABLE_STATION_PARTAGE
        . " WHERE id_service = " . (int) ($id_service_user ?? 0) . " AND actif = 1");

    while ($row = tep_db_fetch_array($query))
    {
        $ids[] = (int) $row['id_station'];
    }

    return $ids;
}


// -----------------------------------------------
// Raw time series. At level 1 (read: shared station or open service) a
// series whose type has data_type.raw_data = 1 is not served.

// True when the user may read this series (station + type).
function serie_lisible($sql_link, $id_station, $id_data_type)
{
    $niveau = station_niveau($sql_link, $id_station);

    if ($niveau === 2) { return true;  }
    if ($niveau <  1) { return false; }

    $query = tep_db_query($sql_link,
        "SELECT raw_data FROM " . TABLE_TYPE_DATA . " WHERE id_data_type = " . (int) $id_data_type . " LIMIT 1");
    $row = tep_db_fetch_array($query);

    return $row && (int) $row['raw_data'] === 0;
}

// WHERE fragment for a query listing the series of ONE station:
// '1' at level 2, raw types excluded at level 1, nothing at level 0.
// $alias_type is the alias of TABLE_TYPE_DATA in the query.
function series_where_lisibles($sql_link, $id_station, $alias_type = 'dt')
{
    $niveau = station_niveau($sql_link, $id_station);

    if ($niveau === 2) { return '1'; }
    if ($niveau <  1) { return '0'; }

    return $alias_type . '.raw_data = 0';
}

// Same fragment for a multi-station query: raw types are excluded unless
// the station is at level 2. $alias_station / $alias_type: query aliases.
function series_where_lisibles_multi($alias_station = 's', $alias_type = 'dt')
{
    global $id_service_user, $admin;

    if ((int) ($admin ?? 0) === 1)
    {
        return '1';
    }

    return "(" . $alias_station . ".id_service = " . (int) ($id_service_user ?? 0)
         . " OR " . $alias_type . ".raw_data = 0)";
}


// -----------------------------------------------
// services_lisibles($sql_link) / services_visibles($sql_link)
// Ids of the services the user may read / see — used by the shared
// filter to decide which Data Owner boxes to draw. Virtual services
// (type_service = 2) never appear: they own no station.

function services_par_visibilite($sql_link, $visibilite_min)
{
    global $id_service_user, $admin;

    $est_admin = in_array((int) ($admin ?? 0), [1, 2], true);

    $where = $est_admin
        ? "type_service = 1"
        : "type_service = 1 AND (id_service = " . (int) ($id_service_user ?? 0)
            . " OR visibilite >= " . (int) $visibilite_min . ")";

    $ids   = [];
    $query = tep_db_query($sql_link,
        "SELECT id_service FROM " . TABLE_SERVICE . " WHERE " . $where . " ORDER BY id_service");

    while ($row = tep_db_fetch_array($query))
    {
        $ids[] = (int) $row['id_service'];
    }

    return $ids;
}

function services_lisibles($sql_link) { return services_par_visibilite($sql_link, 2); }
function services_visibles($sql_link) { return services_par_visibilite($sql_link, 1); }


// -----------------------------------------------
// INTERNAL data of a service — field reports (RA), gaugings, rating curves,
// well logs. Never shared: the station share / open service only ever
// opens the TIME SERIES. Rules:
//   read   : station of the user's service; admin 1 (master account) and
//            admin 2 (global reader) read every service
//   write  : station of the user's service; admin 1 writes in every
//            service; admin 2 in his own service only (decision 16/09)
function interne_lisible($sql_link, $id_station)
{
    global $admin;
    if (in_array((int) ($admin ?? 0), [1, 2], true)) { return true; }
    return interne_meme_service($sql_link, $id_station);
}
function interne_geree($sql_link, $id_station)
{
    global $admin;
    if ((int) ($admin ?? 0) === 1) { return true; }
    return interne_meme_service($sql_link, $id_station);
}
function interne_meme_service($sql_link, $id_station)
{
    global $id_service_user, $station_service_memo;
    $id_station = (int) $id_station;
    if (!isset($station_service_memo[$id_station]))
    {
        $r = tep_db_fetch_array(tep_db_query($sql_link,
            "SELECT id_service FROM " . TABLE_STATION . " WHERE id_station = " . $id_station . " LIMIT 1"));
        $station_service_memo[$id_station] = (int) ($r['id_service'] ?? 0);
    }
    return (int) ($id_service_user ?? 0) > 0 && $station_service_memo[$id_station] === (int) $id_service_user;
}
// Page guards (after application_top.php)
function interne_guard($sql_link, $id_station)
{
    if (!interne_lisible($sql_link, $id_station)) { station_guard_sortie($sql_link); }
}
function interne_guard_gestion($sql_link, $id_station)
{
    if (!interne_geree($sql_link, $id_station)) { station_guard_sortie($sql_link); }
}
// Endpoint guard
function interne_guard_ajax($sql_link, $id_station, $gestion = false)
{
    $ok = $gestion ? interne_geree($sql_link, $id_station) : interne_lisible($sql_link, $id_station);
    if (!$ok)
    {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['erreur' => true, 'msg_info' => defined('TEXT_AJAX_FORBIDDEN') ? TEXT_AJAX_FORBIDDEN : 'Not allowed.']);
        exit;
    }
}
// WHERE fragments
function interne_where_lisible($alias = 's')
{
    global $id_service_user, $admin;
    if (in_array((int) ($admin ?? 0), [1, 2], true)) { return '1'; }
    return $alias . ".id_service = " . (int) ($id_service_user ?? 0);
}
function interne_where_geree($alias = 's')
{
    global $id_service_user, $admin;
    if ((int) ($admin ?? 0) === 1) { return '1'; }
    return $alias . ".id_service = " . (int) ($id_service_user ?? 0);
}
// Former names, kept for the RA files
function ra_lisible($sql_link, $id)            { return interne_lisible($sql_link, $id); }
function ra_geree($sql_link, $id)              { return interne_geree($sql_link, $id); }
function ra_guard_ajax($sql_link, $id, $g = false) { interne_guard_ajax($sql_link, $id, $g); }
function ra_where_lisible($alias = 's')        { return interne_where_lisible($alias); }
function ra_where_geree($alias = 's')          { return interne_where_geree($alias); }


// -----------------------------------------------
// Record → station. Returns 0 when the record does not exist; the guards
// treat 0 as "no access", so a forged id never opens anything.
// $table is a table constant, never user input.

function station_de_enregistrement($sql_link, $table, $id, $col_id = 'id', $col_station = 'id_station')
{
    $id = (int) $id;

    if ($id < 1)
    {
        return 0;
    }

    $query = tep_db_query($sql_link,
        "SELECT " . $col_station . " AS id_station FROM " . $table
        . " WHERE " . $col_id . " = " . $id . " LIMIT 1"
    );
    $row = tep_db_fetch_array($query);

    return $row ? (int) $row['id_station'] : 0;
}

// TABLE_DATA_JGE / TABLE_DATA_ETL: align with database_tables.php.
function station_de_jaugeage($sql_link, $id_jge) { return station_de_enregistrement($sql_link, TABLE_DATA_JGE, $id_jge); }
function station_de_etl($sql_link, $id_etl)      { return station_de_enregistrement($sql_link, TABLE_DATA_ETL, $id_etl); }
function station_de_ra($sql_link, $id_ra)        { return station_de_enregistrement($sql_link, TABLE_DATA_RA, $id_ra, 'id_ra'); }
function station_de_meta($sql_link, $id_meta)    { return station_de_enregistrement($sql_link, TABLE_DATA_META, $id_meta); }
function station_de_photo($sql_link, $id)        { return station_de_enregistrement($sql_link, TABLE_STATION_PHOTOS, $id); }
function station_de_repere($sql_link, $id)       { return station_de_enregistrement($sql_link, TABLE_STATION_PIEZO_REPERE, $id); }
function station_de_caracteristique($sql_link, $id) { return station_de_enregistrement($sql_link, TABLE_STATION_PIEZO_CARACTERISTIQUE, $id); }
?>
