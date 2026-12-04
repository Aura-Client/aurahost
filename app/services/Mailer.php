<?php
function send_mail(string $to, string $subject, string $html): bool {
    if (!env('MAIL_HOST')) {
        file_put_contents(ROOT.'/storage/logs/mail.log', date('c')." DO: $to | $subject\n".strip_tags($html)."\n\n", FILE_APPEND);
        return true;
    }
    try {
        $m = new PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP(); $m->Host = env('MAIL_HOST'); $m->Port = (int)env('MAIL_PORT', 587);
        $m->SMTPAuth = true; $m->Username = env('MAIL_USER'); $m->Password = env('MAIL_PASS'); $m->SMTPSecure = 'tls';
        $m->CharSet = 'UTF-8'; $m->setFrom(env('MAIL_FROM', 'no-reply@localhost'), 'AuraHost');
        $m->addAddress($to); $m->isHTML(true); $m->Subject = $subject; $m->Body = $html; $m->AltBody = strip_tags($html);
        $m->send();
        return true;
    } catch (Throwable $e) { error_log('Mail: '.$e->getMessage()); return false; }
}
