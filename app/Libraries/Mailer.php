<?php

namespace App\Libraries;

/**
 * Sends email through CodeIgniter's Email service when SMTP is configured in .env
 * (email.SMTPHost, email.SMTPUser, ...). With no SMTP (local development) the message
 * is written to writable/logs/mail.log instead, so verification links still work offline.
 */
class Mailer
{
    public function send(string $to, string $subject, string $body): bool
    {
        if ((string) env('email.SMTPHost', '') !== '') {
            try {
                $email = service('email');
                $email->setFrom((string) env('email.fromEmail', 'no-reply@whiskerdash.test'), 'Whisker Dash');
                $email->setTo($to);
                $email->setSubject($subject);
                $email->setMessage($body);

                return $email->send(false);
            } catch (\Throwable $e) {
                log_message('error', 'Mail failed: ' . $e->getMessage());
            }
        }

        $line = '[' . gmdate('c') . "] TO: {$to} | {$subject}\n{$body}\n----\n";
        @file_put_contents(WRITEPATH . 'logs/mail.log', $line, FILE_APPEND);

        return true;
    }
}
