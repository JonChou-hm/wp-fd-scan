<?php
if (!defined('ABSPATH')) exit;

/**
 * One branded, mobile-friendly layout for every email this plugin sends.
 *
 * WPMM_Email_Template::mail() is a drop-in for wp_mail(): same arguments, same return value,
 * same recipients and subject. It only changes how the message looks:
 *  - an HTML fragment is placed inside the Silent Threads layout (logo band, ivory card, footer);
 *  - a plain-text message is escaped, its links made clickable, and placed in the same layout;
 *  - a complete HTML document (the downloadable security report) is sent as it is;
 *  - a plain-text copy is always attached (multipart/alternative) for clients that prefer it.
 */
class WPMM_Email_Template {

    const BG      = '#E8E1D5'; // Warm Ivory (website surface)
    const CARD    = '#FBF8F3';
    const RULE    = '#DED6C8';
    const INK     = '#111318'; // Obsidian
    const MUTED   = '#5E574C';
    const GOLD    = '#B58A45';
    const LINK    = '#702B38'; // Deep Burgundy

    public static function mail($to, $subject, $message, $headers = '', $attachments = []) {
        $headers = self::normalize_headers($headers);
        $message = (string) $message;
        $is_html = self::is_html($message, $headers);

        if ($is_html && preg_match('/<html[\s>]/i', $message)) {
            $html = $message; // complete document: already carries its own branding
            $text = self::html_to_text($message);
        } else {
            $inner = $is_html ? $message : self::text_to_html($message);
            $html  = self::wrap($inner, (string) $subject);
            $text  = $is_html ? self::html_to_text($message) : $message;
        }

        $headers = array_values(array_filter($headers, function ($h) { return stripos($h, 'content-type:') !== 0; }));
        $headers[] = 'Content-Type: text/html; charset=UTF-8';

        $alt = function ($phpmailer) use ($text) { $phpmailer->AltBody = $text; };
        add_action('phpmailer_init', $alt);
        $diag = class_exists('WPMM_Email_Diagnostics');
        if ($diag) WPMM_Email_Diagnostics::begin_send();
        try {
            $sent = wp_mail($to, $subject, $html, $headers, $attachments);
        } catch (\Throwable $e) {
            // wp_mail() only catches PHPMailer's own exceptions. Anything else (for example PHP 8 with mail()
            // disabled by the host, or an error inside a mail plugin) must not stop the scan, firewall task or
            // cron job that sent the alert: record it and report "not sent".
            $sent = false;
            if ($diag) WPMM_Email_Diagnostics::failed_with_error($to, $subject, $e);
        } finally {
            remove_action('phpmailer_init', $alt);
        }
        if (!$sent && $diag) WPMM_Email_Diagnostics::failed_without_reason($to, $subject);
        return $sent;
    }

    protected static function normalize_headers($headers) {
        if (is_array($headers)) return array_values(array_filter(array_map('strval', $headers), 'strlen'));
        $headers = trim((string) $headers);
        return $headers === '' ? [] : array_values(array_filter(array_map('trim', preg_split("/\r\n|\n|\r/", $headers)), 'strlen'));
    }

    protected static function is_html($message, array $headers) {
        foreach ($headers as $h) {
            if (stripos($h, 'content-type:') === 0) return stripos($h, 'text/html') !== false;
        }
        // Some callers switch to HTML with the wp_mail_content_type filter instead of a header.
        if (apply_filters('wp_mail_content_type', 'text/plain') === 'text/html') return true;
        return (bool) preg_match('/^\s*<(?:!doctype|html|div|table|p|h[1-6])\b/i', $message);
    }

    public static function logo_url() {
        return WPMM_PLUGIN_URL . 'assets/brand/logo-email.png';
    }

    /** Plain text -> safe HTML: escaped, paragraphs kept, links clickable, one-time codes enlarged. */
    public static function text_to_html($text) {
        $text = str_replace(["\r\n", "\r"], "\n", trim((string) $text));
        $out = '';
        foreach (preg_split("/\n{2,}/", $text) as $para) {
            $trim = trim($para);
            if ($trim === '') continue;
            // A one-time code, alone or after a short label ("Your verification code is: 123456"), is shown large.
            if (preg_match('/^(?:(.{1,80}?:)\s*)?([A-Z0-9]{4,10})$/', $trim, $cm) && preg_match('/\d/', $cm[2])) {
                if (!empty($cm[1])) $out .= '<p style="margin:0 0 8px;">' . esc_html($cm[1]) . '</p>';
                $out .= '<p style="margin:6px 0 18px;"><span style="display:inline-block;padding:12px 20px;background:#F1EBE1;border:1px solid ' . self::RULE . ';border-radius:10px;font:700 26px/1 \'Courier New\',monospace;letter-spacing:.24em;color:' . self::INK . ';">' . esc_html($cm[2]) . '</span></p>';
                continue;
            }
            $html = make_clickable(nl2br(esc_html($para), false));
            $html = str_replace('<a href=', '<a style="color:' . self::LINK . ';word-break:break-all;" href=', $html);
            $out .= '<p style="margin:0 0 14px;">' . $html . '</p>';
        }
        return $out;
    }

