<?php
/*
----------------------------------------
Copyright (c) 2015 - Vai-Natura
----------------------------------------
User rights tab — included by modif_user.php.
Shows checkboxes for data, settings, and config access levels.
----------------------------------------
*/

echo "<div id='onglet_contenu'>\n";

    echo "<div id='gestion_droit'>\n";

        echo "<h3>" . TEXT_US_F2_RIGHTS_TITLE . "</h3>";

        echo "<table>";

            // Data management
            echo "<tr>";
                $check = ($gestion_data_u > 0) ? 'checked' : '';
                echo "<td><input type='checkbox' name='gestion_data' id='gestion_data' " . $check . "></td>";
                echo "<td>" . TEXT_US_F2_RIGHT_DATA . "</td>";
            echo "</tr>";

            // Data management — Expert
            echo "<tr>";
                $check = ($gestion_data_u > 1) ? 'checked' : '';
                echo "<td><input type='checkbox' name='gestion_data_expert' id='gestion_data_expert' " . $check . "></td>";
                echo "<td>" . TEXT_US_F2_RIGHT_DATA_EXPERT . "</td>";
            echo "</tr>";

            // Settings
            echo "<tr>";
                $check = ($parametre_u > 0) ? 'checked' : '';
                echo "<td><input type='checkbox' name='parametre' id='parametre' " . $check . "></td>";
                echo "<td>" . TEXT_US_F2_RIGHT_PARAM . "</td>";
            echo "</tr>";

            // Application configuration
            echo "<tr>";
                $check = ($config_u > 0) ? 'checked' : '';
                echo "<td><input type='checkbox' name='config' id='config' " . $check . "></td>";
                echo "<td>" . TEXT_US_F2_RIGHT_CONFIG . "</td>";
            echo "</tr>";

        echo "</table>";

        // ---- Recipient of the data-access requests of his service ----
        // Only meaningful with the Configuration right (he must be able to
        // grant); the endpoint enforces it, the JS just greys the box.
        echo "<hr>";
        echo "<h3>" . TEXT_US_F2_CONTACT_TITLE . "</h3>";
        echo "<table>";
            echo "<tr>";
                $check = ((int) ($contact_partage_u ?? 0) === 1) ? 'checked' : '';
                echo "<td><input type='checkbox' name='contact_partage' id='contact_partage' " . $check . "></td>";
                echo "<td>" . TEXT_US_F2_RIGHT_CONTACT
                   . " <span style='font-size:11px;color:#616;'>" . TEXT_US_F2_RIGHT_CONTACT_HINT . "</span></td>";
            echo "</tr>";
        echo "</table>";
        echo "<script>
            (function () {
                var cfg = document.getElementById('config'), cp = document.getElementById('contact_partage');
                if (!cfg || !cp) { return; }
                function sync() { cp.disabled = !cfg.checked; if (!cfg.checked) { cp.checked = false; } }
                cfg.addEventListener('change', sync); sync();
            })();
        </script>";

        // ---- Data manager, every service (admin = 2) ----
        // Super-administrator only: this level manages accounts of every
        // service, the services, the modules and the platform; it reads
        // every service and writes data in its own. The endpoint re-checks
        // who posts it and forces config = 1 with it.
        // A super-admin account (admin = 1) is never shown this box: its
        // level is set in the database only.
        if ((int) ($admin ?? 0) === 1 && (int) ($admin_u ?? 0) !== 1)
        {
            echo "<hr>";
            echo "<h3>" . TEXT_US_F2_ADMIN_TITLE . "</h3>";
            echo "<table>";
                echo "<tr>";
                    $check = ((int) ($admin_u ?? 0) === 2) ? 'checked' : '';
                    echo "<td><input type='checkbox' name='admin_data' id='admin_data' " . $check . "></td>";
                    echo "<td>" . TEXT_US_F2_RIGHT_ADMIN_DATA
                       . " <span style='font-size:11px;color:#616;'>" . TEXT_US_F2_RIGHT_ADMIN_DATA_HINT . "</span></td>";
                echo "</tr>";
            echo "</table>";
            // Ticking the level ticks Configuration (forced server side too)
            echo "<script>
                (function () {
                    var ad = document.getElementById('admin_data'), cfg = document.getElementById('config');
                    if (!ad || !cfg) { return; }
                    ad.addEventListener('change', function () {
                        if (ad.checked && !cfg.checked) { cfg.checked = true; cfg.dispatchEvent(new Event('change')); }
                    });
                })();
            </script>";
        }

    echo "<hr>";
    echo "</div>";

echo "<hr>\n";
echo "</div>\n";
?>
