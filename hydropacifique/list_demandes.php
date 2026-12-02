<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : list_demandes.php
Purpose : Data-access requests (ad_station_demande) — Configuration section.

Two tabs:
  - Received : requests targeting the stations of my service
               (every service for the super-admin, with an owner column)
  - Sent     : requests made by my service
A pending received request can be GRANTED (share written, request closed,
requester mailed — same path as the Share tab of the station sheet) or
REFUSED with an optional comment mailed to the requester.

Access: config = 1 (TABLE_AUTORISATION). Granting / refusing is re-checked
server side in process_demande_traite.php.
----------------------------------------
*/

require('include/application_top.php');

$est_super = ((int) $admin === 1);
$statut    = isset($_GET['statut']) ? (int) $_GET['statut'] : -1;   // -1 = pending only (default) · 0/1/2 · 9 = all

$where_statut = ($statut === 9) ? "" : (" AND d.statut = " . ($statut < 0 ? 0 : $statut));

$libelles_statut = [0 => TEXT_DEM_ST_PENDING, 1 => TEXT_DEM_ST_GRANTED, 2 => TEXT_DEM_ST_REFUSED];
$couleurs_statut = [0 => '#BA7517', 1 => '#09886d', 2 => '#930000'];

function charge_demandes($sql_link, $where)
{
    $out = [];
    $q = tep_db_query($sql_link,
        "SELECT d.*, s.code_station, s.nom_station,
                sp.name AS service_prop, sd.name AS service_dem,
                u.login AS login_dem, u.nom AS nom_dem, u.prenom AS prenom_dem, u.email AS email_dem,
                ut.login AS login_trait
           FROM " . TABLE_STATION_DEMANDE . " d
           JOIN " . TABLE_STATION . " s  ON s.id_station  = d.id_station
           LEFT JOIN " . TABLE_SERVICE . " sp ON sp.id_service = d.id_service_prop
           LEFT JOIN " . TABLE_SERVICE . " sd ON sd.id_service = d.id_service_dem
           LEFT JOIN " . TABLE_USER . " u  ON u.id  = d.id_user_dem
           LEFT JOIN " . TABLE_USER . " ut ON ut.id = d.id_user_trait
          WHERE 1=1 " . $where . "
          ORDER BY d.statut ASC, d.date_demande DESC");
    while ($r = tep_db_fetch_array($q)) { $out[] = $r; }
    return $out;
}

$recues   = charge_demandes($sql_link, ($est_super ? "" : " AND d.id_service_prop = " . (int) $id_service_user) . $where_statut);

// Active shares granted BY my service (every service for the super-admin)
$partages = [];
$pq = tep_db_query($sql_link,
    "SELECT p.id_station, p.id_service, p.date_maj, s.code_station, s.nom_station, s.id_service AS id_service_prop,
            sp.name AS service_prop, sb.name AS service_benef, u.login AS login_maj
       FROM " . TABLE_STATION_PARTAGE . " p
       JOIN " . TABLE_STATION . " s  ON s.id_station  = p.id_station
       LEFT JOIN " . TABLE_SERVICE . " sp ON sp.id_service = s.id_service
       LEFT JOIN " . TABLE_SERVICE . " sb ON sb.id_service = p.id_service
       LEFT JOIN " . TABLE_USER . " u ON u.id = p.id_user_maj
      WHERE p.actif = 1" . ($est_super ? "" : " AND s.id_service = " . (int) $id_service_user) . "
      ORDER BY s.code_station, sb.name");
while ($r = tep_db_fetch_array($pq)) { $partages[] = $r; }
$envoyees = $est_super ? [] : charge_demandes($sql_link, " AND d.id_service_dem = " . (int) $id_service_user . $where_statut);


// -----------------------------------------------
// HTML

require(DIR_WS_STRUCTURE . 'header_web.php');
echo "<body>";
    echo "<div id='contenu_info' style='display:none;'></div>";
    require(DIR_WS_STRUCTURE . 'block_wait.php');
    require(DIR_WS_STRUCTURE . 'header.php');
    include(DIR_WS_BOX       . 'nav_accueil.php');

    echo "<div id='contour_general'>";
        echo "<div id='contenu_centre'>";
            echo "<div id='contenu_box2'>";

                echo "<h1>";
                    echo "<p style='float:left;margin-right:25px;'><span>" . TEXT_DEM_PAGE_TITLE . "</span></p>";
                    echo button_return('gestion.php');
                echo "</h1>";

                // Status filter — segmented control, with the count of each status
                $nb_par_statut = [0 => 0, 1 => 0, 2 => 0];
                $cq = tep_db_query($sql_link,
                    "SELECT statut, COUNT(*) AS n FROM " . TABLE_STATION_DEMANDE . " d WHERE 1=1 "
                    . ($est_super ? "" : " AND d.id_service_prop = " . (int) $id_service_user) . " GROUP BY statut");
                while ($c = tep_db_fetch_array($cq)) { $nb_par_statut[(int) $c['statut']] = (int) $c['n']; }
                $nb_total = array_sum($nb_par_statut);

                echo "<style>
                    .dem-seg        { display:inline-flex; border:1px solid #cfd8dd; border-radius:6px; overflow:hidden; margin:0 0 12px; }
                    .dem-seg a      { padding:5px 14px; font-size:12px; color:#333; text-decoration:none; border-right:1px solid #cfd8dd; background:#fff; }
                    .dem-seg a:last-child { border-right:0; }
                    .dem-seg a:hover { background:#f2f7f9; }
                    .dem-seg a.on   { background:#176B87; color:#fff; font-weight:bold; }
                    .dem-seg .n     { margin-left:6px; padding:0 6px; border-radius:8px; font-size:11px; background:#eef2f5; color:#444; }
                    .dem-seg a.on .n { background:rgba(255,255,255,.25); color:#fff; }
                    .dem-seg a.hot .n { background:#c0392b; color:#fff; }
                </style>";
                echo "<div class='dem-seg'>";
                foreach ([-1 => [TEXT_DEM_ST_PENDING, $nb_par_statut[0]], 1 => [TEXT_DEM_ST_GRANTED, $nb_par_statut[1]], 2 => [TEXT_DEM_ST_REFUSED, $nb_par_statut[2]], 9 => [TEXT_DEM_ST_ALL, $nb_total]] as $v => $lv)
                {
                    $cls = ($statut === $v ? 'on' : '') . (($v === -1 && $lv[1] > 0) ? ' hot' : '');
                    echo "<a class='" . trim($cls) . "' href='list_demandes.php?statut=" . $v . "'>" . $lv[0] . "<span class='n'>" . $lv[1] . "</span></a>";
                }
                echo "</div>";

                echo "<div id='onglet'>";
                    echo "<ul id='menu_onglet'>";
                        $nb_onglets = $est_super ? 2 : 3;
                        echo "<li onclick=\"ChangeOnglet_2(1, " . $nb_onglets . ", 'onglet-', 'contenu-');\" id='onglet-1' class='actif'>" . TEXT_DEM_TAB_RECEIVED . " (" . count($recues) . ")</li>\n";
                        if (!$est_super)
                        {
                            echo "<li onclick=\"ChangeOnglet_2(2, 3, 'onglet-', 'contenu-');\" id='onglet-2'>" . TEXT_DEM_TAB_SENT . " (" . count($envoyees) . ")</li>\n";
                        }
                        $onglet_partage = $est_super ? 2 : 3;
                        echo "<li onclick=\"ChangeOnglet_2(" . $onglet_partage . ", " . $nb_onglets . ", 'onglet-', 'contenu-');\" id='onglet-" . $onglet_partage . "'>" . TEXT_DEM_TAB_SHARES . " (" . count($partages) . ")</li>\n";
                    echo "</ul>";

                    // ---- tab 1 : received ----
                    echo "<div id='contenu-1' class='contenu' style='padding:20px;'>";
                        affiche_tableau($recues, true, $est_super, $libelles_statut, $couleurs_statut);
                    echo "</div>";

                    // ---- tab 2 : sent ----
                    if (!$est_super)
                    {
                        echo "<div id='contenu-2' class='contenu' style='display:none;padding:20px;'>";
                            affiche_tableau($envoyees, false, false, $libelles_statut, $couleurs_statut);
                        echo "</div>";
                    }

                    // ---- tab : active shares, with a revoke button ----
                    echo "<div id='contenu-" . $onglet_partage . "' class='contenu' style='display:none;padding:20px;'>";
                        echo "<p style='margin:0 0 12px;font-size:12px;color:#555;font-style:italic;'>" . TEXT_DEM_SHARES_NOTE . "</p>";
                        if (empty($partages))
                        {
                            echo "<p style='color:#666;font-style:italic;'>" . TEXT_DEM_SHARES_NONE . "</p>";
                        }
                        else
                        {
                            echo "<div style='max-width:95%;max-height:65vh;overflow-y:auto;'>";
                            echo "<table id='table_tri' cellspacing='0'>";
                                echo "<thead><tr class='header-row'>";
                                    echo "<th style='width:260px;'>" . TEXT_DEM_COL_STATION . "</th>";
                                    if ($est_super) { echo "<th style='width:150px;'>" . TEXT_DEM_COL_OWNER . "</th>"; }
                                    echo "<th style='width:170px;'>" . TEXT_DEM_SHARES_COL_BENEF . "</th>";
                                    echo "<th style='width:170px;'>" . TEXT_STATION_SHARE_COL_SINCE . "</th>";
                                    echo "<th style='width:110px;text-align:center;'>&nbsp;</th>";
                                echo "</tr></thead><tbody>";
                                $row = 0;
                                foreach ($partages as $p)
                                {
                                    echo "<tr class='" . ((($row++ % 2) === 0) ? 'row1' : 'row2') . "'>";
                                        echo "<td><a href='modif_station.php?ref=" . (int) $p['id_station'] . "' target='_blank'>"
                                           . htmlspecialchars($p['code_station'] . ' - ' . $p['nom_station'], ENT_QUOTES) . "</a></td>";
                                        if ($est_super) { echo "<td>" . htmlspecialchars($p['service_prop'] ?? '', ENT_QUOTES) . "</td>"; }
                                        echo "<td><b>" . htmlspecialchars($p['service_benef'] ?? '', ENT_QUOTES) . "</b></td>";
                                        echo "<td style='font-size:12px;color:#666;'>" . substr((string) $p['date_maj'], 0, 10)
                                           . (!empty($p['login_maj']) ? " (" . htmlspecialchars($p['login_maj'], ENT_QUOTES) . ")" : "") . "</td>";
                                        echo "<td style='text-align:center;'>"
                                           . "<input type='button' class='button_close' style='width:90px;' value='" . TEXT_DEM_BTN_REVOKE . "'"
                                           . " onclick='revoquerPartage(" . (int) $p['id_station'] . ", " . (int) $p['id_service'] . ", \"" . addslashes($p['code_station'] . ' → ' . ($p['service_benef'] ?? '')) . "\");'>"
                                           . "</td>";
                                    echo "</tr>";
                                }
                                echo "</tbody></table>";
                            echo "</div>";
                        }
                    echo "</div>";
                echo "</div>";

            echo "</div>";
        echo "</div>";
    echo "</div>";

require('include/application_bottom.php');
echo "</body>";
echo "</html>";


function affiche_tableau(array $liste, $recues, $col_prop, array $libelles, array $couleurs)
{
    if (empty($liste))
    {
        echo "<p style='color:#666;font-style:italic;'>" . TEXT_DEM_NONE . "</p>";
        return;
    }

    echo "<div style='max-width:95%;max-height:65vh;overflow-y:auto;'>";
    echo "<table id='table_tri' cellspacing='0'>";
        echo "<thead><tr class='header-row'>";
            echo "<th style='width:90px;'>"  . TEXT_DEM_COL_DATE    . "</th>";
            echo "<th style='width:220px;'>" . TEXT_DEM_COL_STATION . "</th>";
            if ($col_prop) { echo "<th style='width:130px;'>" . TEXT_DEM_COL_OWNER . "</th>"; }
            echo "<th style='width:200px;'>" . ($recues ? TEXT_DEM_COL_REQUESTER : TEXT_DEM_COL_REQUESTER_USER) . "</th>";
            echo "<th style='width:280px;'>" . TEXT_DEM_COL_MOTIF   . "</th>";
            echo "<th style='width:170px;'>" . TEXT_DEM_COL_STATUS  . "</th>";
            if ($recues) { echo "<th style='width:170px;text-align:center;'>&nbsp;</th>"; }
        echo "</tr></thead><tbody>";

        $row = 0;
        foreach ($liste as $d)
        {
            $cls = (($row++ % 2) === 0) ? 'row1' : 'row2';
            $st  = (int) $d['statut'];

            echo "<tr class='" . $cls . "' id='dem_" . (int) $d['id_demande'] . "'>";
                echo "<td>" . substr($d['date_demande'], 0, 10) . "</td>";
                echo "<td><a href='modif_station.php?ref=" . (int) $d['id_station'] . "' target='_blank'>"
                   . htmlspecialchars($d['code_station'] . ' - ' . $d['nom_station'], ENT_QUOTES) . "</a></td>";
                if ($col_prop) { echo "<td>" . htmlspecialchars($d['service_prop'] ?? '', ENT_QUOTES) . "</td>"; }
                echo "<td>";
                    if ($recues) { echo "<b>" . htmlspecialchars($d['service_dem'] ?? '', ENT_QUOTES) . "</b><br>"; }
                    echo "<span style='font-size:12px;'>" . htmlspecialchars(trim(($d['prenom_dem'] ?? '') . ' ' . ($d['nom_dem'] ?? '')), ENT_QUOTES)
                       . " — <a href='mailto:" . htmlspecialchars($d['email_dem'] ?? '', ENT_QUOTES) . "'>" . htmlspecialchars($d['email_dem'] ?? '', ENT_QUOTES) . "</a></span>";
                echo "</td>";
                echo "<td style='font-size:12px;'>" . nl2br(htmlspecialchars($d['motif'] ?? '', ENT_QUOTES)) . "</td>";
                echo "<td style='font-size:12px;'>";
                    echo "<span style='font-weight:bold;color:" . $couleurs[$st] . ";'>" . $libelles[$st] . "</span>";
                    if ($st > 0)
                    {
                        echo "<br><span style='color:#666;'>" . substr((string) $d['date_trait'], 0, 10)
                           . (!empty($d['login_trait']) ? " (" . htmlspecialchars($d['login_trait'], ENT_QUOTES) . ")" : "") . "</span>";
                        if (!empty($d['commentaire'])) { echo "<br><i>" . nl2br(htmlspecialchars($d['commentaire'], ENT_QUOTES)) . "</i>"; }
                    }
                echo "</td>";
                if ($recues)
                {
                    echo "<td style='text-align:center;'>";
                    if ($st === 0)
                    {
                        echo "<input type='button' class='button' style='width:75px;' value='" . TEXT_DEM_BTN_GRANT . "' onclick='traiterDemande(" . (int) $d['id_demande'] . ", \"accorder\");'>";
                        echo "<input type='button' class='button_close' style='width:75px;margin-left:6px;' value='" . TEXT_DEM_BTN_REFUSE . "' onclick='traiterDemande(" . (int) $d['id_demande'] . ", \"refuser\");'>";
                    }
                    else { echo "&ndash;"; }
                    echo "</td>";
                }
            echo "</tr>";
        }
        echo "</tbody></table>";
    echo "</div>";
}
?>

<script>
    var boxWait     = document.getElementById('box_wait');
    var contenuInfo = document.getElementById('contenu_info');

    function revoquerPartage(idStation, idService, libelle)
    {
        if (!confirm('<?php echo addslashes(TEXT_DEM_CONFIRM_REVOKE); ?> ' + libelle + ' ?')) { return; }

        boxWait.style.display = 'block';
        var fd = new FormData();
        fd.append('action', 'revoquer');
        fd.append('id_station', idStation);
        fd.append('id_service', idService);

        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'include/structure/station/process_demande_traite.php', true);
        xhr.onreadystatechange = function ()
        {
            if (xhr.readyState !== 4) { return; }
            boxWait.style.display = 'none';
            var r = null;
            try { r = JSON.parse(xhr.responseText); } catch (e) { r = null; }
            contenuInfo.innerHTML     = r ? r.msg_info : ('Server error ' + xhr.status);
            contenuInfo.style.border  = (r && !r.erreur) ? '2px solid #09886d' : '2px solid #930000';
            contenuInfo.style.display = 'block';
            if (r && !r.erreur) { setTimeout(function () { window.location.reload(); }, 900); }
        };
        xhr.send(fd);
    }

    function traiterDemande(idDemande, action)
    {
        var commentaire = '';
        if (action === 'refuser')
        {
            commentaire = prompt('<?php echo addslashes(TEXT_DEM_PROMPT_REFUSE); ?>', '');
            if (commentaire === null) { return; }          // cancelled
        }

        boxWait.style.display = 'block';

        var fd = new FormData();
        fd.append('id_demande', idDemande);
        fd.append('action', action);
        fd.append('commentaire', commentaire);

        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'include/structure/station/process_demande_traite.php', true);
        xhr.onreadystatechange = function ()
        {
            if (xhr.readyState !== 4) { return; }
            boxWait.style.display = 'none';
            try
            {
                var r = JSON.parse(xhr.responseText);
                contenuInfo.innerHTML     = r.msg_info;
                contenuInfo.style.border  = r.erreur ? '2px solid #930000' : '2px solid #09886d';
                contenuInfo.style.display = 'block';
                if (!r.erreur) { setTimeout(function () { window.location.reload(); }, 900); }
            }
            catch (e)
            {
                contenuInfo.innerHTML     = 'Server error ' + xhr.status;
                contenuInfo.style.border  = '2px solid #930000';
                contenuInfo.style.display = 'block';
            }
        };
        xhr.send(fd);
    }
</script>
