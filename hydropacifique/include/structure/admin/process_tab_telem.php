<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
AJAX endpoint — telemetry systems table builder
Called by affiche_telem() in form_telem_1.php.

Scope: a service administrator (config = 1) sees the systems of their
own service; the platform managers (admin = 1 or 2) see every service
and can pick the service of a new row.

Returns JSON:
  htmlcode : string — full <table> HTML
----------------------------------------
*/

require('../../config.php');
require('../../database_tables.php');

require('../../function/date.php');
require('../../function/database.php');
require('../../function/html_output.php');
require('../../function/general.php');
require('../../function/telem.php');

require('../../text_content_' . LANGUAGE . '.php');

header('Content-Type: application/json; charset=utf-8');

$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE)
    or die('Cannot connect to the database');
mysqli_query($sql_link, 'SET NAMES utf8mb4');

// Session identity, read server side ($admin, $config, $id_service_user)
require('../ajax_bootstrap.php');
module_guard_ajax('TELEM');   // 403 if the module is off for this service

$gestionnaire_plateforme = in_array((int) $admin, [1, 2], true);

if (!$gestionnaire_plateforme && (int) $config !== 1)
{
    http_response_code(403);
    echo json_encode(['htmlcode' => '', 'message_info' => TEXT_TELEM_MSG_FORBIDDEN]);
    exit;
}


// -----------------------------------------------
// Reference data

// Drivers available in this installation
$pilotes = [];
$q = tep_db_query($sql_link, "SELECT id_pilote, code FROM " . TABLE_TELEM_PILOTE . " WHERE disponible = 1 ORDER BY code");
while ($r = tep_db_fetch_array($q))
{
    $lib = 'TEXT_TELEM_PILOTE_LIB_' . strtoupper($r['code']);
    $pilotes[(int) $r['id_pilote']] = defined($lib) ? constant($lib) : $r['code'];
}

// Services (all for platform managers, own service otherwise)
$services = [];
$q = tep_db_query($sql_link,
    "SELECT id_service, name FROM " . TABLE_SERVICE
    . ($gestionnaire_plateforme ? "" : " WHERE id_service = " . (int) $id_service_user)
    . " ORDER BY name");
while ($r = tep_db_fetch_array($q))
{
    $services[(int) $r['id_service']] = html_entity_decode($r['name']);
}


// -----------------------------------------------
// Connections in scope, with their last journal line

$filtre = $gestionnaire_plateforme ? "" : " WHERE c.id_service = " . (int) $id_service_user;

$cx_query = tep_db_query($sql_link,
    "SELECT c.id_connexion, c.id_pilote, c.id_service, c.libelle, c.url, c.login, c.actif,
            j.date_journal, j.statut, j.message
       FROM " . TABLE_TELEM_CONNEXION . " c
       LEFT JOIN " . TABLE_TELEM_JOURNAL . " j
              ON j.id_journal = (SELECT id_journal FROM " . TABLE_TELEM_JOURNAL . "
                                  WHERE id_connexion = c.id_connexion
                                  ORDER BY date_journal DESC, id_journal DESC LIMIT 1)"
    . $filtre
    . " ORDER BY c.id_service, c.libelle");


// -----------------------------------------------
// Build the HTML table

$vert  = '#09886d';
$rouge = '#930000';

$row      = 0;
$htmlcode = '';

