<?php
/**
 * Plugin Name: Smart Alt Image Meta
 * Description: Intelligently optimize image metadata - titles, alt text, and descriptions using your site identity. 100% Free & Unlimited.
 * Version: 2.1.5
 * Author: Webeto.in
 * Author URI: https://webeto.in
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: smart-alt-image-meta
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Main plugin class
 * 
 * @since 2.1.5
 */
class SAMeta_Optimizer {

    /**
     * @var bool Flag to prevent recursion during bulk processing
     */
    private $is_bulk_processing = false;

    /**
     * @var bool Flag to prevent recursion during meta updates
     */
    private $is_updating_meta = false;

    /**
     * @var int Counter for fallback alphabetical suffixes
     */
    private $bulk_fallback_counter = 0;

    /**
     * @var string Option prefix for plugin settings
     */
    private $option_prefix = 'sameta_';

    /**
     * Constructor - Initialize plugin hooks
     */
    public function __construct() {
        // Hooks for automatic optimization during new uploads
        add_filter('wp_handle_upload_prefilter', array($this, 'sameta_clean_image_filename_on_upload'));
        add_action('add_attachment', array($this, 'sameta_update_image_metadata_on_upload'));

        // Admin hooks
        add_action('admin_menu', array($this, 'sameta_create_standalone_admin_menu'));
        add_action('admin_init', array($this, 'sameta_handle_bulk_optimization'));
        add_action('admin_init', array($this, 'sameta_handle_undo_operation'));
        add_action('admin_enqueue_scripts', array($this, 'sameta_enqueue_admin_assets'));
        
        // AJAX handlers
        add_action('wp_ajax_sameta_get_bulk_progress', array($this, 'sameta_ajax_get_bulk_progress'));
        add_action('wp_ajax_sameta_start_bulk_optimization', array($this, 'sameta_ajax_start_bulk_optimization'));
        add_action('wp_ajax_sameta_stop_bulk_optimization', array($this, 'sameta_ajax_stop_bulk_optimization'));
        add_action('wp_ajax_sameta_update_site_name', array($this, 'sameta_ajax_update_site_name'));
        add_action('wp_ajax_sameta_reset_progress', array($this, 'sameta_ajax_reset_progress'));
    }

