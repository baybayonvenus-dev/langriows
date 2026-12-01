<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends one email through Gmail SMTP with PHPMailer.
 * SMTP_USER is the Gmail / Google Workspace address, SMTP_PASS a Google app password.
 * $msg keys: heading, intro, code (optional), button => [label, url] (optional), note.
 */
function send_mail(string $to, string $subject, array $msg): bool
{
    $user = env('SMTP_USER');
    $pass = str_replace(' ', '', env('SMTP_PASS') ?? '');  // Google shows app passwords in groups of 4
    if (!$user || $pass === '') {
        error_log('Mail not sent: SMTP_USER / SMTP_PASS are not set');
        return false;
    }
    require_once ROOT . '/vendor/autoload.php';

    $msg += ['code' => null, 'button' => null, 'note' => ''];
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->Port = 465;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->SMTPAuth = true;
        $mail->Username = $user;
        $mail->Password = $pass;
        $mail->Timeout = 10;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($user, 'SakayCaluya');
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = email_html($msg);
        $mail->AltBody = implode("\n\n", array_filter([
            $msg['heading'], $msg['intro'], $msg['code'], $msg['button'] ? $msg['button'][1] : null, $msg['note'],
        ]));
        $mail->send();
        return true;
    } catch (Throwable $e) {
        error_log('Mail failed: ' . ($mail->ErrorInfo ?: $e->getMessage()));
        return false;
    }
}

function email_html(array $msg): string
{
    extract($msg, EXTR_SKIP);
    ob_start();
    require ROOT . '/views/emails/message.php';
    return (string) ob_get_clean();
}
