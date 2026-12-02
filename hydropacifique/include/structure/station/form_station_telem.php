<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/form_station_telem.php
Purpose : "Telemetry" tab of modif_station.php — links this station's
          time series to a telemetry system of the owning service
          (telem_abonnement).

Two levels, matching how a remote system is organised:
  1. once per station: the system, then the remote station (Neon: node),
     picked from the list the source offers (… button, filterable);
  2. once per time series: the sensor, in a drop-down filled with the
     sensors of that node. "— not collected —" leaves the series out.

The time series offered are the data types of the station type
(data_type.id_eq_type_data = station.station_type), whether or not the
station already holds data. The node is stored on every linked row
(ref_source_1), the sensor in ref_source_2.

The sensor list is fetched from the source only when needed (first
click on a drop-down, or after the node changes) — opening the station
form never calls the remote system.

Units: each row shows "source unit → series unit" and a coefficient
applied to the values before storage. When both units are known and
convertible (mm → m, l/s → m3/s…), the coefficient is proposed when the
sensor is chosen; it stays editable. Different units with no known
conversion are flagged, and Save asks for confirmation.

Test checks the choices against the source without writing anything;
Save writes the links; Collect now runs the collector on this station's
saved links (the same code as the scheduled task).

Who may save: level 2 on the station with gestion_data > 0 — the same
right as data entry. The endpoints re-check.

Expects from the caller: $sql_link, $id_station, $id_eq_type,
$gestion_data, $telem_systemes (built in modif_station.php).
----------------------------------------
*/

