<?php
/**
 * Magic Link Email Template
 *
 * Table-based HTML email with inline styles for maximum client compatibility.
 * Colors are injected from Style tab settings (mmax_style_settings) with brand defaults.
 *
 * Available variables (set by MagicLink::get_email_template()):
 *   $site_name     string  Site name
 *   $site_url      string  Home URL
 *   $magic_link    string  Magic link URL
 *   $welcome_text  string  Context-aware greeting (new/returning user)
 *   $button_text   string  CTA button text
 *   $expiry_hours  int     Token expiry in hours
 *   $primary_color string  CTA button background
 *   $accent_color  string  Heading, links
 *   $text_color    string  Body text
 *   $border_color  string  Dividers
 *   $panel_color   string  Card background
 *   $subscription  object|null  User subscription data
 *   $portal_url    string  Subscription portal magic link (if $subscription)
 *   $branding_url  string  Free-tier branding link (empty = paid tier, suppressed)
 *
 * @package MemberMagix
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($site_name); ?></title>
    <!--[if mso]>
    <style>
        table { border-collapse: collapse; }
        a { text-decoration: none; }
    </style>
    <![endif]-->
</head>
<body style="margin:0;padding:0;background-color:#FBF9F5;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%;">

<!-- Outer wrapper -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#FBF9F5;">
<tr>
<td align="center" style="padding:40px 20px;">

    <!-- Inner card -->
    <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="background-color:<?php echo esc_attr($panel_color); ?>;border-radius:10px;max-width:600px;width:100%;">

        <!-- Header: site name -->
        <tr>
            <td style="padding:30px 30px 0;font-family:Arial,Helvetica,sans-serif;">
                <h1 style="margin:0;font-size:24px;font-weight:bold;color:<?php echo esc_attr($accent_color); ?>;line-height:1.3;">
                    <?php echo esc_html($site_name); ?>
                </h1>
            </td>
        </tr>

        <!-- Body: greeting + instruction -->
        <tr>
            <td style="padding:20px 30px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:<?php echo esc_attr($text_color); ?>;">
                <p style="margin:0 0 16px;"><?php echo esc_html($welcome_text); ?></p>
                <p style="margin:0;"><?php esc_html_e('Click the button below to securely access your account:', 'membermagix'); ?></p>
            </td>
        </tr>

        <!-- CTA button -->
        <tr>
            <td align="center" style="padding:24px 30px 30px;">
                <!--[if mso]>
                <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="<?php echo esc_url($magic_link); ?>" style="height:48px;v-text-anchor:middle;width:220px;" arcsize="17%" fillcolor="<?php echo esc_attr($primary_color); ?>">
                <w:anchorlock/>
                <center style="color:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:bold;"><?php echo esc_html($button_text); ?></center>
                </v:roundrect>
                <![endif]-->
                <!--[if !mso]><!-->
                <a href="<?php echo esc_url($magic_link); ?>" style="background-color:<?php echo esc_attr($primary_color); ?>;color:#ffffff;padding:14px 32px;border-radius:8px;text-decoration:none;font-family:Arial,Helvetica,sans-serif;font-size:16px;font-weight:bold;display:inline-block;mso-padding-alt:0;text-align:center;">
                    <?php echo esc_html($button_text); ?>
                </a>
                <!--<![endif]-->
            </td>
        </tr>

        <!-- Footer: expiry + security notices -->
        <tr>
            <td style="padding:0 30px 20px;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#888888;">
                <p style="margin:0 0 8px;">
                    <?php
                    printf(
                        /* translators: %d: number of hours until the magic link expires */
                        esc_html(_n(
                            'This link will expire in %d hour.',
                            'This link will expire in %d hours.',
                            $expiry_hours,
                            'membermagix'
                        )),
                        esc_html($expiry_hours)
                    );
                    ?>
                </p>
                <p style="margin:0;"><?php esc_html_e('If you didn\'t request this link, you can safely ignore this email.', 'membermagix'); ?></p>
            </td>
        </tr>

        <?php if (!empty($subscription) && !empty($portal_url)): ?>
        <!-- Subscription management section -->
        <tr>
            <td style="padding:15px 30px;">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 auto;">
                    <tr>
                        <td style="border-radius:6px;background:<?php echo esc_attr($accent_color ?? '#2BB5A0'); ?>;">
                            <a href="<?php echo esc_url($portal_url); ?>" target="_blank" style="border:15px solid <?php echo esc_attr($accent_color ?? '#2BB5A0'); ?>;font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:bold;line-height:1.1;text-decoration:none;display:block;border-radius:6px;color:#ffffff;"><?php esc_html_e('Manage your subscription', 'membermagix'); ?></a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <?php endif; ?>

        <!-- Divider -->
        <tr>
            <td style="padding:0 30px;">
                <hr style="border:none;border-top:1px solid <?php echo esc_attr($border_color); ?>;margin:10px 0;">
            </td>
        </tr>

        <!-- Signature -->
        <tr>
            <td style="padding:20px 30px;text-align:center;font-family:Arial,Helvetica,sans-serif;font-size:12px;color:#999999;">
                <?php echo esc_html($site_name); ?> | <a href="<?php echo esc_url($site_url); ?>" style="color:<?php echo esc_attr($accent_color); ?>;text-decoration:none;"><?php echo esc_url($site_url); ?></a>
            </td>
        </tr>

        <?php if (!empty($branding_url)) : ?>
        <!-- Free-tier branding -->
        <tr>
            <td style="padding:0 30px 16px;text-align:center;font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#bbbbbb;">
                <a href="<?php echo esc_url($branding_url); ?>" target="_blank" rel="noopener" style="color:#bbbbbb;text-decoration:none;">Powered by membermagix.com</a>
            </td>
        </tr>
        <?php endif; ?>

    </table>
    <!-- /Inner card -->

</td>
</tr>
</table>
<!-- /Outer wrapper -->

</body>
</html>
