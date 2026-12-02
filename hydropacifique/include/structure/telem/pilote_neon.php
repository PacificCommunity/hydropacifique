<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
Telemetry driver — Neon (Earth Sciences New Zealand, Unidata).
REST API reference: https://restservice-neon.niwa.co.nz/

Loaded on demand by telem_charge_pilote('neon'). Every driver exposes the
same functions; the collector's one comes with step 3:

  telem_neon_tester($connexion)
      → ['ok' => bool, 'message' => string]
  telem_neon_lister($connexion, $ref_1 = '')
      → with $ref_1 = '' : the level-1 references (leaf nodes)
            [ ['ref' => 'Korovou', 'info' => ''], ... ]
        with a node name : its level-2 references (sensors)
            [ ['ref' => 'Stage(RAW)', 'info' => 'mm · 2026-09-28 02:20'], ... ]
      → or ['erreur' => string]
  telem_neon_resoudre($connexion, $ref_1, $ref_2)
      → ['ok' => bool, 'message' => string,
         'id_source' => '158811', 'unite' => 'mm', 'date_fin' => 'Y-m-d H:i:s']
  telem_neon_collecter($connexion, $abo, $depuis)
      → ['valeurs' => [['2026-09-28 02:20:00', 743.0], ...],
         'id_source' => '158811', 'unite' => 'mm', 'message' => '']
      → or ['erreur' => string]

$connexion is an array with url, login, mot_de_passe (already decrypted).
Timestamps are in the node's local standard time (DSTAdjust = false).
The session token is kept for the whole PHP run (one login per collector
pass, whatever the number of stations).
----------------------------------------
*/

// -----------------------------------------------
// Internal: one HTTP call, JSON in / JSON out.
// Returns [http_code, decoded body or null, error text].
function telem_neon_appel($url, $token = '', $post = null)
{
    $ch = curl_init($url);

    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== '') { $headers[] = 'X-Authentication-Token: ' . $token; }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT        => 60,
    ]);
    if ($post !== null)
    {
        curl_setopt($ch, CURLOPT_POST,       true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post));
    }

    $corps  = curl_exec($ch);
    $code   = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur = curl_error($ch);
    curl_close($ch);

    if ($corps === false) { return [0, null, $erreur]; }

    return [$code, json_decode($corps, true), ''];
}

// -----------------------------------------------
// Internal: open a session, return the token (valid 24 h) or ''.
function telem_neon_session($connexion, &$message)
{
    static $jetons = [];
    $cle = $connexion['url'] . '|' . $connexion['login'];
    if (isset($jetons[$cle])) { return $jetons[$cle]; }

    $base = rtrim($connexion['url'], '/');

    list($code, $rep, $err) = telem_neon_appel($base . '/PostSession', '', [
        'Username' => $connexion['login'],
        'Password' => $connexion['mot_de_passe'],
    ]);

    if ($code === 0)                 { $message = TEXT_TELEM_TEST_ERR_RESEAU . ' ' . $err;   return ''; }
    if ($code === 401)               { $message = TEXT_TELEM_TEST_ERR_AUTH;                  return ''; }
    if ($code !== 200)               { $message = TEXT_TELEM_TEST_ERR_HTTP . ' ' . $code;    return ''; }
    if (empty($rep['Token']))        { $message = TEXT_TELEM_TEST_ERR_REPONSE;               return ''; }

    $jetons[$cle] = $rep['Token'];
    return $rep['Token'];
}

// -----------------------------------------------
// Internal: node list, or null. $leaf_only drops the grouping nodes
// (those that are a parent of another node) — a station is a leaf.
function telem_neon_noeuds($connexion, $token, $leaf_only = true)
{
    $base = rtrim($connexion['url'], '/');
    list($code, $rep, $err) = telem_neon_appel($base . '/GetNodeList', $token);
    if ($code !== 200 || !isset($rep['GetNodeListResult'])) { return null; }

    $noeuds = $rep['GetNodeListResult'];
    if (!$leaf_only) { return $noeuds; }

    $parents = [];
    foreach ($noeuds as $n) { $parents[(int) ($n['ParentID'] ?? 0)] = true; }

    return array_values(array_filter($noeuds, function ($n) use ($parents) {
        return !isset($parents[(int) $n['ID']]);
    }));
}

