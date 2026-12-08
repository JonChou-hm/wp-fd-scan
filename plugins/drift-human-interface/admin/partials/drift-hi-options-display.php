<?php

/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       giovanemachado.com
 * @since      1.0.0
 *
 * @package    Driftweb_Emails_Confirmados
 * @subpackage Driftweb_Emails_Confirmados/admin/partials
 */
?>

<!-- This file should primarily consist of HTML with a little bit of PHP. -->
<?php

$options = get_option("drift_hi_settings");
$cor_background = isset( $options["login_background_color"] ) ? $options["login_background_color"] : null;
$logo_background = isset( $options["login_background_logo"] ) ? $options["login_background_logo"] : "";
$hide_notices = isset( $options["admin_hide_notices"] ) ? $options["admin_hide_notices"] : true;
$menu_title = isset( $options["admin_menu_title"] ) ? $options["admin_menu_title"] : 'Drift Web';

if($cor_background) echo '<style>.imagem-preview { background-color: '.$cor_background.'; }</style>'; 	
?>
<h1>Ajustes gerais</h1>
<div id="container-configs">
	<form action="#v_form" method="post" id="v_form">
		<div class="inputs">
			
			<div class="config-column column-login">
				<div class="column-header">
					<h3>Imagem do Login</h3>
				</div>
				<div class="container-color-picker">
					<input type='hidden' value='' name='input_bg_url'>
					<label for="input_bg_url">Cor fundo popup</label>
					<input class="color_field color-picker" data-alpha="true" type="hidden" name="input_bg_url" value="<?= $cor_background ?>"/>
				</div>
				<div class="container-imagem">
					<input type="button" name="input_logo_url" id="upload_imagem_popup" class="button-secondary" value="Selecione uma imagem">
					<input type="hidden" id="url-imagem-popup" name="url-imagem-popup" value="<?= $logo_background ?>">
					<div class="imagem-preview">
						<img src="<?= $logo_background ?>" id="imagem-preview-popup-master">
						<?php include_once DRIFT_HI_ADMIN_PATH . 'images/plus.php'; ?>
					</div>
					<span class="delete-imagem">X</span>
				</div>
			</div>
			
			<div class="config-column column-panel">
				<div class="column-header">
						<h3>Configurações do Painel</h3>
				</div>
				
				<div class="form-group">
					<label for="input" class="control-label">Título superior do menu</label><i class="bar"></i>
					<input type="text" name="input_titulo_menu" required="required" value="<?= $menu_title  ?>"/>
				</div>

				<div class="checkbox">
					<label>
						<input <?php echo ($hide_notices ? 'checked' : '');?> name="hide_notices" type="checkbox"/><i class="helper"></i>Esconder Notices
					</label>
				</div>
			</div>
		</div>
        <div class="button-container">
            <button type="submit" name="btn_salvar" class="button"><span>Salvar</span></button>
        </div>
	</form>
</div>