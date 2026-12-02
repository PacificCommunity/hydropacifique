<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/structure/admin/form_module_1.php
Purpose : Tab 1 of gestion_modules.php — module assignment per service.

EVERY node of the tree is assignable except headings (groupe = 1): a
service can have Low flow without Return period. Switching a parent off
switches off its whole branch — enforced here in the UI, in the save
endpoint, and again at read time by resout_modules().

Layout:
  - a read-only recap table, one column per GRANTABLE module (headings
    and undeployed modules excluded);
  - one editable block per service, drawing the full indented tree.

Checkbox naming is 'mod_<id_service>_<id_module>'. The save endpoint
rebuilds the very same key list from the database and looks only for
those keys — anything else in the POST is ignored.

Expects from the caller: $sql_link
----------------------------------------
*/


// -----------------------------------------------
// Services

$service_array = [];
$service_query = tep_db_query($sql_link,
    "SELECT DISTINCT id_service, name, description
     FROM " . TABLE_SERVICE . "
     WHERE type_service = 1
     ORDER BY id_service ASC"
);
// type_service = 1: a virtual service (Visiteur) never holds a module —
// no block here, and process_module_save.php writes no row for it.
while ($service = tep_db_fetch_array($service_query))
{
    $service_array[(int) $service['id_service']] = [
        'name'        => html_entity_decode($service['name']        ?? ''),
        'description' => html_entity_decode($service['description'] ?? ''),
    ];
}


// -----------------------------------------------
// Catalogue and children index

$module_array  = modules_catalogue($sql_link);
$enfants_array = modules_enfants($module_array);
$racines_array = isset($enfants_array[0]) ? $enfants_array[0] : [];


// -----------------------------------------------
// Current assignments — [id_service][id_module] => bool

$affect_array = [];
$affect_query = tep_db_query($sql_link,
    "SELECT id_service, id_module, actif FROM " . TABLE_SERVICE_MODULE
);
while ($affect = tep_db_fetch_array($affect_query))
{
    $affect_array[(int) $affect['id_service']][(int) $affect['id_module']] =
        ((int) $affect['actif'] === 1);
}


// -----------------------------------------------
// Descendants of a node, flattened, in display order.

function module_descendants($id, array $enfants_array)
{
    $liste = [];

    if (empty($enfants_array[$id]))
    {
        return $liste;
    }

    foreach ($enfants_array[$id] as $id_enfant)
    {
        $liste[] = $id_enfant;
        $liste   = array_merge($liste, module_descendants($id_enfant, $enfants_array));
    }

    return $liste;
}



// -----------------------------------------------
// Explanatory note

echo "<p style='margin:0 0 22px;font-size:13px;color:#555;font-style:italic;'>"
   . TEXT_MOD_MSG_NOTE
   . "</p>";


// -----------------------------------------------
// Recap columns: one per GRANTABLE module — headings excluded, since
// they cannot be granted, and undeployed modules excluded, since nobody
// can hold them yet. Listing the grantable modules rather than the roots
// means a cell is simply on or off: there is no "partial" state left to
// represent.

$colonnes_array = [];
foreach ($module_array as $id_module => $m)
{
    if (empty($m['groupe']) && $m['disponible'])
    {
        $colonnes_array[] = $id_module;
    }
}


// -----------------------------------------------
// Recap table — read only, filled by refreshRecap().

echo "<h2 style='font-size:15px;margin:0 0 8px;'>" . TEXT_MOD_RECAP . "</h2>";

echo "<div style='max-width:95%;overflow-x:auto;margin-bottom:30px;'>";
    echo "<table id='table_tri' cellspacing='0'>";

        echo "<thead>";
            echo "<tr class='header-row'>";
                echo "<th style='width:200px;'>" . TEXT_MOD_COL_SERVICE . "</th>";

                foreach ($colonnes_array as $id_colonne)
                {
                    echo "<th style='text-align:center;width:120px;'>"
                       . module_libelle($module_array[$id_colonne]['code'])
                       . "</th>";
                }
            echo "</tr>";
        echo "</thead>";

        echo "<tbody>";

        $row = 0;
        foreach ($service_array as $id_service => $service)
        {
            $row_class = ($row % 2 === 0) ? 'row1' : 'row2';

            echo "<tr class='" . $row_class . "'>";
                echo "<td>" . htmlspecialchars($service['name'], ENT_QUOTES) . "</td>";

                // Cells are filled by refreshRecap() on load: the checkboxes
                // below are the single source of truth, so the table can never
                // disagree with the blocks it summarises.
                foreach ($colonnes_array as $id_colonne)
                {
                    echo "<td id='recap_" . $id_service . "_" . $id_colonne . "'"
                       . " style='text-align:center;'></td>";
                }
            echo "</tr>";

            $row++;
        }

        echo "</tbody>";
    echo "</table>";
echo "</div>";


// -----------------------------------------------
// One editable block per service — full indented tree.

