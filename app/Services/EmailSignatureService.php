<?php

declare(strict_types=1);

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;

final class EmailSignatureService
{
    /**
     * Build the configured corporate signature in both HTML and plain-text formats.
     *
     * @return array{enabled: bool, html: string, text: string}
     */
    public static function buildSignature(): array
    {
        $enabled = (string)setting('email_sig_enabled', '1') === '1';
        if (!$enabled) {
            return ['enabled' => false, 'html' => '', 'text' => ''];
        }

        $closing   = trim((string)setting('email_sig_closing', 'Should you have any questions, please let me know.'));
        $name      = trim((string)setting('email_sig_name', (string)setting('wo_default_sig_name', 'Ashraful Alam Shihab')));
        $title     = trim((string)setting('email_sig_title', (string)setting('wo_default_sig_title', 'Senior Desktop and Product Support Specialist')));
        $company   = trim((string)setting('email_sig_company', 'NOOR INC'));
        $compColor = trim((string)setting('email_sig_company_color', '#cc0000'));
        if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $compColor)) {
            $compColor = '#cc0000';
        }
        $email     = trim((string)setting('email_sig_email', (string)setting('wo_default_sig_email', '')));
        $phone     = trim((string)setting('email_sig_phone', (string)setting('wo_default_sig_phone', '')));
        $extra     = trim((string)setting('email_sig_extra', ''));

        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

        // Plain-text version
        $txtLines = ['', '--'];
        if ($closing !== '') {
            $txtLines[] = $closing;
            $txtLines[] = '';
        }
        $txtLines[] = '----------------------------------------';
        if ($name !== '') {
            $txtLines[] = $name;
        }
        if ($title !== '') {
            $txtLines[] = $title;
        }
        if ($company !== '') {
            $txtLines[] = $company;
        }
        if ($email !== '') {
            $txtLines[] = 'Email | ' . $email;
        }
        if ($phone !== '') {
            $txtLines[] = 'Direct Line | ' . $phone;
        }
        if ($extra !== '') {
            $txtLines[] = $extra;
        }

        // Rich HTML version matching corporate email signature layout
        $htmlParts = [];
        $htmlParts[] = '<div style="margin-top:18px;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.45;color:#1f2937;">';
        $htmlParts[] = '<div style="color:#6b7280;">--</div>';
        if ($closing !== '') {
            $htmlParts[] = '<div style="margin:2px 0 12px 0;color:#111827;">' . nl2br($e($closing)) . '</div>';
        }
        $htmlParts[] = '<div style="border-top:1px dashed #6b7280;width:230px;margin:8px 0 8px 0;"></div>';
        if ($name !== '') {
            $htmlParts[] = '<div style="font-weight:700;color:#111827;font-size:13.5px;">' . $e($name) . '</div>';
        }
        if ($title !== '') {
            $htmlParts[] = '<div style="color:#1f2937;">' . $e($title) . '</div>';
        }
        if ($company !== '') {
            $htmlParts[] = '<div style="font-weight:700;color:' . $e($compColor) . ';letter-spacing:0.3px;margin:2px 0;">' . $e($company) . '</div>';
        }
        if ($email !== '') {
            $htmlParts[] = '<div style="color:#374151;">Email | <a href="mailto:' . $e($email) . '" style="color:#1155cc;text-decoration:underline;">' . $e($email) . '</a></div>';
        }
        if ($phone !== '') {
            $telHref = preg_replace('/[^0-9+]/', '', $phone) ?: $phone;
            $htmlParts[] = '<div style="color:#374151;">Direct Line | <a href="tel:' . $e($telHref) . '" style="color:#1155cc;text-decoration:underline;">' . $e($phone) . '</a></div>';
        }
        if ($extra !== '') {
            $htmlParts[] = '<div style="color:#4b5563;font-size:12px;margin-top:3px;">' . nl2br($e($extra)) . '</div>';
        }
        $htmlParts[] = '</div>';

        return [
            'enabled' => true,
            'html'    => implode('', $htmlParts),
            'text'    => implode("\n", $txtLines),
        ];
    }

    /**
     * Format a plain-text message body into clean HTML (with clickable URLs) and append
     * the global corporate email signature to both HTML Body and plain-text AltBody.
     */
    public static function applyToMailer(PHPMailer $mail, string $plainBody): void
    {
        $sig      = self::buildSignature();
        $cleanTxt = rtrim($plainBody);
        $fullText = $sig['enabled'] ? ($cleanTxt . "\n" . $sig['text']) : $cleanTxt;

        $escapedHtml = htmlspecialchars($cleanTxt, ENT_QUOTES, 'UTF-8');
        $linkedHtml  = preg_replace(
            '~(https?://[^\s<]+)~i',
            '<a href="$1" style="color:#1155cc;text-decoration:underline;">$1</a>',
            $escapedHtml
        ) ?? $escapedHtml;
        $bodyHtml = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13.5px;line-height:1.5;color:#111827;">'
            . nl2br($linkedHtml)
            . ($sig['enabled'] ? $sig['html'] : '')
            . '</div>';

        $mail->isHTML(true);
        $mail->Body    = $bodyHtml;
        $mail->AltBody = $fullText;
    }
}
