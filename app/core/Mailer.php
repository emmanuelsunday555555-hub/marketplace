<?php
// The ONLY place the site sends email from. Right now it has one mode: "log"
// (writes emails to a file for local testing). Real SMTP sending is added later
// without changing any other file.

class Mailer
{
    public static function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        // Strip line breaks so nobody can inject extra email headers
        $toEmail = self::cleanHeader($toEmail);
        $toName  = self::cleanHeader($toName);
        $subject = self::cleanHeader($subject);

        if (MAIL_DRIVER === 'log') {
            // Safety: never pretend to send real emails on the live site
            if (APP_ENV === 'production') {
                error_log('MAIL_DRIVER is "log" in production: email to ' . $toEmail . ' was NOT sent.');
                return false;
            }
            return self::writeToLog($toEmail, $toName, $subject, $textBody);
        }

        error_log('Unknown MAIL_DRIVER: ' . MAIL_DRIVER);
        return false;
    }

    private static function cleanHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "%0a", "%0d"], ' ', $value));
    }

    private static function writeToLog(string $toEmail, string $toName, string $subject, string $textBody): bool
    {
        $entry = '[' . date('Y-m-d H:i:s') . "]\n"
            . 'To:      ' . $toName . ' <' . $toEmail . ">\n"
            . 'From:    ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_EMAIL . ">\n"
            . 'Subject: ' . $subject . "\n\n"
            . $textBody . "\n"
            . str_repeat('-', 60) . "\n";

        return file_put_contents(LOG_PATH . '/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }
}