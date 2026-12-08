<?php

namespace Builderius\Bundle\BuilderBundle\Condition;

use Builderius\Swoop\Bundle\ConditionBundle\Model\AbstractCondition;

/**
 * Whether this request is Builderius' to render.
 *
 * Builderius owns every page one of its templates applies to. An editing surface is not one
 * of those pages: when a user opens a post in another builder, that builder's canvas is an
 * ordinary front-end request for the same URL, and Builderius' apply rules match it exactly
 * as they match the live page. The result is that the editor shows the Builderius template
 * rather than the post being edited, and there is no way to work.
 *
 * So ownership of a *page* and ownership of a *request* are not the same thing, and this is
 * where they part company. The live page stays Builderius'; the editing canvas belongs to
 * whoever is editing.
 *
 * Each builder is asked through its own public API rather than by looking for its query
 * parameters. Elementor's check, for one, verifies both the post id and the user's
 * capability to edit it — reimplementing that here would get it subtly wrong, and getting it
 * wrong means either a broken editor or a hijackable front end.
 */
class IsNotForeignBuilderRequestCondition extends AbstractCondition
{
    /**
     * @var bool
     */
    private $resolved = false;

    /**
     * @var string|null
     */
    private $editing;

    protected function getResult(): bool
    {
        $handles = $this->editingBuilder() === null;

        /**
         * Whether Builderius renders this request at all.
         *
         * False stands Builderius down completely: no template takeover, no theme removal,
         * no assets. Intended for another builder's editing surface, and as the escape hatch
         * for one this does not know about yet.
         *
         * Subscribe by `plugins_loaded` at the latest — this is asked once per service that
         * gates on it, from early in the request onwards.
         *
         * @param bool $handles
         */
        return (bool) apply_filters('builderius_handles_request', $handles);
    }

    /**
     * Which builder, if any, is editing right now.
     *
     * Written as plain checks rather than a table of closures on purpose: every front-end
     * service gates on this, so it is asked a few hundred times per request, and building
     * the table each time cost more than the checks it held.
     *
     * Each builder is asked through its own public API. Elementor's check verifies the post
     * id and the user's capability to edit it; reimplementing that from query parameters
     * would get it subtly wrong, and wrong in the direction of a front end anyone can take
     * over by adding a parameter to the URL.
     *
     * A third party's own check throwing is not grounds for changing our mind about the
     * request, so each is isolated.
     *
     * @return string|null
     */
    private function editingBuilder(): ?string
    {
        // Asked a few hundred times per request, and the answer cannot change within one:
        // whether a builder is editing is settled before anything renders. Elementor's check
        // alone resolves the post and tests the user's capabilities, which measured at four
        // milliseconds a request when it ran every time.
        if ($this->resolved) {
            return $this->editing;
        }

        $editing = $this->detectEditingBuilder();

        // Nothing can be concluded before the other builders' plugins have loaded — asked
        // that early, every one of them is simply absent. Answer, but do not remember it.
        if (!did_action('plugins_loaded')) {
            return $editing;
        }

        $this->resolved = true;
        $this->editing = $editing;

        return $this->editing;
    }

    /**
     * @return string|null
     */
    private function detectEditingBuilder(): ?string
    {
        try {
            if (class_exists('\\Elementor\\Plugin') && property_exists('\\Elementor\\Plugin', 'instance')) {
                $plugin = \Elementor\Plugin::$instance;
                if (is_object($plugin)) {
                    // The canvas is a front-end request carrying ?elementor-preview=<id>;
                    // the panel around it is edit mode.
                    if (
                        isset($plugin->preview) && is_object($plugin->preview)
                        && method_exists($plugin->preview, 'is_preview_mode')
                        && $plugin->preview->is_preview_mode()
                    ) {
                        return 'elementor';
                    }
                    if (
                        isset($plugin->editor) && is_object($plugin->editor)
                        && method_exists($plugin->editor, 'is_edit_mode')
                        && $plugin->editor->is_edit_mode()
                    ) {
                        return 'elementor';
                    }
                }
            }
        } catch (\Throwable $e) {
            // fall through
        }

        try {
            if (function_exists('bricks_is_builder') && bricks_is_builder()) {
                return 'bricks';
            }
        } catch (\Throwable $e) {
        }

        try {
            if (function_exists('et_core_is_fb_enabled') && et_core_is_fb_enabled()) {
                return 'divi';
            }
        } catch (\Throwable $e) {
        }

        try {
            if (
                class_exists('\\FLBuilderModel')
                && method_exists('\\FLBuilderModel', 'is_builder_active')
                && \FLBuilderModel::is_builder_active()
            ) {
                return 'beaver-builder';
            }
        } catch (\Throwable $e) {
        }

        try {
            if (function_exists('vc_is_inline') && vc_is_inline()) {
                return 'wpbakery';
            }
        } catch (\Throwable $e) {
        }

        // Oxygen defines this the moment it takes a request for its builder.
        if (defined('SHOW_CT_BUILDER')) {
            return 'oxygen';
        }

        return null;
    }
}