// The table takes the width of the page and shares it by percentages:
// no pixel widths, so no horizontal scrollbar; inputs fill their cell.
// margin:0 and border-box override the site-wide #table_tri margins,
// which pushed a 100 % table past the edge of its box
$htmlcode .= "<table id='table_tri' cellspacing='0' style='width:100%;table-layout:fixed;margin:0;box-sizing:border-box;'>";
$htmlcode .= "<colgroup>"
           . ($gestionnaire_plateforme ? "<col style='width:8%;'>" : "")
           . "<col style='width:11%;'>"                                   // label
           . "<col style='width:9%;'>"                                    // type
           . "<col style='width:" . ($gestionnaire_plateforme ? "23" : "31") . "%;'>"  // address
           . "<col style='width:9%;'>"                                    // login
           . "<col style='width:9%;'>"                                    // password
           . "<col style='width:5%;'>"                                    // active
           . "<col style='width:17%;'>"                                   // last run
           . "<col style='width:9%;'>"                                    // test / delete
           . "</colgroup>";

    $htmlcode .= "<thead>";
        $htmlcode .= "<tr class='header-row' style='background-color:#eef3f8;'>";
            if ($gestionnaire_plateforme)
            {
                $htmlcode .= "<th>" . TEXT_TELEM_COL_SERVICE . "</th>";
            }
            $htmlcode .= "<th>" . TEXT_TELEM_COL_LIBELLE  . "</th>";
            $htmlcode .= "<th>" . TEXT_TELEM_COL_TYPE     . "</th>";
            $htmlcode .= "<th>" . TEXT_TELEM_COL_URL      . "</th>";
            $htmlcode .= "<th>" . TEXT_TELEM_COL_LOGIN    . "</th>";
            $htmlcode .= "<th>" . TEXT_TELEM_COL_PASSWORD . "</th>";
            $htmlcode .= "<th style='text-align:center;'>" . TEXT_TELEM_COL_ACTIF . "</th>";
            $htmlcode .= "<th>" . TEXT_TELEM_COL_LAST_RUN . "</th>";
            $htmlcode .= "<th>&nbsp;</th>";
        $htmlcode .= "</tr>";
    $htmlcode .= "</thead>";

    $nb_col = $gestionnaire_plateforme ? 9 : 8;

    // ---- New-entry row ----
    $htmlcode .= "<tr><td colspan='" . $nb_col . "' style='color:#000;font-size:14px;font-weight:bold;'>"
              .  TEXT_TELEM_NEW_ENTRY . "</td></tr>\n";

    $htmlcode .= "<tr>";
        if ($gestionnaire_plateforme)
        {
            $htmlcode .= "<td><select name='new_tl_service' style='width:100%;box-sizing:border-box;border:2px solid #609966;'>";
            foreach ($services as $id => $nom)
            {
                $htmlcode .= "<option value='" . $id . "'" . ($id === (int) $id_service_user ? " selected" : "") . ">"
                           . htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') . "</option>";
            }
            $htmlcode .= "</select></td>";
        }
        $htmlcode .= "<td><input type='text' name='new_tl_libelle' style='width:100%;box-sizing:border-box;border:2px solid #609966;'></td>";
        $htmlcode .= "<td><select name='new_tl_pilote' style='width:100%;box-sizing:border-box;border:2px solid #609966;'>";
        foreach ($pilotes as $id => $lib)
        {
            $htmlcode .= "<option value='" . $id . "'>" . htmlspecialchars($lib, ENT_QUOTES, 'UTF-8') . "</option>";
        }
        $htmlcode .= "</select></td>";
        // Generic example shown in light italic grey (see form_telem_1.php):
        // clearly a hint, not a value to keep.
        $htmlcode .= "<td><input type='text' name='new_tl_url' class='telem_url' style='width:100%;box-sizing:border-box;border:2px solid #609966;'"
                   . " placeholder='" . TEXT_TELEM_URL_PH . "'></td>";
        $htmlcode .= "<td><input type='text' name='new_tl_login' style='width:100%;box-sizing:border-box;border:2px solid #609966;' autocomplete='off'></td>";
        $htmlcode .= "<td><input type='password' name='new_tl_password' style='width:100%;box-sizing:border-box;border:2px solid #609966;' autocomplete='new-password'></td>";
        $htmlcode .= "<td style='text-align:center;'><input type='checkbox' name='new_tl_actif' checked></td>";
        $htmlcode .= "<td style='color:#888;font-size:12px;'>" . TEXT_TELEM_SAVE_THEN_TEST . "</td>";
        $htmlcode .= "<td>&nbsp;</td>";
    $htmlcode .= "</tr>";

    $htmlcode .= "<tr><td colspan='" . $nb_col . "' class='lignevide'>&nbsp;</td></tr>";


    // ---- Existing rows ----
    while ($cx = tep_db_fetch_array($cx_query))
    {
        $id = (int) $cx['id_connexion'];

        $row_l = (($row % 2) == 0)
            ? "class='row1' onmouseover=\"this.className='row1hover';\" onmouseout=\"this.className='row1';\""
            : "class='row2' onmouseover=\"this.className='row2hover';\" onmouseout=\"this.className='row2';\"";
        $row++;

        $libelle = htmlspecialchars(html_entity_decode($cx['libelle']), ENT_QUOTES, 'UTF-8');
        $url     = htmlspecialchars(html_entity_decode($cx['url']),     ENT_QUOTES, 'UTF-8');
        $login   = htmlspecialchars(html_entity_decode($cx['login']),   ENT_QUOTES, 'UTF-8');
        $service = htmlspecialchars($services[(int) $cx['id_service']] ?? '', ENT_QUOTES, 'UTF-8');
        $pilote  = htmlspecialchars($pilotes[(int) $cx['id_pilote']]   ?? '', ENT_QUOTES, 'UTF-8');

        // Last journal line: coloured dot + date + message
        if ($cx['date_journal'] !== null)
        {
            $couleur  = ($cx['statut'] === 'ok') ? $vert : (($cx['statut'] === 'vide') ? '#e08a00' : $rouge);
            $last_run = "<span style='color:" . $couleur . ";font-weight:bold;'>&#9679;</span> "
                      . date('d/m/Y H:i', strtotime($cx['date_journal'])) . " — "
                      . htmlspecialchars((string) $cx['message'], ENT_QUOTES, 'UTF-8');
        }
        else
        {
            $last_run = "<span style='color:#888;'>—</span>";
        }

        $safe_lib_js = json_encode(html_entity_decode($cx['libelle']), JSON_UNESCAPED_UNICODE);

        $htmlcode .= "<tr " . $row_l . ">";
            if ($gestionnaire_plateforme)
            {
                $htmlcode .= "<td style='font-size:12px;'>" . $service . "</td>";
            }
            $htmlcode .= "<td><input type='text' name='tl_libelle_" . $id . "' value=\"" . $libelle . "\" style='width:100%;box-sizing:border-box;'></td>";
            // Driver is fixed once created
            $htmlcode .= "<td style='font-size:12px;'>" . $pilote . "</td>";
            $htmlcode .= "<td><input type='text' name='tl_url_" . $id . "' value=\"" . $url . "\" style='width:100%;box-sizing:border-box;'></td>";
            $htmlcode .= "<td><input type='text' name='tl_login_" . $id . "' value=\"" . $login . "\" style='width:100%;box-sizing:border-box;' autocomplete='off'></td>";
            // Password is never sent back: blank = keep the stored one
            $htmlcode .= "<td><input type='password' name='tl_password_" . $id . "' value='' style='width:100%;box-sizing:border-box;'"
                       . " placeholder='" . TEXT_TELEM_PASSWORD_KEEP . "' autocomplete='new-password'></td>";
            $htmlcode .= "<td style='text-align:center;'><input type='checkbox' name='tl_actif_" . $id . "'"
                       . ((int) $cx['actif'] === 1 ? " checked" : "") . "></td>";
            // Room between the last-run text and the Test button
            $htmlcode .= "<td style='font-size:12px;padding-right:20px;'>" . $last_run . "</td>";
            // Test and delete side by side; the Test slot keeps its width
            // while the spinner replaces the button, so the X never moves
            $htmlcode .= "<td style='white-space:nowrap;'><div style='display:flex;align-items:center;justify-content:center;gap:12px;padding:0 8px;'>";
                $htmlcode .= "<span id='telem_test_" . $id . "' style='display:inline-flex;justify-content:center;align-items:center;width:64px;height:24px;flex:none;'>";
                $htmlcode .= "<input type='button' class='button' value='" . TEXT_TELEM_BTN_TEST . "'"
                           . " style='width:60px;padding:2px 4px;font-size:11px;vertical-align:middle;'"
                           . " onclick='test_telem(" . $id . "," . $safe_lib_js . ")'>";
                $htmlcode .= "</span>";
                $htmlcode .= "<span class='del' title='" . TEXT_US_FT_BTN_DELETE . "'"
                           . " style='flex:none;cursor:pointer;'"
                           . " onClick='confirmDeleteTelem(" . $id . "," . $safe_lib_js . ")'>X</span>";
            $htmlcode .= "</div></td>";
        $htmlcode .= "</tr>";
    }

    $htmlcode .= "<tr><td colspan='" . $nb_col . "' style='height:20px;border:0;'>&nbsp;</td></tr>";

$htmlcode .= "</table>";


echo json_encode(['htmlcode' => $htmlcode]);
?>