    public static function html_to_text($html) {
        $html = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#is', '', (string) $html);
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#</(p|div|tr|h[1-6]|li|table)>#i', "\n", $html);
        $html = preg_replace('#</t[dh]>#i', "\t", $html);
        $text = html_entity_decode(wp_strip_all_tags($html, false), ENT_QUOTES, 'UTF-8');
        $text = preg_replace("/[ \t]+\n/", "\n", $text);
        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Data tables (tables with a header row) keep their desktop layout on phones and scroll sideways
     * instead of squeezing every column into a few characters per line. Layout tables are left alone.
     */
    public static function scrollable_tables($html) {
        $out = preg_replace_callback('#<table\b((?:(?!<table\b|</table>).)*?<th\b(?:(?!<table\b).)*?</table>)#is', function ($m) {
            $table = '<table' . $m[1];
            if (preg_match('#^<table\b[^>]*\bstyle="#i', $table)) {
                $table = preg_replace('#^(<table\b[^>]*\bstyle=")#i', '$1min-width:540px; ', $table, 1);
            } else {
                $table = preg_replace('#^<table\b#i', '<table style="min-width:540px;"', $table, 1);
            }
            $table = preg_replace('#<th\b(?![^>]*white-space)([^>]*?)style="#i', '<th$1style="white-space:nowrap; ', $table);
            return '<div class="stx-hint" style="display:none; font-size:11px; color:#5E574C; margin:0 0 4px;">Swipe sideways to see every column &rarr;</div>'
                . '<div class="stx-scroll" style="overflow-x:auto; -webkit-overflow-scrolling:touch; max-width:100%;">' . $table . '</div>';
        }, (string) $html);
        return $out === null ? (string) $html : $out;
    }

    public static function wrap($inner, $subject = '') {
        $inner     = self::scrollable_tables($inner);
        $site      = home_url();
        $site_host = wp_parse_url($site, PHP_URL_HOST) ?: $site;
        $font      = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
        $pre       = esc_html(wp_strip_all_tags($subject));

        return '<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="color-scheme" content="light only"><meta name="supported-color-schemes" content="light">
<title>' . $pre . '</title>
<style>
body{margin:0;padding:0;background:' . self::BG . ';-webkit-text-size-adjust:100%;}
img{border:0;outline:none;text-decoration:none;}
a{color:' . self::LINK . ';}
.stx-body table{width:100% !important;max-width:100% !important;}
.stx-body td,.stx-body th{word-break:break-word;}
.stx-body code{word-break:break-all;}
@media only screen and (max-width:620px){
  .stx-outer{padding:0 !important;}
  .stx-card{border-radius:0 !important;border-left:0 !important;border-right:0 !important;}
  .stx-pad{padding-left:18px !important;padding-right:18px !important;}
  .stx-logo{width:190px !important;}
  .stx-body{font-size:15px !important;}
  .stx-body th,.stx-body td{padding-left:4px !important;padding-right:4px !important;}
  .stx-body .stx-scroll th,.stx-body .stx-scroll td{padding-left:8px !important;padding-right:8px !important;}
  .stx-body .stx-hint{display:block !important;}
}
.stx-body .stx-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%;}
.stx-body .stx-scroll>table{width:100% !important;min-width:540px !important;max-width:none !important;}
.stx-body .stx-scroll th{white-space:nowrap;}
.stx-body .stx-scroll td{vertical-align:top;}
</style></head>
<body style="margin:0;padding:0;background:' . self::BG . ';">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">' . $pre . '</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="table-layout:fixed;background:' . self::BG . ';">
<tr><td align="center" class="stx-outer" style="padding:28px 12px;">
<table role="presentation" class="stx-card" width="600" cellpadding="0" cellspacing="0" border="0" style="table-layout:fixed;width:100%;max-width:600px;background:' . self::CARD . ';border:1px solid ' . self::RULE . ';border-radius:14px;overflow:hidden;">
<tr><td class="stx-pad" style="background:' . self::INK . ';padding:20px 28px;">
<img class="stx-logo" src="' . esc_url(self::logo_url()) . '" width="230" alt="Silent Threads" style="display:block;width:230px;max-width:100%;height:auto;color:' . self::BG . ';font:700 20px ' . $font . ';">
</td></tr>
<tr><td style="height:3px;line-height:3px;font-size:0;background:' . self::GOLD . ';">&nbsp;</td></tr>
<tr><td class="stx-pad stx-body" style="padding:26px 28px 24px;font-family:' . $font . ';font-size:15px;line-height:1.6;color:' . self::INK . ';">
' . $inner . '
</td></tr>
<tr><td class="stx-pad" style="padding:16px 28px 22px;border-top:1px solid ' . self::RULE . ';font-family:' . $font . ';font-size:12px;line-height:1.55;color:' . self::MUTED . ';">
Sent by Silent Threads Security on <a href="' . esc_url($site) . '" style="color:' . self::LINK . ';">' . esc_html($site_host) . '</a>.
</td></tr>
</table>
</td></tr></table>
</body></html>';
    }
}
