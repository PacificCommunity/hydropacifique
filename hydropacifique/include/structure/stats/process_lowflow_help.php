<?php
/*
----------------------------------------
Copyright (c) 2025 - Vai-Natura
----------------------------------------
Low-flow methodological note — HTML provider for the on-screen popup.
Reads the localized HTML content from data/html/ and returns JSON { title, html }.
----------------------------------------
*/

require('../../config.php');

header('Content-Type: application/json; charset=utf-8');

require('../../text_content_' . LANGUAGE . '.php');

// Session identity (no station involved)
require('../../database_tables.php');
require('../../function/database.php');
require('../../function/general.php');
$sql_link = mysqli_connect(DB_SERVER, DB_SERVER_USERNAME, DB_SERVER_PASSWORD, DB_DATABASE) or die('Cannot connect to the database');
mysqli_query($sql_link, 'SET NAMES UTF8');
require('../ajax_bootstrap.php');

$html_file = '../../../data/html/lowflow_help_' . LANGUAGE . '.html';
if (!is_file($html_file)) { $html_file = '../../../data/html/lowflow_help_fr.html'; }
$html = file_get_contents($html_file);

echo json_encode([
    'title' => TEXT_LOWFLOW_HELP_TITLE,
    'html'  => $html,
], JSON_UNESCAPED_UNICODE);
?>
