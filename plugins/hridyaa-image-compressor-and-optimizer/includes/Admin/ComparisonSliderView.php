<?php
/**
 * Interactive Visual Split-View Image Comparison Slider HTML Renderer.
 *
 * Renders the pure CSS / Vanilla JS before-and-after split comparison preview
 * with live quality preset toggles and format selection.
 *
 * @package NextGen\Admin
 */

namespace NextGen\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ComparisonSliderView {

    /**
     * Render the Visual Comparison Slider component.
     *
     * @param int|null $defaultAttachmentId Sample attachment ID to load.
     * @return string Safe HTML markup.
     */
    public static function render(?int $defaultAttachmentId = null): string {
        $activePreset = QualityPresetManager::getActivePreset();
        $isPro = \NextGen\Core\Features::isAvifEnabled();

        ob_start();
        ?>
        <div class="nextgen-comparison-card">
            <div class="nextgen-comparison-header">
                <h3><?php esc_html_e('Interactive Visual Quality & Format Visualizer', 'hridyaa-image-compressor-and-optimizer'); ?></h3>
                <p class="nextgen-comparison-subtitle">
                    <?php esc_html_e('Compare visual fidelity and byte reduction on your actual media files in real time without modifying original files.', 'hridyaa-image-compressor-and-optimizer'); ?>
                </p>
            </div>

            <div class="nextgen-comparison-controls">
                <div class="nextgen-control-group">
                    <label for="nextgen-comparison-sample"><strong><?php esc_html_e('Select Sample Image:', 'hridyaa-image-compressor-and-optimizer'); ?></strong></label>
                    <select id="nextgen-comparison-sample" class="nextgen-select">
                        <option value=""><?php esc_html_e('-- Choose Media Attachment --', 'hridyaa-image-compressor-and-optimizer'); ?></option>
                    </select>
                </div>

                <div class="nextgen-control-group">
                    <label><strong><?php esc_html_e('Target Format:', 'hridyaa-image-compressor-and-optimizer'); ?></strong></label>
                    <div class="nextgen-radio-pills">
                        <label class="nextgen-pill">
                            <input type="radio" name="nextgen_cmp_format" value="webp" checked>
                            <span>WebP</span>
                        </label>
                        <label class="nextgen-pill <?php echo !$isPro ? 'nextgen-pill-disabled' : ''; ?>">
                            <input type="radio" name="nextgen_cmp_format" value="avif" <?php echo !$isPro ? 'disabled' : ''; ?>>
                            <span>AVIF <?php echo !$isPro ? '<span class="nextgen-badge-pro">PRO</span>' : ''; ?></span>
                        </label>
                    </div>
                </div>

                <div class="nextgen-control-group">
                    <label><strong><?php esc_html_e('Quality Preset:', 'hridyaa-image-compressor-and-optimizer'); ?></strong></label>
                    <div class="nextgen-radio-pills">
                        <label class="nextgen-pill">
                            <input type="radio" name="nextgen_cmp_preset" value="high" <?php checked($activePreset, 'high'); ?>>
                            <span><?php esc_html_e('High Quality', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        </label>
                        <label class="nextgen-pill">
                            <input type="radio" name="nextgen_cmp_preset" value="balanced" <?php checked($activePreset, 'balanced'); ?>>
                            <span><?php esc_html_e('Balanced', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        </label>
                        <label class="nextgen-pill">
                            <input type="radio" name="nextgen_cmp_preset" value="aggressive" <?php checked($activePreset, 'aggressive'); ?>>
                            <span><?php esc_html_e('Aggressive', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        </label>
                    </div>
                </div>

                <div class="nextgen-control-group nextgen-action-group">
                    <button type="button" id="nextgen-generate-preview-btn" class="button button-primary">
                        <?php esc_html_e('Generate Live Preview', 'hridyaa-image-compressor-and-optimizer'); ?>
                    </button>
                </div>
            </div>

            <!-- Comparison Stage -->
            <div id="nextgen-comparison-stage" class="nextgen-comparison-stage" style="display: none;">
                <div class="nextgen-split-container" id="nextgen-split-container">
                    <img id="nextgen-img-original" class="nextgen-img-original" src="" alt="<?php esc_attr_e('Original', 'hridyaa-image-compressor-and-optimizer'); ?>">
                    <div class="nextgen-split-overlay" id="nextgen-split-overlay">
                        <img id="nextgen-img-preview" class="nextgen-img-preview" src="" alt="<?php esc_attr_e('Preview', 'hridyaa-image-compressor-and-optimizer'); ?>">
                    </div>
                    <div class="nextgen-split-handle" id="nextgen-split-handle">
                        <div class="nextgen-handle-line"></div>
                        <div class="nextgen-handle-circle">↔</div>
                    </div>
                    <span class="nextgen-label nextgen-label-before"><?php esc_html_e('Original', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                    <span class="nextgen-label nextgen-label-after" id="nextgen-label-after"><?php esc_html_e('Optimized', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                </div>

                <div class="nextgen-comparison-metrics" id="nextgen-comparison-metrics">
                    <div class="nextgen-metric-box">
                        <span class="nextgen-metric-label"><?php esc_html_e('Original Size', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-val" id="nextgen-val-orig">--</span>
                    </div>
                    <div class="nextgen-metric-box">
                        <span class="nextgen-metric-label"><?php esc_html_e('Preview Size', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-val" id="nextgen-val-prev">--</span>
                    </div>
                    <div class="nextgen-metric-box nextgen-metric-highlight">
                        <span class="nextgen-metric-label"><?php esc_html_e('Bytes Saved', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-val" id="nextgen-val-saved">--</span>
                    </div>
                    <div class="nextgen-metric-box nextgen-metric-highlight">
                        <span class="nextgen-metric-label"><?php esc_html_e('Reduction', 'hridyaa-image-compressor-and-optimizer'); ?></span>
                        <span class="nextgen-metric-val" id="nextgen-val-percent">--</span>
                    </div>
                </div>
            </div>
        </div>

        <?php
        return ob_get_clean();
    }
}
