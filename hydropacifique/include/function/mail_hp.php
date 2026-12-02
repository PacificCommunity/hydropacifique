<?php
/*
----------------------------------------
Copyright (c) 2026 - Vai-Natura
----------------------------------------
File    : include/function/mail_hp.php
Purpose : HydroPacifique mail template and sender, on the model of
          process_user_sendmail.php (platform header, title, centred
          body, action link, italic footer).

    $html = mail_hp_gabarit($titre, $sous_titre, $corps_html, $lien_url, $lien_label);
    mail_hp_envoi(['a@x', 'b@y'], $sujet, $html, ['cc@z']);   // true / false

Constants expected from config.php: TITRE_SITE, TITRE_SMALL, HTTP_SERVER,
MAIL_NOREPLY, MAIL_NOREPLY_NAME, MAIL_CONTACT.
----------------------------------------
*/

function mail_hp_gabarit($titre, $sous_titre, $corps_html, $lien_url = '', $lien_label = '')
{
    $lien = '';
    if ($lien_url !== '')
    {
        $lien = "
          <tr>
            <td align='center' style='padding-bottom:30px;'>
              <a href='" . htmlspecialchars($lien_url, ENT_QUOTES) . "'>" . htmlspecialchars($lien_label, ENT_QUOTES) . "</a>
            </td>
          </tr>";
    }

    return "
    <!DOCTYPE html>
    <html><head><meta charset='UTF-8'></head>
    <body style='margin:0;padding:20px;background-color:#ffffff;font-family:Arial,sans-serif;'>
    <table width='100%' border='0' cellspacing='0' cellpadding='0'>
      <tr><td align='center'>
        <table width='1000' border='0' cellspacing='0' cellpadding='0'>
          <tr>
            <td align='center' style='padding-bottom:5px;border-bottom:1px solid #000;'>
              <h1 style='margin:0;font-size:28px;color:#000;font-weight:bold;'>" . TITRE_SITE . "</h1>
              <p style='margin-top:10px;font-size:26px;color:#000;'>" . TITRE_SMALL . "</p>
            </td>
          </tr>
          <tr>
            <td align='center' style='padding:20px 0;'>
              <h1 style='margin:0;font-size:28px;color:#000;font-weight:bold;'>" . $titre . "</h1>
              " . ($sous_titre !== '' ? "<p style='margin:6px 0 0;font-size:20px;color:#000;'>" . $sous_titre . "</p>" : "") . "
            </td>
          </tr>
          <tr>
            <td align='center' style='padding-bottom:30px;font-size:18px;color:#333;'>
              " . $corps_html . "
            </td>
          </tr>" . $lien . "
          <tr>
            <td align='center' style='border-top:1px solid #eee;padding-top:20px;'>
              <p style='margin:0;font-size:16px;color:#666;font-style:italic;'>" . TEXT_MAIL_HP_SUPPORT . " <a href='mailto:" . MAIL_CONTACT . "'>" . MAIL_CONTACT . "</a></p>
              <p style='margin:0;margin-top:10px;font-size:16px;color:#666;font-style:italic;'>" . TEXT_MAIL_RESET_AUTO_GENERATED . "</p>
            </td>
          </tr>
        </table>
      </td></tr>
    </table>
    </body></html>";
}


function mail_hp_envoi(array $destinataires, $sujet, $html, array $copies = [], $reply_to = '')
{
    $destinataires = array_values(array_unique(array_filter($destinataires, function ($m) {
        return filter_var($m, FILTER_VALIDATE_EMAIL);
    })));
    $copies = array_values(array_unique(array_filter($copies, function ($m) {
        return filter_var($m, FILTER_VALIDATE_EMAIL);
    })));

    if (empty($destinataires))
    {
        return false;
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=utf-8',
        'From: "' . MAIL_NOREPLY_NAME . '" <' . MAIL_NOREPLY . '>',
        'Reply-To: '    . (filter_var($reply_to, FILTER_VALIDATE_EMAIL) ? $reply_to : MAIL_NOREPLY),
        'Return-Path: ' . MAIL_NOREPLY,
        'Errors-To: '   . MAIL_NOREPLY,
        'X-Mailer: PHP/' . phpversion(),
    ];
    if (!empty($copies))
    {
        $headers[] = 'Cc: ' . implode(', ', $copies);
    }

    return mail(implode(', ', $destinataires), $sujet, $html, implode("\r\n", $headers), "-f" . MAIL_NOREPLY);
}
?>
