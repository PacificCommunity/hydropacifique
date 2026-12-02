<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
Telemetry — shared helpers.
Required by application_top.php (pages) and by the telemetry AJAX
endpoints. Nothing here talks to a remote system: that is the drivers'
job (include/structure/telem/pilote_<code>.php).

  telem_chiffre($clair)              → string   encrypt a password for storage
  telem_dechiffre($chiffre)          → string   decrypt it (empty string on failure)
  telem_charge_pilote($code)         → bool     require the driver file once
  telem_connexion($sql_link, $id, $id_service)
                                     → array    a connection ready for its driver, or null
                                                ($id_service = null: no service check — collector)
  telem_journal($sql_link, ...)      → void     one line in TABLE_TELEM_JOURNAL
  telem_type_action($sql_link)       → int      id of the "Telemetry" action type
  telem_etats_stations($sql_link)    → array    telemetry state per station (lists, map)
  telem_filtre_garde($etat, $filtre) → bool     does a station pass the telemetry filter
  telem_filtre_html($name_form, $filtre)
                                     → string   the filter line (filtre_stations_html hook)
  telem_collecte_abonnement($sql_link, $connexion, $abo)
                                     → array    collect one link: ['statut', 'nb', 'message',
                                                'date_derniere_valeur']

Encryption key: TELEM_CLE, defined in config_plateform.php (outside Git).
AES-256-CBC, random IV prepended, base64 — changing TELEM_CLE makes every
stored password unreadable: re-enter them in the screen.
----------------------------------------
*/

function telem_chiffre($clair)
{
    if ($clair === '' || !defined('TELEM_CLE')) { return ''; }

    $cle = hash('sha256', TELEM_CLE, true);
    $iv  = random_bytes(16);
    $enc = openssl_encrypt($clair, 'aes-256-cbc', $cle, OPENSSL_RAW_DATA, $iv);

    return base64_encode($iv . $enc);
}

function telem_dechiffre($chiffre)
{
    if ($chiffre === '' || !defined('TELEM_CLE')) { return ''; }

    $bin = base64_decode($chiffre, true);
    if ($bin === false || strlen($bin) < 17) { return ''; }

    $cle = hash('sha256', TELEM_CLE, true);
    $dec = openssl_decrypt(substr($bin, 16), 'aes-256-cbc', $cle, OPENSSL_RAW_DATA, substr($bin, 0, 16));

    return ($dec === false) ? '' : $dec;
}

// Loads include/structure/telem/pilote_<code>.php. The code comes from telem_pilote,
// never from user input, but it is filtered anyway.
function telem_charge_pilote($code)
{
    $code = preg_replace('/[^a-z0-9_]/', '', strtolower($code));
    if ($code === '') { return false; }

    $fichier = dirname(__DIR__) . '/structure/telem/pilote_' . $code . '.php';
    if (!is_file($fichier)) { return false; }

    require_once($fichier);
    return function_exists('telem_' . $code . '_tester');
}

// Loads an active connection of the given service, decrypts its password
// and loads its driver. Returns null when it does not exist, belongs to
// another service, is inactive, or its driver is missing.
function telem_connexion($sql_link, $id_connexion, $id_service)
{
    $cx = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT c.id_connexion, c.id_service, c.libelle, c.url, c.login, c.mot_de_passe, c.parametres, c.actif, p.code
           FROM " . TABLE_TELEM_CONNEXION . " c
           JOIN " . TABLE_TELEM_PILOTE . " p ON p.id_pilote = c.id_pilote
          WHERE c.id_connexion = " . (int) $id_connexion));

    if (!$cx || (int) $cx['actif'] !== 1) { return null; }
    if ($id_service !== null && (int) $cx['id_service'] !== (int) $id_service) { return null; }
    if (!telem_charge_pilote($cx['code'])) { return null; }

    return [
        'id_connexion' => (int) $cx['id_connexion'],
        'code'         => $cx['code'],
        'libelle'      => html_entity_decode($cx['libelle']),
        'url'          => html_entity_decode($cx['url']),
        'login'        => html_entity_decode($cx['login']),
        'mot_de_passe' => telem_dechiffre($cx['mot_de_passe']),
        'parametres'   => $cx['parametres'] !== null ? (json_decode($cx['parametres'], true) ?: []) : [],
    ];
}

