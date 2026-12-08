<?php
if(!defined('ABSPATH'))exit;
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- template functions return pre-escaped HTML markup

/* ── Global Styles helper fns (top-level, lnbld_gs_ prefix avoids conflicts) ── */
if(!function_exists('lnbld_gs_row')){
function lnbld_gs_row($label,$ctrl){
    return '<tr><th style="width:220px;padding:12px 16px;font-size:13px;font-weight:600;color:#555">'.esc_html($label).'</th><td style="padding:10px 16px">'.$ctrl.'</td></tr>';
}}
if(!function_exists('lnbld_gs_in')){
function lnbld_gs_in($name,$val,$ph='',$type='text',$extra=''){
    return '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'" value="'.esc_attr($val).'" placeholder="'.esc_attr($ph).'" style="width:180px;border:1px solid #ddd;border-radius:6px;padding:6px 10px;font-size:13px" '.$extra.'>';
}}
if(!function_exists('lnbld_gs_col')){
function lnbld_gs_col($name,$val){
    return '<div style="display:flex;align-items:center;gap:8px">'.
        '<input type="color" name="'.esc_attr($name).'" value="'.esc_attr($val).'" style="width:36px;height:32px;border:1px solid #ddd;border-radius:6px;cursor:pointer;padding:2px">'.
        '<input type="text" name="'.esc_attr($name).'_txt" value="'.esc_attr($val).'" placeholder="#000000" style="width:90px;border:1px solid #ddd;border-radius:6px;padding:6px 8px;font-size:12px;font-family:monospace" data-lnbld-input="ui.syncPrev">'.
        '</div>';
}}
if(!function_exists('lnbld_gs_respfs')){
function lnbld_gs_respfs($tag){
    return '<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">'.
        '<label class="lnbld-gs-hint-sm">🖥<input type="number" name="gs_'.esc_attr($tag).'_fs" value="" placeholder="—" min="8" max="200" style="width:60px;border:1px solid #ddd;border-radius:6px;padding:5px 7px;font-size:12px"></label>'.
        '<label class="lnbld-gs-hint-sm">⬛<input type="number" name="gs_'.esc_attr($tag).'_fst" value="" placeholder="—" min="8" max="200" style="width:60px;border:1px solid #ddd;border-radius:6px;padding:5px 7px;font-size:12px"></label>'.
        '<label class="lnbld-gs-hint-sm">📱<input type="number" name="gs_'.esc_attr($tag).'_fsm" value="" placeholder="—" min="8" max="200" style="width:60px;border:1px solid #ddd;border-radius:6px;padding:5px 7px;font-size:12px"></label>'.
        '<select name="gs_'.esc_attr($tag).'_fsu" style="border:1px solid #ddd;border-radius:6px;padding:5px 7px;font-size:12px"><option value="px">px</option><option value="em">em</option><option value="rem">rem</option><option value="vw">vw</option></select>'.
        '</div>';
}}

