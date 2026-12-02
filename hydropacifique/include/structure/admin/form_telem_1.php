<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
Telemetry systems table — included by gestion_telem.php.
Container div for the AJAX-rendered table, plus the JS used by the page:
  - affiche_telem()         fetch the table from process_tab_telem.php
  - test_telem(id, libelle) run a connection test on one saved row
  - confirmDeleteTelem(id, libelle) / delete_telem(id)
----------------------------------------
*/
// Small spinner for the Test button, light hint in the address field
echo "<style>
    .telem-spin { display:inline-block; width:14px; height:14px; vertical-align:middle;
                  border:2px solid #d0d0d0; border-top-color:#000; border-radius:50%;
                  animation:telem-spin .8s linear infinite; }
    @keyframes telem-spin { to { transform:rotate(360deg); } }
    #tab_datatelem input.telem_url::placeholder { color:#c4c4c4; font-style:italic; }
</style>";

echo "<div id='onglet_contenu'>\n";
    echo "<div id='boite1' class='first'>\n";
        echo "<p style='font-style:italic;color:#555;margin:0 0 12px 0;'>" . TEXT_TELEM_INTRO . "</p>";
        // Plain container, not .table-container: that class is a scrolling box
        // (fixed height, overflow) made for long lists. This table has a few
        // rows and fits the width by itself (percent columns), so it needs
        // no scroller — and none shows up.
        echo "<div id='tab_datatelem' style='width:100%;'>";
        echo "</div>\n";
    echo "<hr>\n";
    echo "</div>\n";
echo "<hr>\n";
echo "</div>\n";
?>
<script>

    var tabDataTelem = document.getElementById('tab_datatelem');

    // -----------------------------------------------
    // affiche_telem()
    function affiche_telem()
    {
        var xhr = new XMLHttpRequest();
        xhr.open("POST", "include/structure/admin/process_tab_telem.php", true);
        xhr.setRequestHeader("Content-Type", "application/json");

        xhr.onreadystatechange = function()
        {
            if (xhr.readyState === 4)
            {
                if (xhr.status === 200)
                {
                    var r = JSON.parse(xhr.responseText);
                    tabDataTelem.innerHTML = r['htmlcode'];
                }
                else
                {
                    infoTelem('<?php echo TEXT_TELEM_MSG_FORBIDDEN; ?>', true);
                }
            }
        };

        xhr.send();
    }

    affiche_telem();


    // -----------------------------------------------
    // test_telem(idTelem, libelle)
    // Opens a session on the remote system with the stored credentials.
    // Works on saved rows only: save first, then test.
    // The Test button of the row gives way to a small spinner while the
    // remote system answers — the rest of the page stays usable.
    function test_telem(idTelem, libelle)
    {
        var cell = document.getElementById('telem_test_' + idTelem);
        if (cell) { cell.innerHTML = "<span class='telem-spin'></span>"; }

        var xhr = new XMLHttpRequest();
        xhr.open("POST", "include/structure/admin/process_telem_test.php", true);
        xhr.setRequestHeader("Content-Type", "application/json");

        xhr.onreadystatechange = function()
        {
            if (xhr.readyState === 4)
            {
                if (xhr.status === 200)
                {
                    var r = JSON.parse(xhr.responseText);
                    infoTelem('<b>' + libelle + '</b> — ' + r['message'], !r['ok']);
                    affiche_telem();   // refreshes the "last run" column and puts the button back
                }
                else
                {
                    infoTelem('<?php echo TEXT_TELEM_MSG_FORBIDDEN; ?>', true);
                    affiche_telem();   // puts the Test button back
                }
            }
        };

        xhr.send(JSON.stringify({ idTelem: idTelem }));
    }


    // -----------------------------------------------
    // Deletion — plain confirm for now; the math-challenge popup of
    // form_service_1.php can be dropped in later if wanted.
    function confirmDeleteTelem(idTelem, libelle)
    {
        if (window.confirm('<?php echo TEXT_TELEM_DEL_CONFIRM; ?>' + '\n\n' + libelle))
        {
            delete_telem(idTelem);
        }
    }

    function delete_telem(idTelem)
    {
        var xhr = new XMLHttpRequest();
        xhr.open("POST", "include/structure/admin/process_deltelem.php", true);
        xhr.setRequestHeader("Content-Type", "application/json");

        xhr.onreadystatechange = function()
        {
            if (xhr.readyState === 4)
            {
                if (xhr.status === 200)
                {
                    var r = JSON.parse(xhr.responseText);
                    infoTelem(r['message_info'], !r['del_telem']);
                    affiche_telem();
                }
                else
                {
                    infoTelem('<?php echo TEXT_TELEM_MSG_FORBIDDEN; ?>', true);
                }
            }
        };

        xhr.send(JSON.stringify({ idTelem: idTelem }));
    }

</script>
