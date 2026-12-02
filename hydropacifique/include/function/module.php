<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/function/module.php
Purpose : Module availability for the current user.

A module is EFFECTIVELY ACTIVE when:
  1. it is `disponible` (its code is deployed), and
  2. it is assigned to the user's service — OR the user is the
     super-administrator (admin = 1) or a data manager (admin = 2), and
  3. every ancestor satisfies 1 and 2 as well.

EVERY node is assignable, not just the roots: a service can have
Low flow without Return period. A parent switched off switches off its
whole branch, whatever the children's own rows say.

A node flagged `groupe = 1` is a HEADING, not a module: it carries a
label and children but no checkbox, and it never blocks its branch. Its
own `disponible` still applies, so switching a whole group off at
deployment stays possible.

The super-admin bypass applies to the ASSIGNMENT axis only, never to
`disponible`: a module whose code is not deployed stays hidden for
everyone, super-admin included. Otherwise the admin would be shown menus
pointing at pages that do not exist.

Usage — once per request, in application_top.php:
    require(DIR_WS_FUNCTION . 'module.php');
    $modules_actif = charge_modules($sql_link, $id_service_user, $admin);

NB: the connected user's service is $id_service_user, NOT $id_service —
that name is used elsewhere for the service of the user being EDITED
(process_user_save.php).

Then anywhere:
    if (module_actif('SG_GAUGING')) { ... }
    module_guard('WELL_LOG');            // page entry guard
----------------------------------------
*/


// -----------------------------------------------
// charge_modules($sql_link, $id_service, $admin)
// Reads the catalogue plus this service's assignments and resolves the
// tree. Returns [code => bool]. One query per request.
//
// $admin : pass the connected user's `admin` column. 1 (super-admin) and
// 2 (data manager, all services) lift the assignment requirement — see
// the note at the top of this file.

function charge_modules($sql_link, $id_service, $admin = 0)
{
    $cat = [];

    $sql = "SELECT m.id_module, m.code, m.id_parent, m.disponible, m.groupe,
                   IFNULL(sm.actif, 0) AS affecte
            FROM " . TABLE_MODULE . " m
            LEFT JOIN " . TABLE_SERVICE_MODULE . " sm
                   ON sm.id_module  = m.id_module
                  AND sm.id_service = " . (int) $id_service . "
            ORDER BY m.ordre";

    $query = tep_db_query($sql_link, $sql);

    while ($row = tep_db_fetch_array($query))
    {
        $cat[(int) $row['id_module']] = [
            'code'       => $row['code'],
            'id_parent'  => ($row['id_parent'] !== null) ? (int) $row['id_parent'] : null,
            'disponible' => ((int) $row['disponible'] === 1),
            'groupe'     => ((int) $row['groupe']     === 1),
            'affecte'    => ((int) $row['affecte']    === 1),
        ];
    }

    return resout_modules($cat, in_array((int) $admin, [1, 2], true));
}


// -----------------------------------------------
// resout_modules($cat, $est_admin)
// Walks each module up to its root. Every level must be `disponible` AND
// assigned to the service. The super-administrator is exempt from the
// assignment test, never from `disponible`.

function resout_modules(array $cat, $est_admin = false)
{
    $memo = [];

    $effectif = function ($id) use ($cat, &$memo, &$effectif, $est_admin)
    {
        // Unknown id — inconsistent catalogue. Fail closed.
        if (!isset($cat[$id]))  { return false; }
        if (isset($memo[$id]))  { return $memo[$id]; }

        // Seeded to false BEFORE the recursive call: if the catalogue ever
        // contained a cycle, it resolves to "inactive" instead of blowing
        // the stack.
        $memo[$id] = false;

        $m = $cat[$id];

        // A heading carries no assignment of its own, so it lets its branch
        // through. `disponible` is never bypassed — super-admin included.
        $assigne = !empty($m['groupe'])
                 ? true
                 : ($est_admin || $m['affecte']);

        $memo[$id] = $m['disponible']
                  && $assigne
                  && ($m['id_parent'] === null ? true : $effectif($m['id_parent']));

        return $memo[$id];
    };

    $res = [];
    foreach ($cat as $id => $m)
    {
        $res[$m['code']] = $effectif($id);
    }

    return $res;
}