// Current links of this station, by data type
$abo_array = [];
$abo_query = tep_db_query($sql_link,
    "SELECT id_abonnement, id_connexion, id_typedata, ref_source_1, ref_source_2, coefficient,
            unite_source, date_derniere_valeur, dernier_statut
       FROM " . TABLE_TELEM_ABONNEMENT . "
      WHERE id_station = " . (int) $id_station);
while ($a = tep_db_fetch_array($abo_query))
{
    $abo_array[(int) $a['id_typedata']] = $a;
}

// System and node currently used (shared by every link of the station)
$id_connexion_courante = 0;
$noeud_courant         = '';
foreach ($abo_array as $a)
{
    $id_connexion_courante = (int) $a['id_connexion'];
    $noeud_courant         = (string) $a['ref_source_1'];
    break;
}

// Data types of this station type. The unit of a series is the unit of
// its axis (data_type.axe_data -> data_type_axe.unite); data_type.unite
// is no longer maintained.
$table_axe   = defined('TABLE_TYPE_DATA_AXE') ? TABLE_TYPE_DATA_AXE : 'data_type_axe';
$types_array = [];
$types_query = tep_db_query($sql_link,
    "SELECT t.id_data_type, t.init_type_data, t.nom_type_data, t.raw_data, a.unite
       FROM " . TABLE_TYPE_DATA . " t
       LEFT JOIN " . $table_axe . " a ON a.id = t.axe_data
      WHERE t.id_eq_type_data = " . (int) $id_eq_type . "
      ORDER BY t.init_type_data");
while ($t = tep_db_fetch_array($types_query))
{
    $types_array[(int) $t['id_data_type']] = [
        'init'  => html_entity_decode($t['init_type_data'] ?? ''),
        'nom'   => html_entity_decode($t['nom_type_data']  ?? ''),
        'unite' => html_entity_decode($t['unite']          ?? ''),
        'raw'   => ((int) $t['raw_data'] === 1),
    ];
}

$peut_modifier = ((int) $gestion_data > 0);
$ro            = $peut_modifier ? '' : ' disabled';

$couleur = ['ok' => '#09886d', 'vide' => '#e08a00', 'erreur' => '#930000'];
$libelle = ['ok' => TEXT_TELEM_STATUT_OK, 'vide' => TEXT_TELEM_STATUT_VIDE, 'erreur' => TEXT_TELEM_STATUT_ERREUR];

// Coefficient as typed by a human: 0.001, not 1.0E-3 nor 0.0010000000
$coef_aff = function ($c)
{
    $c = (float) $c;
    if ($c == 0.0) { return '1'; }
    return rtrim(rtrim(number_format($c, 10, '.', ''), '0'), '.');
};

$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };


// Small waiting spinner — the remote system can take a few seconds to answer
echo "<style>
    .telem-spin { display:inline-block; width:12px; height:12px; margin-right:6px; vertical-align:-2px;
                  border:2px solid #cfd8dc; border-top-color:#176B87; border-radius:50%;
                  animation:telem-spin .8s linear infinite; }
    @keyframes telem-spin { to { transform:rotate(360deg); } }
    .telem_btn[disabled] { opacity:.5; cursor:wait; }
    #telem_bloc thead th { position:sticky; top:0; z-index:1; background:#f7f7f7; }
</style>";

// Same height as the Photos / Access tabs: the tab fills the window.
// width:100% keeps the node grid and the table inside the tab box.
echo "<div id='onglet_contenu' class='telem_onglet' style='overflow-y:auto;height:calc(100vh - 200px);padding:0 20px;padding-top:10px;width:100%;box-sizing:border-box;'>\n";

    echo "<p style='margin:0 0 14px;font-size:13px;color:#555;font-style:italic;'>" . TEXT_TELEM_ST_NOTE . "</p>";

    // ---- Level 1: system + remote station ----
    echo "<div style='display:flex;flex-wrap:wrap;align-items:center;gap:10px 28px;margin:0 0 14px;'>";

        echo "<span style='display:flex;align-items:center;gap:10px;'>";
            echo "<label for='telem_systeme' style='font-weight:bold;'>" . TEXT_TELEM_ST_SYSTEM . "</label>";
            echo "<select id='telem_systeme' style='min-width:200px;'" . $ro . " onchange='telemSystemeChange();'>";
                echo "<option value='0'>" . TEXT_TELEM_ST_NONE . "</option>";
                foreach ($telem_systemes as $id_cx => $lib)
                {
                    echo "<option value='" . $id_cx . "'" . ($id_cx === $id_connexion_courante ? " selected" : "") . ">" . $h($lib) . "</option>";
                }
            echo "</select>";
        echo "</span>";

        echo "<span id='telem_noeud_bloc' style='display:" . ($id_connexion_courante > 0 ? "flex" : "none") . ";align-items:center;gap:10px;flex:1 1 380px;'>";
            echo "<label for='telem_noeud' style='font-weight:bold;white-space:nowrap;'>" . TEXT_TELEM_ST_NODE . "</label>";
            echo "<input type='text' id='telem_noeud' value=\"" . $h($noeud_courant) . "\" style='flex:1;min-width:200px;max-width:420px;'" . $ro
               . " placeholder='" . TEXT_TELEM_ST_NODE_PH . "' onchange='telemNoeudChange();'>";
            if ($peut_modifier)
            {
                echo "<input type='button' class='button telem_btn' value='…' title='" . TEXT_TELEM_ST_BROWSE . "'"
                   . " style='width:34px;padding:2px 0;' onclick='telemParcourir();'>";
            }
        echo "</span>";

    echo "</div>";

    // ---- Node browse panel ----
    echo "<div id='telem_panel' style='display:none;margin:0 0 14px;padding:10px 14px;border:1px solid #d9e2e8;border-radius:4px;background:#f8f9fa;font-size:12px;'>";
        echo "<div style='display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:8px;'>";
            echo "<b>" . TEXT_TELEM_ST_PANEL_NODES . "</b>";
            echo "<span><input type='text' id='telem_panel_filter' placeholder='" . TEXT_TELEM_ST_FILTER . "' style='width:200px;' oninput='telemPanelFiltre();'>"
               . " <a href='#' onclick=\"document.getElementById('telem_panel').style.display='none';telemAjusterHauteur();return false;\" style='margin-left:10px;color:#888;text-decoration:none;font-size:18px;'>&times;</a></span>";
        echo "</div>";
        echo "<div id='telem_panel_list' style='display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:4px 16px;max-height:240px;overflow:auto;'></div>";
    echo "</div>";

    // ---- Buttons — above the table, always in view ----
    if ($peut_modifier)
    {
        echo "<p id='telem_boutons' style='margin:0 0 12px;'>";
            echo "<input type='button' class='button telem_btn' value='" . TEXT_TELEM_ST_TEST . "' onclick='telemTester(" . (int) $id_station . ");'>";
            echo "<input type='button' class='button telem_btn' value='" . TEXT_TELEM_ST_SAVE . "' style='margin-left:10px;' onclick='telemEnregistrer(" . (int) $id_station . ");'>";
            echo "<input type='button' class='button telem_btn' value='" . TEXT_TELEM_ST_COLLECT . "' style='margin-left:10px;' title='" . TEXT_TELEM_ST_COLLECT_HINT . "' onclick='telemCollecter(" . (int) $id_station . ");'>";
            echo "<span id='telem_info' style='margin-left:16px;font-size:12px;'></span>";
        echo "</p>";
    }
    else
    {
        echo "<p id='telem_boutons' style='margin:0 0 12px;font-size:12px;color:#888;'>" . TEXT_TELEM_ST_READONLY . "</p>";
    }


    // ---- Level 2: one row per time series ----
    echo "<div id='telem_bloc' style='" . ($id_connexion_courante > 0 ? "" : "display:none;") . "'>";

    // The table scrolls inside the tab (header row kept on top); the
    // buttons underneath stay visible whatever the number of series
    echo "<div id='telem_table' class='table-container' style='min-height:160px;overflow-y:auto;'>";
    echo "<table id='table_tri' cellspacing='0' style='width:100%;table-layout:fixed;'>";
        echo "<colgroup><col style='width:25%;'><col style='width:27%;'><col style='width:15%;'><col style='width:12%;'><col style='width:21%;'></colgroup>";
        echo "<thead><tr class='header-row'>";
            echo "<th>" . TEXT_TELEM_ST_COL_SERIES . "</th>";
            echo "<th>" . TEXT_TELEM_ST_COL_REF2   . "</th>";
            echo "<th>" . TEXT_TELEM_ST_COL_COEF   . "</th>";
            echo "<th>" . TEXT_TELEM_ST_COL_LAST   . "</th>";
            echo "<th>" . TEXT_TELEM_ST_COL_RESULT . "</th>";
        echo "</tr></thead><tbody>";

        $row = 0;
        foreach ($types_array as $id_td => $t)
        {
            $abo     = $abo_array[$id_td] ?? null;
            $capteur = (string) ($abo['ref_source_2'] ?? '');

            $last = ($abo && $abo['date_derniere_valeur'] !== null)
                  ? date('d/m/Y H:i', strtotime($abo['date_derniere_valeur']))
                  : "<span style='color:#888;'>&ndash;</span>";

            if ($abo && $abo['dernier_statut'] !== null)
            {
                $etat = "<span style='color:" . $couleur[$abo['dernier_statut']] . ";font-weight:bold;'>&#9679;</span> " . $libelle[$abo['dernier_statut']];
            }
            elseif ($abo) { $etat = "<span style='color:#888;'>" . TEXT_TELEM_ST_LINKED . "</span>"; }
            else          { $etat = "<span style='color:#888;'>" . TEXT_TELEM_ST_NOT_LINKED . "</span>"; }

            $rc = ($row++ % 2 === 0) ? 'row1' : 'row2';
            echo "<tr class='" . $rc . "' onmouseover=\"this.className='" . $rc . "hover';\" onmouseout=\"this.className='" . $rc . "';\">";
                // Raw series: red tag, as in the time-series selection
                $tag_raw = $t['raw']
                    ? " <span style='display:inline-block;padding:0 5px;border-radius:3px;background:#a32d2d;color:#fff;font-size:10px;font-weight:bold;line-height:15px;vertical-align:1px;'>" . TEXT_TELEM_ST_RAW . "</span>"
                    : "";
                echo "<td><b>" . $h($t['init']) . "</b>" . $tag_raw . " <span style='color:#555;'>" . $h($t['nom'])
                   . ($t['unite'] !== '' ? " <span style='color:#888;'>(" . $h($t['unite']) . ")</span>" : "") . "</span></td>";

                // The drop-down only holds the current choice until the sensors
                // are loaded (first click, or node change).
                echo "<td><select id='telem_capteur_" . $id_td . "' class='telem_capteur' data-td='" . $id_td . "'"
                   . " data-uhp=\"" . $h($t['unite']) . "\" data-usrc=\"" . $h($abo['unite_source'] ?? '') . "\""
                   . " style='width:100%;box-sizing:border-box;'" . $ro
                   . " onmousedown='telemChargerCapteurs();' onfocus='telemChargerCapteurs();' onchange='telemCapteurChange(" . $id_td . ");'>";
                    echo "<option value=''>" . TEXT_TELEM_ST_SENSOR_NONE . "</option>";
                    if ($capteur !== '') { echo "<option value=\"" . $h($capteur) . "\" selected>" . $h($capteur) . "</option>"; }
                echo "</select></td>";

                // Coefficient + "source unit → series unit" (filled by telemUnites)
                echo "<td><input type='text' id='telem_coef_" . $id_td . "' value='" . $coef_aff($abo['coefficient'] ?? 1) . "'"
                   . " style='width:70px;text-align:right;'" . $ro . " oninput='telemUnites(" . $id_td . ", false);'>"
                   . "<div id='telem_unit_" . $id_td . "' style='font-size:11px;color:#888;margin-top:2px;'></div></td>";

                echo "<td id='telem_last_" . $id_td . "' style='font-size:12px;'>" . $last . "</td>";
                echo "<td id='telem_res_" . $id_td . "' style='font-size:12px;'>" . $etat . "</td>";
            echo "</tr>";
        }

    echo "</tbody></table>";
    echo "</div>"; // .table-container

    echo "</div>"; // #telem_bloc

echo "</div>\n";
?>
<script>
    var telemStation  = <?php echo (int) $id_station; ?>;
    var telemNoeuds   = [];                           // node list, for the browse panel
    var telemCapteurs = { noeud: null, liste: null, enCours: false };   // sensors of the loaded node

    function telemEl(id) { return document.getElementById(id); }
    function telemCx()   { return parseInt(telemEl('telem_systeme').value, 10) || 0; }
    function telemEsc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // -----------------------------------------------
    // Units: known units by family, with their factor to the family's
    // base unit. Only same-family conversions are proposed.
    var TELEM_UNITES = {
        'mm': ['L', 0.001], 'cm': ['L', 0.01], 'dm': ['L', 0.1], 'm': ['L', 1], 'km': ['L', 1000],
        'l/s': ['Q', 0.001], 'm3/s': ['Q', 1], 'm3/h': ['Q', 1 / 3600], 'l/min': ['Q', 1 / 60000],
        'mv': ['V', 0.001], 'v': ['V', 1],
        '°c': ['T', 1], 'degc': ['T', 1]
    };
    var telemUniteSrc = {};   // sensor name -> unit, from the source

    function telemNormUnite(u)
    {
        return (u || '').toLowerCase().replace(/\s+/g, '').replace('³', '3').replace('²', '2').replace('m³', 'm3');
    }

    // Coefficient that turns a value in `src` into a value in `dst`,
    // 1 when identical, null when unknown or not convertible.
    function telemConversion(src, dst)
    {
        var a = telemNormUnite(src), b = telemNormUnite(dst);
        if (a === '' || b === '') { return null; }
        if (a === b)              { return 1; }
        var ua = TELEM_UNITES[a], ub = TELEM_UNITES[b];
        if (!ua || !ub || ua[0] !== ub[0]) { return null; }
        return parseFloat((ua[1] / ub[1]).toPrecision(10));
    }

    // Refreshes the "src → hp" line of a row and flags units to check.
    // proposer = true: also writes the proposed coefficient.
    function telemUnites(id_td, proposer)
    {
        var sel  = telemEl('telem_capteur_' + id_td);
        var zone = telemEl('telem_unit_' + id_td);
        var coef = telemEl('telem_coef_' + id_td);
        if (!sel || !zone) { return; }

        sel.dataset.check = '';
        if (sel.value === '') { zone.innerHTML = ''; coef.style.borderColor = ''; return; }

        var src = telemUniteSrc[sel.value] !== undefined ? telemUniteSrc[sel.value] : (sel.dataset.usrc || '');
        var hp  = sel.dataset.uhp || '';
        var k   = telemConversion(src, hp);

        if (proposer && k !== null) { coef.value = String(k); }

        var fleche = telemEsc(src || '?') + ' &rarr; ' + telemEsc(hp || '?');
        var saisi  = parseFloat(String(coef.value).replace(',', '.'));

        // Known conversion but a different coefficient (saved before the
        // units were set, or typed by hand): flag it, one click to apply.
        if (k !== null && !(Math.abs(saisi - k) <= Math.abs(k) * 1e-9))
        {
            sel.dataset.check = '1';
            zone.innerHTML = fleche + " <span style='color:#e08a00;font-weight:bold;'><?php echo TEXT_TELEM_ST_COEF_EXPECTED; ?> " + k + "</span>"
                           + " <a href='#' onclick='telemAppliquerCoef(" + id_td + ", " + k + ");return false;'><?php echo TEXT_TELEM_ST_COEF_APPLY; ?></a>";
            coef.style.borderColor = '#e08a00';
        }
        else if (k === null && src !== '' && hp !== '' && telemNormUnite(src) !== telemNormUnite(hp))
        {
            sel.dataset.check = '1';
            zone.innerHTML = fleche + " <span style='color:#e08a00;font-weight:bold;'><?php echo TEXT_TELEM_ST_UNITS_CHECK; ?></span>";
            coef.style.borderColor = '#e08a00';
        }
        else
        {
            zone.innerHTML = fleche;
            coef.style.borderColor = '';
        }
    }

    function telemAppliquerCoef(id_td, k)
    {
        telemEl('telem_coef_' + id_td).value = String(k);
        telemUnites(id_td, false);
    }

    function telemCapteurChange(id_td)
    {
        telemEl('telem_capteur_' + id_td).dataset.usrc = '';   // the stored unit belonged to the previous sensor
        telemUnites(id_td, true);
    }

    function telemInfo(msg, erreur)
    {
        var info = telemEl('telem_info');
        if (!info) { return; }
        info.style.color = erreur ? '#930000' : '#09886d';
        info.innerHTML   = msg;
    }

    var TELEM_SPIN = "<span class='telem-spin'></span>";

    // Waiting message with spinner in the info zone
    function telemAttente(msg)
    {
        var info = telemEl('telem_info');
        if (!info) { return; }
        info.style.color = '#555';
        info.innerHTML   = TELEM_SPIN + msg;
    }

    // Buttons off while a request runs — no double click on a slow source
    function telemOccupe(on)
    {
        document.querySelectorAll('.telem_btn').forEach(function (b) { b.disabled = on; });
        document.querySelectorAll('select.telem_capteur').forEach(function (sel) { sel.style.cursor = on ? 'wait' : ''; });
    }

    function telemPost(url, payload, done)
    {
        telemOccupe(true);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', url, true);
        xhr.setRequestHeader('Content-Type', 'application/json');
        xhr.onreadystatechange = function ()
        {
            if (xhr.readyState !== 4) { return; }
            telemOccupe(false);
            try { done(JSON.parse(xhr.responseText)); }
            catch (e) { done({ erreur: true, msg_info: 'Server error ' + xhr.status }); }
        };
        xhr.send(JSON.stringify(payload));
    }

    function telemSystemeChange()
    {
        var on = telemCx() > 0;
        telemEl('telem_noeud_bloc').style.display = on ? 'flex' : 'none';
        telemEl('telem_bloc').style.display       = on ? '' : 'none';
        telemEl('telem_panel').style.display      = 'none';
        telemNoeuds   = [];
        telemCapteurs = { noeud: null, liste: null, enCours: false };
    }

    // -----------------------------------------------
    // Level 1 — browse the remote stations (nodes)
    function telemParcourir()
    {
        if (telemCx() < 1) { return; }
        var list = telemEl('telem_panel_list');
        telemEl('telem_panel').style.display = '';
        telemEl('telem_panel_filter').value  = '';
        telemEl('telem_panel_filter').focus();

        if (telemNoeuds.length) { telemPanelFiltre(); return; }

        list.innerHTML = "<span style='color:#555;'>" + TELEM_SPIN + "<?php echo TEXT_TELEM_ST_WAIT; ?></span>";
        telemPost('include/structure/station/process_telem_lister.php',
            { id_station: telemStation, id_connexion: telemCx(), ref_1: '' },
            function (r)
            {
                if (r.erreur) { list.innerHTML = "<span style='color:#930000;'>" + r.msg_info + "</span>"; return; }
                telemNoeuds = r.liste;
                telemPanelFiltre();
            });
    }

    function telemPanelFiltre()
    {
        var f = telemEl('telem_panel_filter').value.toLowerCase();
        var html = '';
        telemNoeuds.forEach(function (it, k) {
            if (f !== '' && it.ref.toLowerCase().indexOf(f) < 0) { return; }
            html += "<a href='#' onclick='telemChoisirNoeud(" + k + ");return false;' style='text-decoration:none;'>" + telemEsc(it.ref) + "</a>";
        });
        telemEl('telem_panel_list').innerHTML = html || "<span style='color:#888;'><?php echo TEXT_TELEM_ST_PANEL_EMPTY; ?></span>";
    }

    function telemChoisirNoeud(k)
    {
        telemEl('telem_noeud').value = telemNoeuds[k].ref;
        telemEl('telem_panel').style.display = 'none';
        telemNoeudChange();
    }

    // A new node: its sensors are loaded straight away
    function telemNoeudChange()
    {
        telemCapteurs = { noeud: null, liste: null, enCours: false };
        telemChargerCapteurs();
    }

    // -----------------------------------------------
    // Level 2 — sensors of the node, loaded once and shared by every row
    function telemChargerCapteurs()
    {
        var noeud = telemEl('telem_noeud').value.trim();
        if (telemCx() < 1 || noeud === '') { return; }
        if (telemCapteurs.enCours || telemCapteurs.noeud === noeud) { return; }

        telemCapteurs.enCours = true;
        telemAttente('<?php echo TEXT_TELEM_ST_SENSORS_LOADING; ?>');

        telemPost('include/structure/station/process_telem_lister.php',
            { id_station: telemStation, id_connexion: telemCx(), ref_1: noeud },
            function (r)
            {
                telemCapteurs.enCours = false;
                if (r.erreur) { telemInfo(r.msg_info, true); return; }
                telemCapteurs.noeud = noeud;
                telemCapteurs.liste = r.liste;
                r.liste.forEach(function (it) { telemUniteSrc[it.ref] = it.unite || ''; });
                telemRemplirSelects();
                telemInfo('', false);
            });
    }

    // Rebuilds every drop-down, keeping each row's current choice. A choice
    // the node no longer offers stays visible, flagged as not found.
    function telemRemplirSelects()
    {
        document.querySelectorAll('select.telem_capteur').forEach(function (sel) {
            var courant = sel.value;
            var html    = "<option value=''><?php echo TEXT_TELEM_ST_SENSOR_NONE; ?></option>";
            var trouve  = false;

            telemCapteurs.liste.forEach(function (it) {
                var s = (it.ref === courant);
                if (s) { trouve = true; }
                html += "<option value=\"" + telemEsc(it.ref) + "\"" + (s ? " selected" : "") + ">"
                      + telemEsc(it.ref) + (it.info ? " — " + telemEsc(it.info) : "") + "</option>";
            });
            if (courant !== '' && !trouve)
            {
                html += "<option value=\"" + telemEsc(courant) + "\" selected>" + telemEsc(courant)
                      + " — <?php echo TEXT_TELEM_REF_ERR_SENSOR; ?></option>";
            }
            sel.innerHTML = html;
            telemUnites(parseInt(sel.dataset.td, 10), false);
        });
    }

    // -----------------------------------------------
    // Lines sent to the server: the node on every row that has a sensor
    function telemLignes()
    {
        var noeud  = telemEl('telem_noeud').value.trim();
        var lignes = [];
        document.querySelectorAll('select.telem_capteur').forEach(function (sel) {
            var capteur = sel.value;
            var td      = parseInt(sel.dataset.td, 10);
            lignes.push({ id_typedata: td,
                          ref_1: capteur !== '' ? noeud : '', ref_2: capteur,
                          coef: telemEl('telem_coef_' + td).value.trim() });
        });
        return lignes;
    }

    function telemControle()
    {
        if (telemCx() < 1) { return true; }   // "none": Save removes every link
        var auMoinsUn = Array.prototype.some.call(document.querySelectorAll('select.telem_capteur'),
                                                  function (s) { return s.value !== ''; });
        if (auMoinsUn && telemEl('telem_noeud').value.trim() === '')
        {
            telemInfo('<?php echo TEXT_TELEM_ST_MSG_NO_NODE; ?>', true);
            return false;
        }
        return true;
    }

    function telemTester(idStation)
    {
        if (telemCx() < 1) { telemInfo('<?php echo TEXT_TELEM_ST_MSG_NO_SYSTEM; ?>', true); return; }
        if (!telemControle()) { return; }

        // Nothing linked: say so rather than "every reference is recognised"
        var aucun = !Array.prototype.some.call(document.querySelectorAll('select.telem_capteur'),
                                               function (s) { return s.value !== ''; });
        if (aucun) { telemInfo('<?php echo TEXT_TELEM_ST_MSG_NOTHING; ?>', true); return; }

        telemAttente('<?php echo TEXT_TELEM_ST_WAIT; ?>');
        document.querySelectorAll('select.telem_capteur').forEach(function (sel) {
            if (sel.value !== '') { telemEl('telem_res_' + sel.dataset.td).innerHTML = TELEM_SPIN; }
        });
        telemPost('include/structure/station/process_telem_tester.php',
            { id_station: idStation, id_connexion: telemCx(), lignes: telemLignes() },
            function (r)
            {
                if (r.erreur) { telemInfo(r.msg_info, true); return; }
                var nb_ko = 0;
                r.resultats.forEach(function (res) {
                    var cell = telemEl('telem_res_' + res.id_typedata);
                    if (!cell) { return; }
                    if (res.vide) { cell.innerHTML = "<span style='color:#888;'><?php echo TEXT_TELEM_ST_NOT_LINKED; ?></span>"; return; }
                    if (!res.ok)  { nb_ko++; }
                    var sel = telemEl('telem_capteur_' + res.id_typedata);
                    if (res.ok && sel) { telemUniteSrc[sel.value] = res.unite || ''; telemUnites(res.id_typedata, false); }
                    cell.innerHTML = "<span style='color:" + (res.ok ? '#09886d' : '#930000') + ";font-weight:bold;'>&#9679;</span> " + res.message;
                });
                telemInfo(nb_ko === 0 ? '<?php echo TEXT_TELEM_ST_MSG_TEST_OK; ?>' : '<?php echo TEXT_TELEM_ST_MSG_TEST_KO; ?>', nb_ko > 0);
            });
    }

    function telemEnregistrer(idStation)
    {
        if (!telemControle()) { return; }

        var a_verifier = Array.prototype.filter.call(document.querySelectorAll('select.telem_capteur'),
                                                     function (s) { return s.value !== '' && s.dataset.check === '1'; });
        if (a_verifier.length > 0 && !window.confirm('<?php echo TEXT_TELEM_ST_UNITS_CONFIRM; ?>')) { return; }

        telemAttente('<?php echo TEXT_TELEM_ST_SAVING; ?>');
        telemPost('include/structure/station/process_station_telem_save.php',
            { id_station: idStation, id_connexion: telemCx(), lignes: telemLignes() },
            function (r) { telemInfo(r.msg_info, r.erreur); });
    }

    // -----------------------------------------------
    // Collect now: the collector, on this station's SAVED links only
    var TELEM_COULEUR = { ok: '#09886d', vide: '#e08a00', erreur: '#930000' };
    var TELEM_LIBELLE = { ok: '<?php echo TEXT_TELEM_STATUT_OK; ?>', vide: '<?php echo TEXT_TELEM_STATUT_VIDE; ?>', erreur: '<?php echo TEXT_TELEM_STATUT_ERREUR; ?>' };

    function telemCollecter(idStation)
    {
        telemAttente('<?php echo TEXT_TELEM_ST_COLLECTING; ?>');
        telemPost('include/structure/station/process_telem_collecter.php',
            { id_station: idStation },
            function (r)
            {
                telemInfo(r.msg_info, r.erreur);
                (r.resultats || []).forEach(function (res) {
                    var cell = telemEl('telem_res_' + res.id_typedata);
                    var last = telemEl('telem_last_' + res.id_typedata);
                    if (cell)
                    {
                        cell.innerHTML = "<span style='color:" + TELEM_COULEUR[res.statut] + ";font-weight:bold;'>&#9679;</span> "
                                       + TELEM_LIBELLE[res.statut] + "<br><span style='color:#666;'>" + telemEsc(res.message) + "</span>";
                    }
                    if (last && res.derniere) { last.textContent = res.derniere; }
                });
            });
    }

    // Unit lines of the saved rows, on display
    document.querySelectorAll('select.telem_capteur').forEach(function (sel) {
        telemUnites(parseInt(sel.dataset.td, 10), false);
    });

    // -----------------------------------------------
    // Height of the table: it takes what is left of the window below its
    // top edge (the buttons are above it), and scrolls inside. Recomputed when the
    // tab is shown, the window resized, or the node panel opened / closed.
    function telemAjusterHauteur()
    {
        var zone = telemEl('telem_table');
        var bout = telemEl('telem_boutons');
        if (!zone || zone.offsetParent === null) { return; }          // tab hidden

        // Bottom limit: the bordered box of the tab (fixed height, drawn by
        // the page), found by walking up to the first ancestor with a bottom
        // border; the window when there is none.
        var bas   = window.innerHeight - 40;
        for (var el = zone.parentElement; el && el !== document.body; el = el.parentElement)
        {
            if (parseFloat(getComputedStyle(el).borderBottomWidth) > 0)
            {
                var b = el.getBoundingClientRect().bottom - 16;       // inner margin
                if (b > 0 && b < bas) { bas = b; }
                break;
            }
        }
        var haut  = zone.getBoundingClientRect().top;
        var place = bas - haut;                                     // buttons are above the table
        zone.style.maxHeight = Math.max(160, Math.floor(place)) + 'px';
    }

    window.addEventListener('resize', telemAjusterHauteur);
    if (window.ResizeObserver)
    {
        // fires when the tab becomes visible and when the node panel opens
        var telemObs = new ResizeObserver(function () { telemAjusterHauteur(); });
        telemObs.observe(document.querySelector('.telem_onglet'));
        telemObs.observe(telemEl('telem_panel'));
    }
    telemAjusterHauteur();
</script>
