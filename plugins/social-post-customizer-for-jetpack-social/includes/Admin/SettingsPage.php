<?php
/**
 * Settings Page
 *
 * @package JetpackSocialPostCustomizer
 */

declare(strict_types=1);

namespace JetpackSocialPostCustomizer\Admin;

use JetpackSocialPostCustomizer\Core\Plugin;

use JetpackSocialPostCustomizer\Contracts\HookableInterface;
use JetpackSocialPostCustomizer\Repositories\OptionRepository;

defined('ABSPATH') || exit;

final class SettingsPage implements HookableInterface
{
    private OptionRepository $options;

    public function __construct(OptionRepository $options)
    {
        $this->options = $options;
    }

    public function register(): void
    {
        add_action(
            'admin_init',
            function (): void {
                register_setting(
                    'jspc_settings_group',
                    'jspc_options',
                    [
                        'type' => 'array',
                        'sanitize_callback' => [ $this, 'sanitize' ],
                        'default' => $this->options->all(),
                    ]
                );
            }
        );
    }

    public function sanitize(mixed $input): array
    {
        $in = is_array($input) ? $input : [];

        // Preserve options that are not exposed by this settings screen.
        // Only fields submitted by the current form are sanitized and replaced.
        $options = $this->options->all();

        $options['show_url'] = !empty($in['show_url']);
        $options['show_excerpt'] = !empty($in['show_excerpt']);
        // Allow users to independently include WordPress categories and tags as hashtags.
        $options['use_categories'] = !empty($in['use_categories']);
        $options['use_post_tags'] = !empty($in['use_post_tags']);
        // Legacy hashtag limit options are intentionally not updated because
        // hashtag generation no longer truncates output by network/global limits.
        $options['trim_title'] = !empty($in['trim_title']);
        $options['title_max_length'] = min(300, max(10, (int)($in['title_max_length'] ?? 120)));
        // Fix65: excerpt length is independently configurable.
        $options['excerpt_length'] = min(5000, max(1, (int)($in['excerpt_length'] ?? 160)));
        // Fix68: optional suffix appended to generated excerpts.

        return $options;
    }

    public function render(): void
    {

    // Load the selected JSPC locale before building/rendering any UI strings.
    Plugin::beginSelectedLocale();
        $o = $this->options->all();
        ?>
<div class="wrap">
<h1><?php esc_html_e('Post Customizer for Jetpack Social','social-post-customizer-for-jetpack-social'); ?></h1>

<form method="post" action="options.php">
<?php settings_fields('jspc_settings_group'); ?>

<table class="form-table jspc-settings-table">

    <tr><th><?php esc_html_e('Title Length','social-post-customizer-for-jetpack-social'); ?></th><td><input type="number" min="10" max="300" name="jspc_options[title_max_length]" value="<?php echo esc_attr((string)($o['title_max_length'] ?? 120)); ?>"></td></tr>

    <tr><th><?php esc_html_e('Trim Title','social-post-customizer-for-jetpack-social'); ?></th><td><label><input type="checkbox" name="jspc_options[trim_title]" value="1" <?php checked($o['trim_title'] ?? false); ?>> <?php esc_html_e('Enabled','social-post-customizer-for-jetpack-social'); ?></label></td></tr>

    <tr><th><?php esc_html_e('Show URL','social-post-customizer-for-jetpack-social'); ?></th><td><label><input type="checkbox" name="jspc_options[show_url]" value="1" <?php checked($o['show_url'] ?? false); ?>> <?php esc_html_e('Enabled','social-post-customizer-for-jetpack-social'); ?></label></td></tr>
    <tr><th></th><td><p class="description jspc-url-notice"><strong><?php esc_html_e('Facebook URL display notice:', 'social-post-customizer-for-jetpack-social'); ?></strong> <?php esc_html_e('Facebook may automatically remove, omit, or hide URLs in the post body when publishing. Even if this plugin inserts a URL, the final URL display is controlled by Facebook.', 'social-post-customizer-for-jetpack-social'); ?></p></td></tr>

    <tr><th><?php esc_html_e('Show Excerpt','social-post-customizer-for-jetpack-social'); ?></th><td><label><input type="checkbox" name="jspc_options[show_excerpt]" value="1" <?php checked($o['show_excerpt'] ?? true); ?>> <?php esc_html_e('Enabled','social-post-customizer-for-jetpack-social'); ?></label></td></tr>

    <tr><th><?php esc_html_e('Excerpt Length','social-post-customizer-for-jetpack-social'); ?></th><td>
        <input type="number" min="1" max="5000" name="jspc_options[excerpt_length]" value="<?php echo esc_attr((string)($o['excerpt_length'] ?? 160)); ?>">
        <p class="description"><?php esc_html_e('Recommended: 50–250 characters. You can set a custom length.', 'social-post-customizer-for-jetpack-social'); ?></p>
    </td></tr>




    <tr><th><?php esc_html_e('Category Hashtags','social-post-customizer-for-jetpack-social'); ?></th><td>
        <label><input type="checkbox" name="jspc_options[use_categories]" value="1" <?php checked($o['use_categories'] ?? true); ?>> <?php esc_html_e('Convert post categories to hashtags','social-post-customizer-for-jetpack-social'); ?></label>
        <p class="description"><?php esc_html_e('When enabled, categories assigned to the post are added to the social post as hashtags, for example: WordPress → #WordPress.', 'social-post-customizer-for-jetpack-social'); ?></p>
    </td></tr>

    <tr><th><?php esc_html_e('Post Tag Hashtags','social-post-customizer-for-jetpack-social'); ?></th><td>
        <label><input type="checkbox" name="jspc_options[use_post_tags]" value="1" <?php checked($o['use_post_tags'] ?? true); ?>> <?php esc_html_e('Convert post tags to hashtags','social-post-customizer-for-jetpack-social'); ?></label>
        <p class="description"><?php esc_html_e('When enabled, tags assigned to the post are added to the social post as hashtags, for example: SEO → #SEO.', 'social-post-customizer-for-jetpack-social'); ?></p>
    </td></tr>





</table>

<?php submit_button(); ?>
</form>
</div>
<?php
    }

    public function getPageSlug(): string
    {
        return 'jspc-settings';
    }
}
