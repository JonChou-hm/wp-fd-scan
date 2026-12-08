<?php
if (!defined('ABSPATH')) {
    exit;
}

class DominoPilot_AI_Frontend
{
    public static function init()
    {
        add_action('wp_footer', array(__CLASS__, 'render_frontend_chat'));
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_frontend_scripts'));
    }

    public static function enqueue_frontend_scripts()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        if (empty($options['enable_chat'])) {
            return;
        }
        wp_enqueue_style('dashicons');
        wp_enqueue_script('jquery');
    }

    public static function render_frontend_chat()
    {
        $options = get_option(DOMINOPILOT_AI_OPTION_NAME);
        if (empty($options['enable_chat'])) {
            return;
        }
        $chat_title = isset($options['chat_title']) && !empty($options['chat_title']) ? $options['chat_title'] : 'Live Assistant';
        $chat_welcome_message = isset($options['chat_welcome_message']) && !empty($options['chat_welcome_message']) ? $options['chat_welcome_message'] : "Hello! I'm the website assistant. How can I help you today?";
        $chat_thinking_text = isset($options['chat_thinking_text']) && !empty($options['chat_thinking_text']) ? $options['chat_thinking_text'] : 'AI is thinking...';
        $chat_assistant_name = isset($options['chat_assistant_name']) ? $options['chat_assistant_name'] : '';
        $chat_assistant_avatar = isset($options['chat_assistant_avatar']) ? $options['chat_assistant_avatar'] : '';
        $chat_theme_color = isset($options['chat_theme_color']) && !empty($options['chat_theme_color']) ? $options['chat_theme_color'] : '#0073aa';

        ?>
        <div id="dp-chat-widget">
            <div id="dp-chat-window" style="display:none;">
                <div class="dp-header">
                    <div class="dp-header-info">
                        <div class="dp-title"><?php echo esc_html($chat_title); ?></div>
                        <div class="dp-status"><span class="dp-online-dot"></span> <?php echo esc_html($chat_assistant_name ?: 'Assistant'); ?> is online</div>
                    </div>
                    <span class="dp-close" onclick="dpToggleChat()">×</span>
                </div>
                <div id="dp-chat-messages">
                    <div class="dp-msg-row">
                        <?php if (!empty($chat_assistant_avatar)): ?>
                        <img src="<?php echo esc_url($chat_assistant_avatar); ?>" class="dp-avatar" alt="Avatar" />
                        <?php endif; ?>
                        <div class="dp-msg-col">
                            <?php if (!empty($chat_assistant_name)): ?>
                            <div class="dp-name"><?php echo esc_html($chat_assistant_name); ?></div>
                            <?php endif; ?>
                            <div class="dp-msg assistant">
                                <?php echo esc_html($chat_welcome_message); ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="dp-input-area">
                    <input type="text" id="dp-chat-input"
                        placeholder="<?php echo esc_attr__('Ask a question...', 'dominopilot-ai'); ?>"
                        onkeypress="if(event.keyCode===13) dpSendChat()" />
                    <button onclick="dpSendChat()"><?php echo esc_html__('Send', 'dominopilot-ai'); ?></button>
                </div>
            </div>
            <div id="dp-chat-bubble" onclick="dpToggleChat()">
                <span class="dashicons dashicons-format-chat"></span>
            </div>
        </div>

        <style>
            #dp-chat-widget {
                --dp-theme-color: <?php echo esc_attr($chat_theme_color); ?>;
                position: fixed;
                bottom: 25px;
                right: 25px;
                z-index: 999999;
                font-family: sans-serif;
                display: flex;
                flex-direction: column;
                align-items: flex-end;
            }

            #dp-chat-bubble {
                background: var(--dp-theme-color);
                color: #fff;
                width: 60px;
                height: 60px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                transition: transform 0.2s;
                margin-top: 15px;
            }

            #dp-chat-bubble:hover {
                transform: scale(1.05);
            }

            #dp-chat-bubble .dashicons {
                font-size: 30px;
                width: 30px;
                height: 30px;
            }

            #dp-chat-window {
                width: 350px;
                height: 480px;
                max-height: calc(100vh - 120px);
                background: #fff;
                border-radius: 12px;
                box-shadow: 0 5px 25px rgba(0, 0, 0, 0.2);
                display: flex;
                flex-direction: column;
                border: 1px solid #eee;
            }

            .dp-header {
                background: var(--dp-theme-color);
                color: #fff;
                padding: 15px;
                display: flex;
                justify-content: space-between;
                align-items: center;
                border-top-left-radius: 12px;
                border-top-right-radius: 12px;
                flex-shrink: 0;
            }

            .dp-header-info {
                display: flex;
                flex-direction: column;
            }
            
            .dp-title {
                font-size: 16px;
                font-weight: 600;
            }
            
            .dp-status {
                font-size: 12px;
                font-weight: 400;
                display: flex;
                align-items: center;
                gap: 5px;
                margin-top: 2px;
                opacity: 0.9;
            }
            
            .dp-online-dot {
                width: 8px;
                height: 8px;
                background-color: #4ade80;
                border-radius: 50%;
                display: inline-block;
                box-shadow: 0 0 0 2px rgba(255,255,255,0.2);
            }

            .dp-close {
                cursor: pointer;
                font-size: 24px;
                line-height: 1;
            }

            #dp-chat-messages {
                flex: 1 1 auto;
                padding: 15px;
                overflow-y: auto;
                overflow-x: hidden;
                background: #f9f9f9;
                display: flex;
                flex-direction: column;
                gap: 12px;
            }

            .dp-msg-row {
                display: flex;
                flex-direction: row;
                gap: 8px;
                margin-bottom: 5px;
            }
            .dp-msg-row.user-row {
                justify-content: flex-end;
            }
            .dp-avatar {
                width: 32px;
                height: 32px;
                border-radius: 50%;
                object-fit: cover;
                flex-shrink: 0;
                align-self: flex-end;
            }
            .dp-msg-col {
                display: flex;
                flex-direction: column;
                max-width: 85%;
            }
            .dp-msg-col.user-col {
                align-items: flex-end;
            }
            .dp-name {
                font-size: 11px;
                color: #666;
                margin-bottom: 2px;
                margin-left: 4px;
            }
            .dp-msg {
                max-width: 100%;
                padding: 12px 14px;
                border-radius: 16px;
                font-size: 14px;
                line-height: 1.4;
                word-wrap: break-word;
            }

            .dp-msg.user {
                background: var(--dp-theme-color);
                color: #fff;
                border-bottom-right-radius: 4px;
            }

            .dp-msg.assistant {
                background: #e5e5ea;
                color: #333;
                border-bottom-left-radius: 4px;
            }

            .dp-msg.assistant a {
                color: var(--dp-theme-color);
                text-decoration: underline;
                font-weight: bold;
            }
            
            .dp-msg.assistant h2, .dp-msg.assistant h3, .dp-msg.assistant h4 {
                margin: 8px 0 4px 0;
                font-weight: 600;
                font-size: 15px;
            }
            
            .dp-msg.assistant ul {
                margin: 5px 0 5px 20px;
                padding: 0;
            }
            
            .dp-msg.assistant li {
                margin-bottom: 4px;
            }

            .dp-input-area {
                display: flex;
                padding: 12px;
                background: #fff;
                border-top: 1px solid #ddd;
                border-bottom-left-radius: 12px;
                border-bottom-right-radius: 12px;
                flex-shrink: 0;
            }

            #dp-chat-input {
                flex: 1;
                border: 1px solid #ddd;
                border-radius: 20px;
                padding: 10px 15px;
                outline: none;
                font-size: 14px;
                width: 100%;
            }

            .dp-input-area button {
                background: none;
                border: none;
                color: var(--dp-theme-color);
                font-weight: bold;
                margin-left: 10px;
                cursor: pointer;
                font-size: 14px;
            }

            .dp-loading-container {
                display: flex;
                align-items: center;
                gap: 8px;
                margin-top: 5px;
                padding: 12px 14px;
                background: #e5e5ea;
                border-radius: 16px;
                border-bottom-left-radius: 4px;
                align-self: flex-start;
                max-width: 85%;
                margin-left: 40px; /* Align with assistant messages assuming avatar */
            }
            .dp-loading-text {
                font-size: 13px;
                color: #555;
                font-style: italic;
            }
            .dp-typing-indicator {
                display: flex;
                align-items: center;
                gap: 4px;
            }
            .dp-typing-indicator span {
                width: 6px;
                height: 6px;
                background-color: #888;
                border-radius: 50%;
                animation: dpBlink 1.4s infinite both;
            }
            .dp-typing-indicator span:nth-child(1) { animation-delay: 0s; }
            .dp-typing-indicator span:nth-child(2) { animation-delay: 0.2s; }
            .dp-typing-indicator span:nth-child(3) { animation-delay: 0.4s; }

            @keyframes dpBlink {
                0% { opacity: 0.2; transform: scale(0.8); }
                20% { opacity: 1; transform: scale(1.2); }
                100% { opacity: 0.2; transform: scale(0.8); }
            }

            @media (max-width: 400px) {
                #dp-chat-widget {
                    bottom: 10px;
                    right: 10px;
                }

                #dp-chat-window {
                    width: calc(100vw - 20px);
                    height: calc(100vh - 100px);
                }
            }
        </style>

        <script>
            var dpChatHistory = [];

            function dpToggleChat() {
                var win = document.getElementById('dp-chat-window');
                if (win.style.display === 'none') {
                    win.style.display = 'flex';
                    document.getElementById('dp-chat-messages').scrollTop = document.getElementById('dp-chat-messages').scrollHeight;
                    document.getElementById('dp-chat-input').focus();
                } else {
                    win.style.display = 'none';
                }
            }

            function dpSendChat() {
                var input = document.getElementById('dp-chat-input');
                var msg = input.value.trim();
                if (!msg) return;

                input.value = '';
                dpAddMsg(msg, 'user');

                var msgsContainer = document.getElementById('dp-chat-messages');
                var loading = document.createElement('div');
                loading.className = 'dp-loading-container';
                loading.id = 'dp-loading';
                loading.innerHTML = '<div class="dp-typing-indicator"><span></span><span></span><span></span></div><div class="dp-loading-text"><?php echo esc_js($chat_thinking_text); ?></div>';
                msgsContainer.appendChild(loading);
                msgsContainer.scrollTop = msgsContainer.scrollHeight;

                jQuery.post('<?php echo esc_url(admin_url('admin-ajax.php')); ?>', {
                    action: 'dominopilot_chat',
                    message: msg,
                    history: dpChatHistory,
                    security: '<?php echo esc_attr(wp_create_nonce('dp_chat_nonce')); ?>'
                }, function (response) {
                    var loadingEl = document.getElementById('dp-loading');
                    if (loadingEl) loadingEl.remove();

                    if (response.success) {
                        var reply = response.data.message;
                        dpAddMsg(reply, 'assistant', true);
                        dpChatHistory.push({ role: 'user', content: msg });
                        dpChatHistory.push({ role: 'assistant', content: reply });
                    } else {
                        dpAddMsg('Error: ' + response.data.message, 'assistant', true);
                    }
                }).fail(function () {
                    var loadingEl = document.getElementById('dp-loading');
                    if (loadingEl) loadingEl.remove();
                    dpAddMsg('<?php echo esc_js(__("Connection error. Please try again.", "dominopilot-ai")); ?>', 'assistant', true);
                });
            }

            function dpAddMsg(text, type, isHtml = false) {
                var container = document.getElementById('dp-chat-messages');
                
                var row = document.createElement('div');
                row.className = 'dp-msg-row ' + (type === 'user' ? 'user-row' : 'assistant-row');
                
                var col = document.createElement('div');
                col.className = 'dp-msg-col ' + (type === 'user' ? 'user-col' : '');

                var div = document.createElement('div');
                div.className = 'dp-msg ' + type;

                if (isHtml) {
                    // Simple Markdown Parser
                    // Headings
                    text = text.replace(/^### (.*$)/gim, '<h4>$1</h4>');
                    text = text.replace(/^## (.*$)/gim, '<h3>$1</h3>');
                    text = text.replace(/^# (.*$)/gim, '<h2>$1</h2>');
                    // Bold
                    text = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
                    // Italic
                    text = text.replace(/\*(.*?)\*/g, '<em>$1</em>');
                    // Links
                    text = text.replace(/\[([^\]]+)\]\(([^)]+)\)/g, '<a href="$2" target="_blank">$1</a>');
                    // Lists (Bullets)
                    text = text.replace(/^\s*[\-\*]\s+(.*)/gim, '<li>$1</li>');
                    // Wrap consecutive li's in ul
                    text = text.replace(/(<li>.*<\/li>(\n<li>.*<\/li>)*)/gim, '<ul>$1</ul>');
                    // Line breaks (avoid breaking inside block elements)
                    text = text.replace(/\n(?!<\/?(ul|li|h2|h3|h4))/gi, '<br/>');
                    
                    div.innerHTML = text;
                } else {
                    div.innerText = text;
                }
                
                if (type === 'assistant') {
                    <?php if (!empty($chat_assistant_avatar)): ?>
                    var img = document.createElement('img');
                    img.src = '<?php echo esc_url(esc_js($chat_assistant_avatar)); ?>';
                    img.className = 'dp-avatar';
                    img.alt = 'Avatar';
                    row.appendChild(img);
                    <?php endif; ?>

                    <?php if (!empty($chat_assistant_name)): ?>
                    var nameDiv = document.createElement('div');
                    nameDiv.className = 'dp-name';
                    nameDiv.innerText = '<?php echo esc_js($chat_assistant_name); ?>';
                    col.appendChild(nameDiv);
                    <?php endif; ?>
                }

                col.appendChild(div);
                row.appendChild(col);
                container.appendChild(row);
                container.scrollTop = container.scrollHeight;
            }
        </script>
        <?php
    }
}