    /**
     * Enqueue admin assets using WordPress functions
     */
    public function sameta_enqueue_admin_assets($hook) {
        if ($hook !== 'toplevel_page_smart-alt-image-meta') {
            return;
        }
        
        // Register and enqueue CSS with version
        wp_register_style('sameta-admin-styles', false, array(), '2.1.5');
        wp_enqueue_style('sameta-admin-styles');
        wp_add_inline_style('sameta-admin-styles', $this->sameta_get_admin_styles());
        
        // Register and enqueue JS with version
        wp_register_script('sameta-admin-scripts', false, array('jquery'), '2.1.5', true);
        wp_enqueue_script('sameta-admin-scripts');
        wp_add_inline_script('sameta-admin-scripts', $this->sameta_get_admin_scripts());
        
        // Localize script for AJAX
        wp_localize_script('sameta-admin-scripts', 'sameta_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('sameta_ajax_nonce'),
            'stop_nonce' => wp_create_nonce('sameta_stop_nonce'),
            'site_name_nonce' => wp_create_nonce('sameta_site_name_nonce'),
            'reset_nonce' => wp_create_nonce('sameta_reset_nonce')
        ));
    }

    /**
     * Get admin styles
     */
    private function sameta_get_admin_styles() {
        return '
        .sameta-container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 0 20px;
        }
        .sameta-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 40px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }
        .sameta-header h1 {
            color: white !important;
            margin: 0 !important;
            font-size: 28px !important;
            font-weight: 700 !important;
        }
        .sameta-header p {
            margin: 10px 0 0 0 !important;
            opacity: 0.9;
            font-size: 16px;
        }
        .sameta-header a {
            color: white !important;
            text-decoration: underline !important;
            font-weight: 600;
        }
        .sameta-header a:hover {
            color: #ffeaa7 !important;
        }
        .sameta-card {
            background: white;
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            border: 1px solid #e8ecf1;
            transition: all 0.3s ease;
        }
        .sameta-card:hover {
            box-shadow: 0 5px 20px rgba(0,0,0,0.12);
        }
        .sameta-card h2 {
            margin-top: 0 !important;
            color: #2c3e50;
            font-size: 22px !important;
            font-weight: 600 !important;
            border-bottom: 2px solid #f0f2f5;
            padding-bottom: 15px;
        }
        .sameta-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        .sameta-stat-item {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
        }
        .sameta-stat-item .number {
            font-size: 32px;
            font-weight: 700;
            color: #667eea;
            display: block;
        }
        .sameta-stat-item .label {
            font-size: 14px;
            color: #6c757d;
            margin-top: 5px;
        }
        .sameta-btn {
            display: inline-block;
            padding: 12px 30px;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.3s ease;
            font-size: 16px;
        }
        .sameta-btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.4);
        }
        .sameta-btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(102, 126, 234, 0.5);
            color: white;
        }
        .sameta-btn-primary:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }
        .sameta-btn-danger {
            background: #e74c3c;
            color: white;
        }
        .sameta-btn-danger:hover {
            background: #c0392b;
            color: white;
        }
        .sameta-btn-success {
            background: #27ae60;
            color: white;
        }
        .sameta-btn-success:hover {
            background: #229954;
            color: white;
        }
        .sameta-btn-secondary {
            background: #95a5a6;
            color: white;
        }
        .sameta-btn-secondary:hover {
            background: #7f8c8d;
            color: white;
        }
        .sameta-alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid;
        }
        .sameta-alert-info {
            background: #e8f4fd;
            border-color: #3498db;
            color: #2c3e50;
        }
        .sameta-alert-success {
            background: #d5f5e3;
            border-color: #27ae60;
            color: #1a7a42;
        }
        .sameta-alert-warning {
            background: #fdebd0;
            border-color: #f39c12;
            color: #7d6608;
        }
        .sameta-code {
            background: #f0f2f5;
            padding: 10px 15px;
            border-radius: 6px;
            font-family: "Courier New", monospace;
            font-size: 14px;
            color: #2c3e50;
            border: 1px solid #e8ecf1;
        }
        .sameta-last-run {
            background: #f8f9fa;
            padding: 15px 20px;
            border-radius: 8px;
            border-left: 4px solid #667eea;
            margin: 15px 0;
        }
        .sameta-feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 20px 0;
        }
        .sameta-feature-item {
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #e8ecf1;
        }
        .sameta-feature-item .icon {
            font-size: 24px;
            margin-bottom: 10px;
        }
        .sameta-feature-item h4 {
            margin: 0 0 10px 0;
            color: #2c3e50;
        }
        .sameta-feature-item p {
            margin: 0;
            color: #6c757d;
            font-size: 14px;
        }
        #sameta-progress-container {
            display: none;
            margin: 20px 0;
            padding: 20px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #e8ecf1;
        }
        .sameta-progress-bar {
            width: 100%;
            height: 30px;
            background-color: #e8ecf1;
            border-radius: 15px;
            overflow: hidden;
            margin: 10px 0;
            position: relative;
        }
        .sameta-progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #667eea 0%, #764ba2 100%);
            width: 0%;
            border-radius: 15px;
            transition: width 0.8s ease;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 14px;
        }
        .sameta-progress-text {
            text-align: center;
            margin: 10px 0;
            font-size: 16px;
            color: #2c3e50;
            font-weight: 500;
        }
        .sameta-progress-stats {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            color: #6c757d;
            padding: 5px 0;
        }
        .sameta-progress-stats span {
            font-weight: 600;
            color: #2c3e50;
        }
        .sameta-progress-status {
            margin-top: 10px;
            padding: 10px;
            border-radius: 5px;
            text-align: center;
        }
        .sameta-progress-status.info {
            background: #e8f4fd;
            color: #2c3e50;
        }
        .sameta-progress-status.success {
            background: #d5f5e3;
            color: #1a7a42;
        }
        .sameta-progress-status.error {
            background: #fdebd0;
            color: #7d6608;
        }
        .sameta-progress-status.stopped {
            background: #f8f9fa;
            color: #6c757d;
            border: 1px solid #e8ecf1;
        }
        .sameta-button-group {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }
        .sameta-site-name-box {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #e8ecf1;
            margin: 15px 0;
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        .sameta-site-name-box .site-name-display {
            font-size: 20px;
            font-weight: 600;
            color: #2c3e50;
            flex: 1;
        }
        .sameta-site-name-box .site-name-edit {
            display: none;
            flex: 1;
        }
        .sameta-site-name-box .site-name-edit input {
            width: 100%;
            padding: 10px 15px;
            border: 2px solid #667eea;
            border-radius: 8px;
            font-size: 16px;
            background: white;
        }
        .sameta-site-name-box .site-name-edit input:focus {
            outline: none;
            border-color: #764ba2;
        }
        @media (max-width: 768px) {
            .sameta-header {
                padding: 20px;
            }
            .sameta-header h1 {
                font-size: 22px !important;
            }
            .sameta-stats {
                grid-template-columns: 1fr;
            }
            .sameta-progress-stats {
                flex-direction: column;
                gap: 5px;
            }
            .sameta-button-group {
                flex-direction: column;
            }
            .sameta-site-name-box {
                flex-direction: column;
                text-align: center;
            }
        }
        ';
    }

    /**
     * Get admin scripts - FIXED: Undo button handler added
     */
    private function sameta_get_admin_scripts() {
        return '
        jQuery(document).ready(function($) {
            var sametaProgressInterval = null;
            var sametaIsProcessing = false;
            var sametaIsStopped = false;
            var sametaIsComplete = false;
            var sametaRetryCount = 0;
            var sametaMaxRetries = 5;
            var sametaProgressData = null;

            // Undo button handler - FIXED
            $(document).on("click", "#sameta-undo-button", function(e) {
                e.preventDefault();
                if (confirm("⚠️ Are you sure you want to undo all changes? This CANNOT be undone!")) {
                    $("#sameta-undo-form").submit();
                }
                return false;
            });

            function sametaUpdateProgress() {
                $.ajax({
                    url: sameta_ajax.ajax_url,
                    type: "POST",
                    data: {
                        action: "sameta_get_bulk_progress",
                        _ajax_nonce: sameta_ajax.nonce
                    },
                    timeout: 30000,
                    success: function(response) {
                        sametaRetryCount = 0;
                        
                        if (response.success) {
                            sametaProgressData = response.data;
                            var data = response.data;
                            var total = parseInt(data.total) || 0;
                            var current = parseInt(data.current) || 0;
                            
                            // Calculate percentage
                            var percentage = 0;
                            if (total > 0) {
                                percentage = (current / total) * 100;
                                if (current >= total && data.status === "complete") {
                                    percentage = 100;
                                } else {
                                    percentage = Math.min(percentage, 99.9);
                                }
                            }
                            percentage = Math.round(percentage * 10) / 10;
                            
                            $("#sameta-progress-bar").css("width", percentage + "%");
                            $("#sameta-progress-percent").text(percentage + "%");
                            $("#sameta-progress-number").text(current);
                            $("#sameta-progress-total").text(total);
                            $("#sameta-progress-text").text(current + " / " + total + " images processed");
                            
                            if (current >= total && total > 0 && data.status === "complete") {
                                sametaIsComplete = true;
                                sametaIsProcessing = false;
                                sametaIsStopped = false;
                                clearInterval(sametaProgressInterval);
                                $(".sameta-btn-primary").prop("disabled", false).text("🚀 Optimize Now");
                                $(".sameta-btn-danger").prop("disabled", true);
                                
                                $("#sameta-progress-status")
                                    .removeClass("info error stopped")
                                    .addClass("success")
                                    .html("✅ <strong>Complete!</strong> Successfully optimized " + current + " images.");
                            } 
                            else if (data.status === "stopped" || sametaIsStopped) {
                                sametaIsStopped = true;
                                sametaIsProcessing = false;
                                sametaIsComplete = false;
                                
                                if (sametaProgressInterval) {
                                    clearInterval(sametaProgressInterval);
                                    sametaProgressInterval = null;
                                }
                                
                                // Hide progress container
                                $("#sameta-progress-container").hide();
                                $("#sameta-progress-status").hide();
                                $(".sameta-btn-primary").prop("disabled", false).text("🚀 Optimize Now");
                                $(".sameta-btn-danger").prop("disabled", true);
                            } 
                            else if (data.status === "processing") {
                                if (!sametaIsStopped && !sametaIsComplete) {
                                    $("#sameta-progress-status")
                                        .removeClass("success error stopped")
                                        .addClass("info")
                                        .html("🔄 Processing images... (" + current + " / " + total + ")");
                                }
                            }
                        } else {
                            sametaRetryCount++;
                            if (sametaRetryCount < sametaMaxRetries && sametaIsProcessing) {
                                setTimeout(sametaUpdateProgress, 3000);
                            }
                        }
                    },
                    error: function() {
                        sametaRetryCount++;
                        if (sametaRetryCount < sametaMaxRetries && sametaIsProcessing) {
                            setTimeout(sametaUpdateProgress, 3000);
                        } else if (sametaIsProcessing) {
                            $("#sameta-progress-status")
                                .removeClass("success stopped")
                                .addClass("error")
                                .html("⚠️ Progress update timed out. Please refresh the page.");
                        }
                    }
                });
            }

            function sametaResetProgress() {
                $.ajax({
                    url: sameta_ajax.ajax_url,
                    type: "POST",
                    data: {
                        action: "sameta_reset_progress",
                        _ajax_nonce: sameta_ajax.reset_nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            if (sametaProgressInterval) {
                                clearInterval(sametaProgressInterval);
                                sametaProgressInterval = null;
                            }
                            $("#sameta-progress-container").hide();
                            $("#sameta-progress-status").hide();
                            $(".sameta-btn-primary").prop("disabled", false).text("🚀 Optimize Now");
                            $(".sameta-btn-danger").prop("disabled", true);
                            sametaIsProcessing = false;
                            sametaIsStopped = false;
                            sametaIsComplete = false;
                            location.reload();
                        }
                    }
                });
            }

            // Stop button handler
            $(document).on("click", "#sameta-stop-button", function() {
                var $btn = $(this);
                
                if (sametaIsComplete) {
                    alert("Process is already complete.");
                    return false;
                }
                
                if (!sametaIsProcessing) {
                    if ($("#sameta-progress-container").is(":visible") && !sametaIsStopped && !sametaIsComplete) {
                        if (confirm("The process appears to be stuck. Would you like to reset the progress?")) {
                            sametaResetProgress();
                        }
                    }
                    return false;
                }
                
                if (confirm("Are you sure you want to stop the bulk optimization process?")) {
                    $btn.prop("disabled", true).text("⏹️ Stopping...");
                    
                    $.ajax({
                        url: sameta_ajax.ajax_url,
                        type: "POST",
                        data: {
                            action: "sameta_stop_bulk_optimization",
                            _ajax_nonce: sameta_ajax.stop_nonce
                        },
                        success: function(response) {
                            if (response.success) {
                                sametaIsStopped = true;
                                sametaIsProcessing = false;
                                sametaIsComplete = false;
                                
                                if (sametaProgressInterval) {
                                    clearInterval(sametaProgressInterval);
                                    sametaProgressInterval = null;
                                }
                                
                                $("#sameta-progress-container").hide();
                                $("#sameta-progress-status").hide();
                                $(".sameta-btn-primary").prop("disabled", false).text("🚀 Optimize Now");
                                $btn.prop("disabled", true).text("⏹️ Stop Processing");
                                
                                // Reset progress bars
                                $("#sameta-progress-bar").css("width", "0%");
                                $("#sameta-progress-percent").text("0%");
                                $("#sameta-progress-number").text("0");
                                $("#sameta-progress-total").text("0");
                                $("#sameta-progress-text").text("0 / 0 images processed");
                            } else {
                                $btn.prop("disabled", false).text("⏹️ Stop Processing");
                                alert("Error: " + response.data.message);
                            }
                        },
                        error: function() {
                            $btn.prop("disabled", false).text("⏹️ Stop Processing");
                            alert("An error occurred while trying to stop the process.");
                        }
                    });
                }
                return false;
            });

            // Optimize Now button handler
            $(document).on("click", ".sameta-btn-primary", function(e) {
                var $btn = $(this);
                
                if ($btn.prop("disabled")) {
                    return false;
                }
                
                // If stopped or stuck, reset and start fresh
                if (sametaIsStopped || (!$sametaIsProcessing && $("#sameta-progress-container").is(":visible"))) {
                    if (confirm("This will start a new optimization process. Any existing progress will be lost. Continue?")) {
                        sametaResetProgress();
                        setTimeout(function() {
                            $("form[name=\'sameta_bulk_optimize_form\']").submit();
                        }, 1000);
                    }
                    return false;
                }
                
                if (sametaIsProcessing) {
                    if (confirm("A process is already running. Would you like to reset and start over?")) {
                        sametaResetProgress();
                        setTimeout(function() {
                            $("form[name=\'sameta_bulk_optimize_form\']").submit();
                        }, 1000);
                    }
                    return false;
                }
                
                $("form[name=\'sameta_bulk_optimize_form\']").submit();
                return false;
            });

            // Handle form submission
            $("form[name=\'sameta_bulk_optimize_form\']").on("submit", function(e) {
                e.preventDefault();
                
                var $btn = $(".sameta-btn-primary");
                
                if ($btn.prop("disabled")) {
                    return false;
                }
                
                if (sametaIsProcessing) {
                    return false;
                }
                
                sametaIsStopped = false;
                sametaIsComplete = false;
                sametaIsProcessing = true;
                sametaRetryCount = 0;
                
                var formData = new FormData(this);
                formData.append("action", "sameta_start_bulk_optimization");
                formData.append("_ajax_nonce", sameta_ajax.nonce);
                
                $("#sameta-progress-bar").css("width", "0%");
                $("#sameta-progress-percent").text("0%");
                $("#sameta-progress-number").text("0");
                $("#sameta-progress-total").text("0");
                $("#sameta-progress-text").text("Starting...");
                $("#sameta-progress-status")
                    .removeClass("success error stopped")
                    .addClass("info")
                    .html("🔄 Starting bulk optimization...");
                $("#sameta-progress-container").show();
                $("#sameta-progress-status").show();
                
                $(".sameta-btn-danger").prop("disabled", false).text("⏹️ Stop Processing");
                $btn.prop("disabled", true).text("⏳ Processing...");
                
                if (sametaProgressInterval) {
                    clearInterval(sametaProgressInterval);
                }
                
                $.ajax({
                    url: sameta_ajax.ajax_url,
                    type: "POST",
                    data: formData,
                    processData: false,
                    contentType: false,
                    timeout: 60000,
                    success: function(response) {
                        if (response.success) {
                            sametaProgressInterval = setInterval(sametaUpdateProgress, 1500);
                            setTimeout(sametaUpdateProgress, 500);
                        } else {
                            sametaIsProcessing = false;
                            $btn.prop("disabled", false).text("🚀 Optimize Now");
                            $(".sameta-btn-danger").prop("disabled", true);
                            $("#sameta-progress-status")
                                .removeClass("info success")
                                .addClass("error")
                                .html("❌ Error: " + response.data.message);
                        }
                    },
                    error: function() {
                        sametaIsProcessing = false;
                        $btn.prop("disabled", false).text("🚀 Optimize Now");
                        $(".sameta-btn-danger").prop("disabled", true);
                        $("#sameta-progress-status")
                            .removeClass("info success")
                            .addClass("error")
                            .html("❌ An error occurred. Please try again.");
                    }
                });
                
                return false;
            });

            // Check for existing progress on page load
            function sametaCheckExistingProgress() {
                $.ajax({
                    url: sameta_ajax.ajax_url,
                    type: "POST",
                    data: {
                        action: "sameta_get_bulk_progress",
                        _ajax_nonce: sameta_ajax.nonce
                    },
                    timeout: 30000,
                    success: function(response) {
                        if (response.success) {
                            var data = response.data;
                            var total = parseInt(data.total) || 0;
                            var current = parseInt(data.current) || 0;
                            
                            var percentage = 0;
                            if (total > 0) {
                                percentage = (current / total) * 100;
                                if (current >= total && data.status === "complete") {
                                    percentage = 100;
                                } else {
                                    percentage = Math.min(percentage, 99.9);
                                }
                            }
                            percentage = Math.round(percentage * 10) / 10;
                            
                            if (current > 0 || data.status === "processing" || data.status === "stopped") {
                                $("#sameta-progress-container").show();
                                $("#sameta-progress-status").show();
                            }
                            
                            if (data.status === "complete" && current >= total && total > 0) {
                                percentage = 100;
                                $("#sameta-progress-bar").css("width", percentage + "%");
                                $("#sameta-progress-percent").text(Math.round(percentage) + "%");
                                $("#sameta-progress-number").text(current);
                                $("#sameta-progress-total").text(total);
                                $("#sameta-progress-text").text(current + " / " + total + " images processed");
                                $("#sameta-progress-status")
                                    .removeClass("info error stopped")
                                    .addClass("success")
                                    .html("✅ <strong>Complete!</strong> Successfully optimized " + current + " images.");
                                $(".sameta-btn-danger").prop("disabled", true);
                                $(".sameta-btn-primary").prop("disabled", false).text("🚀 Optimize Now");
                                sametaIsComplete = true;
                            } else if (data.status === "stopped" || sametaIsStopped) {
                                $("#sameta-progress-container").hide();
                                $("#sameta-progress-status").hide();
                                $(".sameta-btn-danger").prop("disabled", true);
                                $(".sameta-btn-primary").prop("disabled", false).text("🚀 Optimize Now");
                                sametaIsStopped = true;
                            } else if (data.status === "processing" && current > 0 && current < total) {
                                $("#sameta-progress-bar").css("width", percentage + "%");
                                $("#sameta-progress-percent").text(percentage + "%");
                                $("#sameta-progress-number").text(current);
                                $("#sameta-progress-total").text(total);
                                $("#sameta-progress-text").text(current + " / " + total + " images processed");
                                $("#sameta-progress-status")
                                    .removeClass("success error stopped")
                                    .addClass("info")
                                    .html("🔄 Resuming... Processing images (" + current + " / " + total + ")");
                                sametaIsProcessing = true;
                                $(".sameta-btn-danger").prop("disabled", false);
                                $(".sameta-btn-primary").prop("disabled", true).text("⏳ Processing...");
                                
                                if (sametaProgressInterval) {
                                    clearInterval(sametaProgressInterval);
                                }
                                sametaProgressInterval = setInterval(sametaUpdateProgress, 1500);
                                sametaUpdateProgress();
                            }
                        }
                    },
                    error: function() {
                        // Silent fail
                    }
                });
            }

            // Site name edit functionality
            $(document).on("click", "#sameta-edit-site-name", function() {
                $(".site-name-display").hide();
                $(".site-name-edit").show();
                $(this).hide();
                $("#sameta-save-site-name").show();
                $("#sameta-cancel-site-name").show();
            });

            $(document).on("click", "#sameta-cancel-site-name", function() {
                $(".site-name-display").show();
                $(".site-name-edit").hide();
                $("#sameta-edit-site-name").show();
                $("#sameta-save-site-name").hide();
                $("#sameta-cancel-site-name").hide();
                $("#sameta-site-name-input").val($("#sameta-site-name-display-text").text().trim());
            });

            $(document).on("click", "#sameta-save-site-name", function() {
                var newName = $("#sameta-site-name-input").val().trim();
                if (!newName) {
                    alert("Please enter a valid site name.");
                    return;
                }

                $.ajax({
                    url: sameta_ajax.ajax_url,
                    type: "POST",
                    data: {
                        action: "sameta_update_site_name",
                        _ajax_nonce: sameta_ajax.site_name_nonce,
                        site_name: newName
                    },
                    success: function(response) {
                        if (response.success) {
                            $("#sameta-site-name-display-text").text(newName);
                            $(".site-name-display").show();
                            $(".site-name-edit").hide();
                            $("#sameta-edit-site-name").show();
                            $("#sameta-save-site-name").hide();
                            $("#sameta-cancel-site-name").hide();
                            alert("Image site name updated successfully!");
                            location.reload();
                        } else {
                            alert("Error: " + response.data.message);
                        }
                    },
                    error: function() {
                        alert("An error occurred. Please try again.");
                    }
                });
            });

            // Check on load
            sametaCheckExistingProgress();
        });
        ';
    }

    /**
     * Get the site name used for image metadata
     */
    private function sameta_get_site_name() {
        $site_name = get_option($this->option_prefix . 'site_name', '');
        if (empty($site_name)) {
            $site_name = get_bloginfo('name');
            update_option($this->option_prefix . 'site_name', $site_name);
        }
        return $site_name;
    }

    /**
     * Convert to Excel-style alphabetical column string
     */
    private function sameta_get_alpha_suffix($num) {
        $numeric = $num % 26;
        $letter = chr(65 + $numeric);
        $num2 = intval($num / 26);
        if ($num2 > 0) {
            return $this->sameta_get_alpha_suffix($num2 - 1) . $letter;
        } else {
            return $letter;
        }
    }

    /**
     * Generate unique alphabetical title
     */
    private function sameta_get_unique_alpha_title($base_title) {
        if ($this->is_bulk_processing) {
            $this->bulk_fallback_counter++;
            return $base_title . ' ' . $this->sameta_get_alpha_suffix($this->bulk_fallback_counter);
        }

        $total_attachments = wp_count_posts('attachment');
        $total_count = isset($total_attachments->inherit) ? intval($total_attachments->inherit) : 0;
        
        return $base_title . ' ' . $this->sameta_get_alpha_suffix($total_count + 1);
    }

    /**
     * Clean filename - Keep only letters and spaces, remove numbers and special characters
     */
    private function sameta_clean_filename($filename) {
        $filename = preg_replace('/[0-9]+/', '', $filename);
        $filename = preg_replace('/[^a-zA-Z\s]/', ' ', $filename);
        $filename = preg_replace('/\s+/', ' ', $filename);
        $filename = trim($filename);
        $filename = ucwords(strtolower($filename));
        return $filename;
    }

    /**
     * Check if file is an image
     */
    private function sameta_is_image_file($filename) {
        $image_extensions = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tiff', 'ico');
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return in_array($ext, $image_extensions);
    }

    /**
     * Core formatting: SiteTitle CleanName
     */
    private function sameta_clean_string($string, $post_id = 0) {
        $site_title = $this->sameta_get_site_name();
        $filename = pathinfo($string, PATHINFO_FILENAME);
        
        if (empty($filename)) {
            return $this->sameta_get_unique_alpha_title($site_title);
        }
        
        $clean_filename = $this->sameta_clean_filename($filename);
        
        if (empty($clean_filename)) {
            if ($post_id > 0) {
                $post = get_post($post_id);
                if (!empty($post) && !empty($post->post_parent)) {
                    $parent_title = get_the_title($post->post_parent);
                    if (!empty($parent_title)) {
                        $clean_parent = $this->sameta_clean_filename($parent_title);
                        if (!empty($clean_parent)) {
                            return $site_title . ' ' . $clean_parent;
                        }
                    }
                }
            }
            return $this->sameta_get_unique_alpha_title($site_title);
        }

        return $site_title . ' ' . $clean_filename;
    }

    /**
     * Clean physical filename before upload
     */
    public function sameta_clean_image_filename_on_upload($file) {
        if (!isset($file['name']) || empty($file['name'])) {
            return $file;
        }
        
        if (!$this->sameta_is_image_file($file['name'])) {
            return $file;
        }
        
        $path = pathinfo($file['name']);
        $filename = $path['filename'];
        
        $clean_filename = $this->sameta_clean_filename($filename);
        
        if (empty($clean_filename)) {
            $clean_filename = preg_replace('/[0-9]+/', '', $filename);
            $clean_filename = preg_replace('/[^a-zA-Z]/', ' ', $clean_filename);
            $clean_filename = trim($clean_filename);
            if (empty($clean_filename)) {
                $clean_filename = 'image';
            }
        }
        
        $sanitize_name = sanitize_title($clean_filename);
        if (empty($sanitize_name)) {
            $sanitize_name = 'image';
        }
        
        if (isset($path['extension'])) {
            $file['name'] = $sanitize_name . '.' . $path['extension'];
        }
        
        return $file;
    }

    /**
     * Update metadata on upload
     */
    public function sameta_update_image_metadata_on_upload($post_id) {
        if (wp_attachment_is_image($post_id) && !$this->is_updating_meta) {
            $this->sameta_optimize_single_image($post_id);
        }
    }

    /**
     * Save original metadata before optimization
     */
    private function sameta_save_original_metadata($post_id) {
        $post = get_post($post_id);
        $alt = get_post_meta($post_id, '_wp_attachment_image_alt', true);
        
        $original_data = array(
            'title' => $post->post_title,
            'content' => $post->post_content,
            'alt' => $alt
        );
        
        update_post_meta($post_id, '_sameta_original_metadata', $original_data);
    }

    /**
     * Optimize single image
     */
    private function sameta_optimize_single_image($post_id) {
        if ($this->is_updating_meta) {
            return;
        }

        $file_path = get_attached_file($post_id);
        if (!$file_path) {
            return;
        }

        $this->sameta_save_original_metadata($post_id);

        $final_meta_text = $this->sameta_clean_string($file_path, $post_id);
        
        if (empty($final_meta_text)) {
            $site_title = $this->sameta_get_site_name();
            if (empty($site_title)) {
                $site_title = 'Site';
            }
            $final_meta_text = $site_title . ' Image';
        }

        $this->is_updating_meta = true;

        $my_post = array(
            'ID'           => $post_id,
            'post_title'   => sanitize_text_field($final_meta_text),
            'post_content' => sanitize_textarea_field($final_meta_text),
        );
        wp_update_post($my_post);

        update_post_meta($post_id, '_wp_attachment_image_alt', sanitize_text_field($final_meta_text));
        
        $this->sameta_log_operation($post_id, 'optimize');

        $this->is_updating_meta = false;
    }

    /**
     * Log operations for tracking
     */
    private function sameta_log_operation($post_id, $action) {
        $log = get_option($this->option_prefix . 'operation_log', array());
        $log[] = array(
            'post_id' => $post_id,
            'action' => $action,
            'time' => current_time('mysql'),
            'user' => get_current_user_id()
        );
        
        if (count($log) > 1000) {
            $log = array_slice($log, -1000);
        }
        
        update_option($this->option_prefix . 'operation_log', $log);
        update_option($this->option_prefix . 'last_run', current_time('mysql'));
        
        $this->sameta_update_bulk_progress();
    }

    /**
     * Update bulk progress
     */
    private function sameta_update_bulk_progress() {
        $log = get_option($this->option_prefix . 'operation_log', array());
        $total_images = wp_count_posts('attachment');
        $total = isset($total_images->inherit) ? intval($total_images->inherit) : 0;
        $processed = count($log);
        
        $is_stopped = get_option($this->option_prefix . 'process_stopped', false);
        
        if ($processed >= $total && $total > 0 && !$is_stopped) {
            $processed = $total;
            $status = 'complete';
        } elseif ($is_stopped) {
            $status = 'stopped';
        } else {
            $status = 'processing';
        }
        
        $progress_data = array(
            'current' => $processed,
            'total' => $total,
            'status' => $status,
            'completed_at' => $status === 'complete' ? current_time('mysql') : ''
        );
        
        update_option($this->option_prefix . 'bulk_progress', $progress_data);
    }

    /**
     * AJAX: Get bulk progress
     */
    public function sameta_ajax_get_bulk_progress() {
        if (!isset($_POST['_ajax_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'sameta_ajax_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }
        
        $progress = get_option($this->option_prefix . 'bulk_progress', array(
            'current' => 0,
            'total' => 0,
            'status' => 'idle',
            'completed_at' => ''
        ));
        
        wp_send_json_success($progress);
    }

    /**
     * AJAX: Reset progress
     */
    public function sameta_ajax_reset_progress() {
        if (!isset($_POST['_ajax_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'sameta_reset_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }
        
        delete_option($this->option_prefix . 'bulk_progress');
        delete_option($this->option_prefix . 'process_stopped');
        delete_option($this->option_prefix . 'operation_log');
        
        wp_send_json_success(array('message' => 'Progress reset successfully'));
    }

    /**
     * AJAX: Start bulk optimization
     */
    public function sameta_ajax_start_bulk_optimization() {
        if (!isset($_POST['_ajax_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'sameta_ajax_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }
        
        delete_option($this->option_prefix . 'process_stopped');
        
        $this->sameta_process_bulk_optimization();
        wp_send_json_success(array('message' => 'Bulk optimization started'));
    }

    /**
     * AJAX: Stop bulk optimization
     */
    public function sameta_ajax_stop_bulk_optimization() {
        if (!isset($_POST['_ajax_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'sameta_stop_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }
        
        update_option($this->option_prefix . 'process_stopped', true);
        
        $progress = get_option($this->option_prefix . 'bulk_progress', array(
            'current' => 0,
            'total' => 0,
            'status' => 'processing',
            'completed_at' => ''
        ));
        $progress['status'] = 'stopped';
        update_option($this->option_prefix . 'bulk_progress', $progress);
        
        wp_send_json_success(array('message' => 'Process stopped successfully'));
    }

    /**
     * AJAX: Update site name
     */
    public function sameta_ajax_update_site_name() {
        if (!isset($_POST['_ajax_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_ajax_nonce'])), 'sameta_site_name_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied'));
            return;
        }
        
        $site_name = isset($_POST['site_name']) ? sanitize_text_field(wp_unslash($_POST['site_name'])) : '';
        if (empty($site_name)) {
            wp_send_json_error(array('message' => 'Site name cannot be empty'));
            return;
        }
        
        update_option($this->option_prefix . 'site_name', $site_name);
        
        wp_send_json_success(array('message' => 'Image site name updated successfully'));
    }

    /**
     * Admin menu
     */
    public function sameta_create_standalone_admin_menu() {
        add_menu_page(
            'Smart Alt Image Meta Settings',       
            'Smart Alt Image Meta',               
            'manage_options',                
            'smart-alt-image-meta',         
            array($this, 'sameta_admin_page_layout'), 
            'dashicons-format-image',        
            65                               
        );
    }

    /**
     * Admin page layout - FIXED: Undo form with ID and button
     */
    public function sameta_admin_page_layout() {
        $site_title = $this->sameta_get_site_name();
        if (empty($site_title)) {
            $site_title = 'Site';
        }
        $last_run = get_option($this->option_prefix . 'last_run', 'Never');
        $total_optimized = count(get_option($this->option_prefix . 'operation_log', array()));
        $total_images = wp_count_posts('attachment');
        $total_attachments = isset($total_images->inherit) ? intval($total_images->inherit) : 0;
        ?>
        <div class="sameta-container">
            <div class="sameta-header">
                <h1>🧠 Smart Alt Image Meta</h1>
                <p>Powered by <a href="https://webeto.in" target="_blank">Webeto.in</a> — Intelligent Image Metadata Optimization</p>
            </div>

            <div class="sameta-card">
                <h2>📊 Statistics</h2>
                <div class="sameta-stats">
                    <div class="sameta-stat-item">
                        <span class="number"><?php echo esc_html($total_optimized); ?></span>
                        <span class="label">Images Optimized</span>
                    </div>
                    <div class="sameta-stat-item">
                        <span class="number"><?php echo esc_html($total_attachments); ?></span>
                        <span class="label">Total Images in Library</span>
                    </div>
                    <div class="sameta-stat-item">
                        <span class="number" style="font-size: 16px;"><?php echo esc_html($last_run); ?></span>
                        <span class="label">Last Run</span>
                    </div>
                </div>
            </div>

            <div class="sameta-card">
                <h2>📝 Image Site Name</h2>
                <div class="sameta-alert sameta-alert-info">
                    <strong>ℹ️</strong> This name will be used for image metadata only. It does NOT change your WordPress site name.
                </div>
                
                <div class="sameta-site-name-box">
                    <div class="site-name-display">
                        <span style="color: #6c757d; font-size: 14px;">Current Image Site Name:</span>
                        <span id="sameta-site-name-display-text" style="font-size: 20px; font-weight: 600; color: #2c3e50; display: block; margin-top: 5px;">
                            <?php echo esc_html($site_title); ?>
                        </span>
                    </div>
                    <div class="site-name-edit">
                        <input type="text" id="sameta-site-name-input" value="<?php echo esc_attr($site_title); ?>" placeholder="Enter image site name...">
                    </div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button id="sameta-edit-site-name" class="sameta-btn sameta-btn-secondary">✏️ Edit</button>
                        <button id="sameta-save-site-name" class="sameta-btn sameta-btn-success" style="display: none;">💾 Save</button>
                        <button id="sameta-cancel-site-name" class="sameta-btn sameta-btn-danger" style="display: none;">❌ Cancel</button>
                    </div>
                </div>
                <p style="font-size: 13px; color: #6c757d; margin-top: 10px;">
                    💡 This name is stored separately and only affects image titles, alt text, and descriptions.
                </p>
            </div>

            <div class="sameta-card">
                <h2>📝 Format Template</h2>
                <div style="background: linear-gradient(135deg, #f0f2f5 0%, #e8ecf1 100%); padding: 20px; border-radius: 8px;">
                    <p style="margin: 0 0 10px 0; font-weight: 600; color: #2c3e50;">Current Format for Title/Alt/Description:</p>
                    <div class="sameta-code">
                        <strong><?php echo esc_html($site_title); ?> </strong>[Cleaned File Name]
                    </div>
                    <p style="margin: 15px 0 0 0; font-size: 14px; color: #6c757d;">
                        <strong>Example:</strong> "my-image-123.jpg" → 
                        <span class="sameta-code" style="background: white;">
                            <?php echo esc_html($site_title); ?> My Image
                        </span>
                    </p>
                </div>
            </div>

            <div class="sameta-card">
                <h2>⚡ Features</h2>
                <div class="sameta-feature-grid">
                    <div class="sameta-feature-item">
                        <div class="icon">🔄</div>
                        <h4>Auto-Optimization</h4>
                        <p>New uploads are automatically optimized</p>
                    </div>
                    <div class="sameta-feature-item">
                        <div class="icon">📦</div>
                        <h4>Bulk Processing</h4>
                        <p>Optimize your entire media library with one click</p>
                    </div>
                    <div class="sameta-feature-item">
                        <div class="icon">↩️</div>
                        <h4>Undo Changes</h4>
                        <p>Revert any image back to its original state</p>
                    </div>
                    <div class="sameta-feature-item">
                        <div class="icon">🎯</div>
                        <h4>SEO Optimized</h4>
                        <p>Improves titles, alt text, and descriptions for better SEO</p>
                    </div>
                    <div class="sameta-feature-item">
                        <div class="icon">⏹️</div>
                        <h4>Stop & Resume</h4>
                        <p>Stop processing anytime and resume later</p>
                    </div>
                    <div class="sameta-feature-item">
                        <div class="icon">✏️</div>
                        <h4>Custom Site Name</h4>
                        <p>Use a different name just for image metadata</p>
                    </div>
                </div>
            </div>

            <div class="sameta-card">
                <h2>🔄 Bulk Optimization</h2>
                <div class="sameta-alert sameta-alert-info">
                    <strong>⚠️ Important:</strong> This will process all images in your media library. 
                    The operation runs in batches of 50 images to prevent server timeout.
                </div>
                
                <?php if ($total_optimized > 0): ?>
                <div class="sameta-last-run">
                    <strong>📅 Last Run:</strong> <?php echo esc_html($last_run); ?>
                    <br>
                    <strong>📊 Total Optimized:</strong> <?php echo esc_html($total_optimized); ?> images
                </div>
                <?php endif; ?>

                <div id="sameta-progress-container">
                    <div class="sameta-progress-stats">
                        <span>Processing: <span id="sameta-progress-number">0</span> / <span id="sameta-progress-total"><?php echo esc_html($total_attachments); ?></span> images</span>
                        <span id="sameta-progress-text">0%</span>
                    </div>
                    <div class="sameta-progress-bar">
                        <div id="sameta-progress-bar" class="sameta-progress-bar-fill" style="width: 0%;">
                            <span id="sameta-progress-percent">0%</span>
                        </div>
                    </div>
                    <div id="sameta-progress-status" class="sameta-progress-status"></div>
                    
                    <div class="sameta-button-group">
                        <button id="sameta-stop-button" class="sameta-btn sameta-btn-danger" disabled>
                            ⏹️ Stop Processing
                        </button>
                    </div>
                </div>

                <form method="post" action="" name="sameta_bulk_optimize_form">
                    <?php wp_nonce_field('sameta_bulk_image_optimize_action', 'sameta_bulk_image_optimize_nonce'); ?>
                    <input type="hidden" name="sameta_start_bulk_optimization" value="1">
                    <button type="submit" class="sameta-btn sameta-btn-primary">
                        🚀 Optimize Now
                    </button>
                </form>
            </div>

            <!-- Undo Section - FIXED with ID and button handler -->
            <div class="sameta-card">
                <h2>↩️ Undo Last Optimization</h2>
                <div class="sameta-alert sameta-alert-warning">
                    <strong>⚠️ Caution:</strong> This will revert ALL images to their original state before the last optimization.
                    This action cannot be undone.
                </div>
                
                <?php if ($total_optimized > 0): ?>
                <form id="sameta-undo-form" method="post" action="<?php echo esc_url(admin_url('admin.php?page=smart-alt-image-meta')); ?>">
                    <?php wp_nonce_field('sameta_undo_operation_action', 'sameta_undo_operation_nonce'); ?>
                    <input type="hidden" name="sameta_undo_operation" value="1">
                    <button type="button" id="sameta-undo-button" class="sameta-btn sameta-btn-danger">
                        ↩️ Undo All Changes
                    </button>
                </form>
                <?php else: ?>
                <div class="sameta-alert sameta-alert-info">
                    ℹ️ No images have been optimized yet. Nothing to undo.
                </div>
                <?php endif; ?>
            </div>

            <div style="text-align: center; padding: 20px 0; color: #6c757d; font-size: 14px;">
                Developed with ❤️ by <a href="https://webeto.in" target="_blank" style="color: #667eea; text-decoration: none; font-weight: 600;">Webeto.in</a>
                <br>
                <span style="font-size: 12px;">Version 2.1.5 | 100% Free & Unlimited | Requires PHP 7.4+</span>
            </div>
        </div>
        <?php
    }

    /**
     * Handle bulk optimization
     */
    public function sameta_handle_bulk_optimization() {
        if (!isset($_POST['sameta_start_bulk_optimization'])) {
            return;
        }
        
        if (!check_admin_referer('sameta_bulk_image_optimize_action', 'sameta_bulk_image_optimize_nonce')) {
            wp_die('Security check failed');
        }
        
        if (defined('DOING_AJAX') && DOING_AJAX) {
            $this->sameta_process_bulk_optimization();
            wp_send_json_success(array('message' => 'Bulk optimization started'));
        } else {
            $this->sameta_process_bulk_optimization();
            wp_safe_redirect(admin_url('admin.php?page=smart-alt-image-meta'));
            exit;
        }
    }

    /**
     * Process bulk optimization
     */
    private function sameta_process_bulk_optimization() {
        $this->is_bulk_processing = true;
        $this->bulk_fallback_counter = 0;

        remove_filter('wp_handle_upload_prefilter', array($this, 'sameta_clean_image_filename_on_upload'));
        remove_action('add_attachment', array($this, 'sameta_update_image_metadata_on_upload'));

        delete_option($this->option_prefix . 'bulk_progress');
        delete_option($this->option_prefix . 'process_stopped');
        
        $total_images = wp_count_posts('attachment');
        $total = isset($total_images->inherit) ? intval($total_images->inherit) : 0;
        
        if ($total === 0) {
            $progress_data = array(
                'current' => 0,
                'total' => 0,
                'status' => 'complete',
                'completed_at' => current_time('mysql')
            );
            update_option($this->option_prefix . 'bulk_progress', $progress_data);
            $this->is_bulk_processing = false;
            return;
        }
        
        $progress_data = array(
            'current' => 0,
            'total' => $total,
            'status' => 'processing',
            'completed_at' => ''
        );
        update_option($this->option_prefix . 'bulk_progress', $progress_data);

        $paged = 1;
        $per_page = 50;
        $count = 0;
        $process_stopped = false;

        do {
            // Check if process was stopped
            if (get_option($this->option_prefix . 'process_stopped', false)) {
                $progress_data['status'] = 'stopped';
                update_option($this->option_prefix . 'bulk_progress', $progress_data);
                $process_stopped = true;
                break;
            }
            
            $args = array(
                'post_type'      => 'attachment',
                'post_mime_type' => 'image',
                'post_status'    => 'inherit',
                'posts_per_page' => $per_page,
                'paged'          => $paged,
                'fields'         => 'ids',
            );

            $images = get_posts($args);

            if (empty($images)) {
                break;
            }

            $image_count = count($images);
            for ($i = 0; $i < $image_count; $i++) {
                $image_id = $images[$i];
                
                // Check for stop flag before each image
                if (get_option($this->option_prefix . 'process_stopped', false)) {
                    $progress_data['status'] = 'stopped';
                    update_option($this->option_prefix . 'bulk_progress', $progress_data);
                    $process_stopped = true;
                    break 2;
                }
                
                $this->sameta_optimize_single_image($image_id);
                $count++;
                
                $progress_data['current'] = $count;
                update_option($this->option_prefix . 'bulk_progress', $progress_data);
            }

            $paged++;
        } while (count($images) === $per_page);

        add_filter('wp_handle_upload_prefilter', array($this, 'sameta_clean_image_filename_on_upload'));
        add_action('add_attachment', array($this, 'sameta_update_image_metadata_on_upload'));
        
        $this->is_bulk_processing = false;

        if (!$process_stopped && $count >= $total && $total > 0) {
            $progress_data['status'] = 'complete';
            $progress_data['current'] = $total;
            $progress_data['completed_at'] = current_time('mysql');
            update_option($this->option_prefix . 'bulk_progress', $progress_data);

            add_action('admin_notices', function() use ($count) {
                echo '<div class="notice notice-success is-dismissible">';
                echo '<p>🎉 <strong>Success!</strong> Optimized ' . esc_html($count) . ' images successfully!</p>';
                echo '</div>';
            });
        } elseif (!$process_stopped) {
            $progress_data['status'] = 'complete';
            $progress_data['current'] = min($count, $total);
            $progress_data['completed_at'] = current_time('mysql');
            update_option($this->option_prefix . 'bulk_progress', $progress_data);

            add_action('admin_notices', function() use ($count) {
                echo '<div class="notice notice-success is-dismissible">';
                echo '<p>🎉 <strong>Success!</strong> Optimized ' . esc_html($count) . ' images successfully!</p>';
                echo '</div>';
            });
        } else {
            add_action('admin_notices', function() use ($count) {
                echo '<div class="notice notice-warning is-dismissible">';
                echo '<p>⏹️ <strong>Stopped!</strong> Process stopped after ' . esc_html($count) . ' images.</p>';
                echo '</div>';
            });
        }
    }

    /**
     * Handle undo operation
     */
    public function sameta_handle_undo_operation() {
        if (!isset($_POST['sameta_undo_operation']) || empty($_POST['sameta_undo_operation'])) {
            return;
        }
        
        if (!isset($_POST['sameta_undo_operation_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['sameta_undo_operation_nonce'])), 'sameta_undo_operation_action')) {
            wp_die('Security check failed. Please try again.');
        }

        if (!current_user_can('manage_options')) {
            wp_die('You do not have permission to perform this action.');
        }

        $log = get_option($this->option_prefix . 'operation_log', array());
        
        if (empty($log)) {
            add_action('admin_notices', function() {
                echo '<div class="notice notice-warning is-dismissible"><p>⚠️ No optimized images found to undo.</p></div>';
            });
            return;
        }

        $undone_count = 0;
        $errors = array();
        $processed_posts = array();

        foreach (array_reverse($log) as $entry) {
            $post_id = $entry['post_id'];
            
            if (in_array($post_id, $processed_posts)) {
                continue;
            }
            
            if ($entry['action'] === 'optimize') {
                if ($this->sameta_undo_single_image($post_id)) {
                    $undone_count++;
                    $processed_posts[] = $post_id;
                } else {
                    $errors[] = $post_id;
                }
            }
        }

        delete_option($this->option_prefix . 'operation_log');
        delete_option($this->option_prefix . 'bulk_progress');
        delete_option($this->option_prefix . 'process_stopped');

        add_action('admin_notices', function() use ($undone_count, $errors) {
            if ($undone_count > 0) {
                echo '<div class="notice notice-success is-dismissible"><p>↩️ <strong>Success!</strong> Reverted ' . esc_html($undone_count) . ' images to their original state.</p></div>';
            }
            if (!empty($errors)) {
                echo '<div class="notice notice-warning is-dismissible"><p>⚠️ Could not revert ' . esc_html(count($errors)) . ' images.</p></div>';
            }
        });

        wp_safe_redirect(admin_url('admin.php?page=smart-alt-image-meta'));
        exit;
    }

    /**
     * Undo optimization for a single image
     */
    private function sameta_undo_single_image($post_id) {
        $original_data = get_post_meta($post_id, '_sameta_original_metadata', true);
        
        if (empty($original_data) || !is_array($original_data)) {
            return false;
        }

        $post = get_post($post_id);
        if (!$post) {
            return false;
        }

        $my_post = array('ID' => $post_id);
        
        if (isset($original_data['title'])) {
            $my_post['post_title'] = sanitize_text_field($original_data['title']);
        }
        if (isset($original_data['content'])) {
            $my_post['post_content'] = sanitize_textarea_field($original_data['content']);
        }
        
        $result = wp_update_post($my_post);
        if (is_wp_error($result) || $result === 0) {
            return false;
        }

        if (isset($original_data['alt']) && !empty($original_data['alt'])) {
            update_post_meta($post_id, '_wp_attachment_image_alt', sanitize_text_field($original_data['alt']));
        } else {
            delete_post_meta($post_id, '_wp_attachment_image_alt');
        }

        delete_post_meta($post_id, '_sameta_original_metadata');
        return true;
    }
}

// Initialize plugin
new SAMeta_Optimizer();