// -----------------------------------------------
// module_actif($code)
// True when the module is effectively active for the current user.
// Unknown code returns false — a typo hides the feature rather than
// exposing it.

function module_actif($code)
{
    global $modules_actif;

    return (isset($modules_actif[$code]) && $modules_actif[$code] === true);
}


// -----------------------------------------------
// module_guard($code, $redirect)
// Page entry guard. Menus are only a convenience: without this, a
// bookmarked or guessed URL reaches a module the service does not have.
// Call it BEFORE any output.

function module_guard($code, $redirect = 'index.php')
{
    if (!module_actif($code))
    {
        header('Location: ' . tep_href_link($redirect));
        exit;
    }
}


// -----------------------------------------------
// module_guard_ajax($code)
// Same guard for an AJAX endpoint: emits the JSON error envelope the
// front-end already understands, then stops.

function module_guard_ajax($code)
{
    if (!module_actif($code))
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'erreur'   => true,
            'msg_info' => defined('TEXT_MOD_MSG_FORBIDDEN')
                            ? TEXT_MOD_MSG_FORBIDDEN
                            : 'Module not available.',
        ]);
        exit;
    }
}


// -----------------------------------------------
// modules_catalogue($sql_link)
// The whole catalogue in display order — used by the admin page to draw
// the tree, and by process_module_save.php to rebuild the list of
// accepted POST keys. Returns
//   [id_module => ['code', 'id_parent', 'disponible', 'groupe', 'ordre']].

function modules_catalogue($sql_link)
{
    $catalogue = [];

    $query = tep_db_query($sql_link,
        "SELECT id_module, code, id_parent, ordre, disponible, groupe
         FROM " . TABLE_MODULE . "
         ORDER BY ordre"
    );

    while ($row = tep_db_fetch_array($query))
    {
        $catalogue[(int) $row['id_module']] = [
            'code'       => $row['code'],
            'id_parent'  => ($row['id_parent'] !== null) ? (int) $row['id_parent'] : null,
            'ordre'      => (int) $row['ordre'],
            'disponible' => ((int) $row['disponible'] === 1),
            'groupe'     => ((int) $row['groupe']     === 1),
        ];
    }

    return $catalogue;
}


// -----------------------------------------------
// modules_enfants($catalogue)
// Children index built from a catalogue: [id_parent => [id, id, ...]],
// preserving the catalogue's display order. Roots are under key 0.

function modules_enfants(array $catalogue)
{
    $enfants = [];

    foreach ($catalogue as $id => $m)
    {
        $cle = ($m['id_parent'] === null) ? 0 : $m['id_parent'];
        $enfants[$cle][] = $id;
    }

    return $enfants;
}


// -----------------------------------------------
// module_ancetre_inactif($id, $catalogue, $desire)
// True when any ancestor of $id is switched off in the $desire map
// ([id_module => 0|1]). Used server-side to keep the stored state
// coherent: a child is never saved as active under an inactive parent.

function module_ancetre_inactif($id, array $catalogue, array $desire)
{
    $parent = isset($catalogue[$id]) ? $catalogue[$id]['id_parent'] : null;
    $garde  = 0;

    while ($parent !== null && $garde++ < 20)
    {
        // A heading is not assignable, so it never counts as switched off.
        if (empty($catalogue[$parent]['groupe']) && empty($desire[$parent]))
        {
            return true;
        }

        $parent = isset($catalogue[$parent]) ? $catalogue[$parent]['id_parent'] : null;
    }

    return false;
}


// -----------------------------------------------
// module_libelle($code)
// Label from the language files: TEXT_MOD_LIB_<CODE>. Falls back to the
// code itself so a module added to the catalogue before its constants
// still renders something readable.

function module_libelle($code)
{
    $const = 'TEXT_MOD_LIB_' . $code;
    return defined($const) ? constant($const) : $code;
}


function module_description($code)
{
    $const = 'TEXT_MOD_DESC_' . $code;
    return defined($const) ? constant($const) : '';
}
?>
