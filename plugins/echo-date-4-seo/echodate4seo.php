<?php
/**
 * @package Echo Date 4 SEO
 * @version 1.2.2
 */
/*
Plugin Name: Echo Date 4 SEO
Description: 🇬🇧 ULTRA Light plugin to add short code in your interface in order to display date of day / month / year in your content as would the php function ‹?php echo date(); ?› 🇫🇷 
Plugin ULTRA Léger permettant d'ajouter un shortcode dans votre interface afin d'afficher la date du jour / mois / année dans votre contenu comme le ferait la fonction php ‹?php echo date();?›
Version: 1.2.2
Requires at least: 6.0
Requires PHP: 7.4
Author: Kapsule Network
Author URI: https://www.kapsulecorp.com/
License: GPLv2
*/

if ( ! defined( 'ABSPATH' ) )
	exit;


if ( is_admin() ){
	
add_action( 'admin_init', 'ekodate4seo_batarang' );
function ekodate4seo_batarang() {
    register_setting( 'ekodate4seo-settings-group', 'ekodate4seo_option_lang', 'sanitize_text_field' );
	register_setting( 'ekodate4seo-settings-group', 'ekodate4seo_option_powered', 'sanitize_text_field' );
}


add_action('admin_menu','ekodate4seo_setupmenu');
function ekodate4seo_setupmenu(){
      add_menu_page('Configuration de echoDate4SEO', 'echoDate4SEO', 'administrator', 'echodate4seo-plugin', 'echodate4seo_init_cave', 'data:image/svg+xml;base64,iVBORw0KGgoAAAANSUhEUgAAABgAAAAYCAYAAADgdz34AAAE+UlEQVR42qVVC0xTVxj+T1uopXS0K6UUixJeXbRCkWcCdKgwdMwYRWaUMbZENpeZZRu4zfkY06lDUDfJpjIlmyHqXLYJmTykSkvBx7CbMkDFCXFYFIUWKwr2dXZuR7tL6R7Ek9yc/9z7n+/7/u88LoInbFtDwwKT+fwFQWx2pNporFhz9Yqe/h1NFbBwxkxuKl+gVPB801mIkYExnk3hUI3Ex4JbtSunRLA6aDozlc+PT/Ljp3OZzHTyKok87H9INxT33Ag42K+3/SvB3kiZLIUvSBd5eVGA84g4P6IOO2RyOJjB44F1YADGVWMYL4GKzxiNifldHW0TCIiPYgK4IJzDoQCpR+qcQIHhkRE0TanE01KT0aPaOsyOiQHToUqPBI/s9o2yc63bXQR9yanfkG8vkZjhXolvHnltNsNo61nwXfEi2IeHgSJkBUthqHCdZ5MQUku1mnmu4a0U5T1CLKSrcMbc5dnYNjgErEAxYgYE4LGLOoRNJszwF8KYWuNIc1jHYgGKiEAMRTRmKhTmPTXVwh07dz50EnxPcpa6E7DnyBEnMxOPNqooxchmMODH586j8bUAJJUCAUSMaAVmzJED4nJdc3/R6bIyM9LrHJia2Lg1YRyffR5KBYZAAHaD4a8xiRnRUUAUkj4akFDoyPHUbFbrbrHIv9AB80loeHi+RNI9ySIOBzHkckxUEkAFQjNnYPp3Xc8gtFwbQIF8Dl6WEALeLCbd3g5/AT/KtYv6UpQ9iMkMcfkYrQAki0TAYk3YIc6+9tc+2PCtDmQSP3T9zn08Xx4EpbkJFJYzH39dWTm9qPDdOw4C/U8nK7wVitV0Hymw7tv38ee1HXDppgGJeNPwhmUKFBfqjwsOtMCoxQpVa9NQeX0nrmzqhso3lCgmROia29vTkxcfO7fKQVDXcConPiHhON3HkTELZJWcgukCH6AsONR0DWx2DA0fLoTccjVY7XY4/vYC0A89hKydpyCb5GzKjqFDHCY25TsI3l+/Xli07r0BQsx0VnCZqH5lXzMuzY2HjCgp2ltHlKq70dkti/FH3+ngTOdt0Ba/gDjeTLy0TAV2wKi6KINuqV70tEDq2gaDxmHqeMc5x2NmK4yabcDnejvGr+5rhvuPzPBjUQYca70Bn9a0w2f5SZA2SwKbyHrUXuqDtm1LgMH4e2fVVJ+Qu0a9f/Rt5/F4692PPhXXX76FPjjShretiENZc4Px4IMxWLSjAVKfCUS7X07EJdXtcOLiTXR262KMaHONRuM7LoKqI0fnL1y06LQ7wcPHVlhS2ojCxE/hAwXJrp2y52QHHNb+juLJorf3GeF5hRRtzo5xF1frIih47XX2jpIS6lT50Fdqf+MV2K+6CgXzZUApP3/9LnycMxdiQ0Xww4Ve+I2Azw4WODaCF3PSdfZgwlEk61BPiJ+jq1i2SwW990ZIHsaBfj4oMUKEVyWHQaTEz+NtSostJDw6gaC9s7NQIgkqpU/YfFwHs6QClBQRgENEvi6LPIASCfiKxWJRXWxrU6nVTerdZWUTKyj/4suolatWXYb/3/oJ6Omuri6VRt2k2rxxY797wgSC7OU5aH9FBZUk9lQ+6R6Qrlmv16uaNRrVW2vf7PwvBZOuw7tDBuoHlEfz8WeTyaRqbdESlZoLhw5+ZZlChZMJirdsET+bNi9v2Gi81qLVanaVlZqmAuje/gRuF2XmgV3FDAAAAABJRU5ErkJggg==' );
}

function ekodate4seo_monjsdansladmin() {
echo "<style>
	.eko4seo_gotham_ad_wrap{margin: 10px 20px 0 2px;}
	.eko4seo_gotham_ad_wrap .eko4seo_gotham_ad_form{float: left;width: 79%;}
	.eko4seo_gotham_ad_wrap .eko4seo_gotham_ad_credit{float: left;width:17%;background:#fff;box-shadow: 0 0 0 1px rgba(0,0,0,0.05);padding:1%;margin-left:1%;}
	.eko4seo_gotham_ad_wrap #batbaseadmin tr td.libelle{font-weight:bold;width:250px;}
	.eko4seo_gotham_ad_wrap #batbaseadmin input, #batbaseadmin select, #batbaseadmin textarea {width:280px;float:left;}
	.eko4seo_gotham_ad_wrap .explain {background:white;box-shadow: 0 0 0 1px rgba(0,0,0,0.05);}
	.eko4seo_gotham_ad_wrap .explain p{padding:10px;}
	.eko4seo_gotham_ad_wrap .explain ul{padding: 0 10px;list-style: square inside;}
	.eko4seo_gotham_ad_wrap .explain li{padding:3px 0;}
	.eko4seo_gotham_ad_wrap .explain h3 {padding:6px 10px;border-bottom:1px solid #eee;}
</style>";
}
add_action('admin_enqueue_scripts', 'ekodate4seo_monjsdansladmin');

// Ajout du  Bouton de ShortCode dans Tiny MCE
function ekodate4seo_tinymce_button() {
	if ( ! current_user_can('edit_posts') 
	  && ! current_user_can('edit_pages') ) {
        return false;
    }

    if ( get_user_option('rich_editing') == 'true') {
		add_filter( 'mce_external_plugins', 'ekodate4seo_script_tiny' );
		add_filter( 'mce_buttons', 'ekodate4seo_register_button' );
	}
}

function ekodate4seo_register_button( $buttons ) {
	array_push( $buttons, '|', 'kapsuleekodate_bouton' );
	return $buttons;
}
add_action( 'admin_init', 'ekodate4seo_tinymce_button' );

function ekodate4seo_script_tiny( $plugin_array ) {
	$plugin_array['ekoekodate'] = plugins_url( '/tinymscript.js', __FILE__ );
	return $plugin_array;
}

// !Fin Ajout du  Bouton de ShortCode dans Tiny MCE


// Création de la page d'options du plugin ////////////////
function echodate4seo_init_cave(){
	
	$date4example_fr = date_i18n('d F Y');
	$date4example_us = date_i18n('F d, Y');
	
	///FRANCAIS
	if ( 'fr_' === substr( get_user_locale(), 0, 3 ) ) {
		$txt_adwin_welcome = "Bienvenue dans la salle du temps";
		$txt_adwin_yes = "Oui";
		$txt_adwin_no = "Non";
		$txt_adwin_fr = "FR (ex : $date4example_fr)";
		$txt_adwin_us = "US (ex : $date4example_us)";
		$txt_adwin_langage = "Format de date";
		$txt_adwin_firemode = "Affichez des dates partout dans vos contenus";
		$txt_adwin_firemode_p = "<ul><li>Optimisez votre longue traine SEO en affichant un maximum de fois la date du jour/mois/année dans vos articles.</li><li>Donnez l'impression de proposer un contenu <u><strong>plus frais que nature</strong></u> sans avoir à mettre à jour manuellement les dates en permanence dans votre contenu !</li><li>Enfin un shortcode équivalent à <strong>‹?php echo date(); ?›</strong> pour Wordpress !</li></ul>";
		$txt_adwin_mecha = "1. Je choisis mon format de date :";
		$txt_adwin_helpkapsule = "2. Je soutiens l'éditeur de ce plugin car je suis quelqu'un de bien :";
		$txt_adwin_helpkapsule_p = "👍 En sélectionnant OUI, un lien hypertexte discret vers notre site web sera inséré en bas de page.<br />💡 Si ça ne vous arrange pas, vous pouvez bien sûr également faire un lien vers notre site https://www.kapsulecorp.com depuis votre page partenaire par exemple.";
		$txt_adwin_helpkapsule_label = "J'accepte le deal";
		$txt_adwin_blokright_title = "Besoin d’aide ?";
		$txt_adwin_blokright_corpus_1 = "Si vous rencontrez un problème avec cette extension, vous trouverez probablement des réponses dans ces deux pages :";
		$txt_adwin_blokright_corpus_2 = "Documentation";
		$txt_adwin_blokright_corpus_3 = "Forum de Support";
		$txt_adwin_blokright_aime = "Vous aimez cette extension ?";
		$txt_adwin_blokright_vote = "Notez nous 5/5";
		$txt_adwin_blokright_sur = "sur";
	}
	///ANGLAIS
	else {
		$txt_adwin_welcome = "Welcome to the Time Chamber";
		$txt_adwin_yes = "Yes";
		$txt_adwin_no = "No";
		$txt_adwin_fr = "FR (eg : $date4example_fr)";
		$txt_adwin_us = "US (eg : $date4example_us)";
		$txt_adwin_langage = "Date format";
		$txt_adwin_firemode = "Display dates everywhere in your content";
		$txt_adwin_firemode_p = "<ul><li>Optimize your long tail SEO by displaying the date of the day / month / year a maximum of times in your content.</li><li>Give your readers the impression of offering content that is always current, updated very recently</strong></u>, without having to manually update the dates constantly in your content !</li><li>Finally a shortcode equivalent to the php function <strong>‹?php echo date(); ?›</strong> for Wordpress !</li></ul>";
		$txt_adwin_mecha = "1. I choose my date format:";
		$txt_adwin_helpkapsule = "2. I support the editor of this plugin for my karma :";
		$txt_adwin_helpkapsule_p = "👍 By selecting YES, a discreet hypertext link to our website will be inserted at the bottom of your page. <br /> 💡 If you prefer, you can also make a backlink to our site https://www.kapsulecorp.com from your partner page for example.";
		$txt_adwin_helpkapsule_label = "I accept the deal";
		$txt_adwin_blokright_title = "Need help ?";
		$txt_adwin_blokright_corpus_1 = "If you have a problem with this plugin, you will probably find answers on these two pages:";
		$txt_adwin_blokright_corpus_2 = "Documentation";
		$txt_adwin_blokright_corpus_3 = "Support (Board)";
		$txt_adwin_blokright_aime = "Do you like this extension ?";
		$txt_adwin_blokright_vote = "Rate us 5/5";
		$txt_adwin_blokright_sur = "on";
	}
	////////////////////////////////////////
		
	?>
<div class="eko4seo_gotham_ad_wrap">
  <h1><?php echo $txt_adwin_welcome; ?></h1>

  <div class="eko4seo_gotham_ad_form">
  <form method="post" action="options.php">
  
  <?php settings_fields( 'ekodate4seo-settings-group' ); ?>
  <?php do_settings_sections('ekodate4seo-settings-group'); ?>

	<table id="batbaseadmin">
		<tr class="explain">
			<td colspan="2">
				<h3>🔥 <?php echo $txt_adwin_firemode; ?></h3>
				<?php echo $txt_adwin_firemode_p; ?>
			</td>
		</tr>
		<tr class="explain">
			<td colspan="2">
				<h3>⚙️ <?php echo $txt_adwin_mecha; ?></h3>
			</td>
		</tr>
		<tr>
			<td class="libelle"><label for="gothamazon_ama_login"><?php echo $txt_adwin_langage; ?> :</label></td>
			<td>
				<?php $ekodate4seo_option_lang = get_option('ekodate4seo_option_lang'); ?>
				<select id="ekodate4seo_option_lang" name="ekodate4seo_option_lang" value="<?php echo get_option('ekodate4seo_option_lang'); ?>">
					<option value="fr" <?php selected( $ekodate4seo_option_lang, 'fr' ); ?>><?php echo $txt_adwin_fr ?></option>
					<option value="us" <?php selected( $ekodate4seo_option_lang, 'us' ); ?>><?php echo $txt_adwin_us; ?></option>
				</select>
			</td>
		</tr>
		
		<tr class="explain">
			<td colspan="2">
			  <h3>🚀 <?php echo $txt_adwin_helpkapsule; ?></h3>
			  <p><?php echo $txt_adwin_helpkapsule_p; ?></p>
			</td>
		</tr>
		<tr>
			<td class="libelle"><label for="gothamazon_option_powered"><?php echo $txt_adwin_helpkapsule_label; ?> :</label></td>
			<td>
				<?php $ekodate4seo_option_powered = get_option('ekodate4seo_option_powered'); ?>
				<select id="ekodate4seo_option_powered" name="ekodate4seo_option_powered" value="<?php echo get_option('ekodate4seo_option_powered'); ?>">
					<option value="non" <?php selected( $ekodate4seo_option_powered, 'non' ); ?>><?php echo $txt_adwin_no; ?></option>
					<option value="oui" <?php selected( $ekodate4seo_option_powered, 'oui' ); ?>><?php echo $txt_adwin_yes; ?></option>
				</select>
			</td>
		</tr>
	</table>

  <?php submit_button(); ?>
  
  </form>
  </div>
   <div class="eko4seo_gotham_ad_credit">
					<h3>📆 echoDate4SEO</h3>
					<div class="inside">
						<h4 class="inner"><?php echo $txt_adwin_blokright_title; ?></h4>
						<p class="inner"><?php echo $txt_adwin_blokright_corpus_1; ?></p>
						<ul>
							<li>- <a href="https://wordpress.org/plugins/echodate4seo/"><?php echo $txt_adwin_blokright_corpus_2; ?></a></li>
							<li>- <a href="https://wordpress.org/support/plugin/echodate4seo/"><?php echo $txt_adwin_blokright_corpus_3; ?></a></li>
						</ul>
						<hr>
						<h4 class="inner">🏆 <?php echo $txt_adwin_blokright_aime; ?></h4>
						<p class="inner">⭐ <a href="https://wordpress.org/support/plugin/echodate4seo/reviews/?filter=5#new-post" target="_blank"><?php echo $txt_adwin_blokright_vote; ?></a> <?php echo $txt_adwin_blokright_sur; ?> WordPress.org</p>
						<hr>
						<p class="inner">© Copyright <a href="https://www.kapsulecorp.com/">Kapsule Corp</a></p>
					</div>
	</div>
</div>
<?php
}
}

// Function ekodate4seo Juste l'année
function ekodate4seo() {
	return date( 'Y' );
}
add_shortcode( 'years', 'ekodate4seo' );

// Function ekodate4seo Mois + An
function ekodate4seo_month() {
 return date_i18n('F Y');
}
add_shortcode( 'month', 'ekodate4seo_month' );

$ekodate4seo_option_lang_check = get_option('ekodate4seo_option_lang'); // On récupère la langue pour le format de date

if (empty($ekodate4seo_option_lang_check)) { // Si rien n'est paramétré, on se base sur la langue de l'utilisateur
	if ( 'fr_' === substr( get_user_locale(), 0, 3 ) ) {$ekodate4seo_option_lang_check = "fr";}
	else {$ekodate4seo_option_lang_check = "us";}
}

if ($ekodate4seo_option_lang_check == "fr") {
	// Function ekodate4seo Mois + An + Jour [Format FR]
	function ekodate4seo_day() {
	 return date_i18n('d F Y');
	}
	add_shortcode( 'day', 'ekodate4seo_day' );
	
} else {
	
	// Function ekodate4seo Mois + An + Jour [Format US]
	function ekodate4seo_day() {
	 return date_i18n('F d, Y');
	}
	add_shortcode( 'day', 'ekodate4seo_day' );	
}

// Smartcode dans les balise titre
add_filter( 'single_post_title', 'ekodate4seointitle' );
add_filter( 'the_title', 'ekodate4seointitle' );

function ekodate4seointitle( $title ){
    return do_shortcode( $title );
}

$ekodate4seo_option_powered_check = get_option('ekodate4seo_option_powered');
if ($ekodate4seo_option_powered_check == "oui") {
		function ekodate4seo_powa() {
			echo "<p style='text-align:center;'>Plugin <a href='https://www.kapsulecorp.com/' target='_blank' rel='noopener'>Kapsule Corp</a></p>";
			}
			add_action( 'wp_footer', 'ekodate4seo_powa' );
}