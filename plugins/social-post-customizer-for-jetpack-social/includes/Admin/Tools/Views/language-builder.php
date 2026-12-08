<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template-local variables are supplied by the plugin view renderer and are intentionally unprefixed.
/**
 * Language Builder View
 *
 * @package JetpackSocialPostCustomizer
 * @since 3.0.0
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$language_builder = $language_builder ?? array();

?>

<div class="postbox">

  <h2 class="hndle">
    <span>
      <?php
      esc_html_e(
          'Language Builder',
          'social-post-customizer-for-jetpack-social'
      );
      ?>
    </span>
  </h2>

  <div class="inside">

    <?php
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect/status value; the associated state-changing POST action is protected by check_admin_referer().
    $status = isset($_GET['jspc_language_builder'])
        ? sanitize_key(
                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect/status value; the associated state-changing POST action is protected by check_admin_referer().
                    wp_unslash($_GET['jspc_language_builder'])
        )
        : '';
    ?>

    <?php if ('' !== $status) : ?>

      <?php if ('success' === $status) : ?>

        <div class="notice notice-success inline">
          <p>
            <?php
            esc_html_e(
                'Translation files generated successfully.',
                'social-post-customizer-for-jetpack-social'
            );
            ?>
          </p>
        </div>

      <?php elseif ('error' === $status) : ?>

        <div class="notice notice-error inline">
          <p>
            <?php
            esc_html_e(
                'Language Builder failed.',
                'social-post-customizer-for-jetpack-social'
            );
            ?>
          </p>
        </div>

      <?php endif; ?>

    <?php endif; ?>

    <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success-status flag; it does not perform a state-changing action.
    if (isset($_GET['jspc_language_changed']) && '1' === sanitize_key(wp_unslash($_GET['jspc_language_changed']))) : ?>
      <div class="notice notice-success inline">
        <p><?php esc_html_e('Language changed successfully.', 'social-post-customizer-for-jetpack-social'); ?></p>
      </div>
    <?php endif; ?>

    <form
      method="post"
      action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
      id="jspc-language-builder-form">

      <?php wp_nonce_field('jspc_language_builder'); ?>

      <input type="hidden" name="action" value="jspc_language_builder">

      <p>
        <?php
        esc_html_e(
            'Generate POT, PO, and MO translation files.',
            'social-post-customizer-for-jetpack-social'
        );
        ?>
      </p>
      <p>
        <label for="jspc-language"><strong><?php esc_html_e('Language','social-post-customizer-for-jetpack-social'); ?></strong></label>
        <br>
        <select id="jspc-language" name="jspc_language" class="regular-text">
          <?php
          $locales = (array) ($language_builder['locales'] ?? []);
          $current_locale = (string) ($language_builder['current_locale'] ?? 'ja_JP');
          if (!isset($locales[$current_locale])) { $current_locale = 'ja_JP'; }
          foreach ($locales as $locale => $label) :
          ?>
            <option value="<?php echo esc_attr($locale); ?>" <?php selected($current_locale, $locale); ?>>
              <?php echo esc_html($label . ' (' . $locale . ')'); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </p>


      <p>
        <button
          type="submit"
          class="button button-primary"
          id="jspc-language-builder"
          name="jspc_language_builder">
          <?php
          esc_html_e(
              'Generate Translation Files',
              'social-post-customizer-for-jetpack-social'
          );
          ?>
        </button>
      </p>

      <hr>

      <h3>
        <?php
        esc_html_e(
            'Output Files',
            'social-post-customizer-for-jetpack-social'
        );
        ?>
      </h3>

      <ul>

        <li>
          <?php
          echo esc_html(
              basename(
                  (string) ($language_builder['pot_file'] ?? '')
              )
          );
          ?>
        </li>

        <?php
        /*
         * The Japanese PO is the internal/source-language catalog and is
         * intentionally not shown in the user-facing output list.
         * The POT and generated MO remain visible as build outputs.
         */
        $jspc_po_file = basename(
            (string) ($language_builder['po_file'] ?? '')
        );
        if (
            '' !== $jspc_po_file
            && 'social-post-customizer-for-jetpack-social-ja_JP.po' !== $jspc_po_file
        ) :
        ?>
          <li>
            <?php echo esc_html($jspc_po_file); ?>
          </li>
        <?php endif; ?>

        <?php
        $jspc_mo_file = basename(
            (string) ($language_builder['mo_file'] ?? '')
        );
        if ('' !== $jspc_mo_file) :
        ?>
          <li>
            <?php echo esc_html($jspc_mo_file); ?>
          </li>
        <?php endif; ?>

      </ul>

    </form>

  </div>

</div>
