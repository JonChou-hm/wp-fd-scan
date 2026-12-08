<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap flow-assistant-seo">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

	<details class="fas-card fas-help" id="fas-help" open>
		<summary><?php esc_html_e( 'Getting started', 'flow-assistant-seo' ); ?></summary>
		<p><?php esc_html_e( 'Follow these steps to create your first article.', 'flow-assistant-seo' ); ?></p>
		<ol>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<li><a href="<?php echo esc_url( \FlowAssistantSEO\Settings::url() ); ?>">
					<?php
					if ( \FlowAssistantSEO\Access::pro() ) {
						esc_html_e( 'Plugin settings (language, tone, Elementor model, internal links)', 'flow-assistant-seo' );
					} else {
						esc_html_e( 'Plugin settings (language, tone, Elementor model)', 'flow-assistant-seo' );
					}
					?>
				</a></li>
			<?php endif; ?>
				<li><?php esc_html_e( 'Choose an AI provider, paste your API key and click "Test connection and save the key".', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'Choose your model by clicking one of the cards.', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'Choose the article type: SEO guide or news analysis.', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'Enter a short main keyword (2 to 4 words) and, if you wish, secondary keywords.', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'Describe the angle of this article, according to the type of article you want to create. For a news analysis, paste the text of the news (about 300 words or more) in the Source field: the AI writes an original analysis from it, in its own words.', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'Choose the category or keep the default choice, the featured image, the language and the length of the text.', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'If Elementor is installed, tick the Elementor box.', 'flow-assistant-seo' ); ?></li>
				<li><?php esc_html_e( 'Click "Generate a draft". The article is saved as a draft: you will find it in your Posts.', 'flow-assistant-seo' ); ?></li>
				<?php if ( \FlowAssistantSEO\Access::pro() ) : ?>
					<li><?php esc_html_e( 'Read it, correct it and complete it if needed. Then open it with "Edit" to check the SEO: the Yoast SEO box below the article shows the SEO score, and the "Internal link suggestions" box lets you add internal links.', 'flow-assistant-seo' ); ?></li>
				<?php else : ?>
					<li><?php esc_html_e( 'Read it, correct it and complete it if needed. Then open it with "Edit": the Flow Assistant SEO box below the article gives the main keyword, the SEO title and the meta description, ready to copy into your SEO plugin.', 'flow-assistant-seo' ); ?></li>
				<?php endif; ?>
				<li><?php esc_html_e( 'When everything is fine, click "Publish".', 'flow-assistant-seo' ); ?></li>
		</ol>
		<?php
		$flow_assistant_seo_drafts = ! \FlowAssistantSEO\Access::pro() ? array() : get_posts(
			array(
				'post_type'   => 'post',
				'post_status' => 'draft',
				'author'      => get_current_user_id(),
				'numberposts' => 1,
				'orderby'     => 'modified',
				'order'       => 'DESC',
				'fields'      => 'ids',
			)
		);
		if ( $flow_assistant_seo_drafts ) :
			?>
			<p><a href="<?php echo esc_url( get_edit_post_link( (int) $flow_assistant_seo_drafts[0], 'raw' ) . '#flow-assistant-seo-links' ); ?>"><?php esc_html_e( 'Open your latest draft at the internal link suggestions', 'flow-assistant-seo' ); ?></a></p>
		<?php endif; ?>
		<?php \FlowAssistantSEO\Settings::support_notice(); ?>
	</details>

	<div class="fas-card" id="fas-connection">
		<h2><?php esc_html_e( 'AI connection', 'flow-assistant-seo' ); ?></h2>

		<div class="notice notice-warning inline">
			<p>
				<strong><?php esc_html_e( 'Your API key stays in this browser.', 'flow-assistant-seo' ); ?></strong>
				<?php esc_html_e( 'It is never sent to this website\'s server or to the plugin author. It is sent only to the AI provider you choose. Use a dedicated key with a spending limit, and only on a computer you trust: a malicious browser extension could read it.', 'flow-assistant-seo' ); ?>
			</p>
		</div>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="fas-provider"><?php esc_html_e( 'AI provider', 'flow-assistant-seo' ); ?></label></th>
				<td>
					<select id="fas-provider">
						<?php foreach ( \FlowAssistantSEO\Generator_Page::providers() as $flow_assistant_seo_provider ) : ?>
							<option value="<?php echo esc_attr( $flow_assistant_seo_provider['id'] ); ?>" <?php disabled( ! $flow_assistant_seo_provider['enabled'] ); ?>><?php echo esc_html( $flow_assistant_seo_provider['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="fas-key"><?php esc_html_e( 'API key', 'flow-assistant-seo' ); ?></label></th>
				<td>
					<input type="password" id="fas-key" class="regular-text" autocomplete="new-password" spellcheck="false" />
					<p class="fas-key-links">
						<?php
						$flow_assistant_seo_key_links = array(
							'anthropic' => array( 'https://platform.claude.com/dashboard', 'Claude' ),
							'openai'    => array( 'https://platform.openai.com/api-keys', 'OpenAI' ),
							'gemini'    => array( 'https://aistudio.google.com/apikey', 'Gemini' ),
						);
						foreach ( $flow_assistant_seo_key_links as $flow_assistant_seo_id => $flow_assistant_seo_link ) :
							?>
							<a class="fas-key-link" data-provider="<?php echo esc_attr( $flow_assistant_seo_id ); ?>" href="<?php echo esc_url( $flow_assistant_seo_link[0] ); ?>" target="_blank" rel="noopener noreferrer">
								<?php
								/* translators: %s: name of the AI provider, for example OpenAI. */
								echo esc_html( sprintf( __( 'Get your %s API key', 'flow-assistant-seo' ), $flow_assistant_seo_link[1] ) );
								?>
								&rarr;</a>
						<?php endforeach; ?>
					</p>
					<p>
						<label>
							<input type="checkbox" id="fas-session-only" />
							<?php esc_html_e( 'Do not remember (keep for this browser session only)', 'flow-assistant-seo' ); ?>
						</label>
					</p>
					<p class="description" id="fas-key-state"></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Model', 'flow-assistant-seo' ); ?></th>
				<td>
					<div class="fas-model-cards" id="fas-model-cards" role="radiogroup" aria-label="<?php esc_attr_e( 'Model', 'flow-assistant-seo' ); ?>"></div>
					<p class="description"><?php esc_html_e( 'Click the model you prefer. After the connection test, the card of the model you chose shows whether your key lists it.', 'flow-assistant-seo' ); ?></p>
						<p class="description"><?php esc_html_e( 'Using the API is billed by the provider, and some models are only open to paid accounts: a free plan usually gives access to the lightest models only. A green connection test only means that the model is listed for your key, not that it is free of charge or not busy.', 'flow-assistant-seo' ); ?></p>
					<p>
						<label for="fas-model"><?php esc_html_e( 'Other model (advanced): type its exact name', 'flow-assistant-seo' ); ?></label><br />
						<input type="text" id="fas-model" class="regular-text" list="fas-models" autocomplete="off" spellcheck="false" />
						<datalist id="fas-models"></datalist>
					</p>
				</td>
			</tr>
		</table>

		<p class="fas-cost" id="fas-cost" aria-live="polite"></p>
		<p>
			<button type="button" class="button button-primary" id="fas-test"><?php esc_html_e( 'Test connection and save the key', 'flow-assistant-seo' ); ?></button>
			<button type="button" class="button button-link-delete" id="fas-clear"><?php esc_html_e( 'Erase key', 'flow-assistant-seo' ); ?></button>
		</p>

		<p id="fas-status" class="fas-status" role="status" aria-live="polite"></p>
	</div>

	<?php $flow_assistant_seo_settings = \FlowAssistantSEO\Settings::get(); ?>
	<div class="fas-card" id="fas-generator">
		<h2><?php esc_html_e( 'Article generator', 'flow-assistant-seo' ); ?></h2>

		<form id="fas-generator-form" novalidate>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="fas-type"><?php esc_html_e( 'Article type', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<select id="fas-type">
							<option value="guide"><?php esc_html_e( 'SEO guide (direct answers and FAQ)', 'flow-assistant-seo' ); ?></option>
							<option value="news"><?php esc_html_e( 'News analysis (lead, sections, tips, conclusion)', 'flow-assistant-seo' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-keyword"><?php esc_html_e( 'Main keyword', 'flow-assistant-seo' ); ?></label></th>
					<td>
							<input type="text" id="fas-keyword" class="regular-text" maxlength="150" required placeholder="<?php esc_attr_e( 'e.g. follow up an unpaid invoice', 'flow-assistant-seo' ); ?>" />
							<p class="description"><?php esc_html_e( 'A short search phrase of 2 to 4 words, not a full sentence or a headline. Example: AI Act transparency.', 'flow-assistant-seo' ); ?></p>
						</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-secondary"><?php esc_html_e( 'Secondary keywords', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<input type="text" id="fas-secondary" class="large-text" maxlength="300" placeholder="<?php esc_attr_e( 'e.g. reminder e-mail, late payment penalties', 'flow-assistant-seo' ); ?>" />
						<p class="description"><?php esc_html_e( 'Optional, separated by commas.', 'flow-assistant-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-angle"><?php esc_html_e( 'Angle of this article', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<textarea id="fas-angle" rows="4" class="large-text" maxlength="1000" placeholder="<?php esc_attr_e( 'e.g. For freelancers who have never chased a client. My experience: a friendly phone call often works better than a formal letter.', 'flow-assistant-seo' ); ?>"></textarea>
						<p class="description"><?php esc_html_e( 'Optional, only for this article: who is it for, what should the reader learn, and your own experience, examples or key points to include. This is what makes the article unique and not generic: the AI builds the article around it. Your tone and instructions for all articles (Flow Assistant SEO > Settings) are applied too. (1000 characters maximum)', 'flow-assistant-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-source"><?php esc_html_e( 'Source', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<textarea id="fas-source" rows="8" class="large-text" maxlength="30000"></textarea>
						<p class="description"><?php esc_html_e( 'Paste the text of the news article (not only the alert title). The AI relies only on this text for facts, figures and names. Required for the "News analysis" type, optional for the "SEO guide" type.', 'flow-assistant-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-category"><?php esc_html_e( 'Category', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<select id="fas-category">
							<option value="0"><?php esc_html_e( 'Let the AI choose (recommended)', 'flow-assistant-seo' ); ?></option>
							<?php
							foreach ( get_categories(
								array(
									'hide_empty' => false,
									'orderby'    => 'name',
								)
							) as $flow_assistant_seo_category ) :
								?>
								<option value="<?php echo esc_attr( (string) $flow_assistant_seo_category->term_id ); ?>"><?php echo esc_html( $flow_assistant_seo_category->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Featured image', 'flow-assistant-seo' ); ?></th>
					<td>
						<input type="hidden" id="fas-image-id" value="0" />
						<div id="fas-image-preview" class="fas-image-preview" hidden>
							<img id="fas-image-thumb" src="" alt="" />
							<span id="fas-image-name"></span>
						</div>
						<p>
							<button type="button" class="button" id="fas-image-pick"><?php esc_html_e( 'Choose or upload an image', 'flow-assistant-seo' ); ?></button>
							<button type="button" class="button button-link-delete" id="fas-image-remove" hidden><?php esc_html_e( 'Remove the image', 'flow-assistant-seo' ); ?></button>
						</p>
						<p class="description"><?php esc_html_e( 'Optional. A landscape image (wider than tall), from your media library or uploaded from your computer.', 'flow-assistant-seo' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-language"><?php esc_html_e( 'Article language', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<select id="fas-language">
							<?php foreach ( \FlowAssistantSEO\Settings::languages() as $flow_assistant_seo_code => $flow_assistant_seo_label ) : ?>
								<option value="<?php echo esc_attr( $flow_assistant_seo_code ); ?>" <?php selected( $flow_assistant_seo_settings['language'], $flow_assistant_seo_code ); ?>><?php echo esc_html( $flow_assistant_seo_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="fas-length"><?php esc_html_e( 'Length', 'flow-assistant-seo' ); ?></label></th>
					<td>
						<select id="fas-length">
							<?php foreach ( \FlowAssistantSEO\Settings::lengths() as $flow_assistant_seo_code => $flow_assistant_seo_label ) : ?>
								<option value="<?php echo esc_attr( $flow_assistant_seo_code ); ?>" <?php selected( $flow_assistant_seo_settings['length'], $flow_assistant_seo_code ); ?>><?php echo esc_html( $flow_assistant_seo_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<?php if ( \FlowAssistantSEO\Elementor_Builder::is_active() ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Elementor', 'flow-assistant-seo' ); ?></th>
						<td>
							<label>
								<input type="checkbox" id="fas-elementor" checked />
								<?php esc_html_e( 'Create the article with Elementor widgets (Heading and Text Editor)', 'flow-assistant-seo' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Each title becomes a Heading widget and the text under it a Text Editor widget. The design of the model page chosen in the settings is reused, if there is one.', 'flow-assistant-seo' ); ?></p>
						</td>
					</tr>
				<?php endif; ?>
			</table>

			<p>
				<button type="submit" class="button button-primary" id="fas-generate"><?php esc_html_e( 'Generate a draft', 'flow-assistant-seo' ); ?></button>
				<button type="button" class="button" id="fas-cancel" hidden><?php esc_html_e( 'Cancel', 'flow-assistant-seo' ); ?></button>
				<button type="button" class="button" id="fas-retry" hidden><?php esc_html_e( 'Try saving again', 'flow-assistant-seo' ); ?></button>
			</p>

			<p id="fas-generate-status" class="fas-status" role="status" aria-live="polite"></p>
		</form>

		<div id="fas-result" class="fas-result" hidden>
			<h3><?php esc_html_e( 'Draft created', 'flow-assistant-seo' ); ?></h3>
			<dl class="fas-summary">
				<dt><?php esc_html_e( 'Title', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-title"></dd>
				<dt><?php esc_html_e( 'Slug', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-slug"></dd>
				<dt><?php esc_html_e( 'SEO title', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-seo-title"></dd>
				<dt><?php esc_html_e( 'Meta description', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-meta"></dd>
				<dt><?php esc_html_e( 'Category', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-category"></dd>
				<dt><?php esc_html_e( 'Featured image', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-image"></dd>
				<dt><?php esc_html_e( 'Language', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-language"></dd>
				<dt><?php esc_html_e( 'SEO plugin', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-seo-plugin"></dd>
				<dt><?php esc_html_e( 'Cost of this article', 'flow-assistant-seo' ); ?></dt>
				<dd id="fas-r-cost"></dd>
			</dl>
			<p>
				<a id="fas-r-elementor" class="button button-primary" href="#" hidden><?php esc_html_e( 'Edit with Elementor', 'flow-assistant-seo' ); ?></a>
				<a id="fas-r-edit" class="button" href="#"><?php esc_html_e( 'Edit the draft', 'flow-assistant-seo' ); ?></a>
				<?php if ( \FlowAssistantSEO\Access::pro() ) : ?>
					<a id="fas-r-links" class="button" href="#"><?php esc_html_e( 'Go to the link suggestions', 'flow-assistant-seo' ); ?></a>
				<?php endif; ?>
				<button type="button" class="button" id="fas-again"><?php esc_html_e( 'Generate another', 'flow-assistant-seo' ); ?></button>
			</p>
		</div>

		<p class="description"><?php esc_html_e( 'AI-generated content must be reviewed and corrected before publication. The article is created as a draft and is never published automatically.', 'flow-assistant-seo' ); ?></p>
	</div>
</div>