// -----------------------------------------------
// Internal: node ID by exact name, or 0.
function telem_neon_id_noeud($connexion, $token, $nom)
{
    $noeuds = telem_neon_noeuds($connexion, $token, false);
    if ($noeuds === null) { return 0; }
    foreach ($noeuds as $n)
    {
        if ((string) $n['Name'] === (string) $nom) { return (int) $n['ID']; }
    }
    return 0;
}

// -----------------------------------------------
// Internal: channel list of a node, or null.
function telem_neon_canaux($connexion, $token, $id_noeud)
{
    $base = rtrim($connexion['url'], '/');
    list($code, $rep, $err) = telem_neon_appel($base . '/GetChannelList/' . (int) $id_noeud, $token);
    if ($code !== 200 || !isset($rep['GetChannelListResult'])) { return null; }
    return $rep['GetChannelListResult'];
}

// Neon returns "2026-09-28T02:20:00" — stored as "2026-09-28 02:20:00".
function telem_neon_date($t)
{
    return ($t === null || $t === '') ? null : str_replace('T', ' ', substr((string) $t, 0, 19));
}


// ===============================================
// Public — Test the connection: session + node list.
function telem_neon_tester($connexion)
{
    $message = '';
    $token   = telem_neon_session($connexion, $message);
    if ($token === '') { return ['ok' => false, 'message' => $message]; }

    $noeuds = telem_neon_noeuds($connexion, $token, false);
    if ($noeuds === null) { return ['ok' => false, 'message' => TEXT_TELEM_TEST_ERR_HTTP]; }

    return ['ok' => true, 'message' => sprintf(TEXT_TELEM_TEST_OK, count($noeuds))];
}


// ===============================================
// Public — List what the source offers, for the Browse button.
function telem_neon_lister($connexion, $ref_1 = '')
{
    $message = '';
    $token   = telem_neon_session($connexion, $message);
    if ($token === '') { return ['erreur' => $message]; }

    // Level 1: leaf nodes, sorted by name
    if ($ref_1 === '')
    {
        $noeuds = telem_neon_noeuds($connexion, $token, true);
        if ($noeuds === null) { return ['erreur' => TEXT_TELEM_TEST_ERR_HTTP]; }

        $liste = [];
        foreach ($noeuds as $n) { $liste[] = ['ref' => (string) $n['Name'], 'info' => '']; }
        usort($liste, function ($a, $b) { return strcasecmp($a['ref'], $b['ref']); });
        return $liste;
    }

    // Level 2: sensors of the named node
    $id_noeud = telem_neon_id_noeud($connexion, $token, $ref_1);
    if ($id_noeud === 0) { return ['erreur' => TEXT_TELEM_REF_ERR_NODE]; }

    $canaux = telem_neon_canaux($connexion, $token, $id_noeud);
    if ($canaux === null) { return ['erreur' => TEXT_TELEM_TEST_ERR_HTTP]; }

    $liste = [];
    foreach ($canaux as $c)
    {
        $liste[] = [
            'ref'   => (string) $c['Name'],
            'unite' => (string) ($c['Units'] ?? ''),
            'info'  => trim(($c['Units'] ?? '') . ' · ' . (telem_neon_date($c['LastTime'] ?? '') ?? '')),
        ];
    }
    return $liste;
}


