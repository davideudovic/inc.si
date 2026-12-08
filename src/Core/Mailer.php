<?php
declare(strict_types=1);

namespace App\Core;

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

/** Outgoing email using Settings → Email (SMTP or PHP mail()). */
final class Mailer
{
    /**
     * @param list<string> $to
     * @param list<array{0: string, 1: string}> $attachments [absolute path, file name shown to the recipient]
     * @return array{0: bool, 1: string} [sent, error message]
     */
    public static function send(array $to, string $subject, string $text, ?string $replyTo = null, ?string $replyName = null, array $attachments = []): array
    {
        $s = Settings::all();
        $m = new PHPMailer(true);
        try {
            $m->CharSet = PHPMailer::CHARSET_UTF8;
            $m->Encoding = PHPMailer::ENCODING_BASE64;
            if ($s['mail_transport'] === 'smtp') {
                $m->isSMTP();
                $m->Host = $s['smtp_host'];
                $m->Port = (int) $s['smtp_port'];
                $m->Timeout = 15;
                $m->SMTPAutoTLS = $s['smtp_encryption'] !== 'none';
                if ($s['smtp_encryption'] === 'tls') {
                    $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                } elseif ($s['smtp_encryption'] === 'ssl') {
                    $m->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                }
                if ($s['smtp_username'] !== '') {
                    $m->SMTPAuth = true;
                    $m->Username = $s['smtp_username'];
                    $m->Password = Crypto::decrypt((string) $s['smtp_password']);
                }
            } else {
                $m->isMail();
            }
            $m->setFrom($s['mail_from_email'], $s['mail_from_name']);
            foreach ($to as $addr) {
                $m->addAddress($addr);
            }
            if ($replyTo) {
                $m->addReplyTo($replyTo, (string) $replyName);
            } elseif ($s['mail_reply_to'] !== '') {
                $m->addReplyTo($s['mail_reply_to']);
            }
            foreach ($attachments as [$path, $name]) {
                $m->addAttachment($path, $name);
            }
            $m->Subject = $subject;
            $m->Body = $text;
            $m->isHTML(false);
            $m->send();
            return [true, ''];
        } catch (MailException $e) {
            return [false, $m->ErrorInfo ?: $e->getMessage()];
        }
    }

    /** @return list<string> */
    public static function parseList(string $list): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\s]+/', $list)), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
    }
}
