<?php
/**
 * Calculator definitions and front-end rendering.
 *
 * Renders the six Vickery Finance calculators as plain HTML forms. All
 * math runs client-side in assets/js/vickfica-calculators.js, which is a port
 * of the same verified calculator code used on vickeryfinance.com and
 * in the Google Sheets add-on, so every channel returns identical
 * numbers for identical inputs.
 *
 * @package VickeryFinanceCalculators
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calculator registry + renderer.
 */
class VICKFICA_Calculators {

	/**
	 * Rendered-instance counter, used to keep element IDs unique when a
	 * page contains more than one copy of a calculator.
	 *
	 * @var int
	 */
	private static $instance = 0;

	/**
	 * Definitions for the six calculators.
	 *
	 * Field names match the input keys of the canonical calculator code
	 * (computeRental / computeFreelance / computeBreakeven /
	 * computeMortgage / computeProfit / computeSavings). Defaults match
	 * vickeryfinance.com.
	 *
	 * @return array slug => definition.
	 */
	public static function definitions() {
		return array(
			'rental'    => array(
				'title'   => __( 'Rental Property ROI Calculator', 'vickery-finance-calculators' ),
				'badge'   => __( 'For landlords', 'vickery-finance-calculators' ),
				'blurb'   => __( 'See monthly cash flow, cap rate, and cash-on-cash return before you buy — including vacancy, taxes, insurance, and the mortgage.', 'vickery-finance-calculators' ),
				'fields'  => array(
					array( 'name' => 'price', 'label' => __( 'Purchase price ($)', 'vickery-finance-calculators' ), 'default' => '325000' ),
					array( 'name' => 'downPct', 'label' => __( 'Down payment %', 'vickery-finance-calculators' ), 'default' => '20' ),
					array( 'name' => 'rate', 'label' => __( 'Mortgage rate %', 'vickery-finance-calculators' ), 'default' => '7.0', 'step' => '0.01' ),
					array( 'name' => 'term', 'label' => __( 'Loan term (years)', 'vickery-finance-calculators' ), 'default' => '30' ),
					array( 'name' => 'closingCosts', 'label' => __( 'Closing + rehab costs ($)', 'vickery-finance-calculators' ), 'default' => '8000' ),
					array( 'name' => 'rent', 'label' => __( 'Monthly rent ($)', 'vickery-finance-calculators' ), 'default' => '2100' ),
					array( 'name' => 'taxYear', 'label' => __( 'Property tax / year ($)', 'vickery-finance-calculators' ), 'default' => '3600' ),
					array( 'name' => 'insuranceYear', 'label' => __( 'Insurance / year ($)', 'vickery-finance-calculators' ), 'default' => '1500' ),
					array( 'name' => 'hoaMonthly', 'label' => __( 'HOA / month ($)', 'vickery-finance-calculators' ), 'default' => '0' ),
					array( 'name' => 'vacancyPct', 'label' => __( 'Vacancy %', 'vickery-finance-calculators' ), 'default' => '5' ),
					array( 'name' => 'maintenancePct', 'label' => __( 'Maintenance % of rent', 'vickery-finance-calculators' ), 'default' => '5' ),
					array( 'name' => 'managementPct', 'label' => __( 'Management % of rent', 'vickery-finance-calculators' ), 'default' => '0' ),
				),
				'details' => __( 'Cash-on-cash = annual cash flow ÷ total cash invested (down payment + closing/rehab). Cap rate = annual net operating income (rent minus operating costs, before the mortgage) ÷ purchase price. As a rule of thumb, many investors look for 8%+ cash-on-cash and a cap rate near or above the mortgage rate — but local appreciation and tax benefits matter too.', 'vickery-finance-calculators' ),
			),
			'freelance' => array(
				'title'   => __( 'Freelance Tax Estimator', 'vickery-finance-calculators' ),
				'badge'   => __( 'For freelancers', 'vickery-finance-calculators' ),
				'blurb'   => __( 'Estimate self-employment tax, federal income tax, and your quarterly payment — so April never surprises you.', 'vickery-finance-calculators' ),
				'fields'  => array(
					array( 'name' => 'gross', 'label' => __( 'Gross freelance / 1099 income ($)', 'vickery-finance-calculators' ), 'default' => '85000' ),
					array( 'name' => 'expenses', 'label' => __( 'Business expenses ($)', 'vickery-finance-calculators' ), 'default' => '12000' ),
					array(
						'name'    => 'filingStatus',
						'label'   => __( 'Filing status', 'vickery-finance-calculators' ),
						'type'    => 'select',
						'default' => 'single',
						'options' => array(
							'single'  => __( 'Single', 'vickery-finance-calculators' ),
							'married' => __( 'Married filing jointly', 'vickery-finance-calculators' ),
							'head'    => __( 'Head of household', 'vickery-finance-calculators' ),
						),
					),
					array( 'name' => 'w2Income', 'label' => __( 'Other W-2 income ($)', 'vickery-finance-calculators' ), 'default' => '0' ),
					array( 'name' => 'stateRatePct', 'label' => __( 'State tax rate % (0 if none)', 'vickery-finance-calculators' ), 'default' => '4.5', 'step' => '0.1' ),
					array( 'name' => 'deductions', 'label' => __( 'Retirement / other deductions ($)', 'vickery-finance-calculators' ), 'default' => '0' ),
				),
				'note'    => __( 'Uses 2025 federal brackets and standard deductions (Single $15,750 · Married filing jointly $31,500 · Head of household $23,625). Estimate only — not tax advice.', 'vickery-finance-calculators' ),
				'details' => __( 'Self-employment tax is 15.3% on 92.35% of net profit, and half of it is deductible. Federal tax uses the standard deduction plus that half-SE-tax deduction, then the 2025 brackets. Your "set aside" percentage is total tax ÷ gross income — transfer that share of every payment into a separate tax account.', 'vickery-finance-calculators' ),
			),
			'breakeven' => array(
				'title'   => __( 'Break-Even Calculator', 'vickery-finance-calculators' ),
				'badge'   => __( 'For sellers & shops', 'vickery-finance-calculators' ),
				'blurb'   => __( 'Find exactly how many units — or how much revenue — you need each month just to cover your costs.', 'vickery-finance-calculators' ),
				'fields'  => array(
					array( 'name' => 'fixedCosts', 'label' => __( 'Fixed costs per month ($) — rent, software, insurance, salaries', 'vickery-finance-calculators' ), 'default' => '4200' ),
					array( 'name' => 'price', 'label' => __( 'Price per unit / job ($)', 'vickery-finance-calculators' ), 'default' => '49' ),
					array( 'name' => 'variableCost', 'label' => __( 'Variable cost per unit ($)', 'vickery-finance-calculators' ), 'default' => '18' ),
					array( 'name' => 'expectedUnits', 'label' => __( 'Units you expect to sell per month', 'vickery-finance-calculators' ), 'default' => '220' ),
					array( 'name' => 'targetProfit', 'label' => __( 'Target profit per month ($)', 'vickery-finance-calculators' ), 'default' => '2000' ),
					array( 'name' => 'feePct', 'label' => __( 'Fees % of price — e.g. Etsy / card fees', 'vickery-finance-calculators' ), 'default' => '9.5', 'step' => '0.1' ),
				),
				'details' => __( 'Contribution per unit = price − variable cost − fees. Break-even units = fixed costs ÷ contribution per unit. If contribution is zero or negative, no number of sales breaks even — the price or the variable cost has to change first.', 'vickery-finance-calculators' ),
			),
			'mortgage'  => array(
				'title'   => __( 'Mortgage Payoff Calculator', 'vickery-finance-calculators' ),
				'badge'   => __( 'For home buyers', 'vickery-finance-calculators' ),
				'blurb'   => __( 'See your payment, total interest, and exactly how much an extra monthly payment saves you — in dollars and in years.', 'vickery-finance-calculators' ),
				'fields'  => array(
					array( 'name' => 'loan', 'label' => __( 'Loan amount ($)', 'vickery-finance-calculators' ), 'default' => '340000' ),
					array( 'name' => 'rate', 'label' => __( 'Interest rate %', 'vickery-finance-calculators' ), 'default' => '6.75', 'step' => '0.01' ),
					array( 'name' => 'termYears', 'label' => __( 'Term (years)', 'vickery-finance-calculators' ), 'default' => '30' ),
					array( 'name' => 'extraMonthly', 'label' => __( 'Extra payment / month ($)', 'vickery-finance-calculators' ), 'default' => '200' ),
					array( 'name' => 'taxYear', 'label' => __( 'Property tax / year ($)', 'vickery-finance-calculators' ), 'default' => '4200' ),
					array( 'name' => 'insuranceYear', 'label' => __( 'Insurance / year ($)', 'vickery-finance-calculators' ), 'default' => '1600' ),
					array( 'name' => 'lumpSum', 'label' => __( 'One-time extra payment ($)', 'vickery-finance-calculators' ), 'default' => '0' ),
				),
				'details' => __( 'Payment uses the standard amortization formula. Extra payments go straight to principal, which shortens the loan and cuts total interest — the savings grow the earlier in the loan you start. Taxes and insurance are shown in the all-in monthly cost but don’t affect payoff time.', 'vickery-finance-calculators' ),
			),
			'profit'    => array(
				'title'   => __( 'Profit, Margin & Markup Calculator', 'vickery-finance-calculators' ),
				'badge'   => __( 'For business owners', 'vickery-finance-calculators' ),
				'blurb'   => __( 'Turn a month of revenue and costs into the three numbers every owner should know: gross margin, net margin, and markup.', 'vickery-finance-calculators' ),
				'fields'  => array(
					array( 'name' => 'revenue', 'label' => __( 'Revenue ($)', 'vickery-finance-calculators' ), 'default' => '28000' ),
					array( 'name' => 'cogs', 'label' => __( 'Cost of goods sold ($) — materials, inventory, direct labor', 'vickery-finance-calculators' ), 'default' => '9800' ),
					array( 'name' => 'opex', 'label' => __( 'Operating expenses ($) — rent, software, marketing, payroll', 'vickery-finance-calculators' ), 'default' => '11200' ),
					array( 'name' => 'otherIncome', 'label' => __( 'Other income ($)', 'vickery-finance-calculators' ), 'default' => '0' ),
					array( 'name' => 'taxesInterest', 'label' => __( 'Taxes & interest ($)', 'vickery-finance-calculators' ), 'default' => '900' ),
					array( 'name' => 'productCost', 'label' => __( 'Price one product: your cost ($)', 'vickery-finance-calculators' ), 'default' => '22' ),
					array( 'name' => 'productPrice', 'label' => __( 'Price one product: selling price ($)', 'vickery-finance-calculators' ), 'default' => '49' ),
				),
				'details' => __( 'Margin is profit as a share of the selling price; markup is profit as a share of your cost. A $22 cost sold at $49 is a 122.7% markup but a 55.1% margin. Mixing them up is one of the most common pricing mistakes — price with margin, not markup.', 'vickery-finance-calculators' ),
			),
			'savings'   => array(
				'title'   => __( 'Savings Goal Calculator', 'vickery-finance-calculators' ),
				'badge'   => __( 'For everyone', 'vickery-finance-calculators' ),
				'blurb'   => __( 'Work out what to save each month to hit a goal — emergency fund, tax bill, equipment, or a down payment — with interest helping.', 'vickery-finance-calculators' ),
				'fields'  => array(
					array( 'name' => 'goal', 'label' => __( 'Goal amount ($)', 'vickery-finance-calculators' ), 'default' => '15000' ),
					array( 'name' => 'alreadySaved', 'label' => __( 'Already saved ($)', 'vickery-finance-calculators' ), 'default' => '2000' ),
					array( 'name' => 'months', 'label' => __( 'Months to goal', 'vickery-finance-calculators' ), 'default' => '12' ),
					array( 'name' => 'apyPct', 'label' => __( 'Annual return / APY %', 'vickery-finance-calculators' ), 'default' => '4.0', 'step' => '0.1' ),
					array( 'name' => 'monthlyAmount', 'label' => __( 'Or: I can save / month ($)', 'vickery-finance-calculators' ), 'default' => '0' ),
				),
				'note'    => __( 'If you enter a monthly amount, the calculator switches and tells you when you’ll actually reach the goal at that pace.', 'vickery-finance-calculators' ),
				'details' => __( 'For variable freelance income, aim first for one month of essential expenses, then build toward 3–6 months. Keep it in a separate high-yield savings account so a slow month doesn’t become debt.', 'vickery-finance-calculators' ),
			),
		);
	}

