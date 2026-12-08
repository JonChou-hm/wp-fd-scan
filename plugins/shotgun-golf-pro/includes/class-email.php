<?php
/**
 * Institutional Email Template Engine & 501(c)(3) Tax Receipt Generator
 *
 * Provides a responsive, Outlook-bulletproof HTML email framework with
 * IRS-compliant Quid Pro Quo tax substantiation, table-based rendering,
 * and high-contrast print layouts for Shotgun Golf Pro.
 *
 * @package Shotgun_Golf_Pro
 */

defined('ABSPATH') || exit;

class WP_Charity_Golf_Email {

    /**
     * Primary Brand Default Color (Masters Pine)
     */
    const MASTER_PINE = '#123e25';

    /**
     * Accent Brand Default Color (Championship Gold)
     */
    const CHAMPIONSHIP_GOLD = '#c99738';

    /**
     * Render a complete institutional HTML email document
     *
     * @param array $args Email render arguments:
     *   - event_id: (int) Associated golf_event post ID.
     *   - preheader: (string) Inbox preview text.
     *   - title: (string) Header title or main heading.
     *   - content_html: (string) Inner body HTML markup.
     *   - show_header: (bool) Whether to render event/org header (default: true).
     *   - show_footer: (bool) Whether to render institutional footer (default: true).
     *   - footer_note: (string) Custom footer disclaimer or guidance note.
     *   - org_name: (string) Organization name override.
     *   - primary_color: (string) Hex primary color override.
     *   - accent_color: (string) Hex accent color override.
     *   - event_title: (string) Event title override.
     *   - event_date: (string) Formatted date override.
     *   - course_name: (string) Venue/course name override.
     *   - course_address: (string) Venue address override.
     * @return string Fully assembled HTML document.
     */
    public static function render(array $args): string {
        $event_id    = (int) ($args['event_id'] ?? 0);
        $settings    = get_option('shotgun_pro_golf_settings', []);

        // Resolve colors
        $colors   = $event_id ? WP_Charity_Golf_CPT::get_event_colors($event_id) : [];
        $primary  = !empty($args['primary_color']) ? sanitize_hex_color($args['primary_color']) : ($colors['primary'] ?? self::MASTER_PINE);
        $accent   = !empty($args['accent_color']) ? sanitize_hex_color($args['accent_color']) : ($colors['accent'] ?? self::CHAMPIONSHIP_GOLD);
        if (!$primary) {
            $primary = self::MASTER_PINE;
        }
        if (!$accent) {
            $accent = self::CHAMPIONSHIP_GOLD;
        }

        // Resolve Organization Branding
        $org_name = !empty($args['org_name'])
            ? sanitize_text_field($args['org_name'])
            : WP_Charity_Golf_CPT::get_organization_name($event_id);
        $org_logo = WP_Charity_Golf_CPT::get_organization_logo($event_id);
        $cobrand  = class_exists('WP_Charity_Golf_CPT') && method_exists('WP_Charity_Golf_CPT', 'get_title_sponsor_cobrand')
            ? WP_Charity_Golf_CPT::get_title_sponsor_cobrand($event_id)
            : null;

        // Resolve Event Metadata
        $event_title = !empty($args['event_title']) ? $args['event_title'] : '';
        $event_date  = !empty($args['event_date']) ? $args['event_date'] : '';
        $course_name = !empty($args['course_name']) ? $args['course_name'] : '';

        if ($event_id && empty($event_title)) {
            $event_title = get_the_title($event_id) ?: __('Charity Golf Tournament', 'shotgun-golf-pro');
        }
        if ($event_id && empty($event_date)) {
            $raw_date = get_post_meta($event_id, '_golf_event_date', true);
            $event_date = $raw_date ? date_i18n('l, F j, Y', strtotime($raw_date)) : '';
        }
        if ($event_id && empty($course_name)) {
            $course_name = get_post_meta($event_id, '_golf_course_name', true);
        }

        $preheader    = !empty($args['preheader']) ? sanitize_text_field($args['preheader']) : '';
        $title        = !empty($args['title']) ? sanitize_text_field($args['title']) : $event_title;
        $content_html = $args['content_html'] ?? '';
        $show_header  = $args['show_header'] ?? true;
        $show_footer  = $args['show_footer'] ?? true;
        $footer_note  = !empty($args['footer_note']) ? $args['footer_note'] : '';

        // Event venue line
        $meta_line_items = [];
        if (!empty($event_date)) {
            $meta_line_items[] = esc_html($event_date);
        }
        if (!empty($course_name)) {
            $meta_line_items[] = esc_html($course_name);
        }
        $meta_line_html = implode(' &bull; ', $meta_line_items);

        // Preheader invisible padding to prevent email clients from pulling body text
        $preheader_spacer = str_repeat('&#847;&zwnj;&nbsp;', 35);

        ob_start();
        ?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" lang="en">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta http-equiv="X-UA-Compatible" content="IE=edge" />
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no" />
    <title><?php echo esc_html($title); ?></title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:AllowPNG/>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style type="text/css">
        body, table, td, p, a, li, blockquote {
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }
        table, td {
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
            border-collapse: collapse;
        }
        img {
            -ms-interpolation-mode: bicubic;
            border: 0;
            height: auto;
            line-height: 100%;
            outline: none;
            text-decoration: none;
        }
        body {
            margin: 0 !important;
            padding: 0 !important;
            width: 100% !important;
            background-color: #f4f6f8;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            color: #334155;
            -webkit-font-smoothing: antialiased;
        }
        a {
            color: <?php echo esc_attr($primary); ?>;
            text-decoration: underline;
        }
        @media screen and (max-width: 600px) {
            .email-shell {
                width: 100% !important;
                max-width: 100% !important;
            }
            .mobile-p-20 {
                padding: 20px 16px !important;
            }
            .mobile-p-24 {
                padding: 24px 18px !important;
            }
            .mobile-stack {
                display: block !important;
                width: 100% !important;
                box-sizing: border-box !important;
            }
            .mobile-stack-pad {
                padding-bottom: 12px !important;
            }
            .mobile-text-center {
                text-align: center !important;
            }
            .mobile-hide {
                display: none !important;
            }
        }
        @media print {
            body {
                background: #ffffff !important;
                color: #000000 !important;
                font-size: 10.5pt !important;
                padding: 0 !important;
            }
            .email-shell {
                max-width: 100% !important;
                width: 100% !important;
                border: none !important;
                box-shadow: none !important;
            }
            .email-card {
                border: none !important;
                box-shadow: none !important;
                padding: 0 !important;
            }
            .tax-receipt-box {
                background: #ffffff !important;
                border: 2px solid #0f172a !important;
                break-inside: avoid;
                page-break-inside: avoid;
                margin: 12pt 0 !important;
                padding: 16pt !important;
            }
            .tax-badge {
                background: #ffffff !important;
                color: #0f172a !important;
                border: 1px solid #0f172a !important;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body style="margin:0; padding:24px 12px; background-color:#f4f6f8; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing:antialiased;">

    <?php if ($preheader) : ?>
    <!-- Hidden Preheader Preview Text -->
    <div style="display:none; font-size:1px; color:#f4f6f8; line-height:1px; max-height:0px; max-width:0px; opacity:0; overflow:hidden; mso-hide:all;">
        <?php echo esc_html($preheader); ?>
        <?php echo $preheader_spacer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <?php endif; ?>

    <!-- Outer Presentation Wrapper -->
    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#f4f6f8;">
        <tr>
            <td align="center" style="padding:12px 0 32px 0;">
                
                <!--[if (gte mso 9)|(IE)]>
                <table role="presentation" width="600" align="center" style="border-collapse:collapse;mso-table-lspace:0pt;mso-table-rspace:0pt;border:0;">
                <tr><td align="center">
                <![endif]-->

                <table role="presentation" class="email-shell" width="100%" border="0" cellspacing="0" cellpadding="0" style="max-width:600px; background-color:#ffffff; border-radius:12px; overflow:hidden; border:1px solid #e2e8f0; box-shadow:0 4px 16px rgba(15,23,42,0.06);">
                    
                    <?php if ($show_header) : ?>
                    <!-- Institutional Header Bar -->
                    <tr>
                        <td style="background-color:<?php echo esc_attr($primary); ?>; padding:32px 28px; text-align:center; border-bottom:4px solid <?php echo esc_attr($accent); ?>;" class="mobile-p-24">
                            
                            <?php if (!empty($cobrand)) : ?>
                            <table role="presentation" align="center" border="0" cellspacing="0" cellpadding="0" style="margin:0 auto 14px;">
                                <tr>
                                    <td align="center" valign="middle" style="padding:0 10px;">
                                        <?php if (!empty($org_logo)) : ?>
                                            <img src="<?php echo esc_url($org_logo); ?>" alt="<?php echo esc_attr($org_name); ?>" style="max-height:50px; max-width:200px; height:auto; display:block; border:0;" />
                                        <?php else : ?>
                                            <span style="color:<?php echo esc_attr($accent); ?>; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1.2px;"><?php echo esc_html($org_name); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td align="center" valign="middle" style="color:<?php echo esc_attr($accent); ?>; font-size:16px; font-weight:800; padding:0 6px;">&times;</td>
                                    <td align="center" valign="middle" style="padding:0 10px; text-align:center;">
                                        <div style="color:<?php echo esc_attr($accent); ?>; font-size:9px; font-weight:800; text-transform:uppercase; letter-spacing:1.2px; margin-bottom:4px;"><?php esc_html_e('Presented by', 'shotgun-golf-pro'); ?></div>
                                        <?php if (!empty($cobrand['logo_url'])) : ?>
                                            <img src="<?php echo esc_url($cobrand['logo_url']); ?>" alt="<?php echo esc_attr($cobrand['name']); ?>" style="max-height:38px; max-width:160px; height:auto; display:inline-block; border:0;" />
                                        <?php elseif (!empty($cobrand['name'])) : ?>
                                            <span style="color:#ffffff; font-size:14px; font-weight:800;"><?php echo esc_html($cobrand['name']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            </table>
                            <?php elseif (!empty($org_logo)) : ?>
                            <div style="margin-bottom:12px;">
                                <img src="<?php echo esc_url($org_logo); ?>" alt="<?php echo esc_attr($org_name); ?>" style="max-height:50px; max-width:240px; height:auto; display:inline-block; border:0; vertical-align:middle;" />
                            </div>
                            <?php else : ?>
                            <div style="color:<?php echo esc_attr($accent); ?>; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:1.2px; margin-bottom:8px;">
                                <?php echo esc_html($org_name); ?>
                            </div>
                            <?php endif; ?>

                            <h1 style="color:#ffffff; margin:0 0 10px; font-size:23px; font-weight:800; line-height:1.28; letter-spacing:-0.2px;">
                                <?php echo esc_html($title); ?>
                            </h1>

                            <?php if (!empty($meta_line_html)) : ?>
                            <div style="color:#e2e8f0; font-size:13px; font-weight:500; line-height:1.4;">
                                <?php echo $meta_line_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                            </div>
                            <?php endif; ?>

                        </td>
                    </tr>
                    <?php endif; ?>

                    <!-- Body Content Card -->
                    <tr>
                        <td class="email-card mobile-p-20" style="padding:32px 28px; background-color:#ffffff; font-size:15px; line-height:1.6; color:#334155;">
                            <?php echo $content_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        </td>
                    </tr>

                    <?php if ($show_footer) : ?>
                    <!-- Institutional Footer -->
                    <tr>
                        <td style="background-color:#f8fafc; padding:24px 28px; text-align:center; font-size:12px; color:#64748b; border-top:1px solid #e2e8f0; line-height:1.6;" class="mobile-p-20">
                            
                            <?php if (!empty($footer_note)) : ?>
                            <p style="margin:0 0 10px; font-size:12px; color:#475569;">
                                <?php echo esc_html($footer_note); ?>
                            </p>
                            <?php endif; ?>

                            <p style="margin:0 0 6px; font-weight:600; color:#334155;">
                                <?php echo esc_html($org_name); ?>
                            </p>

                            <p style="margin:0 0 14px; font-size:11px; color:#94a3b8;">
                                <?php esc_html_e('This is an official transactional notification and substantiation record issued for tournament operations.', 'shotgun-golf-pro'); ?>
                            </p>

                            <div style="padding-top:12px; border-top:1px solid #e2e8f0; font-size:11px; color:#94a3b8;" class="no-print">
                                <?php
                                printf(
                                    /* translators: %s: Plugin home link */
                                    esc_html__('Powered by %s &bull; Turnkey Charity Golf Tournament Management', 'shotgun-golf-pro'),
                                    '<a href="https://www.shotgungolfpro.com" target="_blank" style="color:#64748b; font-weight:600; text-decoration:none;">Shotgun Golf Pro</a>'
                                );
                                ?>
                            </div>

                        </td>
                    </tr>
                    <?php endif; ?>

                </table>

                <!--[if (gte mso 9)|(IE)]>
                </td></tr>
                </table>
                <![endif]-->

            </td>
        </tr>
    </table>

</body>
</html>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Dispatch an HTML email with automatic plain-text multipart alternative
     *
     * @param string|array $to Recipient email address or list of addresses.
     * @param string       $subject Subject line.
     * @param string       $html_body Complete HTML email content.
     * @param array        $attachments Optional file attachments.
     * @param array        $custom_headers Optional extra headers.
     * @return bool True if wp_mail accepted the dispatch.
     */
    public static function send($to, string $subject, string $html_body, array $attachments = [], array $custom_headers = []): bool {
        if (empty($to)) {
            return false;
        }

        $headers = array_merge([
            'Content-Type: text/html; charset=UTF-8',
        ], $custom_headers);

        $plain_text = self::html_to_plain_text($html_body);

        $alt_body_hook = function ($phpmailer) use ($plain_text) {
            $phpmailer->AltBody = $plain_text;
        };

        add_action('phpmailer_init', $alt_body_hook);
        $sent = wp_mail($to, $subject, $html_body, $headers, $attachments);
        remove_action('phpmailer_init', $alt_body_hook);

        return (bool) $sent;
    }

    /**
     * Convert rich HTML email to clean, legible plain text
     *
     * @param string $html HTML email body.
     * @return string Plain-text alternative.
     */
    public static function html_to_plain_text(string $html): string {
        // Strip style and script blocks completely
        $text = preg_replace('/<(style|script)[^>]*?>.*?<\/\\1>/si', '', $html);

        // Convert common structural tags to meaningful whitespace
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text);
        $text = preg_replace('/<\/(p|div|tr|h[1-6])>/i', "\n\n", $text);
        $text = preg_replace('/<\/(td|th)>/i', "\t", $text);
        $text = preg_replace('/<hr[^>]*?>/i', "\n----------------------------------------\n", $text);

        // Convert links: <a href="url">text</a> => text (url)
        $text = preg_replace_callback('/<a\s+[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/si', function ($matches) {
            $url  = trim($matches[1]);
            $label = trim(wp_strip_all_tags($matches[2]));
            if (empty($label) || $label === $url) {
                return $url;
            }
            return "{$label} ({$url})";
        }, $text);

        // Strip remaining tags
        $text = wp_strip_all_tags($text);

        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Normalize multiple blank lines to at most 2
        $text = preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }

    /**
     * Render a bulletproof Outlook/MSO compatible CTA button
     *
     * @param string $label Button text.
     * @param string $url Destination URL.
     * @param array  $options Styling options (color, text_color, border_color, align, width).
     * @return string Button markup.
     */
    public static function button(string $label, string $url, array $options = []): string {
        $color        = sanitize_hex_color($options['color'] ?? '') ?: self::MASTER_PINE;
        $text_color   = sanitize_hex_color($options['text_color'] ?? '') ?: '#ffffff';
        $border_color = sanitize_hex_color($options['border_color'] ?? '') ?: self::CHAMPIONSHIP_GOLD;
        $align        = in_array($options['align'] ?? '', ['left', 'right', 'center'], true) ? $options['align'] : 'center';
        $full_width   = !empty($options['full_width']);
        $width        = (int) ($options['width'] ?? 260);

        $table_align = 'margin:0 auto;';
        if ($align === 'left') {
            $table_align = 'margin:0 0;';
        } elseif ($align === 'right') {
            $table_align = 'margin:0 0 0 auto;';
        }

        ob_start();
        ?>
        <div style="text-align:<?php echo esc_attr($align); ?>; margin:24px 0;" class="no-print">
            <!--[if mso]>
            <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="<?php echo esc_url($url); ?>" style="height:48px;v-text-anchor:middle;width:<?php echo (int) $width; ?>px;" arcsize="18%" stroke="t" strokecolor="<?php echo esc_attr($border_color); ?>" fillcolor="<?php echo esc_attr($color); ?>">
                <w:anchorlock/>
                <center style="color:<?php echo esc_attr($text_color); ?>;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;font-weight:bold;">
                    <?php echo esc_html($label); ?>
                </center>
            </v:roundrect>
            <![endif]-->
            <!--[if !mso]><!-->
            <table role="presentation" border="0" cellspacing="0" cellpadding="0" style="<?php echo esc_attr($table_align); ?><?php echo $full_width ? 'width:100%;' : ''; ?>">
                <tr>
                    <td align="center" style="border-radius:8px; background-color:<?php echo esc_attr($color); ?>; border:2px solid <?php echo esc_attr($border_color); ?>; box-shadow:0 3px 6px rgba(15,23,42,0.12);">
                        <a href="<?php echo esc_url($url); ?>" target="_blank" style="display:inline-block; padding:13px 28px; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; font-size:15px; font-weight:700; color:<?php echo esc_attr($text_color); ?>; text-decoration:none; border-radius:6px; letter-spacing:0.3px; line-height:1.2; text-align:center; <?php echo $full_width ? 'width:100%; box-sizing:border-box;' : ''; ?>">
                            <?php echo esc_html($label); ?>
                        </a>
                    </td>
                </tr>
            </table>
            <!--<![endif]-->
        </div>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Render an institutional status badge
     *
     * @param string $text Badge label.
     * @param string $type Status variant ('success', 'warning', 'info', 'neutral').
     * @return string Badge HTML.
     */
    public static function badge(string $text, string $type = 'success'): string {
        $styles = [
            'success' => 'background:#dcfce7; color:#166534; border:1px solid #86efac;',
            'warning' => 'background:#fef3c7; color:#92400e; border:1px solid #fde68a;',
            'info'    => 'background:#eff6ff; color:#1e40af; border:1px solid #bfdbfe;',
            'neutral' => 'background:#f1f5f9; color:#475569; border:1px solid #cbd5e1;',
        ];
        $style = $styles[$type] ?? $styles['neutral'];

        return '<span class="tax-badge" style="display:inline-block; ' . esc_attr($style) . ' font-size:11px; font-weight:800; letter-spacing:0.5px; text-transform:uppercase; padding:4px 12px; border-radius:14px; line-height:1.4;">' . esc_html($text) . '</span>';
    }

    /**
     * Render a highlighted callout box
     *
     * @param string $html Content inside the callout.
     * @param string $type Variant ('info', 'warning', 'success', 'gold').
     * @return string Callout HTML.
     */
    public static function callout(string $html, string $type = 'info'): string {
        $presets = [
            'info'    => 'background:#eff6ff; border:1px solid #bfdbfe; border-left:4px solid #3b82f6; color:#1e3a8a;',
            'warning' => 'background:#fffbeb; border:1px solid #fde68a; border-left:4px solid #f59e0b; color:#78350f;',
            'success' => 'background:#f0fdf4; border:1px solid #bbf7d0; border-left:4px solid #10b981; color:#065f46;',
            'gold'    => 'background:#fdfcf7; border:1px solid #e7e2d4; border-left:4px solid #c99738; color:#44403c;',
        ];
        $style = $presets[$type] ?? $presets['info'];

        return '<div style="' . esc_attr($style) . ' border-radius:8px; padding:16px 18px; margin:20px 0; font-size:14px; line-height:1.5;">' . $html . '</div>';
    }

    /**
     * Render an itemized line items table
     *
     * @param array  $items List of items: [['title' => '', 'subtitle' => '', 'amount' => 0.0, 'highlight' => false]].
     * @param float  $total Total calculated sum.
     * @param string $total_label Label for total row (e.g. 'Total Paid', 'Total Due').
     * @param string $primary Hex primary color.
     * @return string Table markup.
     */
    public static function line_items(array $items, float $total, string $total_label = 'Total Paid', string $primary = self::MASTER_PINE): string {
        $primary = sanitize_hex_color($primary) ?: self::MASTER_PINE;

        ob_start();
        ?>
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color:#ffffff; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden; margin:20px 0;">
            <thead>
                <tr style="background-color:#f8fafc; border-bottom:1px solid #e2e8f0;">
                    <th align="left" style="padding:10px 14px; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.5px;">
                        <?php esc_html_e('Description / Package Tier', 'shotgun-golf-pro'); ?>
                    </th>
                    <th align="right" style="padding:10px 14px; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:0.5px;">
                        <?php esc_html_e('Amount', 'shotgun-golf-pro'); ?>
                    </th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item) : 
                    $is_hl = !empty($item['highlight']);
                    $row_color = $is_hl ? '#047857' : '#1e293b';
                ?>
                <tr>
                    <td align="left" style="padding:12px 14px; border-bottom:1px solid #f1f5f9; font-size:14px; color:<?php echo esc_attr($row_color); ?>;">
                        <strong><?php echo esc_html($item['title'] ?? ''); ?></strong>
                        <?php if (!empty($item['subtitle'])) : ?>
                        <div style="font-size:12px; color:<?php echo $is_hl ? '#065f46' : '#64748b'; ?>; margin-top:2px;">
                            <?php echo esc_html($item['subtitle']); ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td align="right" style="padding:12px 14px; border-bottom:1px solid #f1f5f9; font-size:14px; font-weight:700; color:<?php echo esc_attr($row_color); ?>; white-space:nowrap;">
                        $<?php echo number_format((float) ($item['amount'] ?? 0), 2); ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background-color:#f8fafc;">
                    <td align="left" style="padding:14px; font-size:15px; font-weight:800; color:<?php echo esc_attr($primary); ?>; border-top:2px solid #cbd5e1;">
                        <?php echo esc_html($total_label); ?>
                    </td>
                    <td align="right" style="padding:14px; font-size:17px; font-weight:800; color:<?php echo esc_attr($primary); ?>; border-top:2px solid #cbd5e1; white-space:nowrap;">
                        $<?php echo number_format($total, 2); ?>
                    </td>
                </tr>
            </tfoot>
        </table>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Render the formal 501(c)(3) Quid Pro Quo Tax Substantiation Receipt Block
     *
     * Fully complies with IRS Section 170(f)(8) and Section 6115 requirements for
     * charitable contributions involving recreational golf privileges and meals.
     *
     * @param array $data Tax receipt metadata:
     *   - org_name: Legal name of the 501(c)(3) entity.
     *   - ein: Federal Tax Identification Number.
     *   - receipt_number: Registration or order reference ID.
     *   - donor_name: Name of contributing individual or entity.
     *   - donor_company: Optional corporate entity name.
     *   - date: Formatted contribution date.
     *   - payment_method: Payment method description (e.g. 'Stripe Credit Card', 'Check #1234').
     *   - total_contributed: Total gross funds received (float).
     *   - total_fmv: Total fair market value of goods & services provided (float).
     *   - deductible_amount: Net charitable contribution (float).
     *   - fmv_breakdown: Optional list of itemized FMV components.
     *   - disclosure_statement: Custom or statutory disclosure text.
     *   - status: Payment status ('paid' or 'pending_check').
     *   - primary_color: Hex color.
     *   - accent_color: Hex color.
     * @return string Fully styled IRS-compliant receipt HTML.
     */
    public static function tax_receipt(array $data): string {
        $settings     = get_option('shotgun_pro_golf_settings', []);
        $primary      = sanitize_hex_color($data['primary_color'] ?? '') ?: self::MASTER_PINE;
        $accent       = sanitize_hex_color($data['accent_color'] ?? '') ?: self::CHAMPIONSHIP_GOLD;

        $org_name     = !empty($data['org_name']) ? $data['org_name'] : (!empty($settings['tax_org_name']) ? $settings['tax_org_name'] : get_bloginfo('name'));
        $ein          = !empty($data['ein']) ? $data['ein'] : ($settings['tax_ein'] ?? '');
        $receipt_no   = $data['receipt_number'] ?? '';
        $donor_name   = $data['donor_name'] ?? __('Supporter', 'shotgun-golf-pro');
        $donor_comp   = $data['donor_company'] ?? '';
        $date_issued  = !empty($data['date']) ? $data['date'] : date_i18n(get_option('date_format'));
        $pay_method   = $data['payment_method'] ?? __('Electronic Payment', 'shotgun-golf-pro');
        $status       = $data['status'] ?? 'paid';

        $total_gross  = (float) ($data['total_contributed'] ?? 0.0);
        $total_fmv    = (float) ($data['total_fmv'] ?? 0.0);
        $deductible   = (float) ($data['deductible_amount'] ?? max(0.0, $total_gross - $total_fmv));
        $fmv_items    = !empty($data['fmv_breakdown']) && is_array($data['fmv_breakdown']) ? $data['fmv_breakdown'] : [];

        // Statutory Disclosure Text
        $disclosure = !empty($data['disclosure_statement'])
            ? $data['disclosure_statement']
            : (!empty($settings['tax_disclosure_notes'])
                ? $settings['tax_disclosure_notes']
                : __('In accordance with Internal Revenue Code Section 170(f)(8) and Section 6115, no goods or services were provided in exchange for this contribution other than the recreational greens privileges and tournament luncheon described herein. Retain this official receipt for federal income tax purposes.', 'shotgun-golf-pro'));

        ob_start();
        ?>
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" class="tax-receipt-box" style="background-color:#fdfbf7; border:2px dashed <?php echo esc_attr($accent); ?>; border-radius:10px; margin:28px 0; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
            <tr>
                <td style="padding:24px 22px;">

                    <!-- Receipt Header & Status Badge -->
                    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="border-bottom:1px solid #e7e0cc; padding-bottom:14px; margin-bottom:18px;">
                        <tr>
                            <td align="left" valign="middle" class="mobile-stack mobile-stack-pad">
                                <div style="font-size:11px; font-weight:800; color:<?php echo esc_attr($accent); ?>; text-transform:uppercase; letter-spacing:1px; margin-bottom:4px;">
                                    <?php esc_html_e('Official Tax Substantiation', 'shotgun-golf-pro'); ?>
                                </div>
                                <h2 style="margin:0; font-size:17px; font-weight:800; color:<?php echo esc_attr($primary); ?>; line-height:1.2;">
                                    <?php esc_html_e('501(c)(3) Quid Pro Quo Donation Receipt', 'shotgun-golf-pro'); ?>
                                </h2>
                            </td>
                            <td align="right" valign="middle" class="mobile-stack mobile-text-center">
                                <?php if ($status === 'paid') : ?>
                                    <span style="display:inline-block; background:#dcfce7; color:#166534; border:1px solid #86efac; font-size:11px; font-weight:800; letter-spacing:0.5px; text-transform:uppercase; padding:4px 12px; border-radius:14px;">
                                        &#10003; <?php esc_html_e('Tax Record &bull; Paid in Full', 'shotgun-golf-pro'); ?>
                                    </span>
                                <?php else : ?>
                                    <span style="display:inline-block; background:#fef3c7; color:#92400e; border:1px solid #fde68a; font-size:11px; font-weight:800; letter-spacing:0.5px; text-transform:uppercase; padding:4px 12px; border-radius:14px;">
                                        <?php esc_html_e('Pledge &bull; Payment Pending', 'shotgun-golf-pro'); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>

                    <!-- Entity & Contributor Identification Grid -->
                    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin-bottom:20px;">
                        <tr>
                            <td width="55%" align="left" valign="top" class="mobile-stack mobile-stack-pad" style="font-size:13px; color:#44403c; line-height:1.5;">
                                <div style="font-size:10px; font-weight:700; text-transform:uppercase; color:#78716c; letter-spacing:0.5px; margin-bottom:2px;">
                                    <?php esc_html_e('Charitable Organization', 'shotgun-golf-pro'); ?>
                                </div>
                                <strong style="font-size:14px; color:#1c1917;"><?php echo esc_html($org_name); ?></strong>
                                <?php if (!empty($ein)) : ?>
                                <div><?php esc_html_e('Federal Tax ID (EIN):', 'shotgun-golf-pro'); ?> <strong style="font-family:monospace;"><?php echo esc_html($ein); ?></strong></div>
                                <?php endif; ?>
                                <div style="font-size:11px; color:#78716c;"><?php esc_html_e('Tax-exempt under IRC Section 501(c)(3)', 'shotgun-golf-pro'); ?></div>
                            </td>
                            <td width="45%" align="left" valign="top" class="mobile-stack" style="font-size:13px; color:#44403c; line-height:1.5;">
                                <div style="font-size:10px; font-weight:700; text-transform:uppercase; color:#78716c; letter-spacing:0.5px; margin-bottom:2px;">
                                    <?php esc_html_e('Donor / Contributor', 'shotgun-golf-pro'); ?>
                                </div>
                                <strong style="font-size:14px; color:#1c1917;"><?php echo esc_html($donor_name); ?></strong>
                                <?php if (!empty($donor_comp)) : ?>
                                <div><?php echo esc_html($donor_comp); ?></div>
                                <?php endif; ?>
                                <div><?php esc_html_e('Date:', 'shotgun-golf-pro'); ?> <?php echo esc_html($date_issued); ?></div>
                                <?php if (!empty($receipt_no)) : ?>
                                <div><?php esc_html_e('Receipt #:', 'shotgun-golf-pro'); ?> <strong>#<?php echo esc_html((string) $receipt_no); ?></strong></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    </table>

                    <!-- 3-Column Quid Pro Quo Highlight Box -->
                    <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background:#ffffff; border:1px solid #e7e0cc; border-radius:8px; margin-bottom:20px; overflow:hidden;">
                        <tr>
                            <!-- Total Paid -->
                            <td width="33%" align="center" valign="middle" class="mobile-stack mobile-stack-pad" style="padding:14px 10px; border-right:1px solid #f1ece1;">
                                <div style="font-size:10px; font-weight:700; color:#78716c; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:4px;">
                                    <?php esc_html_e('Total Contribution', 'shotgun-golf-pro'); ?>
                                </div>
                                <div style="font-size:18px; font-weight:800; color:#1c1917;">
                                    $<?php echo number_format($total_gross, 2); ?>
                                </div>
                                <div style="font-size:10px; color:#78716c; margin-top:2px;">
                                    <?php echo esc_html($pay_method); ?>
                                </div>
                            </td>

                            <!-- Fair Market Value -->
                            <td width="33%" align="center" valign="middle" class="mobile-stack mobile-stack-pad" style="padding:14px 10px; border-right:1px solid #f1ece1;">
                                <div style="font-size:10px; font-weight:700; color:#78716c; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:4px;">
                                    <?php esc_html_e('Goods / Meals (FMV)', 'shotgun-golf-pro'); ?>
                                </div>
                                <div style="font-size:18px; font-weight:800; color:#64748b;">
                                    $<?php echo number_format($total_fmv, 2); ?>
                                </div>
                                <div style="font-size:10px; color:#78716c; margin-top:2px;">
                                    <?php esc_html_e('Non-Deductible Value', 'shotgun-golf-pro'); ?>
                                </div>
                            </td>

                            <!-- Eligible Tax Deduction -->
                            <td width="34%" align="center" valign="middle" class="mobile-stack" style="padding:14px 10px; background:#f0fdf4;">
                                <div style="font-size:10px; font-weight:800; color:#166534; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:4px;">
                                    &#9733; <?php esc_html_e('Tax-Deductible Gift', 'shotgun-golf-pro'); ?>
                                </div>
                                <div style="font-size:20px; font-weight:900; color:#15803d;">
                                    $<?php echo number_format($deductible, 2); ?>
                                </div>
                                <div style="font-size:10px; color:#166534; font-weight:600; margin-top:2px;">
                                    <?php esc_html_e('Eligible Under IRC § 170', 'shotgun-golf-pro'); ?>
                                </div>
                            </td>
                        </tr>
                    </table>

                    <?php if (!empty($fmv_items)) : ?>
                    <!-- Itemized Fair Market Value Breakdown Schedule -->
                    <div style="margin-bottom:16px;">
                        <div style="font-size:11px; font-weight:700; color:#57534e; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:6px;">
                            <?php esc_html_e('Fair Market Value Good Faith Estimate Schedule (IRS § 6115):', 'shotgun-golf-pro'); ?>
                        </div>
                        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background:#ffffff; border:1px solid #e7e0cc; border-radius:6px; font-size:12px; color:#44403c;">
                            <?php foreach ($fmv_items as $f_item) : ?>
                            <tr>
                                <td align="left" style="padding:8px 12px; border-bottom:1px solid #f5f2eb;">
                                    <?php echo esc_html($f_item['item'] ?? ''); ?>
                                    <?php if (!empty($f_item['qty']) && (int) $f_item['qty'] > 1) : ?>
                                        <span style="color:#78716c;">(&times; <?php echo (int) $f_item['qty']; ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td align="right" style="padding:8px 12px; border-bottom:1px solid #f5f2eb; font-weight:600; color:#57534e; white-space:nowrap;">
                                    $<?php echo number_format((float) ($f_item['total_fmv'] ?? $f_item['unit_fmv'] ?? 0), 2); ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                    <?php endif; ?>

                    <!-- Statutory IRS Written Disclosure -->
                    <div style="background:#f7f4ec; border-left:3px solid <?php echo esc_attr($accent); ?>; padding:10px 14px; border-radius:4px; font-size:11px; color:#57534e; line-height:1.5;">
                        <p style="margin:0;">
                            <strong><?php esc_html_e('IRS Written Disclosure Statement:', 'shotgun-golf-pro'); ?></strong>
                            <?php echo esc_html($disclosure); ?>
                        </p>
                    </div>

                    <?php if ($status === 'pending_check') : ?>
                    <div style="margin-top:12px; font-size:11px; color:#92400e; font-style:italic;">
                        * <?php esc_html_e('Note: Tax-deductible status is finalized upon actual receipt and bank deposit of check payment.', 'shotgun-golf-pro'); ?>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($data['pdf_download_url'])) : ?>
                    <div style="margin-top:16px; padding-top:14px; border-top:1px dashed #e7e0cc; text-align:center;" class="no-print">
                        <a href="<?php echo esc_url($data['pdf_download_url']); ?>" target="_blank" style="display:inline-block; font-size:12px; font-weight:700; color:<?php echo esc_attr($primary); ?>; text-decoration:none; border:1px solid #cbd5e1; background:#ffffff; padding:7px 16px; border-radius:5px; box-shadow:0 1px 2px rgba(0,0,0,0.04);">
                            &#128196; <?php esc_html_e('Download Official PDF Tax Receipt', 'shotgun-golf-pro'); ?> &rarr;
                        </a>
                    </div>
                    <?php endif; ?>

                </td>
            </tr>
        </table>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Render tournament day schedule / morning itinerary table for pre-tee-off emails
     */
    public static function render_itinerary_block(int $event_id, string $primary = self::MASTER_PINE, string $accent = self::CHAMPIONSHIP_GOLD): string {
        $items = class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_event_schedule($event_id) : [];
        if (empty($items) || !is_array($items)) {
            return '';
        }

        ob_start();
        ?>
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin:20px 0; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden; background:#ffffff;">
            <tr>
                <td colspan="2" style="background:<?php echo esc_attr($primary); ?>; padding:10px 16px; border-bottom:2px solid <?php echo esc_attr($accent); ?>;">
                    <div style="font-size:12px; font-weight:800; color:#ffffff; text-transform:uppercase; letter-spacing:0.8px;">
                        <?php esc_html_e('Tournament Morning Schedule & Briefing', 'shotgun-golf-pro'); ?>
                    </div>
                </td>
            </tr>
            <?php foreach ($items as $idx => $item) :
                $time  = sanitize_text_field($item['time'] ?? '');
                $title = sanitize_text_field($item['title'] ?? '');
                $desc  = sanitize_text_field($item['desc'] ?? '');
                if (!$time && !$title) {
                    continue;
                }
                $bg = ($idx % 2 === 0) ? '#ffffff' : '#f8fafc';
                ?>
                <tr style="background:<?php echo esc_attr($bg); ?>;">
                    <td valign="top" style="padding:10px 14px; width:95px; font-size:12px; font-weight:800; color:<?php echo esc_attr($primary); ?>; border-bottom:1px solid #f1f5f9; white-space:nowrap;">
                        <?php echo esc_html($time); ?>
                    </td>
                    <td valign="top" style="padding:10px 14px; font-size:13px; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                        <strong><?php echo esc_html($title); ?></strong>
                        <?php if ($desc) : ?>
                            <div style="font-size:12px; color:#64748b; margin-top:2px;"><?php echo esc_html($desc); ?></div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Render corporate sponsor appreciation footer showcase strip (Title, Platinum & Gold tiers)
     */
    public static function render_sponsor_recognition_strip(int $event_id, string $primary = self::MASTER_PINE, string $accent = self::CHAMPIONSHIP_GOLD): string {
        if (!$event_id) {
            return '';
        }

        // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
        $sponsors = get_posts([
            'post_type'      => 'golf_sponsor',
            'post_status'    => 'publish',
            'posts_per_page' => 24,
            'meta_query'     => [
                [
                    'key'     => '_golf_event_id',
                    'value'   => $event_id,
                    'compare' => '=',
                ],
            ],
            'meta_key'       => '_golf_sponsor_priority',
            'orderby'        => 'meta_value_num',
            'order'          => 'ASC',
        ]);
        // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query, WordPress.DB.SlowDBQuery.slow_db_query_meta_key

        if (empty($sponsors)) {
            return '';
        }

        $featured = [];
        foreach ($sponsors as $s) {
            $tier = strtolower((string) (get_post_meta($s->ID, '_golf_sponsor_tier', true) ?: 'bronze'));
            if (in_array($tier, ['title', 'platinum', 'diamond', 'gold'], true)) {
                $logo = get_the_post_thumbnail_url($s->ID, 'medium');
                if (!$logo) {
                    $logo = get_post_meta($s->ID, '_golf_sponsor_logo_url', true);
                }
                $featured[] = [
                    'name' => $s->post_title,
                    'tier' => strtoupper($tier),
                    'logo' => $logo ? esc_url($logo) : '',
                    'url'  => esc_url((string) get_post_meta($s->ID, '_golf_sponsor_website', true)),
                ];
            }
        }

        if (empty($featured)) {
            return '';
        }

        ob_start();
        ?>
        <div style="margin:24px 0 6px; padding:18px 16px; background:#f8fafc; border:1px solid #e2e8f0; border-top:3px solid <?php echo esc_attr($accent); ?>; border-radius:8px; text-align:center;">
            <div style="font-size:11px; font-weight:800; color:<?php echo esc_attr($primary); ?>; text-transform:uppercase; letter-spacing:1px; margin-bottom:12px;">
                <?php esc_html_e('Thank You to Our Corporate Tournament Sponsors', 'shotgun-golf-pro'); ?>
            </div>
            <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0">
                <tr>
                    <td align="center" style="line-height:1.8;">
                        <?php foreach ($featured as $sp) : ?>
                            <span style="display:inline-block; vertical-align:middle; margin:6px 8px; padding:6px 12px; background:#ffffff; border:1px solid #e2e8f0; border-radius:6px;">
                                <?php if (!empty($sp['logo'])) : ?>
                                    <img src="<?php echo esc_url($sp['logo']); ?>" alt="<?php echo esc_attr($sp['name']); ?>" style="max-height:30px; max-width:110px; width:auto; height:auto; display:inline-block; vertical-align:middle; border:0;" />
                                <?php else : ?>
                                    <span style="font-size:12px; font-weight:700; color:#0f172a;"><?php echo esc_html($sp['name']); ?></span>
                                <?php endif; ?>
                                <span style="display:block; font-size:9px; font-weight:700; color:<?php echo esc_attr($accent); ?>; text-transform:uppercase; letter-spacing:0.6px; margin-top:2px;">
                                    <?php echo esc_html($sp['tier']); ?>
                                </span>
                            </span>
                        <?php endforeach; ?>
                    </td>
                </tr>
            </table>
        </div>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Build Post-Tournament Thank You & Final Leaderboard Summary HTML body
     * Shared by both live bulk stewardship dispatch and Admin Email Preview.
     */
    public static function build_post_event_summary_content(int $event_id, string $recipient_name = '', string $primary = self::MASTER_PINE, string $accent = self::CHAMPIONSHIP_GOLD, bool $is_sample = false): string {
        $event_title = $event_id ? get_the_title($event_id) : __('Annual Charity Golf Classic', 'shotgun-golf-pro');
        $org_name    = class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_organization_name($event_id) : get_bloginfo('name');
        $stats       = ($event_id && class_exists('WP_Charity_Golf_CPT')) ? WP_Charity_Golf_CPT::get_event_stats($event_id) : ['total_raised' => 0, 'registered_players' => 0];
        $awards      = $event_id ? (get_post_meta($event_id, '_golf_awards_data', true) ?: []) : [];

        // Fallback to certified live leaderboard top 3 if awards fields are blank
        if (class_exists('WP_Charity_Golf_Live_Scoring') && $event_id) {
            $lb = WP_Charity_Golf_Live_Scoring::get_leaderboard($event_id);
            if (!empty($lb['teams']) && is_array($lb['teams'])) {
                $teams = array_values(array_filter($lb['teams'], static function ($t) {
                    return !empty($t['holes_played']);
                }));
                if (empty($awards['champ_team']) && !empty($teams[0])) {
                    $awards['champ_team']  = $teams[0]['team_name'] ?? '';
                    $awards['champ_score'] = sprintf('%d (%s)', (int) ($teams[0]['total_gross'] ?? 0), $teams[0]['to_par_label'] ?? 'E');
                }
                if (empty($awards['second_team']) && !empty($teams[1])) {
                    $awards['second_team']  = $teams[1]['team_name'] ?? '';
                    $awards['second_score'] = sprintf('%d (%s)', (int) ($teams[1]['total_gross'] ?? 0), $teams[1]['to_par_label'] ?? 'E');
                }
                if (empty($awards['third_team']) && !empty($teams[2])) {
                    $awards['third_team']  = $teams[2]['team_name'] ?? '';
                    $awards['third_score'] = sprintf('%d (%s)', (int) ($teams[2]['total_gross'] ?? 0), $teams[2]['to_par_label'] ?? 'E');
                }
            }
        }

        $gross_raised = (float) ($stats['total_raised'] ?? 0);
        if ($is_sample && $gross_raised <= 0) {
            $gross_raised = 48500.00;
        }
        $players_count = (int) ($stats['registered_players'] ?? 0);
        if ($is_sample && $players_count <= 0) {
            $players_count = 128;
        }

        if ($is_sample && empty($awards['champ_team'])) {
            $awards = array_merge($awards, [
                'champ_team'        => 'Pinnacle Health Partners Foursome',
                'champ_score'       => '54 (-18)',
                'second_team'       => 'Heritage Financial Group',
                'second_score'      => '56 (-16)',
                'third_team'        => 'Oakwood Builders & Co.',
                'third_score'       => '58 (-14)',
                'longest_drive'     => 'Marcus Sterling (Hole #9 — 318 yds)',
                'closest_pin'       => 'Elena Rostova (Hole #14 — 3ft 2in)',
                'photo_gallery_url' => home_url('/gallery/'),
                'impact_note'       => __('Your generosity directly funds local student scholarships and community outreach programs.', 'shotgun-golf-pro'),
            ]);
        }

        $impact_note = !empty($awards['impact_note'])
            ? sanitize_text_field($awards['impact_note'])
            : sprintf(
                /* translators: %s: organization name */
                __('Supporting %s charitable programs and community outreach.', 'shotgun-golf-pro'),
                $org_name
            );

        $public_url  = ($event_id && class_exists('WP_Charity_Golf_CPT')) ? WP_Charity_Golf_CPT::get_public_tournament_url($event_id) : home_url('/');
        $tv_url      = ($event_id && class_exists('WP_Charity_Golf_Live_Scoring')) ? WP_Charity_Golf_Live_Scoring::get_leaderboard_tv_url($event_id) : $public_url;
        $gallery_url = !empty($awards['photo_gallery_url']) ? esc_url($awards['photo_gallery_url']) : '';
        if ($recipient_name) {
            /* translators: %s: recipient name */
            $greeting = sprintf(__('Dear %s,', 'shotgun-golf-pro'), '<strong>' . esc_html($recipient_name) . '</strong>');
        } else {
            $greeting = __('Dear Tournament Supporter,', 'shotgun-golf-pro');
        }

        $leaderboard_btn = self::button(
            __('View Certified Final Leaderboard →', 'shotgun-golf-pro'),
            $tv_url ?: $public_url,
            ['color' => $primary, 'border_color' => $accent]
        );
        $gallery_btn = $gallery_url
            ? self::button(__('Browse Official Tournament Photo Gallery →', 'shotgun-golf-pro'), $gallery_url, ['color' => $accent, 'text_color' => '#0f172a', 'border_color' => $accent])
            : '';

        $sponsors_strip = $event_id ? self::render_sponsor_recognition_strip($event_id, $primary, $accent) : '';

        ob_start();
        ?>
        <p style="font-size:15px; color:#334155; line-height:1.6; margin:0 0 12px;"><?php echo wp_kses_post($greeting); ?></p>
        <p style="font-size:15px; color:#334155; line-height:1.6; margin:0 0 20px;">
            <?php
            echo wp_kses_post(sprintf(
                /* translators: %s: event title */
                __('Thank you for joining us at the %s! Thanks to our golfers, volunteers, and corporate sponsors, this year’s outing was an unforgettable day on the course.', 'shotgun-golf-pro'),
                '<strong>' . esc_html($event_title) . '</strong>'
            ));
            ?>
        </p>

        <!-- Charitable Fundraising Achievement -->
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; margin:18px 0 22px;">
            <tr>
                <td align="center" style="padding:20px 18px;">
                    <div style="font-size:11px; font-weight:800; color:#15803d; text-transform:uppercase; letter-spacing:1px; margin-bottom:4px;">
                        <?php esc_html_e('Total Charitable Fundraising Achievement', 'shotgun-golf-pro'); ?>
                    </div>
                    <div style="font-size:34px; font-weight:900; color:<?php echo esc_attr($primary); ?>; line-height:1.1;">
                        $<?php echo esc_html(number_format($gross_raised, 0)); ?>
                    </div>
                    <div style="font-size:13px; color:#166534; font-weight:600; margin-top:6px;">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: golfer count, 2: impact statement */
                            __('%1$d Players & Sponsors United • %2$s', 'shotgun-golf-pro'),
                            $players_count,
                            $impact_note
                        ));
                        ?>
                    </div>
                </td>
            </tr>
        </table>

        <!-- Certified Podium & Contest Winners -->
        <?php if (!empty($awards['champ_team']) || !empty($awards['longest_drive']) || !empty($awards['closest_pin'])) : ?>
        <table role="presentation" width="100%" border="0" cellspacing="0" cellpadding="0" style="margin:18px 0; border:1px solid #e2e8f0; border-radius:8px; overflow:hidden; background:#ffffff;">
            <tr>
                <td colspan="2" style="background:<?php echo esc_attr($primary); ?>; padding:10px 16px; border-bottom:2px solid <?php echo esc_attr($accent); ?>;">
                    <div style="font-size:12px; font-weight:800; color:#ffffff; text-transform:uppercase; letter-spacing:0.8px;">
                        <?php esc_html_e('Certified Flight Champions & On-Course Contests', 'shotgun-golf-pro'); ?>
                    </div>
                </td>
            </tr>
            <?php if (!empty($awards['champ_team'])) : ?>
            <tr style="background:#fffbeb;">
                <td style="padding:11px 14px; font-size:13px; font-weight:800; color:#92400e; border-bottom:1px solid #f1f5f9;">
                    &#127942; <?php esc_html_e('1st Place Champion', 'shotgun-golf-pro'); ?>
                </td>
                <td align="right" style="padding:11px 14px; font-size:13px; font-weight:700; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                    <?php echo esc_html($awards['champ_team']); ?>
                    <?php if (!empty($awards['champ_score'])) : ?>
                        <span style="color:#15803d; margin-left:6px;">(<?php echo esc_html($awards['champ_score']); ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
            <?php if (!empty($awards['second_team'])) : ?>
            <tr>
                <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#475569; border-bottom:1px solid #f1f5f9;">
                    &#129352; <?php esc_html_e('2nd Place Runner-Up', 'shotgun-golf-pro'); ?>
                </td>
                <td align="right" style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                    <?php echo esc_html($awards['second_team']); ?>
                    <?php if (!empty($awards['second_score'])) : ?>
                        <span style="color:#64748b; margin-left:6px;">(<?php echo esc_html($awards['second_score']); ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
            <?php if (!empty($awards['third_team'])) : ?>
            <tr style="background:#f8fafc;">
                <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#475569; border-bottom:1px solid #f1f5f9;">
                    &#129353; <?php esc_html_e('3rd Place Finish', 'shotgun-golf-pro'); ?>
                </td>
                <td align="right" style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                    <?php echo esc_html($awards['third_team']); ?>
                    <?php if (!empty($awards['third_score'])) : ?>
                        <span style="color:#64748b; margin-left:6px;">(<?php echo esc_html($awards['third_score']); ?>)</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
            <?php if (!empty($awards['longest_drive'])) : ?>
            <tr>
                <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#123e25; border-bottom:1px solid #f1f5f9;">
                    &#9971; <?php esc_html_e('Longest Drive', 'shotgun-golf-pro'); ?>
                </td>
                <td align="right" style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a; border-bottom:1px solid #f1f5f9;">
                    <?php echo esc_html($awards['longest_drive']); ?>
                </td>
            </tr>
            <?php endif; ?>
            <?php if (!empty($awards['closest_pin'])) : ?>
            <tr style="background:#f8fafc;">
                <td style="padding:10px 14px; font-size:13px; font-weight:700; color:#123e25;">
                    &#127919; <?php esc_html_e('Closest to the Pin', 'shotgun-golf-pro'); ?>
                </td>
                <td align="right" style="padding:10px 14px; font-size:13px; font-weight:600; color:#0f172a;">
                    <?php echo esc_html($awards['closest_pin']); ?>
                </td>
            </tr>
            <?php endif; ?>
        </table>
        <?php endif; ?>

        <div style="text-align:center; margin:20px 0;">
            <?php echo $leaderboard_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php if ($gallery_btn) : ?>
                <div style="margin-top:8px;"><?php echo $gallery_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
            <?php endif; ?>
        </div>

        <?php echo $sponsors_strip; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <?php
        return trim(ob_get_clean());
    }

    /**
     * Get registered email templates catalog for admin preview and testing
     *
     * @return array List of templates with metadata.
     */
    public static function get_template_definitions(): array {
        return [
            'registration_confirmation' => [
                'name'        => __('Registration Confirmation & 501(c)(3) Tax Receipt', 'shotgun-golf-pro'),
                'description' => __('Sent immediately to golfer or corporate sponsor upon successful online checkout.', 'shotgun-golf-pro'),
                'recipient'   => __('Purchaser / Sponsor', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-money-alt',
            ],
            'check_cleared_receipt' => [
                'name'        => __('Payment Cleared & Official 501(c)(3) Tax Receipt', 'shotgun-golf-pro'),
                'description' => __('Dispatched when offline check remittance is marked cleared or upon admin resend.', 'shotgun-golf-pro'),
                'recipient'   => __('Purchaser / Donor', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-yes-alt',
            ],
            'captain_roster_reminder' => [
                'name'        => __('Team Captain Roster & Polo Cut-Off Reminder', 'shotgun-golf-pro'),
                'description' => __('Sent to team captains prior to the roster cut-off deadline to collect player names and apparel sizes.', 'shotgun-golf-pro'),
                'recipient'   => __('Team Captain', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-groups',
            ],
            'golfer_fastpass' => [
                'name'        => __('Tournament Morning FastPass & Starting Hole Ticket', 'shotgun-golf-pro'),
                'description' => __('Dispatched to individual golfers with QR check-in boarding pass and starting hole assignment.', 'shotgun-golf-pro'),
                'recipient'   => __('Individual Golfer', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-tickets-alt',
            ],
            'waitlist_confirmation' => [
                'name'        => __('Standby Priority Waitlist Queue Confirmation', 'shotgun-golf-pro'),
                'description' => __('Sent when an applicant joins the standby queue after tournament cap is reached.', 'shotgun-golf-pro'),
                'recipient'   => __('Standby Applicant', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-clock',
            ],
            'waitlist_promotion' => [
                'name'        => __('Waitlist Spot Release & 48-Hour Checkout Invite', 'shotgun-golf-pro'),
                'description' => __('Sent when an organizer promotes a waitlist applicant with a time-locked checkout link.', 'shotgun-golf-pro'),
                'recipient'   => __('Waitlist Applicant', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-email-alt2',
            ],
            'organizer_registration_alert' => [
                'name'        => __('Committee Alert: New Registration / Sponsor', 'shotgun-golf-pro'),
                'description' => __('Instant notification dispatched to tournament committee members upon new player/sponsor purchase.', 'shotgun-golf-pro'),
                'recipient'   => __('Tournament Committee', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-megaphone',
            ],
            'organizer_waitlist_alert' => [
                'name'        => __('Committee Alert: New Standby Queue Entry', 'shotgun-golf-pro'),
                'description' => __('Dispatched to committee members when a new waitlist request is submitted.', 'shotgun-golf-pro'),
                'recipient'   => __('Tournament Committee', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-bell',
            ],
            'post_event_summary' => [
                'name'        => __('Post-Tournament Thank You & Final Leaderboard Summary', 'shotgun-golf-pro'),
                'description' => __('Stewardship summary sent to golfers and sponsors with total funds raised, certified podium winners, photo gallery, and sponsor recognition.', 'shotgun-golf-pro'),
                'recipient'   => __('Golfers & Sponsors', 'shotgun-golf-pro'),
                'icon'        => 'dashicons-awards',
            ],
        ];
    }

    /**
     * Render a sample preview of a specific email template
     *
     * @param string $template_key Template slug.
     * @param int    $event_id Optional tournament event ID.
     * @return array [subject, html, description]
     */
    public static function render_template_preview(string $template_key, int $event_id = 0): array {
        $event_id    = $event_id ?: (class_exists('WP_Charity_Golf_CPT') ? WP_Charity_Golf_CPT::get_active_event_id() : 0);
        $settings    = get_option('shotgun_pro_golf_settings', []);
        $colors      = $event_id ? WP_Charity_Golf_CPT::get_event_colors($event_id) : [];
        $primary     = $colors['primary'] ?? self::MASTER_PINE;
        $accent      = $colors['accent'] ?? self::CHAMPIONSHIP_GOLD;

        $event_title = $event_id ? get_the_title($event_id) : __('15th Annual Achievement Classic', 'shotgun-golf-pro');
        $raw_date    = $event_id ? get_post_meta($event_id, '_golf_event_date', true) : '';
        $event_date  = $raw_date ? date_i18n('l, F j, Y', strtotime($raw_date)) : __('Saturday, April 11, 2026', 'shotgun-golf-pro');
        $course_name = $event_id ? (get_post_meta($event_id, '_golf_course_name', true) ?: __('Fairway Pines Championship Course', 'shotgun-golf-pro')) : __('Fairway Pines Championship Course', 'shotgun-golf-pro');
        $address     = $event_id ? (get_post_meta($event_id, '_golf_course_address', true) ?: '1800 Fairway Greens Dr, Douglasville, GA 30135') : '1800 Fairway Greens Dr, Douglasville, GA 30135';

        $org_name    = !empty($settings['tax_org_name']) ? $settings['tax_org_name'] : get_bloginfo('name');
        $ein         = !empty($settings['tax_ein']) ? $settings['tax_ein'] : '58-2194829';

        $calendar_html = class_exists('WP_Charity_Golf_Calendar')
            ? WP_Charity_Golf_Calendar::render_email_calendar_block($event_id, 0, $primary, $accent)
            : '';

        switch ($template_key) {
            case 'registration_confirmation':
                $subject = sprintf(
                    /* translators: %s: event title */
                    __('Registration Confirmed & 501(c)(3) Receipt: %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $preheader = sprintf(
                    /* translators: %s: event title */
                    __('Registration confirmed for %s (Order #1042) — official 501(c)(3) tax receipt enclosed', 'shotgun-golf-pro'),
                    $event_title
                );

                $items = [
                    ['title' => __('Title Tournament Corporate Sponsorship', 'shotgun-golf-pro'), 'subtitle' => __('Includes 4 Golfer Spots, Prime Hole Signage & Banquet Recognition', 'shotgun-golf-pro'), 'amount' => 2500.00, 'highlight' => false],
                    ['title' => '★ ' . __('Super Ticket Player Bundle', 'shotgun-golf-pro'), 'subtitle' => __('Includes 8 Mulligans & 20 Raffle Tickets for Foursome', 'shotgun-golf-pro'), 'amount' => 160.00, 'highlight' => true],
                    ['title' => __('Donor Fee Offset Contribution (3%)', 'shotgun-golf-pro'), 'subtitle' => __('Thank you for covering transaction fees so 100% of your gift goes to our cause!', 'shotgun-golf-pro'), 'amount' => 79.80, 'highlight' => true],
                ];
                $line_items_html = self::line_items($items, 2739.80, __('Total Paid in Full', 'shotgun-golf-pro'), $primary);

                $btn = self::button(
                    __('Manage Roster & View Mobile FastPass →', 'shotgun-golf-pro'),
                    home_url('/portal/?token=sec_sample_preview'),
                    ['color' => $primary, 'border_color' => $accent]
                );

                $tax_receipt_html = self::tax_receipt([
                    'org_name'             => $org_name,
                    'ein'                  => $ein,
                    'receipt_number'       => 1042,
                    'donor_name'           => 'Broderick Crawford',
                    'donor_company'        => 'Apex Financial Partners LLC',
                    'date'                 => date_i18n(get_option('date_format')),
                    'payment_method'       => __('Stripe Corporate Card', 'shotgun-golf-pro'),
                    'total_contributed'    => 2739.80,
                    'total_fmv'            => 400.00,
                    'deductible_amount'    => 2339.80,
                    'fmv_breakdown'        => [
                        [
                            'item'      => __('4 × Golfer Green Fees, GPS Golf Carts & Tournament Luncheon Banquet', 'shotgun-golf-pro'),
                            'qty'       => 4,
                            'unit_fmv'  => 100.00,
                            'total_fmv' => 400.00,
                        ],
                    ],
                    'status'               => 'paid',
                    'primary_color'        => $primary,
                    'accent_color'         => $accent,
                    'pdf_download_url'     => admin_url('admin-ajax.php?action=golf_download_sample_tax_receipt_pdf'),
                ]);

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Registration Reference', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>Order #1042</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Paid in Full • Confirmed', 'shotgun-golf-pro'), 'success') . "</td>
                        </tr>
                    </table>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>Broderick Crawford</strong>,</p>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 20px;'>
                        " . sprintf(
                            /* translators: %s: event title */
                            esc_html__('Thank you for registering for the %s. We are thrilled to welcome your team to the green!', 'shotgun-golf-pro'),
                            '<strong>' . esc_html($event_title) . '</strong>'
                        ) . "
                    </p>
                    {$line_items_html}
                    <div style='background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:20px; margin:24px 0; text-align:center;'>
                        <h3 style='margin:0 0 8px; color:{$primary}; font-size:17px; font-weight:700;'>" . __('Manage Your Foursome Roster Anytime', 'shotgun-golf-pro') . "</h3>
                        <p style='margin:0 0 16px; font-size:14px; color:#374151; line-height:1.5;'>" . __('Need to update player names, polo shirt sizes, or dietary needs? Click below to access your secure Captain Portal without needing a password:', 'shotgun-golf-pro') . "</p>
                        {$btn}
                        <p style='margin:12px 0 0; font-size:12px; color:#6b7280;'>" . __('Changes can be made anytime up to 48 hours before tournament morning.', 'shotgun-golf-pro') . "</p>
                    </div>
                    {$tax_receipt_html}
                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; margin:24px 0;'>
                        <h4 style='margin:0 0 6px; font-size:13px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>" . __('Tournament Venue & Location', 'shotgun-golf-pro') . "</h4>
                        <p style='margin:0 0 4px; font-size:15px; color:#0f172a; font-weight:700;'>" . esc_html($course_name) . "</p>
                        <p style='margin:0; font-size:13px; color:#64748b;'>" . esc_html($address) . "</p>
                    </div>
                    {$calendar_html}";
                break;

            case 'check_cleared_receipt':
                $subject = sprintf(
                    /* translators: 1: event title, 2: order ID */
                    esc_html__('Payment Cleared & 501(c)(3) Tax Receipt: %1$s (Order #%2$d)', 'shotgun-golf-pro'),
                    $event_title,
                    1038
                );
                $preheader = sprintf(
                    /* translators: 1: event title, 2: order ID */
                    esc_html__('Payment cleared for %1$s (Order #%2$d) — official 501(c)(3) tax receipt enclosed', 'shotgun-golf-pro'),
                    $event_title,
                    1038
                );

                $tax_receipt_html = self::tax_receipt([
                    'org_name'             => $org_name,
                    'ein'                  => $ein,
                    'receipt_number'       => 1038,
                    'donor_name'           => 'Marcus Sterling',
                    'donor_company'        => 'Sterling Civil Engineering Group',
                    'date'                 => date_i18n(get_option('date_format')),
                    'payment_method'       => __('Physical Check #4892 (Cleared)', 'shotgun-golf-pro'),
                    'total_contributed'    => 1500.00,
                    'total_fmv'            => 400.00,
                    'deductible_amount'    => 1100.00,
                    'fmv_breakdown'        => [
                        [
                            'item'      => __('4 × Golfer Green Fees, GPS Golf Carts & Tournament Luncheon Banquet', 'shotgun-golf-pro'),
                            'qty'       => 4,
                            'unit_fmv'  => 100.00,
                            'total_fmv' => 400.00,
                        ],
                    ],
                    'status'               => 'paid',
                    'primary_color'        => $primary,
                    'accent_color'         => $accent,
                    'pdf_download_url'     => admin_url('admin-ajax.php?action=golf_download_sample_tax_receipt_pdf'),
                ]);

                $btn = self::button(
                    __('Open Captain Portal & View FastPass →', 'shotgun-golf-pro'),
                    home_url('/portal/?token=sec_sample_preview'),
                    ['color' => $primary, 'border_color' => $accent]
                );

                $clearance_html = "
                <div style='background:#f8fafc; border:1px solid #cbd5e1; border-radius:8px; padding:16px 18px; margin:20px 0;'>
                    <div style='font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:10px;'>" . __('Payment Clearance Details', 'shotgun-golf-pro') . "</div>
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='font-size:13px;'>
                        <tr><td style='padding:4px 0; color:#64748b; width:40%;'><strong>" . __('Total Amount Received:', 'shotgun-golf-pro') . "</strong></td><td style='padding:4px 0; color:#0f172a; font-weight:700; font-size:15px;'>$1,500.00 USD</td></tr>
                        <tr><td style='padding:4px 0; color:#64748b;'><strong>" . __('Payment Method:', 'shotgun-golf-pro') . "</strong></td><td style='padding:4px 0; color:#0f172a;'>" . __('Physical Check / Remittance', 'shotgun-golf-pro') . "</td></tr>
                        <tr><td style='padding:4px 0; color:#64748b;'><strong>" . __('Check # / Reference:', 'shotgun-golf-pro') . "</strong></td><td style='padding:4px 0; color:#0f172a; font-weight:600;'><code>Check #4892</code></td></tr>
                        <tr><td style='padding:4px 0; color:#64748b;'><strong>" . __('Date Recorded:', 'shotgun-golf-pro') . "</strong></td><td style='padding:4px 0; color:#0f172a;'>" . date_i18n('F j, Y g:i A') . "</td></tr>
                    </table>
                </div>";

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Official Payment Receipt', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>Order #1038</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Payment Cleared • Paid in Full', 'shotgun-golf-pro'), 'success') . "</td>
                        </tr>
                    </table>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 12px;'>Dear <strong>Marcus Sterling</strong>,</p>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 20px;'>
                        " . sprintf(
                            /* translators: %s: event title */
                            esc_html__('We have successfully received and cleared your check payment for the %s. Your registration is confirmed in full and your official 501(c)(3) tax receipt is enclosed below.', 'shotgun-golf-pro'),
                            '<strong>' . esc_html($event_title) . '</strong>'
                        ) . "
                    </p>
                    {$clearance_html}
                    {$tax_receipt_html}
                    <div style='background:#f0fdf4; border:1.5px solid #86efac; border-radius:10px; padding:20px; margin:24px 0; text-align:center;'>
                        <h3 style='margin:0 0 6px; color:{$primary}; font-size:16px; font-weight:700;'>" . __('Manage Your Foursome & Access Mobile FastPass', 'shotgun-golf-pro') . "</h3>
                        <p style='margin:0 0 14px; font-size:13px; color:#374151; line-height:1.5;'>" . __('Finalizing player names, handicaps, or polo shirt sizes? Click below to open your private Captain Portal anytime without a password:', 'shotgun-golf-pro') . "</p>
                        {$btn}
                    </div>
                    {$calendar_html}";
                break;

            case 'captain_roster_reminder':
                $subject = sprintf(
                    /* translators: %s: event title */
                    esc_html__('[Action Required] Complete Your Foursome Roster for %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $preheader = sprintf(
                    /* translators: %s: event title */
                    esc_html__('Roster lock deadline approaching for %s — please finalize player names & polo sizes', 'shotgun-golf-pro'),
                    $event_title
                );

                $btn = self::button(
                    __('Update Foursome Roster Online →', 'shotgun-golf-pro'),
                    home_url('/portal/?token=sec_sample_preview'),
                    ['color' => $primary, 'border_color' => $accent]
                );

                $deadline_warning = "
                <div style='font-size:13px; font-weight:800; color:#92400e; text-transform:uppercase; letter-spacing:0.5px;'>⏰ " . __('Roster Lock Deadline Notice', 'shotgun-golf-pro') . "</div>
                <div style='font-size:15px; font-weight:700; color:#78350f; margin:4px 0 6px;'>" . sprintf(
                    /* translators: %s: deadline date */
                    esc_html__('Final Cut-Off: %s', 'shotgun-golf-pro'),
                    date_i18n('l, F j, Y 	 11:59 PM', strtotime('+4 days'))
                ) . "</div>
                <div style='font-size:12px; color:#92400e; line-height:1.4;'>" . __('Rosters freeze 72 hours before tournament morning to finalize custom apparel embroidery, personalized cart signs, and banquet catering.', 'shotgun-golf-pro') . "</div>";
                $callout_html = self::callout($deadline_warning, 'warning');

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Captain Roster Coordination', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>Apex Financial Foursome</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('2 Slots Incomplete', 'shotgun-golf-pro'), 'warning') . "</td>
                        </tr>
                    </table>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>Broderick Crawford</strong>,</p>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>
                        " . sprintf(
                            /* translators: %s: event title */
                            esc_html__('Tournament morning for the %s is quickly approaching! Our operations committee needs to finalize cart pairings, scorecards, and tournament player gift bags.', 'shotgun-golf-pro'),
                            '<strong>' . esc_html($event_title) . '</strong>'
                        ) . "
                    </p>
                    {$callout_html}
                    <div style='background:#ffffff; border:1px solid #e2e8f0; border-radius:8px; padding:18px; margin:20px 0;'>
                        <h4 style='margin:0 0 10px; font-size:13px; color:{$primary}; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>" . __('Current Foursome Roster Status', 'shotgun-golf-pro') . "</h4>
                        <ul style='margin:0; padding-left:20px; font-size:14px; color:#334155; line-height:1.8;'>
                            <li><span style='color:#15803d; font-weight:700;'>✓ Player 1:</span> <strong>Broderick Crawford</strong> (Men's XL)</li>
                            <li><span style='color:#15803d; font-weight:700;'>✓ Player 2:</span> <strong>David Miller</strong> (Men's L)</li>
                            <li><span style='color:#d97706; font-weight:700;'>⏳ Player 3:</span> <em>" . __('Open Spot (Name & Polo Size Needed)', 'shotgun-golf-pro') . "</em></li>
                            <li><span style='color:#d97706; font-weight:700;'>⏳ Player 4:</span> <em>" . __('Open Spot (Name & Polo Size Needed)', 'shotgun-golf-pro') . "</em></li>
                        </ul>
                    </div>
                    {$btn}";
                break;

            case 'golfer_fastpass':
                $subject = sprintf(
                    /* translators: %s: event title */
                    esc_html__('Your Mobile FastPass Ticket & Schedule: %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $preheader = sprintf(
                    /* translators: 1: event title, 2: starting hole */
                    esc_html__('Your Mobile FastPass for %1$s is ready — Starting Hole %2$s', 'shotgun-golf-pro'),
                    $event_title,
                    '4B'
                );

                $qr_url = 'https://quickchart.io/qr?text=SHOTGUN:REG:1042:sec_preview&size=180&ecLevel=M&margin=1';

                $hole_box = "
                <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0'>
                    <tr>
                        <td align='center' style='padding:12px;'>
                            <div style='font-size:11px; font-weight:800; color:#15803d; text-transform:uppercase; letter-spacing:1px; margin-bottom:4px;'>" . __('Confirmed Starting Hole & Cart Assignment', 'shotgun-golf-pro') . "</div>
                            <div style='font-size:36px; font-weight:900; color:#123e25; line-height:1;'>Hole 4B</div>
                            <div style='font-size:13px; color:#14532d; font-weight:700; margin-top:6px;'>&#128663; " . esc_html__('Cart A — Partner: Jordan Vance', 'shotgun-golf-pro') . "</div>
                            <div style='font-size:12px; color:#166534; font-weight:600; margin-top:4px;'>" . esc_html__('Front Nine Shotgun Start', 'shotgun-golf-pro') . "</div>
                        </td>
                    </tr>
                </table>";
                $hole_card_html = self::callout($hole_box, 'success');

                $scorecard_btn = self::button(
                    __('Open Live Mobile Scorecard →', 'shotgun-golf-pro'),
                    home_url('/?golf_scorecard=1042&token=sec_sample_preview'),
                    ['color' => $primary, 'border_color' => $accent]
                );
                $itinerary_html = self::render_itinerary_block($event_id, $primary, $accent);

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Digital Boarding Pass', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>Golfer FastPass #1042-A</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Ready For Check-In', 'shotgun-golf-pro'), 'success') . "</td>
                        </tr>
                    </table>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 12px;'>Dear <strong>Broderick Crawford</strong>,</p>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>
                        " . sprintf(
                            /* translators: %s: event title */
                            esc_html__('We look forward to hosting you at the %s! Present this digital boarding pass at the volunteer check-in desk for express entry.', 'shotgun-golf-pro'),
                            '<strong>' . esc_html($event_title) . '</strong>'
                        ) . "
                    </p>
                    {$hole_card_html}
                    <div style='text-align:center; margin:16px 0 22px;'>{$scorecard_btn}</div>
                    <!-- QR Code Pass Card -->
                    <div style='background:#ffffff; border:2px dashed {$accent}; border-radius:12px; padding:22px; margin:22px 0; text-align:center;'>
                        <div style='font-size:11px; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:0.5px; margin-bottom:12px;'>" . __('Volunteer Kiosk Express Scan', 'shotgun-golf-pro') . "</div>
                        <img src='{$qr_url}' alt='FastPass QR' width='160' height='160' style='display:inline-block; border-radius:8px; border:1px solid #cbd5e1; padding:6px; background:#ffffff;' />
                        <div style='font-size:13px; font-weight:700; color:#0f172a; margin-top:10px;'>Broderick Crawford &bull; Apex Financial Foursome</div>
                        <div style='font-size:12px; color:#64748b;'>Polo Size: Men's XL &bull; Dietary: Standard</div>
                    </div>
                    {$itinerary_html}
                    {$calendar_html}";
                break;

            case 'waitlist_confirmation':
                $subject = sprintf(
                    /* translators: %s: event title */
                    esc_html__('Official Standby Waitlist Confirmation: %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $preheader = sprintf(
                    /* translators: %s: event title */
                    esc_html__('Standby priority confirmation for %s — position #14 held', 'shotgun-golf-pro'),
                    $event_title
                );

                $notice_box = "
                <h4 style='margin:0 0 6px; color:#166534; font-size:14px; font-weight:700;'>" . __('How Standby Spot Releases Work:', 'shotgun-golf-pro') . "</h4>
                <p style='margin:0; font-size:13px; color:#374151; line-height:1.5;'>" . __('When a registered team cancels or additional course capacity is released, our tournament committee immediately emails you a private, time-locked link allowing you to complete checkout and claim your spot.', 'shotgun-golf-pro') . "</p>";
                $how_it_works_html = self::callout($notice_box, 'success');

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Waitlist Priority Reference', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>Waitlist Position #14</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Standby Registered', 'shotgun-golf-pro'), 'warning') . "</td>
                        </tr>
                    </table>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>Reginald Henderson</strong>,</p>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>
                        " . sprintf(
                            /* translators: %s: event title */
                            esc_html__('Thank you for requesting to join the %s! The tournament field is currently at capacity, but we have placed your reservation on our Official Standby Priority Queue.', 'shotgun-golf-pro'),
                            '<strong>' . esc_html($event_title) . '</strong>'
                        ) . "
                    </p>
                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:16px; margin:20px 0;'>
                        <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:4px;'>" . __('Requested Package Tier:', 'shotgun-golf-pro') . "</div>
                        <div style='font-size:16px; color:#0f172a; font-weight:700;'>Foursome Team Package (4 Golfers)</div>
                    </div>
                    {$how_it_works_html}";
                break;

            case 'waitlist_promotion':
                $subject = sprintf(
                    /* translators: %s: tournament title */
                    esc_html__('Spot Opened Up! Complete Registration for %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $preheader = sprintf(
                    /* translators: %s: tournament title */
                    esc_html__('A spot has opened up for %s — your 48-hour reservation hold is active', 'shotgun-golf-pro'),
                    $event_title
                );

                $btn = self::button(
                    __('Claim Your Spot & Complete Checkout →', 'shotgun-golf-pro'),
                    home_url('/checkout/?promote_token=sample_token'),
                    ['color' => $primary, 'border_color' => $accent]
                );

                $hold_warning = "
                <div style='font-size:13px; font-weight:800; color:#92400e; text-transform:uppercase; letter-spacing:0.5px;'>⏰ " . __('48-Hour Reservation Hold', 'shotgun-golf-pro') . "</div>
                <div style='font-size:15px; font-weight:700; color:#78350f; margin:4px 0 6px;'>" . sprintf(
                    /* translators: %s: expiration timestamp */
                    esc_html__('Hold Expires: %s', 'shotgun-golf-pro'),
                    date_i18n('l, F j, Y 	 g:i A', strtotime('+48 hours'))
                ) . "</div>
                <div style='font-size:12px; color:#92400e; line-height:1.4;'>" . __('If checkout is not completed within 48 hours, your hold will release automatically to the next golfer in queue.', 'shotgun-golf-pro') . "</div>";
                $hold_card = self::callout($hold_warning, 'warning');

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Waitlist Promotion Notice', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>Priority Spot Released!</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Hold Active &bull; 48 Hours', 'shotgun-golf-pro'), 'warning') . "</td>
                        </tr>
                    </table>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 14px;'>Dear <strong>Reginald Henderson</strong>,</p>
                    <p style='font-size:15px; color:#334155; line-height:1.6; margin:0 0 18px;'>
                        " . sprintf(
                            /* translators: 1: package name, 2: event title */
                            esc_html__('Great news! A spot has just opened up for your %1$s in the %2$s. Because you were on our priority standby list, we have reserved this spot for you.', 'shotgun-golf-pro'),
                            '<strong>Foursome Team Package</strong>',
                            '<strong>' . esc_html($event_title) . '</strong>'
                        ) . "
                    </p>
                    {$hold_card}
                    {$btn}";
                break;

            case 'organizer_registration_alert':
                $subject = sprintf('[New Sponsor] Apex Financial Partners - Title Tournament Sponsorship ($2,500.00)');
                $preheader = sprintf('New corporate sponsor registered for %s — $2,500.00 received', $event_title);

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Registration #1042 &bull; Corporate Sponsor', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>" . __('New Corporate Sponsor Recorded', 'shotgun-golf-pro') . "</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Paid in Full • Stripe', 'shotgun-golf-pro'), 'success') . "</td>
                        </tr>
                    </table>
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='border-collapse:collapse; margin-bottom:16px;'>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; width:35%; border-bottom:1px solid #f1f5f9;'><strong>" . __('Contact Name:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>Broderick Crawford</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Company / Org:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>Apex Financial Partners LLC</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Email Address:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'>bcrawford@apexfinancial.com</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Package / Tier:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>Title Tournament Sponsorship</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Total Amount:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:16px; color:#15803d; font-weight:800; border-bottom:1px solid #f1f5f9;'>$2,739.80 USD</td></tr>
                    </table>";
                break;

            case 'organizer_waitlist_alert':
                $subject = sprintf('[New Waitlist Request] Reginald Henderson - Foursome Team Package (4 Golfers)');
                $preheader = sprintf('New standby queue entry received for %s — 4 golfers requested', $event_title);

                $content_html = "
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='margin-bottom:20px; border-bottom:1px solid #f1f5f9; padding-bottom:14px;'>
                        <tr>
                            <td align='left' valign='middle'>
                                <div style='font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; letter-spacing:0.5px;'>" . __('Waitlist Priority #14', 'shotgun-golf-pro') . "</div>
                                <div style='font-size:18px; font-weight:800; color:#0f172a;'>" . __('New Standby Submission', 'shotgun-golf-pro') . "</div>
                            </td>
                            <td align='right' valign='middle'>" . self::badge(__('Standby Waiting', 'shotgun-golf-pro'), 'warning') . "</td>
                        </tr>
                    </table>
                    <table role='presentation' width='100%' border='0' cellspacing='0' cellpadding='0' style='border-collapse:collapse; margin-bottom:16px;'>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; width:35%; border-bottom:1px solid #f1f5f9;'><strong>" . __('Applicant Name:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>Reginald Henderson</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Company / Org:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:600; border-bottom:1px solid #f1f5f9;'>Henderson Logistics Inc.</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Email Address:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; border-bottom:1px solid #f1f5f9;'>rhenderson@hendersonlogistics.com</td></tr>
                        <tr><td style='padding:8px 0; font-size:13px; color:#64748b; border-bottom:1px solid #f1f5f9;'><strong>" . __('Requested Package:', 'shotgun-golf-pro') . "</strong></td><td style='padding:8px 0; font-size:14px; color:#0f172a; font-weight:700; border-bottom:1px solid #f1f5f9;'>Foursome Team Package (4 Golfers)</td></tr>
                    </table>";
                break;

            case 'post_event_summary':
                $subject = sprintf(
                    /* translators: %s: event title */
                    esc_html__('Thank You & Final Results: %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $preheader = sprintf(
                    /* translators: %s: event title */
                    esc_html__('Final tournament leaderboard, fundraising impact & photos for %s', 'shotgun-golf-pro'),
                    $event_title
                );
                $content_html = self::build_post_event_summary_content($event_id, 'Broderick Crawford', $primary, $accent, true);
                break;

            default:
                $subject = $event_title;
                $preheader = '';
                $content_html = '<p>' . esc_html__('Email template preview unavailable.', 'shotgun-golf-pro') . '</p>';
                break;
        }

        $html = self::render([
            'event_id'      => $event_id,
            'preheader'     => $preheader,
            'title'         => $event_title,
            'content_html'  => $content_html,
            'primary_color' => $primary,
            'accent_color'  => $accent,
        ]);

        $defs = self::get_template_definitions();
        $desc = $defs[$template_key]['description'] ?? '';

        return [
            'subject'     => $subject,
            'html'        => $html,
            'preheader'   => $preheader,
            'description' => $desc,
        ];
    }

    /**
     * Dispatch a test preview email to the specified address
     *
     * @param string $template_key Template slug.
     * @param string $to_email Recipient address.
     * @param int    $event_id Tournament event ID.
     * @return bool Whether the test was dispatched.
     */
    public static function send_test_email(string $template_key, string $to_email, int $event_id = 0): bool {
        if (!is_email($to_email)) {
            return false;
        }

        $preview = self::render_template_preview($template_key, $event_id);
        $subject = '[TEST PREVIEW] ' . $preview['subject'];

        $attachments = [];
        if (in_array($template_key, ['registration_confirmation', 'check_cleared_receipt'], true)) {
            $settings   = get_option('shotgun_pro_golf_settings', []);
            $attach_pdf = !isset($settings['attach_pdf_receipt']) || !empty($settings['attach_pdf_receipt']);
            if ($attach_pdf && class_exists('WP_Charity_Golf_PDF_Receipt') && Shotgun_Pro_Gate::can_use_pdf_receipts()) {
                $sample_data = WP_Charity_Golf_PDF_Receipt::build_sample_tax_data($event_id);
                $upload_dir  = wp_upload_dir();
                $temp_dir    = trailingslashit($upload_dir['basedir']) . 'shotgun-golf-pro-receipts';
                wp_mkdir_p($temp_dir);
                $sample_pdf  = trailingslashit($temp_dir) . 'Sample-501c3-Tax-Receipt.pdf';
                $pdf_bytes   = WP_Charity_Golf_PDF_Receipt::generate_pdf_bytes($sample_data);
                // phpcs:ignore WordPress.WP.AlternativeFileSystem.file_system_operations_file_put_contents
                file_put_contents($sample_pdf, $pdf_bytes);
                if (file_exists($sample_pdf)) {
                    $attachments[] = $sample_pdf;
                }
            }
        }

        return self::send($to_email, $subject, $preview['html'], $attachments);
    }

}
