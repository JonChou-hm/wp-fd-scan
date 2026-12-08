<?php
// Exit if accessed directly.
if (!defined('ABSPATH')) exit;

// Get current FAQ count
$sentient_ai_faq_count = wp_count_posts('sentient_ai_faq');
$sentient_ai_published_faqs = isset($sentient_ai_faq_count->publish) ? $sentient_ai_faq_count->publish : 0;
?>
<div class="wrap sai-wrap">
    <div class="sai-header">
        <div>
            <h1>
                <svg width="32" height="32" viewBox="0 0 24 24" fill="currentColor"><path d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                <?php esc_html_e('Import FAQs', 'sentient-ai'); ?>
            </h1>
            <p><?php esc_html_e('Import frequently asked questions from CSV files to train your chatbot', 'sentient-ai'); ?></p>
        </div>
        <div style="background:rgba(255,255,255,.2);padding:10px 20px;border-radius:10px;text-align:center;">
            <div style="font-size:24px;font-weight:800;"><?php echo esc_html($sentient_ai_published_faqs); ?></div>
            <div style="font-size:12px;opacity:.85;"><?php esc_html_e('FAQs', 'sentient-ai'); ?></div>
        </div>
    </div>

    <?php if ($sentient_ai_published_faqs > 0): ?>
    <div class="sai-stats" style="margin-bottom:24px;">
        <div class="sai-stat">
            <div class="sai-stat-icon green">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6C4.9 2 4 2.9 4 4V20C4 21.1 4.9 22 6 22H18C19.1 22 20 21.1 20 20V8L14 2M18 20H6V4H13V9H18V20Z"/></svg>
            </div>
            <div>
                <div class="sai-stat-val"><?php echo esc_html($sentient_ai_published_faqs); ?></div>
                <div class="sai-stat-lbl"><?php esc_html_e('Total FAQs', 'sentient-ai'); ?></div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="sai-card">
        <div class="sai-card-hdr">
            <div>
                <h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <?php esc_html_e('CSV Format Instructions', 'sentient-ai'); ?>
                </h2>
            </div>
        </div>
        <div class="sai-card-body">
            <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:14px 18px;margin-bottom:20px;display:flex;gap:12px;align-items:flex-start;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="#1e40af" style="flex-shrink:0;margin-top:2px;"><path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p style="margin:0 0 10px;font-weight:600;color:#1e40af;"><?php esc_html_e('Your CSV file must follow this format:', 'sentient-ai'); ?></p>
                    <ul style="margin:0;padding-left:20px;color:#1e40af;font-size:14px;line-height:1.8;">
                        <li><?php esc_html_e('First row must contain headers: "question" and "answer"', 'sentient-ai'); ?></li>
                        <li><?php esc_html_e('Each subsequent row contains one FAQ with question and answer', 'sentient-ai'); ?></li>
                        <li><?php esc_html_e('Maximum file size: 2MB', 'sentient-ai'); ?></li>
                        <li><?php esc_html_e('Only .csv files are accepted', 'sentient-ai'); ?></li>
                        <li><?php esc_html_e('Empty rows will be skipped automatically', 'sentient-ai'); ?></li>
                    </ul>
                </div>
            </div>

            <div style="padding:16px;background:#f8fafc;border-radius:8px;border-left:4px solid #10b981;">
                <p style="margin:0 0 8px;font-weight:600;color:#1e293b;"><?php esc_html_e('Example CSV Format:', 'sentient-ai'); ?></p>
                <code style="display:block;padding:12px;background:#fff;border-radius:6px;font-family:monospace;font-size:13px;color:#334155;line-height:1.6;">
                    question,answer<br>
                    "What are your business hours?","We are open Monday to Friday, 9 AM to 5 PM."<br>
                    "How can I contact support?","You can reach our support team at support@example.com"
                </code>
            </div>
        </div>
    </div>

    <div class="sai-card">
        <div class="sai-card-hdr">
            <div>
                <h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    <?php esc_html_e('Upload CSV File', 'sentient-ai'); ?>
                </h2>
            </div>
        </div>
        <div class="sai-card-body">
            <form method="post" enctype="multipart/form-data">
                <?php wp_nonce_field('sentient_ai_import_faqs', 'sentient_ai_import_nonce'); ?>

                <div class="sai-field">
                    <label class="sai-label"><?php esc_html_e('Select CSV File:', 'sentient-ai'); ?></label>
                    <input
                        type="file"
                        name="faq_csv"
                        id="faq_csv"
                        accept=".csv"
                        required
                        class="sai-input"
                        style="padding:10px;border-style:dashed;"
                    >
                    <p class="sai-desc"><?php esc_html_e('Choose a CSV file with "question" and "answer" columns (max 2MB)', 'sentient-ai'); ?></p>
                </div>

                <div style="text-align:center;margin-top:24px;">
                    <button type="submit" name="sentient_ai_import_submit" class="sai-btn sai-btn-primary" style="font-size:16px;padding:14px 32px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                        <?php esc_html_e('Import FAQs', 'sentient-ai'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="sai-card" style="border-left:4px solid #8b5cf6;">
        <div class="sai-card-hdr">
            <div>
                <h2>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12S6.48 22 12 22 22 17.52 22 12 17.52 2 12 2M12 20C7.59 20 4 16.41 4 12S7.59 4 12 4 20 7.59 20 12 16.41 20 12 20M15.5 11H14V7H10V11H8.5L12 14.5 15.5 11Z"/></svg>
                    <?php esc_html_e('Tips for Better Results', 'sentient-ai'); ?>
                </h2>
            </div>
        </div>
        <div class="sai-card-body">
            <ul style="margin:0;padding-left:20px;color:#64748b;line-height:2;font-size:14px;">
                <li><?php esc_html_e('Use clear, concise questions that users might actually ask', 'sentient-ai'); ?></li>
                <li><?php esc_html_e('Provide complete, helpful answers that address the question fully', 'sentient-ai'); ?></li>
                <li><?php esc_html_e('Include variations of common questions for better matching', 'sentient-ai'); ?></li>
                <li><?php esc_html_e('After importing, train your assistant to use the new FAQs', 'sentient-ai'); ?></li>
                <li><?php esc_html_e('Regularly update and expand your FAQ library for better coverage', 'sentient-ai'); ?></li>
            </ul>
        </div>
    </div>
</div>
