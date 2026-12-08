<?php
/** Market dashboard template; rendered in CBAH_Public_View scope. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
		?>


		<div class="cbah-app-wrapper" data-market-report-id="<?php echo esc_attr( (string) $data['report_id'] ); ?>">
			<aside class="cbah-sidebar">
				<div class="cbah-nav-item active" data-tab="tab-dashboard"><span class="dashicons dashicons-dashboard"></span> <?php esc_html_e( 'Dashboard', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-reports"><span class="dashicons dashicons-media-document"></span> <?php esc_html_e( 'Equity Reports', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-sector-reports"><span class="dashicons dashicons-chart-pie"></span> <?php esc_html_e( 'Sector Reports', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-macro-reports"><span class="dashicons dashicons-chart-area"></span> <?php esc_html_e( 'Macro Reports', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-pricelists"><span class="dashicons dashicons-money-alt"></span> <?php esc_html_e( 'Price Lists', 'spindle-market-research' ); ?></div>
				<?php if ( $cbah_tv_enabled ) : ?>
				<div class="cbah-nav-item" data-tab="tab-market"><span class="dashicons dashicons-chart-line"></span> <?php esc_html_e( 'Market Data Search', 'spindle-market-research' ); ?></div>
				<?php endif; ?>
				<div class="cbah-nav-item" data-tab="tab-summaries"><span class="dashicons dashicons-list-view"></span> <?php esc_html_e( 'Market Summaries', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-fixed-income"><span class="dashicons dashicons-chart-bar"></span> <?php esc_html_e( 'Fixed Income', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-corporate"><span class="dashicons dashicons-portfolio"></span> <?php esc_html_e( 'Corporate Results', 'spindle-market-research' ); ?></div>
				<div class="cbah-nav-item" data-tab="tab-dividend"><span class="dashicons dashicons-update-alt"></span> <?php esc_html_e( 'Dividend Tracker', 'spindle-market-research' ); ?></div>
			</aside>

			<main class="cbah-main-content">
				
				<div class="cbah-tab-pane active" id="tab-dashboard">
					
					<div class="cbah-inline-08b70455">
						<span class="dashicons dashicons-calendar-alt cbah-inline-405a231b"></span>
						<?php esc_html_e( 'Market Data as of:', 'spindle-market-research' ); ?> <strong class="cbah-inline-e4ea4584"><?php echo esc_html( $data['report_date'] ); ?></strong>
					</div>

					<!-- ROW 1: Market Core -->
					<div class="cbah-grid-3">
						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'NGX ALL SHARE INDEX', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body">
								<div class="cbah-chart-filters" id="cbah-history-pills">
									<span data-period="1d">1D</span><span class="active" data-period="5d">5D</span><span data-period="1m">1M</span><span data-period="ytd"><?php esc_html_e( 'YTD', 'spindle-market-research' ); ?></span>
								</div>
								<div class="cbah-inline-6584bac0"><canvas id="cbahMarketChart"></canvas></div>
							</div>
						</div>

						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'TOP GAINERS', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad">
								<table class="cbah-data-table cbah-market-movers-table cbah-table-hover">
									<thead><tr>
										<th><?php esc_html_e( 'Symbol', 'spindle-market-research' ); ?></th>
										<th class="cbah-table-price"><?php esc_html_e( 'Price (₦)', 'spindle-market-research' ); ?></th>
										<th class="cbah-table-value"><?php esc_html_e( 'Change(%)', 'spindle-market-research' ); ?></th>
									</tr></thead>
									<tbody id="cbah_table_gainers">
										<?php if ( $data['gainers'] ) : foreach ( $data['gainers'] as $cbah_gainer ) : 
											$cbah_pct = CBAH_Market_Analytics::unsigned_percentage( $cbah_gainer['percentage'] );
											$cbah_pct = '' !== $cbah_pct ? $cbah_pct : '0';
										?>
											<tr>
												<td><strong><?php echo esc_html( $cbah_gainer['ticker'] ); ?></strong></td>
												<td class="cbah-table-price-value"><?php echo '' !== trim( $cbah_gainer['price'] ) ? esc_html( $cbah_gainer['price'] ) : '-'; ?></td>
												<td class="cbah-table-value cbah-txt-green">+<?php echo esc_html( $cbah_pct ); ?>%</td>
											</tr>
										<?php endforeach; else: echo '<tr><td colspan="3" class="cbah-empty">' . esc_html__( 'No Data', 'spindle-market-research' ) . '</td></tr>'; endif; ?>
									</tbody>
								</table>
							</div>
						</div>

						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'TOP LOSERS', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad">
								<table class="cbah-data-table cbah-market-movers-table cbah-table-hover">
									<thead><tr>
										<th><?php esc_html_e( 'Symbol', 'spindle-market-research' ); ?></th>
										<th class="cbah-table-price"><?php esc_html_e( 'Price (₦)', 'spindle-market-research' ); ?></th>
										<th class="cbah-table-value"><?php esc_html_e( 'Change(%)', 'spindle-market-research' ); ?></th>
									</tr></thead>
									<tbody id="cbah_table_losers">
										<?php if ( $data['losers'] ) : foreach ( $data['losers'] as $cbah_loser ) : 
											$cbah_pct = CBAH_Market_Analytics::unsigned_percentage( $cbah_loser['percentage'] );
											$cbah_pct = '' !== $cbah_pct ? $cbah_pct : '0';
										?>
											<tr>
												<td><strong><?php echo esc_html( $cbah_loser['ticker'] ); ?></strong></td>
												<td class="cbah-table-price-value"><?php echo '' !== trim( $cbah_loser['price'] ) ? esc_html( $cbah_loser['price'] ) : '-'; ?></td>
												<td class="cbah-table-value cbah-txt-red">-<?php echo esc_html( $cbah_pct ); ?>%</td>
											</tr>
										<?php endforeach; else: echo '<tr><td colspan="3" class="cbah-empty">' . esc_html__( 'No Data', 'spindle-market-research' ) . '</td></tr>'; endif; ?>
									</tbody>
								</table>
							</div>
						</div>
					</div>

					<!-- ROW 2: Sectors & Turnover -->
					<div class="cbah-grid-3">
						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'SECTOR PERFORMANCE', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body"><div class="cbah-inline-298bc5cf"><canvas id="cbahSectorChart"></canvas></div></div>
						</div>

						<div class="cbah-card">
							<div class="cbah-card-header cbah-inline-41f999b3">
								<span class="cbah-fixed-income-label"><?php esc_html_e( 'FIXED INCOME', 'spindle-market-research' ); ?></span>
								<select id="cbah-fixed-filter" class="cbah-dropdown-minimal">
									<option value="all"><?php esc_html_e( 'Instruments', 'spindle-market-research' ); ?></option><option value="Bonds"><?php esc_html_e( 'Bonds', 'spindle-market-research' ); ?></option><option value="Bills"><?php esc_html_e( 'Bills', 'spindle-market-research' ); ?></option>
								</select>
							</div>
							<div class="cbah-card-body cbah-no-pad cbah-scroll-y">
								<table class="cbah-data-table cbah-table-hover">
									<thead><tr><th><?php esc_html_e( 'Tenor', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Action', 'spindle-market-research' ); ?></th></tr></thead>
									<tbody id="cbah_table_fixed">
										<?php if ( $data['fixed'] ) : foreach ( $data['fixed'] as $cbah_instrument ) : ?>
											<tr data-type="<?php echo esc_attr( $cbah_instrument['fi_type'] ); ?>">
												<td><?php echo esc_html( $cbah_instrument['tenor'] ); ?></td>
												<td class="cbah-inline-a527bac1"><a href="<?php echo esc_url( $cbah_instrument['action_link'] ); ?>" target="_blank" rel="noopener noreferrer" class="cbah-btn-view"><?php esc_html_e( 'View', 'spindle-market-research' ); ?></a></td>
											</tr>
										<?php endforeach; else: echo '<tr><td colspan="2" class="cbah-empty">' . esc_html__( 'No Data', 'spindle-market-research' ) . '</td></tr>'; endif; ?>
									</tbody>
								</table>
							</div>
						</div>

						<!-- MARKET TURNOVER & SIZE CARD -->
						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'MARKET TURNOVER & SIZE', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad">
								<table class="cbah-data-table cbah-inline-76084ee4">
									<tbody>
										<?php if ( '' !== trim( (string) $data['m_cap'] ) ) : ?>
											<tr>
												<td class="cbah-inline-5aa5719b"><?php esc_html_e( 'Market Capitalization', 'spindle-market-research' ); ?></td>
												<td class="cbah-inline-d722b363">
													<strong class="cbah-inline-720d28d2">
														<?php
														$cbah_raw_mcap = trim( (string) $data['m_cap'] );
														if ( is_numeric( str_replace( ',', '', $cbah_raw_mcap ) ) ) {
															echo esc_html( '₦' . $cbah_analytics->format_market_number( $cbah_raw_mcap ) );
														} else {
															echo esc_html( ( false === stripos( $cbah_raw_mcap, '₦' ) && false === stripos( $cbah_raw_mcap, '$' ) ) ? '₦' . $cbah_raw_mcap : $cbah_raw_mcap );
														}
														?>
													</strong>
												</td>
											</tr>
										<?php endif; ?>
										<tr>
											<td class="cbah-inline-5aa5719b"><?php esc_html_e( 'Turnover Volume', 'spindle-market-research' ); ?></td>
											<td class="cbah-inline-d722b363">
												<strong class="cbah-inline-720d28d2"><?php echo esc_html( $cbah_analytics->format_market_number( $data['vol'] ) ); ?></strong>
											</td>
										</tr>
										<tr>
											<td class="cbah-inline-0da16adb"><?php esc_html_e( 'Turnover Value', 'spindle-market-research' ); ?></td>
											<td class="cbah-inline-24233262">
												<strong class="cbah-inline-720d28d2">₦<?php echo esc_html( $cbah_analytics->format_market_number( $data['val'] ) ); ?></strong>
											</td>
										</tr>
									</tbody>
									<!--<div class="cbah-inline-62de3eb9"><canvas id="cbahTurnoverChart"></canvas></div>-->
								</table>
							</div>
						</div>
					</div>
					
					<!-- ROW 3: Economy & Actions -->
					<div class="cbah-grid-3">
						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'MACROECONOMIC INDICATORS', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad">
								<table class="cbah-data-table cbah-table-hover">
									<tbody>
										<tr><td><?php esc_html_e( 'Headline Inflation', 'spindle-market-research' ); ?></td><td class="cbah-inline-a527bac1"><strong><?php echo esc_html( $data['inf'] ); ?>%</strong></td></tr>
										<tr><td><?php esc_html_e( 'Interest Rate (MPR)', 'spindle-market-research' ); ?></td><td class="cbah-inline-a527bac1"><strong><?php echo esc_html( $data['int_r'] ); ?>%</strong></td></tr>
										<tr><td><?php esc_html_e( 'Brent Crude Oil', 'spindle-market-research' ); ?></td><td class="cbah-inline-a527bac1"><strong>$<?php echo esc_html( $data['crude'] ); ?>/bbl</strong></td></tr>
									</tbody>
								</table>
							</div>
						</div>

						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'FOREIGN EXCHANGE RATES', 'spindle-market-research' ); ?><?php if ( ! empty( $data['macro_fx_is_previous'] ) && ! empty( $data['macro_fx_source_date'] ) ) : ?> <span class="cbah-fx-asof">(<?php echo esc_html__( 'As of', 'spindle-market-research' ) . ' ' . esc_html( $data['macro_fx_source_date'] ); ?>)</span><?php endif; ?></div>
							<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-e36a561e">
								<table class="cbah-data-table cbah-table-hover">
									<thead><tr><th><?php esc_html_e( 'Currency Pair', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Rate (₦)', 'spindle-market-research' ); ?></th></tr></thead>
									<tbody>
										<?php if ( $data['macro_fx'] ) : foreach ( $data['macro_fx'] as $cbah_fx_row ) : ?>
											<tr>
												<td><strong><?php echo esc_html( $cbah_fx_row['pair'] ); ?></strong></td>
												<td class="cbah-inline-a527bac1">₦<?php echo esc_html( $cbah_fx_row['rate'] ); ?></td>
											</tr>
										<?php endforeach; else: echo '<tr><td colspan="2" class="cbah-empty">' . esc_html__( 'No FX Data', 'spindle-market-research' ) . '</td></tr>'; endif; ?>
									</tbody>
								</table>
							</div>
						</div>

						<div class="cbah-card">
							<div class="cbah-card-header"><?php esc_html_e( 'RECENT DIVIDENDS', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-e36a561e">
								<table class="cbah-data-table cbah-table-hover">
									<thead><tr><th><?php esc_html_e( 'Symbol', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Amount (₦)', 'spindle-market-research' ); ?></th></tr></thead>
									<tbody>
									<?php
									if ( ! empty( $data['dividends'] ) ) {
										foreach ( $data['dividends'] as $cbah_dividend ) {
											echo '<tr><td><strong>' . esc_html( $cbah_dividend['ticker'] ) . '</strong></td><td class="cbah-txt-green cbah-inline-a527bac1">' . esc_html( $cbah_dividend['amount'] ) . '</td></tr>';
										}
									} else { echo '<tr><td colspan="2" class="cbah-empty">' . esc_html__( 'No recent dividends.', 'spindle-market-research' ) . '</td></tr>'; }
									?>
									</tbody>
								</table>
							</div>
						</div>
					</div>
				</div>
				
				<!-- EQUITY REPORTS -->
				<div class="cbah-tab-pane" id="tab-reports">
					<div class="cbah-reports-layout">
						
						<!-- LEFT DIRECTORY LIST -->
						<div class="cbah-reports-list">
							<div class="cbah-card-header"><?php esc_html_e( 'REPORTS DIRECTORY', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-e37482cd">
								<table class="cbah-data-table cbah-interactive-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Report Title', 'spindle-market-research' ); ?></th>
											<th><?php esc_html_e( 'Date', 'spindle-market-research' ); ?></th>
										</tr>
									</thead>
									<tbody>
									<?php
									$cbah_list_reports = $cbah_list_pages['reports'];
									echo wp_kses( $cbah_list_reports['html'], CBAH_List_Renderer::allowed_html() );
									?>
									</tbody>
								</table>
								<?php echo wp_kses( $cbah_list_pagers['reports'], CBAH_List_Renderer::allowed_html() ); ?>
							</div>
						</div>
						
						<!-- RIGHT PREVIEW PANE WITH DUAL BUTTONS -->
						<div class="cbah-reports-preview cbah-inline-26d95a02">
							<h2 class="cbah-inline-09ce3e2d" id="rep-preview-title"><?php esc_html_e( 'Select a report', 'spindle-market-research' ); ?></h2>
							
							<!-- DUAL VIEW / DOWNLOAD BUTTONS -->
							<div class="cbah-inline-7e3efbe6" id="rep-preview-actions">
								<a href="#" id="rep-preview-view-btn" target="_blank" rel="noopener noreferrer" class="cbah-btn-view cbah-inline-48abaa1b">
									<span class="dashicons dashicons-visibility cbah-inline-b8d09f84"></span> <?php esc_html_e( 'View Report', 'spindle-market-research' ); ?>
								</a>
								<a href="#" id="rep-preview-dl-btn" target="_blank" rel="noopener noreferrer" class="cbah-btn-large cbah-btn-download cbah-inline-03513952" download>
									<span class="dashicons dashicons-download cbah-inline-b8d09f84"></span> <?php esc_html_e( 'Download Report', 'spindle-market-research' ); ?>
								</a>
							</div>

							<p id="rep-preview-desc" class="cbah-preview-text cbah-inline-5a135f0c">...</p>
						</div>

					</div>
				</div>
				
				
				<!-- SECTOR REPORTS -->
				<div class="cbah-tab-pane" id="tab-sector-reports">
					<div class="cbah-reports-layout">
						
						<!-- LEFT DIRECTORY LIST -->
						<div class="cbah-reports-list">
							<div class="cbah-card-header"><?php esc_html_e( 'SECTOR REPORTS DIRECTORY', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-e37482cd">
								<table class="cbah-data-table cbah-interactive-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Report Title', 'spindle-market-research' ); ?></th>
											<th><?php esc_html_e( 'Date', 'spindle-market-research' ); ?></th>
										</tr>
									</thead>
									<tbody id="sector-reports-list">
									<?php
									$cbah_list_sector = $cbah_list_pages['sector'];
									echo wp_kses( $cbah_list_sector['html'], CBAH_List_Renderer::allowed_html() );
									?>
									</tbody>
								</table>
								<?php echo wp_kses( $cbah_list_pagers['sector'], CBAH_List_Renderer::allowed_html() ); ?>
							</div>
						</div>
						
						<!-- RIGHT PANE: Sector Tabbed Preview -->
						<div class="cbah-reports-preview cbah-inline-26d95a02">
							<h2 class="cbah-inline-09ce3e2d" id="sec-preview-title"><?php esc_html_e( 'Select a Report', 'spindle-market-research' ); ?></h2>
							
							<!-- MAIN SECTOR PDF BUTTONS -->
							<div class="cbah-inline-000fa159" id="sec-preview-actions">
								<a href="#" id="sec-preview-view-btn" target="_blank" rel="noopener noreferrer" class="cbah-btn-view cbah-inline-c19589a6">
									<span class="dashicons dashicons-visibility cbah-inline-f0e997ab"></span> <?php esc_html_e( 'View Report', 'spindle-market-research' ); ?>
								</a>
								<a href="#" id="sec-preview-main-btn" target="_blank" rel="noopener noreferrer" class="cbah-btn-large cbah-btn-download cbah-inline-a8b353d2" download>
									<span class="dashicons dashicons-download cbah-inline-f0e997ab"></span> <?php esc_html_e( 'Download Report', 'spindle-market-research' ); ?>
								</a>
							</div>
							
							<!-- GLOBAL SECTOR BRIEF (Post Content) -->
							<div id="sec-preview-content" class="cbah-preview-text cbah-inline-2df3697a"></div>
							
							<!-- SECTOR TOGGLE TABS BAR -->
							<div id="sec-tabs-bar" class="cbah-macro-tabs cbah-inline-3468836b">
								<!-- Dynamically injected sector tabs go here -->
							</div>

							<!-- SECTOR TOGGLE PANES CONTAINER -->
							<div id="sec-panes-container">
								<!-- Dynamically injected sector panes go here -->
							</div>
						</div>

					</div>
				</div>
				

				<!-- MACRO REPORTS -->
				<div class="cbah-tab-pane" id="tab-macro-reports">
					<div class="cbah-reports-layout">
						
						<!-- LEFT DIRECTORY LIST -->
						<div class="cbah-reports-list">
							<div class="cbah-card-header"><?php esc_html_e( 'MACRO REPORTS DIRECTORY', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-e37482cd">
								<table class="cbah-data-table cbah-interactive-table">
									<thead>
										<tr>
											<th><?php esc_html_e( 'Report Title', 'spindle-market-research' ); ?></th>
											<th><?php esc_html_e( 'Date', 'spindle-market-research' ); ?></th>
										</tr>
									</thead>
									<tbody id="macro-reports-list">
									<?php
									$cbah_list_macro = $cbah_list_pages['macro'];
									echo wp_kses( $cbah_list_macro['html'], CBAH_List_Renderer::allowed_html() );
									?>
									</tbody>
								</table>
								<?php echo wp_kses( $cbah_list_pagers['macro'], CBAH_List_Renderer::allowed_html() ); ?>
							</div>
						</div>
						
						<!-- RIGHT PREVIEW PANE WITH DUAL BUTTONS -->
						<div class="cbah-reports-preview cbah-inline-26d95a02">
							<h2 class="cbah-inline-09ce3e2d" id="mac-preview-title"><?php esc_html_e( 'Select a report', 'spindle-market-research' ); ?></h2>
							
							<!-- DUAL VIEW / DOWNLOAD BUTTONS -->
							<div class="cbah-inline-7e3efbe6" id="mac-preview-actions">
								<a href="#" id="mac-preview-view-btn" target="_blank" rel="noopener noreferrer" class="cbah-btn-view cbah-inline-48abaa1b">
									<span class="dashicons dashicons-visibility cbah-inline-b8d09f84"></span> <?php esc_html_e( 'View Report', 'spindle-market-research' ); ?>
								</a>
								<a href="#" id="mac-preview-dl-btn" target="_blank" rel="noopener noreferrer" class="cbah-btn-large cbah-btn-download cbah-inline-03513952" download>
									<span class="dashicons dashicons-download cbah-inline-b8d09f84"></span> <?php esc_html_e( 'Download Report', 'spindle-market-research' ); ?>
								</a>
							</div>

							<div id="mac-preview-content" class="cbah-preview-text cbah-inline-646bda85"></div>
							
							<!-- MINI TABS UI -->
							<div class="cbah-macro-tabs">
								<span class="cbah-mac-tab active" data-target="mac-tab-indicators" role="tab" aria-selected="true"><?php esc_html_e( 'Key Indicators', 'spindle-market-research' ); ?></span>
								<span class="cbah-mac-tab" data-target="mac-tab-gov" role="tab" aria-selected="false"><?php esc_html_e( 'Government Policies', 'spindle-market-research' ); ?></span>
							</div>

							<div id="mac-tab-indicators" class="cbah-mac-pane active">
								<table class="cbah-data-table cbah-table-hover cbah-inline-1da9facb">
									<tr><td><?php esc_html_e( 'Headline Inflation', 'spindle-market-research' ); ?></td><td class="cbah-inline-a527bac1"><strong id="mac-val-inf"></strong>%</td></tr>
									<tr><td><?php esc_html_e( 'Interest Rate (MPR)', 'spindle-market-research' ); ?></td><td class="cbah-inline-a527bac1"><strong id="mac-val-int"></strong>%</td></tr>
									<tr><td><?php esc_html_e( 'Brent Crude Oil', 'spindle-market-research' ); ?></td><td class="cbah-inline-a527bac1">$<strong id="mac-val-crude"></strong>/bbl</td></tr>
								</table>
							</div>

							<div id="mac-tab-gov" class="cbah-mac-pane">
								<div id="mac-val-gov"></div>
							</div>
							
						</div>

					</div>
				</div>
				
				<!-- PRICE LISTS -->
				<div class="cbah-tab-pane" id="tab-pricelists">
					<div class="cbah-card">
						<div class="cbah-card-header"><?php esc_html_e( 'DAILY PRICE LISTS', 'spindle-market-research' ); ?></div>
						<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-eb6e6d6f">
							<table class="cbah-data-table cbah-table-hover">
								<thead><tr><th><?php esc_html_e( 'Date', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Action', 'spindle-market-research' ); ?></th></tr></thead>
								<tbody>
									<?php 
									$cbah_list_pricelists = $cbah_list_pages['pricelists'];
									echo wp_kses( $cbah_list_pricelists['html'], CBAH_List_Renderer::allowed_html() );
									?>
								</tbody>
							</table>
							<?php echo wp_kses( $cbah_list_pagers['pricelists'], CBAH_List_Renderer::allowed_html() ); ?>
						</div>
					</div>
				</div>

				<!-- MARKET DATA Search UI -->
				<?php if ( $cbah_tv_enabled ) : ?>
				<div class="cbah-tab-pane" id="tab-market">
					<div class="cbah-card cbah-inline-7dde5e56">
						<div class="cbah-card-header cbah-inline-87bd79fd">
							<span><?php esc_html_e( 'MARKET DATA SEARCH:', 'spindle-market-research' ); ?> <span class="cbah-inline-de647afc"><?php esc_html_e( 'Search for your prefered stock using the stock name', 'spindle-market-research' ); ?></span></span>
							<div class="cbah-search-wrapper cbah-inline-3d444a0c">
								<span class="dashicons dashicons-search cbah-inline-968a61e7"></span>
								<input type="text" id="cbah-stock-search" placeholder="<?php echo esc_attr__( 'Type symbol e.g., MTNN...', 'spindle-market-research' ); ?>" class="cbah-search-input" value="MTNN">
								<button type="button" id="cbah-search-btn" class="cbah-btn-view cbah-inline-2e78f9fb"><?php esc_html_e( 'Search', 'spindle-market-research' ); ?></button>
							</div>
						</div>

						<div class="cbah-inline-7b20d4bc">
							<span><strong><?php esc_html_e( 'Quick Look:', 'spindle-market-research' ); ?></strong> <?php esc_html_e( 'Select a popular NGX symbol to generate instant charts:', 'spindle-market-research' ); ?></span>
							<div class="cbah-ticker-pills cbah-inline-c5f72a8b">
								<button type="button" class="cbah-pill-btn" data-ticker="MTNN">MTNN</button>
								<button type="button" class="cbah-pill-btn" data-ticker="DANGCEM">DANGCEM</button>
								<button type="button" class="cbah-pill-btn" data-ticker="GTCO">GTCO</button>
								<button type="button" class="cbah-pill-btn" data-ticker="ZENITHBANK">ZENITHBANK</button>
								<button type="button" class="cbah-pill-btn" data-ticker="AIRTELAFRI">AIRTELAFRI</button>
							</div>
						</div>
					</div>
					
					<div class="cbah-reports-layout">
						<div class="cbah-card cbah-inline-7623f055">
							<div class="cbah-card-header"><?php esc_html_e( 'MARKET HIGHLIGHT', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body" id="market-data-highlight">
								<h3>MTNN</h3>
								<p class="cbah-inline-8749e525"><?php esc_html_e( 'Selected stock indicator. Interactive price history loaded on right.', 'spindle-market-research' ); ?></p>
							</div>
						</div>
						<div class="cbah-card cbah-inline-331e9253">
							<div class="cbah-card-header"><?php esc_html_e( 'PRICE MOVEMENT CHART', 'spindle-market-research' ); ?></div>
							<div class="cbah-card-body" id="market-data-chart">
								<div class="cbah-inline-12a9ecb7" id="tv_chart_container"></div>
							</div>
						</div>
					</div>
				</div>
				<?php endif; ?>
		
				<!--DAILY MARKET SUMMARIES -->
				<div class="cbah-tab-pane" id="tab-summaries">
					<div class="cbah-card">
						<div class="cbah-card-header"><?php esc_html_e( 'DAILY MARKET SUMMARIES', 'spindle-market-research' ); ?></div>
						<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-eb6e6d6f">
							<table class="cbah-data-table cbah-table-hover">
								<thead><tr><th><?php esc_html_e( 'Date', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Action', 'spindle-market-research' ); ?></th></tr></thead>
								<tbody>
									<?php 
									$cbah_list_summaries = $cbah_list_pages['summaries'];
									echo wp_kses( $cbah_list_summaries['html'], CBAH_List_Renderer::allowed_html() );
									?>
								</tbody>
							</table>
							<?php echo wp_kses( $cbah_list_pagers['summaries'], CBAH_List_Renderer::allowed_html() ); ?>
						</div>
					</div>
				</div>

				<!-- FIXED INCOME (all instruments) -->
				<div class="cbah-tab-pane" id="tab-fixed-income">
					<div class="cbah-card">
						<div class="cbah-card-header cbah-inline-41f999b3">
							<span><?php esc_html_e( 'FIXED INCOME', 'spindle-market-research' ); ?></span>
							<select id="cbah-fixed-tab-filter" class="cbah-dropdown-minimal">
								<option value="all"><?php esc_html_e( 'All Instruments', 'spindle-market-research' ); ?></option><option value="Bonds"><?php esc_html_e( 'Bonds', 'spindle-market-research' ); ?></option><option value="Bills"><?php esc_html_e( 'Bills', 'spindle-market-research' ); ?></option>
							</select>
						</div>
						<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-eb6e6d6f">
							<table class="cbah-data-table cbah-table-hover">
								<thead><tr><th><?php esc_html_e( 'Type', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Instrument Name', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Published', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Action', 'spindle-market-research' ); ?></th></tr></thead>
								<tbody id="cbah_table_fixed_full">
								<?php
									$cbah_list_fixed = $cbah_list_pages['fixed'];
									echo wp_kses( $cbah_list_fixed['html'], CBAH_List_Renderer::allowed_html() );
								?>
								</tbody>
							</table>
							<?php echo wp_kses( $cbah_list_pagers['fixed'], CBAH_List_Renderer::allowed_html() ); ?>
						</div>
					</div>
				</div>

				<!--CORPORATE RESULTS -->
				<div class="cbah-tab-pane" id="tab-corporate">
					<div class="cbah-card">
						<div class="cbah-card-header"><?php esc_html_e( 'CORPORATE RESULTS', 'spindle-market-research' ); ?></div>
						<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-eb6e6d6f">
							<table class="cbah-data-table cbah-table-hover">
								<thead><tr><th><?php esc_html_e( 'Company Ticker', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Period', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Published', 'spindle-market-research' ); ?></th><th class="cbah-inline-a527bac1"><?php esc_html_e( 'Document', 'spindle-market-research' ); ?></th></tr></thead>
								<tbody>
								<?php
									$cbah_list_corporate = $cbah_list_pages['corporate'];
									echo wp_kses( $cbah_list_corporate['html'], CBAH_List_Renderer::allowed_html() );
								?>
								</tbody>
							</table>
							<?php echo wp_kses( $cbah_list_pagers['corporate'], CBAH_List_Renderer::allowed_html() ); ?>
						</div>
					</div>
				</div>

				<!-- DIVIDEND TRACKER -->
				<div class="cbah-tab-pane" id="tab-dividend">
					<div class="cbah-card">
						<div class="cbah-card-header"><?php esc_html_e( 'DIVIDEND TRACKER', 'spindle-market-research' ); ?></div>
						<div class="cbah-card-body cbah-no-pad cbah-scroll-y cbah-inline-eb6e6d6f">
							<table class="cbah-data-table cbah-table-hover">
								<thead><tr><th><?php esc_html_e( 'Company Ticker', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Dividend Amount', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Closure Date', 'spindle-market-research' ); ?></th><th><?php esc_html_e( 'Payment Date', 'spindle-market-research' ); ?></th></tr></thead>
								<tbody>
								<?php
									$cbah_list_dividend = $cbah_list_pages['dividend'];
									echo wp_kses( $cbah_list_dividend['html'], CBAH_List_Renderer::allowed_html() );
								?>
								</tbody>
							</table>
							<?php echo wp_kses( $cbah_list_pagers['dividend'], CBAH_List_Renderer::allowed_html() ); ?>
						</div>
					</div>
				</div>

			</main>
		</div>

		

