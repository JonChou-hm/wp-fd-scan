<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flow_assistant_seo_s    = \FlowAssistantSEO\Settings::get();
$flow_assistant_seo_name = \FlowAssistantSEO\Settings::OPTION;
?>
<div class="wrap flow-assistant-seo">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<?php settings_errors(); ?>

	<div class="fas-card fas-shortcut">
		<p>
			<?php esc_html_e( 'To write an article, open the generator: connect your AI key, choose a topic and the plugin creates a draft with its SEO title, meta description, category, featured image and Elementor layout.', 'flow-assistant-seo' ); ?>
		</p>
		<p>
			<strong><?php esc_html_e( 'Before you start:', 'flow-assistant-seo' ); ?></strong>
			<?php esc_html_e( 'set the options below (language, length, tone, Elementor model...) or keep the default values, then click "Save Changes" at the bottom of this page. Only after that, click the button below or open Flow Assistant SEO > Generate an article in the left menu. Settings that are not saved are not taken into account by the generator.', 'flow-assistant-seo' ); ?>
		</p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( \FlowAssistantSEO\Generator_Page::url() ); ?>"><?php esc_html_e( 'Open the article generator', 'flow-assistant-seo' ); ?></a>
		</p>
		<?php \FlowAssistantSEO\Settings::support_notice(); ?>
	</div>

	<p>
		<?php esc_html_e( 'The settings below apply to the whole site. The AI provider, the API key and the model are not set here: each user enters them in their own browser in the generator (Flow Assistant SEO > Generate an article).', 'flow-assistant-seo' ); ?>
	</p>

	<form method="post" action="options.php">
		<?php settings_fields( \FlowAssistantSEO\Settings::GROUP ); ?>

		<h2><?php esc_html_e( 'Article generation', 'flow-assistant-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="fas-language"><?php esc_html_e( 'Default article language', 'flow-assistant-seo' ); ?></label></th>
				<td>
					<select id="fas-language" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[language]">
						<?php foreach ( \FlowAssistantSEO\Settings::languages() as $flow_assistant_seo_code => $flow_assistant_seo_label ) : ?>
							<option value="<?php echo esc_attr( $flow_assistant_seo_code ); ?>" <?php selected( $flow_assistant_seo_s['language'], $flow_assistant_seo_code ); ?>><?php echo esc_html( $flow_assistant_seo_label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Can be changed for each article.', 'flow-assistant-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fas-length"><?php esc_html_e( 'Default article length', 'flow-assistant-seo' ); ?></label></th>
				<td>
					<select id="fas-length" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[length]">
						<?php foreach ( \FlowAssistantSEO\Settings::lengths() as $flow_assistant_seo_code => $flow_assistant_seo_label ) : ?>
							<option value="<?php echo esc_attr( $flow_assistant_seo_code ); ?>" <?php selected( $flow_assistant_seo_s['length'], $flow_assistant_seo_code ); ?>><?php echo esc_html( $flow_assistant_seo_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fas-tone"><?php esc_html_e( 'Tone and instructions for all articles', 'flow-assistant-seo' ); ?></label></th>
				<td>
					<textarea id="fas-tone" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[tone]" rows="8" cols="60" maxlength="<?php echo esc_attr( (string) \FlowAssistantSEO\Settings::TONE_MAX ); ?>" class="large-text" placeholder="<?php esc_attr_e( 'e.g. Audience: owners of small businesses, beginners. Friendly and reassuring tone. Give concrete examples from everyday work. I am an accountant with 15 years of experience: write as an expert who explains simply.', 'flow-assistant-seo' ); ?>"><?php echo esc_textarea( $flow_assistant_seo_s['tone'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Permanent instructions, applied to every generated article: audience, tone, tools to mention, call to action... Example: "Use a friendly tone. Audience: craftspeople." For the subject of a single article, use the "Angle of this article" field of the generator. (1000 characters maximum)', 'flow-assistant-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'FAQ', 'flow-assistant-seo' ); ?></th>
				<td>
					<label>
						<input type="hidden" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[faq_accordion]" value="0" />
						<input type="checkbox" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[faq_accordion]" value="1" <?php checked( ! empty( $flow_assistant_seo_s['faq_accordion'] ) ); ?> />
						<?php esc_html_e( 'Show the FAQ as questions that open with a click', 'flow-assistant-seo' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'The reader sees only the questions and clicks one to read its answer. Works with every editor (Gutenberg, Elementor, WPBakery, classic editor). Applies to the articles generated after this setting is saved.', 'flow-assistant-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Who can generate articles', 'flow-assistant-seo' ); ?></th>
				<td>
					<fieldset>
						<?php foreach ( wp_roles()->get_names() as $flow_assistant_seo_role => $flow_assistant_seo_role_name ) : ?>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[allowed_roles][]" value="<?php echo esc_attr( $flow_assistant_seo_role ); ?>"
									<?php checked( in_array( $flow_assistant_seo_role, (array) $flow_assistant_seo_s['allowed_roles'], true ) ); ?> />
								<?php echo esc_html( translate_user_role( $flow_assistant_seo_role_name ) ); ?>
							</label><br />
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Only the ticked roles can generate articles. If no role is ticked, the administrators keep the access. Administrators can always change these settings. Each user needs their own API key.', 'flow-assistant-seo' ); ?></p>
					</fieldset>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Elementor', 'flow-assistant-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="fas-elementor-model"><?php esc_html_e( 'Model page', 'flow-assistant-seo' ); ?></label></th>
				<td>
					<?php if ( \FlowAssistantSEO\Elementor_Builder::is_active() ) : ?>
						<select id="fas-elementor-model" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[elementor_model]">
							<option value="0"><?php esc_html_e( 'None (simple default layout)', 'flow-assistant-seo' ); ?></option>
							<?php foreach ( \FlowAssistantSEO\Settings::elementor_models() as $flow_assistant_seo_model_id => $flow_assistant_seo_model_title ) : ?>
								<option value="<?php echo esc_attr( (string) $flow_assistant_seo_model_id ); ?>" <?php selected( (int) $flow_assistant_seo_s['elementor_model'], (int) $flow_assistant_seo_model_id ); ?>><?php echo esc_html( $flow_assistant_seo_model_title . ' (#' . $flow_assistant_seo_model_id . ')' ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Optional. Choose a draft or private page built with Elementor, or an Elementor template, that contains a Heading widget and a Text Editor widget: generated articles reuse its design (fonts, colours, spacing, layout). Its own titles and texts are replaced by the article. Published pages and posts are not listed: keep your model page as a draft.', 'flow-assistant-seo' ); ?></p>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Elementor is not active on this site.', 'flow-assistant-seo' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( \FlowAssistantSEO\Elementor_Builder::is_active() ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Layout without a model page', 'flow-assistant-seo' ); ?></th>
				<td>
					<fieldset>
						<label>
							<input type="radio" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[elementor_layout]" value="full" <?php checked( 'sidebar' !== $flow_assistant_seo_s['elementor_layout'] ); ?> />
							<?php esc_html_e( 'Full width, without sidebar', 'flow-assistant-seo' ); ?>
						</label><br />
						<label>
							<input type="radio" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[elementor_layout]" value="sidebar" <?php checked( 'sidebar', $flow_assistant_seo_s['elementor_layout'] ); ?> />
							<?php esc_html_e( 'Layout of the theme, with its sidebar if it has one', 'flow-assistant-seo' ); ?>
						</label>
					</fieldset>
					<p class="description"><?php esc_html_e( 'Used when the model page is "None". With a model page, the layout of that page is copied instead.', 'flow-assistant-seo' ); ?></p>
				</td>
			</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Theme title', 'flow-assistant-seo' ); ?></th>
				<td>
					<label>
						<input type="hidden" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[hide_theme_title]" value="0" />
						<input type="checkbox" name="<?php echo esc_attr( $flow_assistant_seo_name ); ?>[hide_theme_title]" value="1" <?php checked( ! empty( $flow_assistant_seo_s['hide_theme_title'] ) ); ?> />
						<?php esc_html_e( 'Hide the title printed by the theme on articles created with Elementor', 'flow-assistant-seo' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'These articles already show their title in a Heading widget (H1). Without this option, the title appears twice. Works out of the box with OceanWP, Astra, GeneratePress and Hello Elementor; other themes use a style rule.', 'flow-assistant-seo' ); ?></p>
				</td>
			</tr>
		</table>

		<?php do_action( 'flow_assistant_seo_settings_sections', $flow_assistant_seo_s, $flow_assistant_seo_name ); ?>

		<?php submit_button(); ?>
	</form>
</div>
