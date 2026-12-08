<?php
if (!defined('ABSPATH')) exit;

class RankStorm_Terms {
    public function __construct(){
        foreach (['category','post_tag'] as $tax){
            add_action($tax.'_add_form_fields', [$this,'add_fields']);
            add_action($tax.'_edit_form_fields', [$this,'edit_fields'], 10, 2);
            add_action('created_'.$tax, [$this,'save'], 10, 2);
            add_action('edited_'.$tax, [$this,'save'], 10, 2);
        }
    }
    public function add_fields($tax){
        ?>
        <div class="form-field term-group">
            <label for="rankstorm_term_title"><?php esc_html_e('Título SEO', 'rankstorm'); ?></label>
            <input type="text" id="rankstorm_term_title" name="rankstorm_term_title" value=""/>
            <p class="description"><?php esc_html_e('Opcional, se muestra en SERP.', 'rankstorm'); ?></p>
        </div>
        <div class="form-field term-group">
            <label for="rankstorm_term_desc"><?php esc_html_e('Meta Descripción', 'rankstorm'); ?></label>
            <textarea id="rankstorm_term_desc" name="rankstorm_term_desc" rows="3"></textarea>
        </div>
        <div class="form-field term-group">
            <label for="rankstorm_term_kw"><?php esc_html_e('Keyword objetivo', 'rankstorm'); ?></label>
            <input type="text" id="rankstorm_term_kw" name="rankstorm_term_kw" value=""/>
            <p class="description"><?php esc_html_e('Usada para puntuación rápida.', 'rankstorm'); ?></p>
        </div>
        <?php
    }
    public function edit_fields($term, $tax){
        $t = get_term_meta($term->term_id, '_rankstorm_title', true);
        $d = get_term_meta($term->term_id, '_rankstorm_desc', true);
        ?>
        <tr class="form-field term-group-wrap">
          <th scope="row"><label for="rankstorm_term_title"><?php esc_html_e('Título SEO', 'rankstorm'); ?></label></th>
          <td><input type="text" id="rankstorm_term_title" name="rankstorm_term_title" value="<?php echo esc_attr($t); ?>" class="regular-text"/></td>
        </tr>
        <tr class="form-field term-group-wrap">
          <th scope="row"><label for="rankstorm_term_desc"><?php esc_html_e('Meta Descripción', 'rankstorm'); ?></label></th>
          <td><textarea id="rankstorm_term_desc" name="rankstorm_term_desc" rows="3" class="large-text"><?php echo esc_textarea($d); ?></textarea></td>
        </tr>
        <tr class="form-field term-group-wrap">
          <th scope="row"><label for="rankstorm_term_kw"><?php esc_html_e('Keyword objetivo', 'rankstorm'); ?></label></th>
          <td><input type="text" id="rankstorm_term_kw" name="rankstorm_term_kw" value="<?php echo esc_attr(get_term_meta($term->term_id,'_rankstorm_focus_kw',true)); ?>" class="regular-text"/></td>
        </tr>
        <?php $sc = $this->score($term); $colors = ['good'=>'#16a34a','warn'=>'#f59e0b','bad'=>'#dc2626']; ?>
        <tr class="form-field term-group-wrap">
          <th scope="row"><?php esc_html_e('Puntuación SEO', 'rankstorm'); ?></th>
          <td>
            <span style="display:inline-block;background:#0b1220;color:#fff;border-radius:999px;padding:4px 12px;font-weight:700;font-size:12px">
              <span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:<?php echo esc_attr($colors[$sc['light']]); ?>;margin-right:6px"></span><?php echo intval($sc['score']); ?>/100
            </span>
            <ul style="margin:8px 0 0 2px">
            <?php foreach ($sc['checks'] as $c): ?>
              <li style="margin:3px 0"><span style="display:inline-block;width:9px;height:9px;border-radius:50%;background:<?php echo esc_attr($colors[$c['status']]); ?>;margin-right:6px"></span><?php echo esc_html($c['text']); ?></li>
            <?php endforeach; ?>
            </ul>
            <p class="description"><?php esc_html_e('La puntuación se recalcula al guardar los cambios.', 'rankstorm'); ?></p>
          </td>
        </tr>
        <?php
    }
    private function score($term){
        $t = get_term_meta($term->term_id, '_rankstorm_title', true);
        $title = $t !== '' ? $t : $term->name;
        $d = get_term_meta($term->term_id, '_rankstorm_desc', true);
        $desc = $d !== '' ? $d : wp_strip_all_tags(term_description($term->term_id));
        $kw = trim((string) get_term_meta($term->term_id, '_rankstorm_focus_kw', true));
        $checks = [];
        $add = function($s, $txt) use (&$checks){ $checks[] = ['status'=>$s, 'text'=>$txt]; };
        $tl = mb_strlen($title);
        /* translators: %1$d: número de caracteres del título. %2$s: nota adicional opcional. */
        $add(($tl >= 30 && $tl <= 60) ? 'good' : 'warn', sprintf(__('Título: %1$d caracteres (ideal 30–60)%2$s', 'rankstorm'), $tl, $t === '' ? __(' — usando el nombre del término.', 'rankstorm') : '.'));
        $dl = mb_strlen($desc);
        if ($desc === '') $add('bad', __('Falta la meta descripción.', 'rankstorm'));
        /* translators: %d: número de caracteres de la descripción. */
        else $add(($dl >= 120 && $dl <= 160) ? 'good' : 'warn', sprintf(__('Descripción: %d caracteres (ideal 120–160).', 'rankstorm'), $dl));
        if ($kw === ''){
            $add('warn', __('Sin keyword objetivo: defínela para completar el análisis.', 'rankstorm'));
        } else {
            $in_t = mb_stripos($title, $kw) !== false;
            $add($in_t ? 'good' : 'warn', $in_t ? __('La keyword está en el título.', 'rankstorm') : __('La keyword no está en el título.', 'rankstorm'));
            $in_d = $desc !== '' && mb_stripos($desc, $kw) !== false;
            $add($in_d ? 'good' : 'warn', $in_d ? __('La keyword está en la descripción.', 'rankstorm') : __('La keyword no está en la descripción.', 'rankstorm'));
        }
        $pts = ['good'=>1, 'warn'=>0.5, 'bad'=>0]; $sum = 0;
        foreach ($checks as $c) $sum += $pts[$c['status']];
        $score = $checks ? (int) round(($sum / count($checks)) * 100) : 0;
        return ['score'=>$score, 'light'=> $score >= 80 ? 'good' : ($score >= 50 ? 'warn' : 'bad'), 'checks'=>$checks];
    }
    public function save($term_id){
        // 1.19.0: verificación de capacidad en el propio guardado (antes dependía solo de los chequeos del núcleo).
        if (!current_user_can('manage_categories')) return;
        if (isset($_POST['rankstorm_term_title'])) update_term_meta($term_id, '_rankstorm_title', sanitize_text_field($_POST['rankstorm_term_title']));
        if (isset($_POST['rankstorm_term_desc'])) update_term_meta($term_id, '_rankstorm_desc', sanitize_textarea_field($_POST['rankstorm_term_desc']));
        if (isset($_POST['rankstorm_term_kw'])) update_term_meta($term_id, '_rankstorm_focus_kw', sanitize_text_field($_POST['rankstorm_term_kw']));
    }
}
new RankStorm_Terms();