/* ── Global Styles page ── */
function lnbld_global_styles_page(){
    $saved=false;
    if(isset($_POST['lnbld_gs'])&&check_admin_referer('lnbld_global_styles')){
        // Save typography
        $typo=[];
        $tags=['body','p','h1','h2','h3','h4','h5','h6'];
        foreach($tags as $tag){
            $typo[$tag]=[
                'fontFamily' =>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_ff']??'')),
                'fontSize'   =>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_fs']??'')),
                'fontSizeTablet'=>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_fst']??'')),
                'fontSizeMobile'=>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_fsm']??'')),
                'fontSizeUnit'=>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_fsu']??'px')),
                'fontWeight' =>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_fw']??'')),
                'lineHeight' =>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_lh']??'')),
                'color'      =>sanitize_hex_color(wp_unslash($_POST['gs_'.$tag.'_color']??''))??'',
                'letterSpacing'=>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_ls']??'')),
                'textTransform'=>sanitize_text_field(wp_unslash($_POST['gs_'.$tag.'_tt']??'')),
            ];
        }
        update_option('lnbld_global_typography',wp_json_encode($typo));
        // Save buttons — 3 styles (closure avoids Cannot-redeclare if page loads twice)
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked via check_admin_referer above
        $gs_btn=function($prefix){
            return [
                'label'      =>sanitize_text_field(wp_unslash($_POST[$prefix.'_label']??'')),
                'bg'         =>sanitize_hex_color(wp_unslash($_POST[$prefix.'_bg']??''))??'',
                'color'      =>sanitize_hex_color(wp_unslash($_POST[$prefix.'_color']??''))??'',
                'hoverBg'    =>sanitize_hex_color(wp_unslash($_POST[$prefix.'_hbg']??''))??'',
                'hoverColor' =>sanitize_hex_color(wp_unslash($_POST[$prefix.'_hcolor']??''))??'',
                'borderRadius'=>sanitize_text_field(wp_unslash($_POST[$prefix.'_radius']??'')),
                'padding'    =>sanitize_text_field(wp_unslash($_POST[$prefix.'_pad']??'')),
                'fontFamily' =>sanitize_text_field(wp_unslash($_POST[$prefix.'_ff']??'')),
                'fontWeight' =>sanitize_text_field(wp_unslash($_POST[$prefix.'_fw']??'')),
                'fontSize'   =>sanitize_text_field(wp_unslash($_POST[$prefix.'_fs']??'')),
                // Structured border controls (width/style/color) replace the
                // old free-text "border" shorthand field — no more typing
                // arbitrary CSS text, just a number, a fixed dropdown, and a
                // color picker.
                'borderWidth'=>absint(wp_unslash($_POST[$prefix.'_bw']??0)),
                'borderStyle'=>(function()use($prefix){
                    $bs=sanitize_key(wp_unslash($_POST[$prefix.'_bs']??'none'));
                    return in_array($bs,['none','solid','dashed','dotted','double'],true)?$bs:'none';
                })(),
                'borderColor'=>sanitize_hex_color(wp_unslash($_POST[$prefix.'_bc']??''))??'',
                'textTransform'=>sanitize_text_field(wp_unslash($_POST[$prefix.'_tt']??'')),
            ];
        // phpcs:enable
        };
        update_option('lnbld_global_buttons',   wp_json_encode($gs_btn('gs_btn')));
        update_option('lnbld_global_buttons_2', wp_json_encode($gs_btn('gs_btn2')));
        update_option('lnbld_global_buttons_3', wp_json_encode($gs_btn('gs_btn3')));
        // Save links
        $link=[
            'color'      =>sanitize_hex_color(wp_unslash($_POST['gs_link_color']??''))??'',
            'hoverColor' =>sanitize_hex_color(wp_unslash($_POST['gs_link_hcolor']??''))??'',
            'decoration' =>sanitize_text_field(wp_unslash($_POST['gs_link_deco']??'')),
        ];
        update_option('lnbld_global_links',wp_json_encode($link));
        // Save site background
        $bg=[
            'color'   =>sanitize_hex_color(wp_unslash($_POST['gs_bg_color']??''))??'',
            'image'   =>esc_url_raw(wp_unslash($_POST['gs_bg_image']??'')),
            'size'    =>sanitize_text_field(wp_unslash($_POST['gs_bg_size']??'cover')),
            'position'=>sanitize_text_field(wp_unslash($_POST['gs_bg_pos']??'center')),
        ];
        update_option('lnbld_global_bg',wp_json_encode($bg));
        // Save global colors (13 system colors)
        $gColors=[
            'primary'  =>sanitize_hex_color(wp_unslash($_POST['gs_c_primary']??''))??'#6C63FF',
            'secondary'=>sanitize_hex_color(wp_unslash($_POST['gs_c_secondary']??''))??'#FF6584',
            'accent'   =>sanitize_hex_color(wp_unslash($_POST['gs_c_accent']??''))??'#43E97B',
            'text'     =>sanitize_hex_color(wp_unslash($_POST['gs_c_text']??''))??'#333333',
            'bg'       =>sanitize_hex_color(wp_unslash($_POST['gs_c_bg']??''))??'#ffffff',
            'heading'  =>sanitize_hex_color(wp_unslash($_POST['gs_c_heading']??''))??'',
            'link'     =>sanitize_hex_color(wp_unslash($_POST['gs_c_link']??''))??'',
            'success'  =>sanitize_hex_color(wp_unslash($_POST['gs_c_success']??''))??'#22c55e',
            'warning'  =>sanitize_hex_color(wp_unslash($_POST['gs_c_warning']??''))??'#f59e0b',
            'danger'   =>sanitize_hex_color(wp_unslash($_POST['gs_c_danger']??''))??'#ef4444',
            'info'     =>sanitize_hex_color(wp_unslash($_POST['gs_c_info']??''))??'#3b82f6',
            'dark'     =>sanitize_hex_color(wp_unslash($_POST['gs_c_dark']??''))??'#111827',
            'light'    =>sanitize_hex_color(wp_unslash($_POST['gs_c_light']??''))??'#f3f4f6',
        ];
        update_option('lnbld_global_colors',wp_json_encode($gColors));
        // Save custom colors (unlimited, user-defined)
        $customColors=[];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per-item below
        $ccNames=isset($_POST['gs_cc_name'])?array_map('sanitize_text_field',array_map('wp_unslash',(array)$_POST['gs_cc_name'])):[];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hex sanitized per-item with sanitize_hex_color
        $ccValues=isset($_POST['gs_cc_value'])?array_map('wp_unslash',(array)$_POST['gs_cc_value']):[];
        foreach($ccNames as $i=>$ccName){
            $ccName=sanitize_text_field($ccName);
            $ccVal=sanitize_hex_color($ccValues[$i]??'')??'';
            if($ccName&&$ccVal)$customColors[]=['name'=>$ccName,'value'=>$ccVal];
        }
        update_option('lnbld_global_custom_colors',wp_json_encode($customColors));
        $saved=true;
    }

    // Load current values
    $typo=lnbld_json_array_option('lnbld_global_typography',[]);
    $btn=lnbld_json_array_option('lnbld_global_buttons',[]);
    $btn2=lnbld_json_array_option('lnbld_global_buttons_2',[]);
    $btn3=lnbld_json_array_option('lnbld_global_buttons_3',[]);
    $link=lnbld_json_array_option('lnbld_global_links',[]);
    $bg=lnbld_json_array_option('lnbld_global_bg',[]);
    $gc=lnbld_json_array_option('lnbld_global_colors',['primary'=>'#6C63FF','secondary'=>'#FF6584','accent'=>'#43E97B','text'=>'#333333','bg'=>'#ffffff','heading'=>'','link'=>'','success'=>'#22c55e','warning'=>'#f59e0b','danger'=>'#ef4444','info'=>'#3b82f6','dark'=>'#111827','light'=>'#f3f4f6']);
    $customColors=lnbld_json_array_option('lnbld_global_custom_colors',[]);

    // helpers
    $tv=function($tag,$key,$default='')use($typo){return esc_attr($typo[$tag][$key]??$default);};
    $bv=function($key,$default='')use($btn){return esc_attr($btn[$key]??$default);};
    $b2v=function($key,$default='')use($btn2){return esc_attr($btn2[$key]??$default);};
    $b3v=function($key,$default='')use($btn3){return esc_attr($btn3[$key]??$default);};
    $lv=function($key,$default='')use($link){return esc_attr($link[$key]??$default);};
    $bgv=function($key,$default='')use($bg){return esc_attr($bg[$key]??$default);};
    $gcv=function($key,$default='')use($gc){return esc_attr($gc[$key]??$default);};

    $fwOpts='<option value="">—</option>';
    foreach([100,200,300,400,500,600,700,800,900]as $w)$fwOpts.='<option value="'.$w.'">'.($w>600?'Bold '.$w:($w<400?'Thin '.$w:'Regular '.$w)).'</option>';
    $ttOpts='<option value="">—</option><option value="none">none</option><option value="uppercase">UPPERCASE</option><option value="lowercase">lowercase</option><option value="capitalize">Capitalize</option>';
    ?>
<div class="wrap lnbld-admin">
<div class="adm-hdr">
  <div class="adm-logo"><span class="dashicons dashicons-admin-appearance"></span> Global Styles</div>
  <a href="<?php echo esc_url(admin_url('admin.php?page=lnbld-builder'))?>" class="adm-btn">&#8592; Back to Pages</a>
</div>
<?php if($saved):?><div class="notice notice-success"><p>&#10003; Global styles saved and applied to all pages.</p></div><?php endif;?>

<?php
    wp_add_inline_style('lnbld-admin',
        '.gs-tab-bar{display:flex;gap:2px;margin-bottom:0;background:#f0f0f5;border-radius:8px 8px 0 0;padding:6px 6px 0;border-bottom:2px solid #6C63FF}'.
        '.gs-tab{padding:8px 18px;border-radius:6px 6px 0 0;font-size:13px;font-weight:600;color:#555;cursor:pointer;border:none;background:transparent;transition:all .15s}'.
        '.gs-tab.on,.gs-tab:hover{background:#fff;color:#6C63FF}'.
        '.gs-pane{display:none;background:#fff;border:1px solid #e0e0ea;border-top:none;border-radius:0 0 8px 8px;padding:0}'.
        '.gs-pane.on{display:block}'.
        '.gs-section-hdr{padding:16px 20px 12px;background:#f9f9fc;border-bottom:1px solid #eee;font-size:13px;font-weight:700;color:#6C63FF;text-transform:uppercase;letter-spacing:.04em;display:flex;align-items:center;gap:6px}'.
        '.gs-table{width:100%;border-collapse:collapse}'.
        '.gs-table th{width:200px;padding:12px 20px;font-size:13px;font-weight:600;color:#444;text-align:left;border-bottom:1px solid #f0f0f5;vertical-align:middle}'.
        '.gs-table td{padding:10px 16px;border-bottom:1px solid #f0f0f5;vertical-align:middle}'.
        '.gs-table tr:last-child th,.gs-table tr:last-child td{border-bottom:none}'.
        '.gs-hdr-row td{background:#fafafe;font-size:12px;font-weight:700;color:#6C63FF;padding:8px 20px;text-transform:uppercase;letter-spacing:.04em;border-bottom:1px solid #e8e8f4}'.
        '.gs-note{font-size:11px;color:#aaa;margin-top:4px}'.
        'input[type=color]{appearance:auto}'
    );
    ?>


<form method="post" style="margin-top:20px">
<?php wp_nonce_field('lnbld_global_styles');?>

<div class="gs-tab-bar">
  <button type="button" class="gs-tab on" data-lnbld-click="ui.gsTab" data-lnbld-click-arg="colors">🎨 Colors</button>
  <button type="button" class="gs-tab" data-lnbld-click="ui.gsTab" data-lnbld-click-arg="typography">Tt Typography</button>
  <button type="button" class="gs-tab" data-lnbld-click="ui.gsTab" data-lnbld-click-arg="buttons">⬛ Buttons &amp; Links</button>
  <button type="button" class="gs-tab" data-lnbld-click="ui.gsTab" data-lnbld-click-arg="bg">🖼 Background</button>
</div>

<!-- ═══ COLORS ═══ -->
<div class="gs-pane on" id="gs-pane-colors">
  <div class="gs-section-hdr">🎨 Brand Colors</div>
  <table class="gs-table">
    <tr><th>Primary</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_primary',$gcv('primary','#6C63FF'))?><p class="gs-note">Main brand color — buttons, links, key accents. <code>var(--lnbld-primary)</code></p></td></tr>
    <tr><th>Secondary</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_secondary',$gcv('secondary','#FF6584'))?><p class="gs-note"><code>var(--lnbld-secondary)</code></p></td></tr>
    <tr><th>Accent</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_accent',$gcv('accent','#43E97B'))?><p class="gs-note"><code>var(--lnbld-accent)</code></p></td></tr>
    <tr><th>Text Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_text',$gcv('text','#333333'))?><p class="gs-note">Default body text. <code>var(--lnbld-text)</code></p></td></tr>
    <tr><th>Heading Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_heading',$gcv('heading',''))?><p class="gs-note">H1–H6 color override. <code>var(--lnbld-heading)</code></p></td></tr>
    <tr><th>Link Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_link',$gcv('link',''))?><p class="gs-note"><code>var(--lnbld-link)</code></p></td></tr>
    <tr><th>Background</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_bg',$gcv('bg','#ffffff'))?><p class="gs-note"><code>var(--lnbld-bg)</code></p></td></tr>
  </table>
  <div class="gs-section-hdr">🚦 Status Colors</div>
  <table class="gs-table">
    <tr><th>Success</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_success',$gcv('success','#22c55e'))?><p class="gs-note">Green — confirmations, positive states. <code>var(--lnbld-success)</code></p></td></tr>
    <tr><th>Warning</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_warning',$gcv('warning','#f59e0b'))?><p class="gs-note">Amber — caution, alerts. <code>var(--lnbld-warning)</code></p></td></tr>
    <tr><th>Danger / Error</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_danger',$gcv('danger','#ef4444'))?><p class="gs-note">Red — errors, destructive. <code>var(--lnbld-danger)</code></p></td></tr>
    <tr><th>Info</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_info',$gcv('info','#3b82f6'))?><p class="gs-note">Blue — informational. <code>var(--lnbld-info)</code></p></td></tr>
    <tr><th>Dark</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_dark',$gcv('dark','#111827'))?><p class="gs-note"><code>var(--lnbld-dark)</code></p></td></tr>
    <tr><th>Light</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_c_light',$gcv('light','#f3f4f6'))?><p class="gs-note"><code>var(--lnbld-light)</code></p></td></tr>
  </table>
  <div style="padding:12px 20px;background:#fafafe;border-top:1px solid #eee;font-size:12px;color:#888">All colors are available as CSS variables (e.g. <code>var(--lnbld-primary)</code>) in any element's color picker via the 🎨 icon.</div>
  <div class="gs-section-hdr" style="justify-content:space-between">
    <span>✨ Custom Colors</span>
    <button type="button" id="lnbld-add-color-btn" style="display:inline-flex;align-items:center;gap:5px;background:#6C63FF;color:#fff;border:none;border-radius:6px;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer">
      <span style="font-size:18px;line-height:1">+</span> Add Color
    </button>
  </div>
  <div id="lnbld-custom-colors-wrap" style="padding:12px 20px">
    <div class="rp-note" style="margin-bottom:10px">Custom colors become CSS variables: <code>var(--lnbld-YOUR-NAME)</code>. Spaces in names become hyphens.</div>
    <div id="lnbld-custom-colors">
      <?php foreach($customColors as $cc):?>
      <div class="lnbld-cc-row" style="display:flex;align-items:center;gap:8px;margin-bottom:8px">
        <input type="color" name="gs_cc_value[]" value="<?php echo esc_attr($cc['value'])?>" style="width:36px;height:32px;border:1px solid #ddd;border-radius:6px;cursor:pointer;padding:2px;flex-shrink:0">
        <input type="text" name="gs_cc_name[]" value="<?php echo esc_attr($cc['name'])?>" placeholder="Color name (e.g. Brand Blue)" style="flex:1;max-width:260px;border:1px solid #ddd;border-radius:6px;padding:6px 10px;font-size:13px">
        <code style="font-size:11px;color:#999;background:#f5f5f5;padding:3px 8px;border-radius:4px">var(--lnbld-<?php echo esc_html(sanitize_title($cc['name']))?>) </code>
        <button type="button" data-lnbld-click="ui.removeCcRow" style="background:#fff;border:1px solid #e0e0ea;border-radius:6px;padding:4px 10px;cursor:pointer;color:#cc0000;font-weight:700;flex-shrink:0">✕</button>
      </div>
      <?php endforeach;?>
    </div>
    <?php if(empty($customColors)):?>
    <div id="lnbld-cc-empty" style="color:#bbb;font-size:13px;padding:8px 0">No custom colors yet. Click <strong>+ Add Color</strong> above.</div>
    <?php endif;?>
  </div>
</div>

<!-- ═══ TYPOGRAPHY ═══ -->
<div class="gs-pane" id="gs-pane-typography">
<?php
$typoSections=['body'=>'Body','p'=>'Paragraph','h1'=>'H1','h2'=>'H2','h3'=>'H3','h4'=>'H4','h5'=>'H5','h6'=>'H6'];
foreach($typoSections as $tag=>$label):
?>
  <div class="gs-section-hdr">📝 <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $label?></div>
  <table class="gs-table">
    <tr><th>Font Family</th><td>
      <div class="lnbld-ff-wrap" style="position:relative;display:inline-block;width:320px">
        <div style="display:flex;gap:6px;align-items:center">
          <input type="text" name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_ff"
                 value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tv($tag,'fontFamily')?>"
                 placeholder="Type font name… e.g. Poppins"
                 autocomplete="off"
                 class="lnbld-ff-input"
                 style="flex:1;border:1px solid #ddd;border-radius:6px;padding:7px 10px;font-size:13px"
                 data-lnbld-input="ui.ffInput"
                 data-lnbld-focus="ui.ffInput"
                 data-lnbld-blur="ui.ffHide">
          <span class="lnbld-ff-preview" style="font-size:18px;color:#555;min-width:80px;padding:4px 8px;background:#f5f5fa;border-radius:6px;border:1px solid #eee;display:inline-block;text-align:center;overflow:hidden;white-space:nowrap;max-width:120px" title="Font preview">Aa</span>
        </div>
        <div class="lnbld-ff-dropdown" style="display:none;position:absolute;top:calc(100% + 4px);left:0;width:320px;max-height:240px;overflow-y:auto;background:#fff;border:1px solid #ddd;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999"></div>
      </div>
      <p class="gs-note">Google Font or system font (Arial, Georgia…). Leave blank to inherit.</p>
    </td></tr>
    <tr><th>Font Size</th><td>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <label class="lnbld-gs-hint">🖥 Desktop
          <input type="number" name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_fs" value="<?php echo $tv($tag,'fontSize')?>" placeholder="—" min="8" max="200" style="width:70px;border:1px solid #ddd;border-radius:6px;padding:6px 8px;font-size:13px">
        </label>
        <label class="lnbld-gs-hint">⬛ Tablet
          <input type="number" name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_fst" value="<?php echo $tv($tag,'fontSizeTablet')?>" placeholder="—" min="8" max="200" style="width:70px;border:1px solid #ddd;border-radius:6px;padding:6px 8px;font-size:13px">
        </label>
        <label class="lnbld-gs-hint">📱 Mobile
          <input type="number" name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_fsm" value="<?php echo $tv($tag,'fontSizeMobile')?>" placeholder="—" min="8" max="200" style="width:70px;border:1px solid #ddd;border-radius:6px;padding:6px 8px;font-size:13px">
        </label>
        <select name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_fsu" class="lnbld-gs-input">
          <?php foreach(['px'=>'px','em'=>'em','rem'=>'rem','vw'=>'vw']as $u=>$ul):?>
          <option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $u?>"<?php echo $tv($tag,'fontSizeUnit','px')===$u?' selected':''?>><?php echo $ul?></option>
          <?php endforeach;?>
        </select>
      </div>
    </td></tr>
    <tr><th>Font Weight</th><td>
      <select name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_fw" class="lnbld-gs-input">
        <option value="">— inherit —</option>
        <?php foreach([100,200,300,400,500,600,700,800,900]as $w):?>
        <option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $w?>"<?php echo $tv($tag,'fontWeight')===$w?' selected':''?>><?php echo $w?></option>
        <?php endforeach;?>
      </select>
    </td></tr>
    <tr><th>Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_'.$tag.'_color',$tv($tag,'color'))?></td></tr>
    <tr><th>Line Height</th><td>
      <input type="text" name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_lh" value="<?php echo $tv($tag,'lineHeight')?>" placeholder="1.6" class="lnbld-gs-input" style="width:100px">
    </td></tr>
    <tr><th>Letter Spacing</th><td>
      <input type="text" name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_ls" value="<?php echo $tv($tag,'letterSpacing')?>" placeholder="0em" class="lnbld-gs-input" style="width:100px">
    </td></tr>
    <tr><th>Text Transform</th><td>
      <select name="gs_<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $tag?>_tt" class="lnbld-gs-input">
        <option value="">— none —</option>
        <?php foreach(['uppercase'=>'UPPERCASE','lowercase'=>'lowercase','capitalize'=>'Capitalize']as $v=>$vl):?>
        <option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $v?>"<?php echo $tv($tag,'textTransform')===$v?' selected':''?>><?php echo $vl?></option>
        <?php endforeach;?>
      </select>
    </td></tr>
  </table>
<?php endforeach;?>
</div>

<!-- ═══ BUTTONS & LINKS ═══ -->
<div class="gs-pane" id="gs-pane-buttons">
<?php
// Use a static variable to avoid Cannot-redeclare on pages loaded twice,
// and strpos() instead of str_contains() for PHP 7.4 compatibility.
if(!function_exists('lnbld_gs_btn_section')){
function lnbld_gs_btn_section($label,$emoji,$prefix,$bFn,$defaultBg,$defaultColor,$defaultHover){
    $bv=function($key,$d='')use($bFn){return $bFn($key,$d);};
    $styleNum=(strpos($prefix,'btn2')!==false)?2:((strpos($prefix,'btn3')!==false)?3:1);
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- label/emoji are passed from trusted internal code
    echo '<div class="gs-section-hdr">'.esc_html($emoji).' '.esc_html($label).'<span style="font-size:11px;font-weight:400;color:#aaa;margin-left:8px">→ Apply as Style '.$styleNum.' in the editor</span></div>';
    ?>
<div style="background:#f8f8fc;border-bottom:1px solid #eee;padding:10px 20px">
  <input type="text" name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_label" value="<?php echo esc_attr($bFn('label',$label))?>" placeholder="Style label" style="width:200px;border:1px solid #ddd;border-radius:6px;padding:6px 10px;font-size:12px;font-weight:600" title="Label for this button style">
</div>
<table class="gs-table">
  <tr><th>Background</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col($prefix.'_bg',$bv('bg',$defaultBg))?></td></tr>
  <tr><th>Text Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col($prefix.'_color',$bv('color',$defaultColor))?></td></tr>
  <tr><th>Border</th><td>
    <div style="display:flex;gap:8px;align-items:center">
      <input type="number" min="0" max="20" name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_bw" value="<?php echo esc_attr($bv('borderWidth','0'))?>" style="width:70px;border:1px solid #ddd;border-radius:6px;padding:7px 8px;font-size:13px" title="Border width (px)"> px
      <select name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_bs" style="border:1px solid #ddd;border-radius:6px;padding:7px 8px;font-size:13px">
        <?php $curBs=$bv('borderStyle','none'); foreach(['none','solid','dashed','dotted','double'] as $bsOpt):?>
        <option value="<?php echo esc_attr($bsOpt)?>"<?php selected($curBs,$bsOpt)?>><?php echo esc_html(ucfirst($bsOpt))?></option>
        <?php endforeach;?>
      </select>
      <?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col($prefix.'_bc',$bv('borderColor',''))?>
    </div>
  </td></tr>
  <tr><th>Border Radius (px)</th><td><input type="number" name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_radius" value="<?php echo $bv('borderRadius')?>" placeholder="8" min="0" max="100" class="lnbld-gs-input" style="width:90px"></td></tr>
  <tr><th>Padding</th><td><input type="text" name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_pad" value="<?php echo $bv('padding')?>" placeholder="12px 24px" class="lnbld-gs-input" style="width:180px"></td></tr>
  <tr><th>Font Family</th><td>
    <div class="lnbld-ff-wrap" style="position:relative;display:inline-block;width:280px">
      <div style="display:flex;gap:6px;align-items:center">
        <input type="text" name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo esc_attr($prefix)?>_ff" value="<?php echo $bv('fontFamily')?>"
               placeholder="inherit / Poppins" autocomplete="off" class="lnbld-ff-input"
               style="flex:1;border:1px solid #ddd;border-radius:6px;padding:7px 10px;font-size:13px"
               data-lnbld-input="ui.ffInput" data-lnbld-focus="ui.ffInput"
               data-lnbld-blur="ui.ffHide">
        <span class="lnbld-ff-preview" style="font-size:16px;color:#555;min-width:60px;padding:4px 8px;background:#f5f5fa;border-radius:6px;border:1px solid #eee;display:inline-block;text-align:center">Aa</span>
      </div>
      <div class="lnbld-ff-dropdown" style="display:none;position:absolute;top:calc(100% + 4px);left:0;width:280px;max-height:220px;overflow-y:auto;background:#fff;border:1px solid #ddd;border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999"></div>
    </div>
  </td></tr>
  <tr><th>Font Size (px)</th><td><input type="number" name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_fs" value="<?php echo $bv('fontSize')?>" placeholder="15" min="8" max="48" class="lnbld-gs-input" style="width:90px"></td></tr>
  <tr><th>Font Weight</th><td>
    <select name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_fw" class="lnbld-gs-input">
      <option value="">— inherit —</option>
      <?php foreach([400,500,600,700,800]as $w):?><option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $w?>"<?php echo $bv('fontWeight')===$w?' selected':''?>><?php echo $w?></option><?php endforeach;?>
    </select>
  </td></tr>
  <tr><th>Text Transform</th><td>
    <select name="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $prefix?>_tt" class="lnbld-gs-input">
      <option value="">— none —</option>
      <option value="uppercase"<?php echo $bv('textTransform')==='uppercase'?' selected':''?>>UPPERCASE</option>
      <option value="capitalize"<?php echo $bv('textTransform')==='capitalize'?' selected':''?>>Capitalize</option>
    </select>
  </td></tr>
  <tr style="background:#fafafe"><th style="color:#999;font-size:12px">🖱 Hover BG</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col($prefix.'_hbg',$bv('hoverBg',$defaultHover))?></td></tr>
  <tr style="background:#fafafe"><th style="color:#999;font-size:12px">🖱 Hover Text</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col($prefix.'_hcolor',$bv('hoverColor'))?></td></tr>
</table>
<?php }} ?>
<?php lnbld_gs_btn_section('Button Style 1 — Primary','1️⃣','gs_btn',$bv,'#6C63FF','#ffffff','#5750e3'); ?>
<div class="lnbld-gs-divider"></div>
<?php lnbld_gs_btn_section('Button Style 2 — Secondary','2️⃣','gs_btn2',$b2v,'#FF6584','#ffffff','#e85478'); ?>
<div class="lnbld-gs-divider"></div>
<?php lnbld_gs_btn_section('Button Style 3 — Outline / Ghost','3️⃣','gs_btn3',$b3v,'transparent','#6C63FF','#6C63FF'); ?>

  <div class="gs-section-hdr">🔗 Links</div>
  <table class="gs-table">
    <tr><th>Link Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_link_color',$lv('color'))?></td></tr>
    <tr><th>Link Hover Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_link_hcolor',$lv('hoverColor'))?></td></tr>
    <tr><th>Text Decoration</th><td>
      <select name="gs_link_deco" class="lnbld-gs-input">
        <?php foreach([''=>'— default —','none'=>'none','underline'=>'underline']as $v=>$vl):?>
        <option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $v?>"<?php echo $lv('decoration')===$v?' selected':''?>><?php echo $vl?></option>
        <?php endforeach;?>
      </select>
    </td></tr>
  </table>
</div>

<!-- ═══ BACKGROUND ═══ -->
<div class="gs-pane" id="gs-pane-bg">
  <div class="gs-section-hdr">🖼 Site Background</div>
  <table class="gs-table">
    <tr><th>Background Color</th><td><?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo lnbld_gs_col('gs_bg_color',$bgv('color'))?></td></tr>
    <tr><th>Background Image URL</th><td>
      <input type="url" name="gs_bg_image" value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $bgv('image')?>" placeholder="https://…" class="lnbld-gs-input" style="width:360px">
    </td></tr>
    <tr><th>Background Size</th><td>
      <select name="gs_bg_size" class="lnbld-gs-input">
        <?php foreach(['cover'=>'Cover','contain'=>'Contain','auto'=>'Auto']as $v=>$vl):?>
        <option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $v?>"<?php echo $bgv('size','cover')===$v?' selected':''?>><?php echo $vl?></option>
        <?php endforeach;?>
      </select>
    </td></tr>
    <tr><th>Background Position</th><td>
      <select name="gs_bg_pos" class="lnbld-gs-input">
        <?php foreach(['center'=>'Center','top'=>'Top','bottom'=>'Bottom','left'=>'Left','right'=>'Right','top left'=>'Top Left','top right'=>'Top Right']as $v=>$vl):?>
        <option value="<?php /* phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped */ echo $v?>"<?php echo $bgv('position','center')===$v?' selected':''?>><?php echo $vl?></option>
        <?php endforeach;?>
      </select>
    </td></tr>
  </table>
</div>

<div style="padding:20px 16px;background:#f9f9fc;border-top:1px solid #e0e0ea;display:flex;align-items:center;gap:12px">
  <button type="submit" name="lnbld_gs" class="button button-primary" style="font-size:14px;padding:8px 24px;height:auto">💾 Save Global Styles</button>
  <span style="font-size:12px;color:#aaa">Changes apply immediately to all pages using LNBuilder templates.</span>
</div>
</form>
</div>

<?php
}