echo "<div style='max-width:95%;max-height:60vh;overflow-y:auto;'>";

foreach ($service_array as $id_service => $service)
{
    echo "<div id='boxpopup' class='select' style='margin:0 0 18px;padding:12px 16px;'>";

        echo "<p class='titre' style='margin:0 0 10px;font-size:14px;font-weight:bold;'>";
            echo htmlspecialchars($service['name'], ENT_QUOTES);

            if (!empty($service['description']))
            {
                // Translucent white rather than a fixed grey: the .titre bar is
                // dark, and this keeps the description readable whatever colour
                // the bar takes later.
                echo "<span style='font-weight:normal;color:rgba(255,255,255,0.75);"
                   . "margin-left:12px;font-size:12px;'>"
                   . htmlspecialchars($service['description'], ENT_QUOTES)
                   . "</span>";
            }
        echo "</p>";

        // ---- Recursive tree rendering ----
        $render_noeud = function ($id_module, $niveau)
            use (&$render_noeud, $id_service, $module_array, $enfants_array, $affect_array)
        {
            $m           = $module_array[$id_module];
            $code        = $m['code'];
            $disponible  = $m['disponible'];
            $groupe      = !empty($m['groupe']);
            $actif       = !empty($affect_array[$id_service][$id_module]);
            $checkbox_id = 'mod_' . $id_service . '_' . $id_module;

            $indent = $niveau * 26;

            // A root gets a separator above it; children stay tight under
            // their parent so the branch reads as one block.
            $border = ($niveau === 0 && $id_module !== reset($enfants_array[0]))
                    ? 'border-top:1px solid #f0f0f0;'
                    : '';

            echo "<div style='padding:5px 0;margin-left:" . $indent . "px;" . $border
               . ($disponible ? '' : 'opacity:0.45;') . "'>";

                // A heading has no checkbox: it names the group, it is not a
                // module one can grant. Nothing is drawn in the checkbox slot,
                // so the label sits flush left, where the checkboxes start.
                if (!$groupe)
                {
                    echo "<input type='checkbox'"
                       . " name='" . $checkbox_id . "'"
                       . " id='"   . $checkbox_id . "'"
                       . " data-service='" . $id_service . "'"
                       . " data-module='"  . $id_module  . "'"
                       . ($actif       ? " checked"  : "")
                       . (!$disponible ? " disabled" : "")
                       . " onclick=\"cascadeModule(" . $id_service . "," . $id_module . ");\">";
                }

                echo "<span style='font-size:13px;"
                   . ($groupe
                        ? "margin-left:0;font-weight:bold;color:#000;"
                        : "margin-left:8px;" . ($niveau === 0 ? "font-weight:bold;" : "color:#333;"))
                   . "'>"
                   . module_libelle($code)
                   . "</span>";

                if (!$disponible)
                {
                    echo "<span style='margin-left:10px;font-size:11px;color:#930000;'>"
                       . TEXT_MOD_SOON
                       . "</span>";
                }

                $desc = module_description($code);
                if (!empty($desc))
                {
                    echo "<span style='margin-left:10px;font-size:11px;color:#777;'>"
                       . $desc
                       . "</span>";
                }

            echo "</div>";

            if (!empty($enfants_array[$id_module]))
            {
                foreach ($enfants_array[$id_module] as $id_enfant)
                {
                    $render_noeud($id_enfant, $niveau + 1);
                }
            }
        };

        foreach ($racines_array as $id_racine)
        {
            $render_noeud($id_racine, 0);
        }

    echo "</div>";
}

echo "</div>";


// -----------------------------------------------
// Maps handed to the page JS: children, availability, and the root list
// used by the recap. Emitted once, shared by every service block.

$js_enfants = [];
foreach ($module_array as $id => $m)
{
    $js_enfants[$id] = isset($enfants_array[$id]) ? array_values($enfants_array[$id]) : [];
}

$js_dispo  = [];
$js_groupe = [];
foreach ($module_array as $id => $m)
{
    $js_dispo[$id]  = $m['disponible'] ? 1 : 0;
    $js_groupe[$id] = !empty($m['groupe']) ? 1 : 0;
}

echo "<script>";
    echo "var MOD_ENFANTS  = " . json_encode($js_enfants,  JSON_FORCE_OBJECT) . ";";
    echo "var MOD_DISPO    = " . json_encode($js_dispo,    JSON_FORCE_OBJECT) . ";";
    echo "var MOD_GROUPE   = " . json_encode($js_groupe,   JSON_FORCE_OBJECT) . ";";
    echo "var MOD_RACINES  = " . json_encode(array_values($racines_array))    . ";";
    echo "var MOD_COLONNES = " . json_encode(array_values($colonnes_array))   . ";";
    echo "var MOD_SERVICES = " . json_encode(array_map('intval', array_keys($service_array))) . ";";
echo "</script>";
?>