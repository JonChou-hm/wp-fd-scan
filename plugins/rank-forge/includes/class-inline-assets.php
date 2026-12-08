<?php
/**
 * Route render-time CSS/JS through the enqueue API.
 *
 * Several admin screens build their styles and behaviour from PHP state — a
 * colour taken from a setting, a selector list assembled from the submenu, a
 * nonce handed to a click handler — and used to print that straight into the
 * page inside <style>/<script> tags. WordPress.org rejects raw tags: assets
 * must go through wp_enqueue so other code can deregister, reorder or defer
 * them, and so the page keeps a single dependency graph.
 *
 * A handle registered with src=false carries no file of its own and exists
 * only to hang inline content on, which is the documented way to enqueue
 * generated CSS/JS. Calling this during a page render still works: styles and
 * scripts enqueued after the head has printed are emitted with the footer.
 *
 * Each handle is registered once; repeated calls append to it, so a block
 * inside a loop does not restate its own CSS per iteration.
 */
if (!defined('ABSPATH')) exit;

class RANKFORGE_Inline_Assets {

    /** @var array<string,bool> handles already registered this request */
    private static $styles = [];
    private static $scripts = [];

    /**
 * @param string $handle Unique, plugin-prefixed handle.
 * @param string $css Raw CSS, without the surrounding <style> tag.
 * @param string $deps Stylesheets this must come after.
 */
    public static function style($handle, $css, $deps = []) {
        $css = trim($css);
        if ($css === '') return;

        if (empty(self::$styles[$handle])) {
            self::$styles[$handle] = true;
            wp_register_style($handle, false, $deps, RANKFORGE_VERSION);
            wp_enqueue_style($handle);
        }
        wp_add_inline_style($handle, $css);
    }

    /**
 * @param string $handle Unique, plugin-prefixed handle.
 * @param string $js Raw JavaScript, without the surrounding <script> tag.
 * @param string $deps Defaults to jQuery: the admin blocks this replaced
 * were printed below WordPress's own jQuery and
 * relied on it already being there.
 */
    public static function script($handle, $js, $deps = ['jquery']) {
        $js = trim($js);
        if ($js === '') return;

        if (empty(self::$scripts[$handle])) {
            self::$scripts[$handle] = true;
            wp_register_script($handle, false, $deps, RANKFORGE_VERSION, true);
            wp_enqueue_script($handle);
        }
        wp_add_inline_script($handle, $js);
    }

}