	/**
	 * Ordered list of calculator slugs.
	 *
	 * @return string[]
	 */
	public static function slugs() {
		return array_keys( self::definitions() );
	}

	/**
	 * Enqueue front-end assets (idempotent; called by shortcodes/block).
	 */
	public static function enqueue_assets() {
		wp_enqueue_style(
			'vickfica-calculators',
			VICKFICA_PLUGIN_URL . 'assets/css/vickfica-calculators.css',
			array(),
			VICKFICA_VERSION
		);
		wp_enqueue_script(
			'vickfica-calculators',
			VICKFICA_PLUGIN_URL . 'assets/js/vickfica-calculators.js',
			array(),
			VICKFICA_VERSION,
			true
		);
		$options     = get_option( 'vickfica_settings', array() );
		$show_credit = is_array( $options ) && ! empty( $options['show_credit'] );
		wp_localize_script(
			'vickfica-calculators',
			'vickficaConfig',
			array(
				'loggedIn'     => is_user_logged_in(),
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'historyNonce' => is_user_logged_in() ? wp_create_nonce( 'vickfica_history' ) : '',
				'showCredit'   => $show_credit,
				'i18n'         => array(
					'saved'        => __( 'Saved to your calculation history.', 'vickery-finance-calculators' ),
					'saveFailed'   => __( 'Could not save. Please try again.', 'vickery-finance-calculators' ),
					'loginForHist' => __( 'Log in to save calculations to your history.', 'vickery-finance-calculators' ),
				),
			)
		);
	}