// Action type of the daily collection lines: a collection is an import
// (ad_actions_type 37 "Importation - Données", like the file imports).
// The configuration actions (systems, station links) use "Telemetry".
define('TELEM_TYPE_ACTION_IMPORT', 37);

// Id of the "Telemetry" action type (ad_actions_type), created by
// sql/2026_09_telem_3.sql. Matched on its label — do not rename it.
// Falls back to 13 (settings) when missing.
function telem_type_action($sql_link)
{
    static $id = null;
    if ($id !== null) { return $id; }

    $r  = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT id FROM " . TABLE_ACTIONS_TYPE . " WHERE type = 'Telemetry' ORDER BY id LIMIT 1"));
    $id = $r ? (int) $r['id'] : 13;
    return $id;
}

function telem_journal($sql_link, $id_connexion, $statut, $message, $nb_valeurs = 0, $id_abonnement = null)
{
    $message = mysqli_real_escape_string($sql_link, mb_substr((string) $message, 0, 255));

    tep_db_query($sql_link,
        "INSERT INTO " . TABLE_TELEM_JOURNAL . " (id_connexion, id_abonnement, date_journal, statut, nb_valeurs, message)
         VALUES (" . (int) $id_connexion . ", "
                   . ($id_abonnement === null ? "NULL" : (int) $id_abonnement) . ", NOW(), '"
                   . $statut . "', " . (int) $nb_valeurs . ", '" . $message . "')");
}

// ===============================================
// Collection of one link — shared by the collector (telem_collecte.php)
// and the "Collect now" button of the station tab.
//
// Rules (they never change):
//   - the telemetry NEVER deletes a value: it only fills the dates the
//     series does not hold yet, whatever their source. A file import on
//     the same period always has the last word (deleteDataAndMeta);
//   - one data_meta per link (source 'Telemetry', quality NULL = raw),
//     recreated when a file import has emptied it;
//   - values are multiplied by the link's coefficient (units);
//   - what came in is traced like a file import, on ONE line per series
//     and per day (telem_suivi_jour): in import_suivi (Import Tracking)
//     and in ad_actions (activity log, type 37 "Importation - Données"),
//     the two linked by id_import.
//
// Window asked to the source:
//   - first collection (date_derniere_valeur NULL): from the last value
//     the series already holds minus 2 h, but never more than
//     TELEM_PREMIERE_COLLECTE_J days back;
//   - afterwards: from the last value received minus 2 h — a server
//     outage is caught up on the next run.
// ===============================================
define('TELEM_RECOUVREMENT_H',     2);
define('TELEM_PREMIERE_COLLECTE_J', 7);
define('TELEM_SEUIL_VIDE_H',       48);

function telem_collecte_abonnement($sql_link, $connexion, $abo)
{
    $id_abo     = (int) $abo['id_abonnement'];
    $id_station = (int) $abo['id_station'];
    $id_td      = (int) $abo['id_typedata'];
    $coef       = (float) $abo['coefficient'];
    if ($coef == 0.0) { $coef = 1.0; }

    // ---- 1. Window ----
    if ($abo['date_derniere_valeur'] !== null)
    {
        $depuis = date('Y-m-d H:i:s', strtotime($abo['date_derniere_valeur']) - TELEM_RECOUVREMENT_H * 3600);
    }
    else
    {
        $max = tep_db_fetch_array(tep_db_query($sql_link,
            "SELECT MAX(da.dateheure) AS d FROM " . TABLE_DATA_ALL . " da
               JOIN " . TABLE_DATA_META . " dm ON dm.id = da.id_meta
              WHERE dm.id_station = " . $id_station . " AND dm.id_typedata = " . $id_td));
        $plancher = time() - TELEM_PREMIERE_COLLECTE_J * 86400;
        $t = ($max && $max['d'] !== null) ? max(strtotime($max['d']) - TELEM_RECOUVREMENT_H * 3600, $plancher) : $plancher;
        $depuis = date('Y-m-d H:i:s', $t);
    }

    // ---- 2. Ask the driver ----
    $fn  = 'telem_' . $connexion['code'] . '_collecter';
    $res = function_exists($fn) ? $fn($connexion, $abo, $depuis) : ['erreur' => TEXT_TELEM_TEST_ERR_PILOTE];

    if (isset($res['erreur']))
    {
        telem_maj_abonnement($sql_link, $id_abo, 'erreur', null, null, null);
        telem_journal($sql_link, $connexion['id_connexion'], 'erreur', $res['erreur'], 0, $id_abo);
        return ['statut' => 'erreur', 'nb' => 0, 'message' => $res['erreur'], 'date_derniere_valeur' => $abo['date_derniere_valeur']];
    }

    $valeurs = $res['valeurs'];

    // ---- 3. Dates the series already holds in the window (any source) ----
    $presentes = [];
    $q = tep_db_query($sql_link,
        "SELECT da.dateheure FROM " . TABLE_DATA_ALL . " da
           JOIN " . TABLE_DATA_META . " dm ON dm.id = da.id_meta
          WHERE dm.id_station = " . $id_station . " AND dm.id_typedata = " . $id_td . "
            AND da.dateheure >= '" . $depuis . "'");
    while ($r = tep_db_fetch_array($q)) { $presentes[$r['dateheure']] = true; }

    $nouvelles = [];
    foreach ($valeurs as $v)
    {
        if (isset($presentes[$v[0]])) { continue; }
        $presentes[$v[0]] = true;                                   // a date twice from the source: once
        $nouvelles[] = [$v[0], number_format($v[1] * $coef, 4, '.', '')];
    }

    // ---- 4. data_meta of the link (created or recreated only when needed) ----
    $id_meta = (int) ($abo['id_meta'] ?? 0);
    if (!empty($nouvelles))
    {
        $existe = $id_meta > 0 ? tep_db_fetch_array(tep_db_query($sql_link,
            "SELECT id FROM " . TABLE_DATA_META . " WHERE id = " . $id_meta)) : null;

        if (!$existe)
        {
            tep_db_query($sql_link,
                "INSERT INTO " . TABLE_DATA_META . " (id_station, id_typedata, id_codequal, id_user, source, file, obs)
                 VALUES (" . $id_station . ", " . $id_td . ", NULL, " . (int) ($abo['id_user_maj'] ?? 0) . ", 'Telemetry', '"
                 . mysqli_real_escape_string($sql_link, $connexion['libelle']) . "', '"
                 . mysqli_real_escape_string($sql_link, $abo['ref_source_1'] . ' / ' . $abo['ref_source_2']) . "')");
            $id_meta = (int) mysqli_insert_id($sql_link);
            tep_db_query($sql_link, "UPDATE " . TABLE_TELEM_ABONNEMENT . " SET id_meta = " . $id_meta . " WHERE id_abonnement = " . $id_abo);
        }

        // ---- 5. Insert, by batches (same size as the file import) ----
        foreach (array_chunk($nouvelles, 600) as $bloc)
        {
            $lignes = [];
            foreach ($bloc as $n) { $lignes[] = "('" . $n[0] . "', " . $n[1] . ", " . $id_meta . ")"; }
            tep_db_query($sql_link, "INSERT INTO " . TABLE_DATA_ALL . " (dateheure, valeur, id_meta) VALUES " . implode(', ', $lignes));
        }

        telem_suivi_jour($sql_link, $connexion, $abo, $nouvelles);
    }

    // ---- 6. State ----
    $derniere = $abo['date_derniere_valeur'];
    if (!empty($valeurs))
    {
        $d = $valeurs[count($valeurs) - 1][0];
        if ($derniere === null || $d > $derniere) { $derniere = $d; }
    }

    // "vide": the source answers but nothing has come for a long time.
    // A logger that transmits twice a day stays "ok" between its calls.
    $statut = 'ok';
    if (empty($valeurs) && ($derniere === null || strtotime($derniere) < time() - TELEM_SEUIL_VIDE_H * 3600))
    {
        $statut = 'vide';
    }

    $message = ($derniere !== null)
        ? sprintf(TEXT_TELEM_COL_OK, count($nouvelles), substr($derniere, 0, 16))
        : TEXT_TELEM_COL_NONE;
    if ($res['message'] !== '') { $message .= ' — ' . $res['message']; }

    telem_maj_abonnement($sql_link, $id_abo, $statut, $derniere, $res['id_source'], $res['unite']);
    telem_journal($sql_link, $connexion['id_connexion'], $statut, $message, count($nouvelles), $id_abo);

    return ['statut' => $statut, 'nb' => count($nouvelles), 'message' => $message, 'date_derniere_valeur' => $derniere];
}

// Internal: state of a link after a collection. NULL arguments leave the
// column as it is.
function telem_maj_abonnement($sql_link, $id_abo, $statut, $derniere, $id_source, $unite)
{
    $set = ["date_derniere_collecte = NOW()", "dernier_statut = '" . $statut . "'"];
    if ($derniere  !== null) { $set[] = "date_derniere_valeur = '" . mysqli_real_escape_string($sql_link, $derniere) . "'"; }
    if ($id_source !== null) { $set[] = "id_source_cache = '"      . mysqli_real_escape_string($sql_link, $id_source) . "'"; }
    if ($unite     !== null) { $set[] = "unite_source = '"         . mysqli_real_escape_string($sql_link, $unite) . "'"; }

    tep_db_query($sql_link, "UPDATE " . TABLE_TELEM_ABONNEMENT . " SET " . implode(', ', $set) . " WHERE id_abonnement = " . (int) $id_abo);
}

// Internal: tracking of the day for this series.
// First collection of the day that brings values: one line is created
// in import_suivi (Import Tracking) and one in ad_actions (activity log),
// the action pointing at the tracking line through id_import. Later
// collections of the same day: nb_data grows, the data range widens,
// the action text is rewritten. Marked by file_ext = 'telem', so a file
// import is never touched.
function telem_suivi_jour($sql_link, $connexion, $abo, $nouvelles)
{
    $id_station = (int) $abo['id_station'];
    $id_td      = (int) $abo['id_typedata'];
    $id_user    = (int) ($abo['id_user_maj'] ?? 0);
    $nb         = count($nouvelles);
    $premiere   = $nouvelles[0][0];
    $derniere   = $nouvelles[$nb - 1][0];

    // ---- import_suivi ----
    $jour = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT id FROM " . TABLE_IMPORT_SUIVI . "
          WHERE file_ext = 'telem' AND id_station = " . $id_station . " AND id_chron = " . $id_td . "
            AND dateheure >= CURDATE() AND dateheure < CURDATE() + INTERVAL 1 DAY
          ORDER BY id DESC LIMIT 1"));

    if ($jour)
    {
        $id_suivi = (int) $jour['id'];
        tep_db_query($sql_link,
            "UPDATE " . TABLE_IMPORT_SUIVI . "
                SET nb_data        = nb_data + " . $nb . ",
                    datetime_first = LEAST(datetime_first, '" . $premiere . "'),
                    datetime_end   = GREATEST(datetime_end, '" . $derniere . "')
              WHERE id = " . $id_suivi);
    }
    else
    {
        tep_db_query($sql_link,
            "INSERT INTO " . TABLE_IMPORT_SUIVI . "
                (id_import, file_import, file_ext, dateheure, id_station, id_chron, id_user,
                 nb_data, datetime_first, datetime_end, import)
             VALUES ('telem_" . (int) $abo['id_abonnement'] . "', '"
                 . mysqli_real_escape_string($sql_link, 'Telemetry · ' . $connexion['libelle']) . "', 'telem', NOW(), "
                 . $id_station . ", " . $id_td . ", " . $id_user . ", "
                 . $nb . ", '" . $premiere . "', '" . $derniere . "', 1)");
        $id_suivi = (int) mysqli_insert_id($sql_link);
    }

    // ---- ad_actions: text rebuilt from the day's totals ----
    $tot = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT nb_data, datetime_first, datetime_end FROM " . TABLE_IMPORT_SUIVI . " WHERE id = " . $id_suivi));
    $st  = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT code_station, nom_station FROM " . TABLE_STATION . " WHERE id_station = " . $id_station));
    $td  = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT init_type_data FROM " . TABLE_TYPE_DATA . " WHERE id_data_type = " . $id_td));

    $info = sprintf(TEXT_TELEM_ACTION_INFO,
        $connexion['libelle'],
        html_entity_decode($st['code_station'] ?? ''), html_entity_decode($st['nom_station'] ?? ''),
        html_entity_decode($td['init_type_data'] ?? ''),
        (int) $tot['nb_data'],
        date('d-m-Y H:i', strtotime($tot['datetime_first'])),
        date('d-m-Y H:i', strtotime($tot['datetime_end'])));
    $info = mysqli_real_escape_string($sql_link, $info);

    $type = TELEM_TYPE_ACTION_IMPORT;
    $act  = tep_db_fetch_array(tep_db_query($sql_link,
        "SELECT id FROM " . TABLE_ACTIONS . " WHERE id_import = " . $id_suivi . " AND type_action = " . $type . " LIMIT 1"));

    if ($act)
    {
        tep_db_query($sql_link, "UPDATE " . TABLE_ACTIONS . " SET info = '" . $info . "' WHERE id = " . (int) $act['id']);
    }
    else
    {
        tep_db_query($sql_link,
            "INSERT INTO " . TABLE_ACTIONS . " (id_user, type_action, info, dateheure, id_import)
             VALUES (" . $id_user . ", " . $type . ", '" . $info . "', NOW(), " . $id_suivi . ")");
    }
}

// ===============================================
// Telemetry state of the stations — shared by the station list and the
// map. Read from the links only: never calls the remote system.
//
// Rank = worst state of the station's series:
//   3 error · 2 no recent data · 1 ok · 0 linked, not collected yet
// Returns [id_station => ['rang', 'nb', 'derniere']], stations without
// telemetry absent.
// ===============================================
function telem_etats_stations($sql_link)
{
    $etats = [];
    $q = tep_db_query($sql_link,
        "SELECT id_station, COUNT(*) AS nb,
                MAX(CASE dernier_statut WHEN 'erreur' THEN 3 WHEN 'vide' THEN 2 WHEN 'ok' THEN 1 ELSE 0 END) AS rang,
                MAX(date_derniere_valeur) AS derniere
           FROM " . TABLE_TELEM_ABONNEMENT . "
          WHERE actif = 1
          GROUP BY id_station");
    while ($t = tep_db_fetch_array($q))
    {
        $etats[(int) $t['id_station']] = ['rang' => (int) $t['rang'], 'nb' => (int) $t['nb'], 'derniere' => $t['derniere']];
    }
    return $etats;
}

// Label and colour of each rank
function telem_etat_libelle($rang)
{
    $t = [
        3 => ['#930000', TEXT_TELEM_STATUT_ERREUR],
        2 => ['#e08a00', TEXT_TELEM_STATUT_VIDE],
        1 => ['#09886d', TEXT_TELEM_STATUT_OK],
        0 => ['#888888', TEXT_STATION_TELEM_WAITING],
    ];
    return $t[$rang] ?? $t[0];
}

// Filter values: 0 all · 1 linked · 2 ok · 3 no recent data · 4 error · 5 not linked
function telem_filtre_garde($etat, $filtre)
{
    switch ((int) $filtre)
    {
        case 1:  return $etat !== null;
        case 2:  return $etat !== null && $etat['rang'] === 1;
        case 3:  return $etat !== null && $etat['rang'] === 2;
        case 4:  return $etat !== null && $etat['rang'] === 3;
        case 5:  return $etat === null;
        default: return true;
    }
}

// The filter line, same look as the Status / Monitoring / Device lines of
// filtre_stations_html.php (shown there through $filtre_extra_statut).
function telem_filtre_html($name_form, $filtre)
{
    $filtre = (int) $filtre;
    $html  = "<p style='float:left;width:42%;padding-top:3px;text-align:left;color:#006A67;'>" . TEXT_STATION_FILTER_TELEM . "</p>";
    $html .= "<select name='select_telem' id='select_telem' onchange='" . $name_form . ".submit();'"
           . " style='float:right;width:55%;" . ($filtre > 0 ? "border:1px solid #176B87;" : "") . "'>";
    foreach ([0 => TEXT_STATION_TELEM_ALL,   1 => TEXT_STATION_TELEM_LINKED,
              2 => TEXT_TELEM_STATUT_OK,     3 => TEXT_TELEM_STATUT_VIDE,
              4 => TEXT_TELEM_STATUT_ERREUR, 5 => TEXT_STATION_TELEM_NONE] as $v => $lib)
    {
        $html .= "<option value='" . $v . "'" . ($v === $filtre ? " selected" : "") . ">" . $lib . "</option>";
    }
    return $html . "</select>";
}
?>
