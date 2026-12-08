<?php
/**
 * Plugin Name: QIS Domain Prefix Tool
 * Description: Cleans pasted URLs by removing www, http:// and https://, then adds "domain:". Includes copy and TXT download options.
 * Version: 1.3.0
 * Author: Mike Townsend
 * Author URI: https://www.qualityinternetsolutions.co.uk/
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) {
    exit;
}

class QIS_Domain_Prefix_Tool {
    public function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function add_admin_menu() {
        add_management_page(
            'Domain Prefix Tool',
            'Domain Prefix Tool',
            'manage_options',
            'qis-domain-prefix-tool',
            [$this, 'render_page']
        );
    }

    public function enqueue_assets($hook) {
        if ($hook !== 'tools_page_qis-domain-prefix-tool') {
            return;
        }

        wp_register_style('qis-domain-prefix-tool-style', false);
        wp_enqueue_style('qis-domain-prefix-tool-style');
        wp_add_inline_style('qis-domain-prefix-tool-style', $this->css());

        wp_register_script('qis-domain-prefix-tool-script', '', [], '1.3.0', true);
        wp_enqueue_script('qis-domain-prefix-tool-script');
        wp_add_inline_script('qis-domain-prefix-tool-script', $this->js());
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $logo_url = plugin_dir_url(__FILE__) . 'qis-logo.jpg';
        ?>
        <div class="wrap qis-domain-tool-wrap">
            <div class="qis-domain-header">
                <div class="qis-logo-block">
                    <img src="<?php echo esc_url($logo_url); ?>" alt="Quality Internet Solutions Ltd" class="qis-domain-logo">
                    <a class="qis-website-link" href="https://www.qualityinternetsolutions.co.uk/" target="_blank" rel="noopener noreferrer">www.qualityinternetsolutions.co.uk</a>
                </div>
                <div><h1>Domain Prefix Tool</h1>
                <p class="qis-branding">Quality Internet Solutions Ltd</p></div>
            </div>
            <p>Paste one URL or domain per line. The tool removes <code>www.</code>, <code>http://</code> and <code>https://</code>, then adds <code>domain:</code> in front of each entry.</p>

            <div class="qis-domain-tool-grid">
                <div class="qis-domain-card">
                    <label for="qis-domain-input"><strong>URLs / Domains</strong></label>
                    <textarea id="qis-domain-input" rows="18" placeholder="https://example.com/page\nexample.org\nwww.example.co.uk"></textarea>
                    <div class="qis-domain-actions">
                        <button type="button" class="button button-primary" id="qis-process-domains">Add domain:</button>
                        <button type="button" class="button" id="qis-clear-domains">Clear</button>
                    </div>
                </div>

                <div class="qis-domain-card">
                    <label for="qis-domain-output"><strong>Processed List</strong></label>
                    <textarea id="qis-domain-output" rows="18" readonly placeholder="domain:example.com/page"></textarea>
                    <div class="qis-domain-actions">
                        <button type="button" class="button button-primary" id="qis-copy-domains">Copy</button>
                        <button type="button" class="button" id="qis-download-domains">Download TXT</button>
                    </div>
                    <p id="qis-domain-status" class="qis-domain-status" aria-live="polite"></p>
                </div>
            </div>

            <div class="qis-domain-options">
                <label>
                    <input type="checkbox" id="qis-skip-prefixed" checked>
                    Do not add a second prefix when a line already starts with <code>domain:</code>
                </label>
                <label>
                    <input type="checkbox" id="qis-remove-blanks" checked>
                    Remove blank lines
                </label>
                <label>
                    <input type="checkbox" id="qis-trim-lines" checked>
                    Trim spaces from each line
                </label>
            </div>
        </div>
        <?php
    }

    private function css() {
        return <<<'CSS'
.qis-domain-tool-wrap { max-width: 1400px; }
.qis-domain-header { display:flex; align-items:center; gap:24px; margin:18px 0 6px; }
.qis-logo-block { display:flex; flex-direction:column; align-items:flex-start; gap:7px; }
.qis-domain-logo { width:140px; height:auto; display:block; border-radius:2px; }
.qis-website-link { font-size:13px; text-decoration:none; }
.qis-website-link:hover { text-decoration:underline; }
.qis-domain-header h1 { margin:0 0 6px; }
.qis-branding { margin:0; font-size:14px; color:#50575e; }
.qis-domain-tool-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-top:20px; }
.qis-domain-card { background:#fff; border:1px solid #dcdcde; padding:20px; border-radius:6px; box-shadow:0 1px 2px rgba(0,0,0,.04); }
.qis-domain-card textarea { width:100%; margin-top:10px; font-family:Consolas, Monaco, monospace; font-size:13px; line-height:1.5; }
.qis-domain-actions { display:flex; gap:8px; margin-top:12px; flex-wrap:wrap; }
.qis-domain-options { margin-top:18px; background:#fff; border:1px solid #dcdcde; padding:15px 20px; border-radius:6px; display:flex; gap:22px; flex-wrap:wrap; }
.qis-domain-status { min-height:20px; margin-bottom:0; font-weight:600; }
@media (max-width: 900px) { .qis-domain-tool-grid { grid-template-columns:1fr; } .qis-domain-header { align-items:flex-start; } .qis-domain-logo { width:110px; } }
CSS;
    }

    private function js() {
        return <<<'JS'
(function(){
    const input = document.getElementById('qis-domain-input');
    const output = document.getElementById('qis-domain-output');
    const processBtn = document.getElementById('qis-process-domains');
    const clearBtn = document.getElementById('qis-clear-domains');
    const copyBtn = document.getElementById('qis-copy-domains');
    const downloadBtn = document.getElementById('qis-download-domains');
    const status = document.getElementById('qis-domain-status');

    if (!input || !output) return;

    function processLines() {
        const skipPrefixed = document.getElementById('qis-skip-prefixed').checked;
        const removeBlanks = document.getElementById('qis-remove-blanks').checked;
        const trimLines = document.getElementById('qis-trim-lines').checked;

        let lines = input.value.split(/\r?\n/);
        const result = [];

        lines.forEach(function(line) {
            if (trimLines) line = line.trim();
            if (removeBlanks && line === '') return;

            // Remove an existing domain: prefix first so the URL can still be cleaned.
            const alreadyPrefixed = /^domain:/i.test(line);
            if (alreadyPrefixed) {
                line = line.replace(/^domain:/i, '');
            }

            // Remove protocol and www. from the beginning of each URL/domain.
            line = line.replace(/^https?:\/\//i, '');
            line = line.replace(/^www\./i, '');

            if (removeBlanks && line === '') return;

            // Always return one clean domain: prefix. The checkbox is retained
            // for backwards compatibility with the previous plugin version.
            result.push('domain:' + line);
        });

        output.value = result.join('\n');
        status.textContent = result.length + ' line' + (result.length === 1 ? '' : 's') + ' processed.';
    }

    processBtn.addEventListener('click', processLines);

    clearBtn.addEventListener('click', function(){
        input.value = '';
        output.value = '';
        status.textContent = '';
        input.focus();
    });

    copyBtn.addEventListener('click', async function(){
        if (!output.value) {
            status.textContent = 'Nothing to copy yet.';
            return;
        }
        try {
            await navigator.clipboard.writeText(output.value);
            status.textContent = 'Processed list copied to clipboard.';
        } catch (e) {
            output.select();
            document.execCommand('copy');
            status.textContent = 'Processed list copied to clipboard.';
        }
    });

    downloadBtn.addEventListener('click', function(){
        if (!output.value) {
            status.textContent = 'Nothing to download yet.';
            return;
        }
        const blob = new Blob([output.value], {type:'text/plain;charset=utf-8'});
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        const date = new Date().toISOString().slice(0,10);
        a.href = url;
        a.download = 'domain-prefixed-' + date + '.txt';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
        status.textContent = 'TXT file downloaded.';
    });
})();
JS;
    }
}

new QIS_Domain_Prefix_Tool();