	/**
	 * Render one calculator.
	 *
	 * @param string $slug Calculator slug.
	 * @return string HTML.
	 */
	public static function render_calculator( $slug ) {
		$defs = self::definitions();
		if ( ! isset( $defs[ $slug ] ) ) {
			return '';
		}
		$def = $defs[ $slug ];
		self::$instance++;
		$uid = self::$instance;

		ob_start();
		?>
		<div class="vickfica-calc" data-vickfica-calc="<?php echo esc_attr( $slug ); ?>" id="vickfica-<?php echo esc_attr( $slug ); ?>-<?php echo esc_attr( $uid ); ?>">
			<div class="vickfica-calc-head">
				<div>
					<h3 class="vickfica-calc-title"><?php echo esc_html( $def['title'] ); ?></h3>
					<p class="vickfica-calc-blurb"><?php echo esc_html( $def['blurb'] ); ?></p>
				</div>
				<span class="vickfica-badge"><?php echo esc_html( $def['badge'] ); ?></span>
			</div>
			<div class="vickfica-layout">
				<form class="vickfica-fields" data-vickfica-fields>
					<?php foreach ( $def['fields'] as $field ) : ?>
						<div class="vickfica-field">
							<label for="vickfica-<?php echo esc_attr( $slug ); ?>-<?php echo esc_attr( $uid ); ?>-<?php echo esc_attr( $field['name'] ); ?>"><?php echo esc_html( $field['label'] ); ?></label>
							<?php if ( isset( $field['type'] ) && 'select' === $field['type'] ) : ?>
								<select id="vickfica-<?php echo esc_attr( $slug ); ?>-<?php echo esc_attr( $uid ); ?>-<?php echo esc_attr( $field['name'] ); ?>" data-vickfica-input="<?php echo esc_attr( $field['name'] ); ?>">
									<?php foreach ( $field['options'] as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $field['default'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php else : ?>
								<input type="number" inputmode="decimal" id="vickfica-<?php echo esc_attr( $slug ); ?>-<?php echo esc_attr( $uid ); ?>-<?php echo esc_attr( $field['name'] ); ?>" data-vickfica-input="<?php echo esc_attr( $field['name'] ); ?>" value="<?php echo esc_attr( $field['default'] ); ?>" <?php echo isset( $field['step'] ) ? 'step="' . esc_attr( $field['step'] ) . '"' : 'step="any"'; ?> />
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
					<?php if ( ! empty( $def['note'] ) ) : ?>
						<p class="vickfica-note"><?php echo esc_html( $def['note'] ); ?></p>
					<?php endif; ?>
				</form>
				<div class="vickfica-results" data-vickfica-results aria-live="polite"></div>
			</div>
			<div class="vickfica-actions">
				<button type="button" class="vickfica-btn vickfica-btn-print" data-vickfica-print><?php esc_html_e( 'Print / save report', 'vickery-finance-calculators' ); ?></button>
				<button type="button" class="vickfica-btn vickfica-btn-history" data-vickfica-save-history><?php esc_html_e( 'Save to history', 'vickery-finance-calculators' ); ?></button>
				<span class="vickfica-action-msg" data-vickfica-msg role="status"></span>
			</div>
			<?php if ( ! empty( $def['details'] ) ) : ?>
				<details class="vickfica-details">
					<summary><?php esc_html_e( 'How this is calculated', 'vickery-finance-calculators' ); ?></summary>
					<p><?php echo esc_html( $def['details'] ); ?></p>
				</details>
			<?php endif; ?>
			<?php
			$options = get_option( 'vickfica_settings', array() );
			if ( is_array( $options ) && ! empty( $options['show_credit'] ) ) :
				?>
				<p class="vickfica-credit">
					<?php
					printf(
						/* translators: %s: link to vickeryfinance.com */
						esc_html__( 'Calculators by %s — Know your numbers, without the accounting software.', 'vickery-finance-calculators' ),
						'<a href="https://vickeryfinance.com" target="_blank" rel="noopener">Vickery Finance</a>'
					);
					?>
				</p>
			<?php endif; ?>
			<div class="vickfica-print-area" data-vickfica-print-area hidden></div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * [vickfica_calculators] — all six calculators behind a tab bar,
	 * mirroring the layout of vickeryfinance.com.
	 *
	 * @param array $atts Shortcode attributes (unused).
	 * @return string HTML.
	 */
	public static function shortcode_all( $atts ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		self::enqueue_assets();
		$defs = self::definitions();
		ob_start();
		?>
		<div class="vickfica-suite">
			<div class="vickfica-tabs" role="tablist">
				<?php
				$first = true;
				foreach ( $defs as $slug => $def ) :
					?>
					<button type="button" role="tab" class="vickfica-tab<?php echo $first ? ' is-active' : ''; ?>" data-vickfica-tab="<?php echo esc_attr( $slug ); ?>" aria-selected="<?php echo $first ? 'true' : 'false'; ?>"><?php echo esc_html( $def['title'] ); ?></button>
					<?php
					$first = false;
				endforeach;
				?>
			</div>
			<?php
			$first = true;
			foreach ( $defs as $slug => $def ) :
				?>
				<div class="vickfica-panel<?php echo $first ? ' is-active' : ''; ?>" data-vickfica-panel="<?php echo esc_attr( $slug ); ?>" role="tabpanel">
					<?php echo self::render_calculator( $slug ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes all of its own output. ?>
				</div>
				<?php
				$first = false;
			endforeach;
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render a single calculator for its shortcode or the block.
	 *
	 * @param string $slug Calculator slug.
	 * @return string HTML.
	 */
	public static function shortcode_single( $slug ) {
		self::enqueue_assets();
		return self::render_calculator( $slug );
	}

	/**
	 * [vickfica_history] — the logged-in user's saved calculations.
	 *
	 * @return string HTML.
	 */
	public static function shortcode_history() {
		self::enqueue_assets();
		if ( ! is_user_logged_in() ) {
			return '<p class="vickfica-history-login">' . esc_html__( 'Log in to see your saved calculations.', 'vickery-finance-calculators' ) . '</p>';
		}
		$rows = VICKFICA_History::for_user( get_current_user_id(), 50 );
		if ( ! $rows ) {
			return '<p class="vickfica-history-empty">' . esc_html__( 'No saved calculations yet. Run a calculator and choose “Save to history”.', 'vickery-finance-calculators' ) . '</p>';
		}
		ob_start();
		?>
		<div class="vickfica-history">
			<?php foreach ( $rows as $row ) : ?>
				<div class="vickfica-history-entry">
					<h4><?php echo esc_html( $row->title ); ?> <span class="vickfica-history-date"><?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $row->created_at ) ) ); ?></span></h4>
					<div class="vickfica-history-cols">
						<div>
							<h5><?php esc_html_e( 'Inputs', 'vickery-finance-calculators' ); ?></h5>
							<table class="vickfica-table">
								<?php foreach ( VICKFICA_History::decode_pairs( $row->inputs ) as $pair ) : ?>
									<tr><td><?php echo esc_html( $pair['label'] ); ?></td><td><?php echo esc_html( $pair['value'] ); ?></td></tr>
								<?php endforeach; ?>
							</table>
						</div>
						<div>
							<h5><?php esc_html_e( 'Results', 'vickery-finance-calculators' ); ?></h5>
							<table class="vickfica-table">
								<?php foreach ( VICKFICA_History::decode_pairs( $row->results ) as $pair ) : ?>
									<tr><td><?php echo esc_html( $pair['label'] ); ?></td><td><?php echo esc_html( $pair['value'] ); ?></td></tr>
								<?php endforeach; ?>
							</table>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