// ===============================================
// Public — Resolve a (node, sensor) pair: does it exist, what is its
// technical id, its unit and its last timestamp. Used by Test and by
// the collector when the cached id is empty or silent.
function telem_neon_resoudre($connexion, $ref_1, $ref_2)
{
    $message = '';
    $token   = telem_neon_session($connexion, $message);
    if ($token === '') { return ['ok' => false, 'message' => $message]; }

    $id_noeud = telem_neon_id_noeud($connexion, $token, $ref_1);
    if ($id_noeud === 0) { return ['ok' => false, 'message' => TEXT_TELEM_REF_ERR_NODE]; }

    $canaux = telem_neon_canaux($connexion, $token, $id_noeud);
    if ($canaux === null) { return ['ok' => false, 'message' => TEXT_TELEM_TEST_ERR_HTTP]; }

    foreach ($canaux as $c)
    {
        if ((string) $c['Name'] === (string) $ref_2)
        {
            $date_fin = telem_neon_date($c['LastTime'] ?? '');
            return [
                'ok'        => true,
                'message'   => sprintf(TEXT_TELEM_REF_OK,
                                   (string) ($c['LastValue'] ?? ''), (string) ($c['Units'] ?? ''),
                                   $date_fin !== null ? substr($date_fin, 0, 16) : '—'),
                'id_source' => (string) $c['ID'],
                'unite'     => (string) ($c['Units'] ?? ''),
                'date_fin'  => $date_fin,
            ];
        }
    }
    return ['ok' => false, 'message' => TEXT_TELEM_REF_ERR_SENSOR];
}

// ===============================================
// Public — Collect the values of one link since $depuis ('Y-m-d H:i:s',
// node local time). Resolves the channel when the cached id is empty;
// when the channel answers nothing although the sensor reports newer
// data, the logger has been reprogrammed: the id is resolved again and
// the call made once more.
function telem_neon_collecter($connexion, $abo, $depuis)
{
    $message = '';
    $token   = telem_neon_session($connexion, $message);
    if ($token === '') { return ['erreur' => $message]; }

    $id_source = (string) ($abo['id_source_cache'] ?? '');
    $unite     = (string) ($abo['unite_source']    ?? '');
    $note      = '';

    if ($id_source === '')
    {
        $res = telem_neon_resoudre($connexion, $abo['ref_source_1'], $abo['ref_source_2']);
        if (!$res['ok']) { return ['erreur' => $res['message']]; }
        $id_source = $res['id_source'];
        $unite     = $res['unite'];
    }

    $valeurs = telem_neon_getdata($connexion, $token, $id_source, $depuis);
    if ($valeurs === null) { return ['erreur' => TEXT_TELEM_TEST_ERR_HTTP]; }

    if (empty($valeurs) && !empty($abo['id_source_cache']))
    {
        $res = telem_neon_resoudre($connexion, $abo['ref_source_1'], $abo['ref_source_2']);
        if ($res['ok'] && $res['id_source'] !== $id_source && $res['date_fin'] !== null && $res['date_fin'] > $depuis)
        {
            $note      = sprintf(TEXT_TELEM_COL_CHANNEL_CHANGED, $id_source, $res['id_source']);
            $id_source = $res['id_source'];
            $unite     = $res['unite'];
            $valeurs   = telem_neon_getdata($connexion, $token, $id_source, $depuis);
            if ($valeurs === null) { return ['erreur' => TEXT_TELEM_TEST_ERR_HTTP]; }
        }
    }

    return ['valeurs' => $valeurs, 'id_source' => $id_source, 'unite' => $unite, 'message' => $note];
}

// Internal: GetData from $depuis to "well after now" (the end bound is
// generous so that the server's time zone never cuts the last values).
// Returns [[date, float], ...] sorted by date, or null on error.
function telem_neon_getdata($connexion, $token, $id_source, $depuis)
{
    $base = rtrim($connexion['url'], '/');
    $url  = $base . '/GetData/' . rawurlencode($id_source)
          . '?StartTime=' . str_replace(' ', 'T', $depuis)
          . '&EndTime='   . date('Y-m-d\TH:i:s', time() + 2 * 86400)
          . '&DSTAdjust=false';

    list($code, $rep, $err) = telem_neon_appel($url, $token);
    if ($code !== 200 || !isset($rep['GetDataResult'])) { return null; }

    $valeurs = [];
    foreach ((array) ($rep['GetDataResult']['Samples'] ?? []) as $e)
    {
        $d = telem_neon_date($e['Time'] ?? '');
        $v = str_replace(',', '.', (string) ($e['Value'] ?? ''));
        if ($d === null || !is_numeric($v)) { continue; }
        $valeurs[] = [$d, (float) $v];
    }
    usort($valeurs, function ($a, $b) { return strcmp($a[0], $b[0]); });
    return $valeurs;
}
?>
