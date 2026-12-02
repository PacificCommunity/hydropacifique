<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/station/form_station_partage.php
Purpose : "Share" tab of modif_station.php — read access to this station
          for other services (ad_station_partage).

A shared station is readable in HydroPacifique by every user of the
beneficiary service — time series, gaugings, rating curves, well logs,
statistics, exports — with two limits that never move:
  - never any write;
  - series whose type is RAW (data_type.raw_data = 1) are not served.

Who may save: config = 1 users of the OWNING service, and the super-admin.
Everyone else of the owning service sees the tab read-only. The endpoint
(process_station_partage_save.php) re-checks all of it.

Expects from the caller: $sql_link, $id_station, $id_service (owner),
$id_service_user, $admin, $config.
----------------------------------------
*/

$peut_partager = ((int) $admin === 1)
              || ((int) $config === 1 && (int) $id_service === (int) $id_service_user);

// Beneficiary candidates: business services other than the owner
$svc_array = [];
$svc_query = tep_db_query($sql_link,
    "SELECT id_service, name, description, visibilite
       FROM " . TABLE_SERVICE . "
      WHERE type_service = 1 AND id_service <> " . (int) $id_service . "
      ORDER BY name");
while ($svc = tep_db_fetch_array($svc_query))
{
    $svc_array[(int) $svc['id_service']] = [
        'name'        => html_entity_decode($svc['name']        ?? ''),
        'description' => html_entity_decode($svc['description'] ?? ''),
    ];
}

// Open requests, per requesting service — shown next to the box
$attente_array = [];
$attente_query = tep_db_query($sql_link,
    "SELECT d.id_service_dem, d.date_demande, d.motif, u.login
       FROM " . TABLE_STATION_DEMANDE . " d LEFT JOIN " . TABLE_USER . " u ON u.id = d.id_user_dem
      WHERE d.id_station = " . (int) $id_station . " AND d.statut = 0
      ORDER BY d.date_demande");
while ($a = tep_db_fetch_array($attente_query))
{
    $attente_array[(int) $a['id_service_dem']][] = $a;
}

// Current shares
$partage_array = [];
$partage_query = tep_db_query($sql_link,
    "SELECT p.id_service, p.actif, p.date_maj, u.login
       FROM " . TABLE_STATION_PARTAGE . " p
       LEFT JOIN " . TABLE_USER . " u ON u.id = p.id_user_maj
      WHERE p.id_station = " . (int) $id_station);
while ($p = tep_db_fetch_array($partage_query))
{
    $partage_array[(int) $p['id_service']] = [
        'actif'    => ((int) $p['actif'] === 1),
        'date_maj' => $p['date_maj'],
        'login'    => $p['login'],
    ];
}


// Same height as the Photos / Access tabs: the tab fills the window
echo "<div id='onglet_contenu' style='overflow-y:auto;height:calc(100vh - 200px);padding:0 20px;padding-top:10px;width:100%;box-sizing:border-box;'>\n";

    echo "<p style='margin:0 0 14px;font-size:13px;color:#555;font-style:italic;'>"
       . TEXT_STATION_SHARE_NOTE . "</p>";

    if (empty($svc_array))
    {
        echo "<p>" . TEXT_STATION_SHARE_NO_SERVICE . "</p>";
    }
    else
    {
        echo "<table id='table_tri' cellspacing='0' style='max-width:700px;'>";
            echo "<thead><tr class='header-row'>";
                echo "<th style='width:40px;'>&nbsp;</th>";
                echo "<th style='width:200px;'>" . TEXT_STATION_SHARE_COL_SERVICE . "</th>";
                echo "<th style='width:260px;'>" . TEXT_SV_COL_DESC . "</th>";
                echo "<th style='width:200px;'>" . TEXT_STATION_SHARE_COL_SINCE . "</th>";
            echo "</tr></thead><tbody>";

            $row = 0;
            foreach ($svc_array as $id_svc => $svc)
            {
                $actif = !empty($partage_array[$id_svc]['actif']);
                $since = $actif && !empty($partage_array[$id_svc]['date_maj'])
                       ? substr($partage_array[$id_svc]['date_maj'], 0, 10)
                         . (!empty($partage_array[$id_svc]['login']) ? " (" . htmlspecialchars($partage_array[$id_svc]['login'], ENT_QUOTES) . ")" : "")
                       : "&ndash;";

                echo "<tr class='" . (($row++ % 2 === 0) ? 'row1' : 'row2') . "'>";
                    echo "<td style='text-align:center;'>";
                        echo "<input type='checkbox' name='partage_" . $id_svc . "' id='partage_" . $id_svc . "'"
                           . ($actif ? " checked" : "")
                           . ($peut_partager ? "" : " disabled")
                           . " style='width:18px;height:18px;'>";
                    echo "</td>";
                    echo "<td><b>" . htmlspecialchars($svc['name'], ENT_QUOTES) . "</b>";
                    if (!empty($attente_array[$id_svc]))
                    {
                        foreach ($attente_array[$id_svc] as $a)
                        {
                            echo "<div style='margin-top:4px;padding:6px 8px;background:#fff7e6;border-left:3px solid #BA7517;font-size:11px;font-weight:normal;'>"
                               . sprintf(TEXT_STATION_SHARE_PENDING, htmlspecialchars($a['login'] ?? '', ENT_QUOTES), substr($a['date_demande'], 0, 10))
                               . "<br><i>" . htmlspecialchars(mb_strimwidth($a['motif'] ?? '', 0, 160, '…'), ENT_QUOTES) . "</i></div>";
                        }
                    }
                    echo "</td>";
                    echo "<td style='font-size:12px;'>" . htmlspecialchars($svc['description'], ENT_QUOTES) . "</td>";
                    echo "<td style='font-size:12px;color:#666;'>" . $since . "</td>";
                echo "</tr>";
            }

            echo "</tbody></table>";

        if ($peut_partager)
        {
            echo "<p style='margin-top:16px;'>";
                echo "<input type='button' class='button' id='button_partage' value='" . TEXT_STATION_SHARE_SAVE . "'"
                   . " onclick='saveStationPartage(" . (int) $id_station . ");'>";
                echo "<span id='partage_info' style='margin-left:16px;font-size:12px;'></span>";
            echo "</p>";
        }
        else
        {
            echo "<p style='margin-top:12px;font-size:12px;color:#888;'>" . TEXT_STATION_SHARE_READONLY . "</p>";
        }
    }

echo "</div>\n";
?>
<script>
    // Sends only the share boxes — not the whole station form — so the
    // station itself is never re-saved from this tab.
    function saveStationPartage(idStation)
    {
        var info = document.getElementById('partage_info');
        var fd   = new FormData();
        fd.append('id_station', idStation);

        document.querySelectorAll("input[id^='partage_']").forEach(function (cb) {
            if (cb.type === 'checkbox' && cb.checked) { fd.append(cb.name, '1'); }
        });

        info.style.color = '#666';
        info.textContent = '...';

        var xhr = new XMLHttpRequest();
        xhr.open('POST', 'include/structure/station/process_station_partage_save.php', true);
        xhr.onreadystatechange = function ()
        {
            if (xhr.readyState !== 4) { return; }
            try
            {
                var r = JSON.parse(xhr.responseText);
                info.style.color = r.erreur ? '#930000' : '#09886d';
                info.textContent = r.msg_info;
            }
            catch (e)
            {
                info.style.color = '#930000';
                info.textContent = 'Server error ' + xhr.status;
            }
        };
        xhr.send(fd);
    }
</script>
