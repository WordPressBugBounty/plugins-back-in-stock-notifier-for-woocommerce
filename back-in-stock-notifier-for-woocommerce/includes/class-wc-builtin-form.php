<?php
/**
 * Keeps this plugin and WooCommerce's built-in Back in Stock Notifications
 * from showing two signup forms on the same product.
 *
 * WooCommerce 11.2 and later includes its own signup form. When it is switched
 * on next to this plugin, shoppers see both. The store owner decides which one
 * to use; until they do, this plugin's form is shown.
 *
 * Two rules hold everywhere:
 * - never show both forms for the same product,
 * - never hide one form where the other one cannot appear.
 *
 * Only signup forms are switched. Both waitlists keep sending, so nobody who
 * already signed up on either side misses their email, and no WooCommerce
 * setting is changed.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Public hook and class names below follow the plugin's published naming.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

if ( ! class_exists( 'CWG_Instock_WC_Builtin_Form' ) ) {

	class CWG_Instock_WC_Builtin_Form {

		/**
		 * Stores the owner's choice: 'plugin', 'woocommerce' or not set yet.
		 */
		const OPTION = 'cwginstock_wc_builtin_form';

		/**
		 * WooCommerce's feature switch and its "Allow sign-ups" setting.
		 */
		const WC_FEATURE_OPTION = 'woocommerce_feature_customer_stock_notifications_enabled';
		const WC_SIGNUPS_OPTION = 'woocommerce_customer_stock_notifications_allow_signups';

		/**
		 * First WooCommerce version whose form appears with the block based
		 * product area ("Add to Cart + Options").
		 */
		const WC_BLOCK_SUPPORT = '11.4';

		/**
		 * Admin action that saves the choice made in the notice.
		 */
		const ACTION = 'cwginstock_wc_builtin_form';

		public function __construct() {
			// After WooCommerce has handled a submitted signup (priority 10), so a
			// signup sent from a cached copy of its form is still accepted.
			add_action( 'template_redirect', array( $this, 'maybe_hide_woocommerce_form' ), 99 );
			add_filter( 'cwginstock_hide_subscribe_box', array( $this, 'maybe_hide_plugin_form' ), 10, 3 );

			add_action( 'cwginstock_register_settings', array( $this, 'register_settings' ), 20 );
			add_action( 'admin_notices', array( $this, 'show_notice' ) );
			add_action( 'admin_post_' . self::ACTION, array( $this, 'save_choice' ) );
		}

		/**
		 * Whether WooCommerce's built-in signup form is switched on.
		 *
		 * @return bool
		 */
		public static function is_woocommerce_form_on() {
			$feature = 'yes' === get_option( self::WC_FEATURE_OPTION, 'no' )
				|| ( defined( 'WOOCOMMERCE_BIS_ALPHA_ENABLED' ) && true === WOOCOMMERCE_BIS_ALPHA_ENABLED );
			$on      = $feature && 'yes' === get_option( self::WC_SIGNUPS_OPTION, 'no' )
				&& defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '10.2', '>=' );

			/**
			 * Filter whether WooCommerce's built-in signup form is considered on.
			 *
			 * @since 7.6.0
			 * @param bool $on Whether the built-in form is on.
			 */
			return (bool) apply_filters( 'cwginstock_wc_builtin_form_on', $on );
		}

		/**
		 * The owner's saved choice.
		 *
		 * @return string 'plugin', 'woocommerce', or '' when not chosen yet.
		 */
		public static function saved_choice() {
			$choice = get_option( self::OPTION, '' );
			return in_array( $choice, array( 'plugin', 'woocommerce' ), true ) ? $choice : '';
		}

		/**
		 * Which form to show on products both forms support.
		 *
		 * @return string 'plugin' or 'woocommerce'.
		 */
		public static function form_in_use() {
			return 'woocommerce' === self::saved_choice() ? 'woocommerce' : 'plugin';
		}

		/**
		 * On product pages, hide WooCommerce's form when this plugin's is in use.
		 *
		 * Its "Allow sign-ups" setting controls only the form and new signups, so
		 * reading it as off for this page view leaves its emails untouched. The
		 * saved setting is not changed.
		 */
		public function maybe_hide_woocommerce_form() {
			if ( 'plugin' !== self::form_in_use() || ! function_exists( 'is_product' ) || ! is_product() || ! self::is_woocommerce_form_on() ) {
				return;
			}
			add_filter( 'pre_option_' . self::WC_SIGNUPS_OPTION, array( $this, 'read_signups_as_off' ) );
		}

		/**
		 * Report "Allow sign-ups" as off.
		 *
		 * @return string
		 */
		public function read_signups_as_off() {
			return 'no';
		}

		/**
		 * Hide this plugin's form when WooCommerce's is in use and appears for the
		 * same product on this page.
		 *
		 * @param bool                       $hide      Whether the form is already hidden.
		 * @param WC_Product                 $product   Product.
		 * @param WC_Product_Variation|array $variation Variation, or an empty array.
		 * @return bool
		 */
		public function maybe_hide_plugin_form( $hide, $product, $variation = array() ) {
			if ( $hide || 'woocommerce' !== self::form_in_use() || ! $product instanceof WC_Product || ! self::is_woocommerce_form_on() ) {
				return $hide;
			}
			return $this->woocommerce_form_appears( $product, $variation );
		}

		/**
		 * Whether WooCommerce shows its own form for this product here.
		 *
		 * It appears only on the product's own page, for the product types and
		 * stock statuses it supports. Anywhere else (shop pages, grouped products,
		 * bundles, subscriptions, backorders) this plugin's form stays.
		 *
		 * @param WC_Product                 $product   Product.
		 * @param WC_Product_Variation|array $variation Variation, or an empty array.
		 * @return bool
		 */
		private function woocommerce_form_appears( $product, $variation ) {
			$page_product_id = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();

			if ( ! $this->is_page_of_product( $page_product_id ) ) {
				return false;
			}

			if ( CWG_Instock_Block_Product::is_rendering() && version_compare( WC_VERSION, self::WC_BLOCK_SUPPORT, '<' ) ) {
				return false;
			}

			// WooCommerce's own filters, so a store that extends its form is read
			// the same way here.
			$types    = (array) apply_filters( 'woocommerce_customer_stock_notifications_supported_product_types', array( 'simple', 'variable', 'variation' ) );
			$in_stock = (array) apply_filters( 'woocommerce_customer_stock_notifications_supported_stock_statuses', array( 'instock', 'onbackorder' ) );
			$item     = $variation instanceof WC_Product ? $variation : $product;

			return $product->is_type( $types ) && ! in_array( $item->get_stock_status(), $in_stock, true );
		}

		/**
		 * Whether this request is for the product's own page, including the
		 * request WooCommerce makes from that page to load one variation.
		 *
		 * @param int $product_id Product ID.
		 * @return bool
		 */
		private function is_page_of_product( $product_id ) {
			if ( wp_doing_ajax() ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$action  = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) : '';
				$referer = wp_get_referer();
				return 'get_variation' === $action && $referer && url_to_postid( $referer ) === (int) $product_id;
			}
			return function_exists( 'is_product' ) && is_product() && get_queried_object_id() === (int) $product_id;
		}

		public function register_settings() {
			register_setting( 'cwginstocknotifier_settings', self::OPTION, array( $this, 'sanitize_choice' ) );

			// Only relevant while WooCommerce's form is on, or once a choice exists.
			if ( self::is_woocommerce_form_on() || '' !== self::saved_choice() ) {
				add_settings_field( 'cwginstock_wc_builtin_form', __( 'Signup form to use', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'choice_field' ), 'cwginstocknotifier_settings', 'cwginstock_section_visibility' );
			}
		}

		/**
		 * Keep the saved choice when the field was not on the submitted form.
		 *
		 * @param mixed $value Submitted value, null when the field was not shown.
		 * @return string
		 */
		public function sanitize_choice( $value ) {
			return in_array( $value, array( 'plugin', 'woocommerce' ), true ) ? $value : self::saved_choice();
		}

		public function choice_field() {
			$current = self::form_in_use();
			$choices = array(
				'plugin'      => __( 'Back In Stock Notifier', 'back-in-stock-notifier-for-woocommerce' ),
				'woocommerce' => __( 'WooCommerce built-in form', 'back-in-stock-notifier-for-woocommerce' ),
			);
			?>
			<fieldset>
				<?php foreach ( $choices as $value => $label ) : ?>
					<label style="display:block;margin-bottom:6px;">
						<input type="radio" name="<?php echo esc_attr( self::OPTION ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $current, $value ); ?> />
						<?php echo esc_html( $label ); ?>
					</label>
				<?php endforeach; ?>
			</fieldset>
			<p><i><?php esc_html_e( 'WooCommerce includes its own back in stock form. Choose which one shoppers see, so they never see two. Where the form you choose cannot appear, the other one is used. People already on either waitlist still get their email.', 'back-in-stock-notifier-for-woocommerce' ); ?></i></p>
			<?php
		}

		/**
		 * Ask the owner to choose, and explain a hidden form on WooCommerce's own
		 * settings screen.
		 */
		public function show_notice() {
			if ( ! current_user_can( 'manage_woocommerce' ) || ! self::is_woocommerce_form_on() ) {
				return;
			}

			$screen    = get_current_screen();
			$screen_id = $screen ? (string) $screen->id : '';

			if ( '' !== self::saved_choice() ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
				if ( 'plugin' === self::form_in_use() && 'woocommerce_page_wc-settings' === $screen_id && 'customer_stock_notifications' === $section ) {
					?>
					<div class="notice notice-info">
						<p>
							<?php esc_html_e( 'You chose Back In Stock Notifier as your signup form, so WooCommerce\'s form is hidden on your product pages. Emails to people already signed up here are still sent.', 'back-in-stock-notifier-for-woocommerce' ); ?>
							<a href="<?php echo esc_url( $this->choice_url( 'woocommerce' ) ); ?>"><?php esc_html_e( 'Use WooCommerce\'s form instead', 'back-in-stock-notifier-for-woocommerce' ); ?></a>
						</p>
					</div>
					<?php
				}
				return;
			}

			if ( ! $this->is_relevant_screen( $screen, $screen_id ) ) {
				return;
			}
			?>
			<div class="notice notice-warning">
				<p><strong><?php esc_html_e( 'Choose your back in stock signup form', 'back-in-stock-notifier-for-woocommerce' ); ?></strong></p>
				<p><?php esc_html_e( 'WooCommerce\'s built-in back in stock form is switched on as well as Back In Stock Notifier. To avoid showing shoppers two forms, only the Back In Stock Notifier form is shown for now. People already on either waitlist still get their email, whichever you choose.', 'back-in-stock-notifier-for-woocommerce' ); ?></p>
				<p>
					<a class="button button-primary" href="<?php echo esc_url( $this->choice_url( 'plugin' ) ); ?>"><?php esc_html_e( 'Keep Back In Stock Notifier', 'back-in-stock-notifier-for-woocommerce' ); ?></a>
					<a class="button" href="<?php echo esc_url( $this->choice_url( 'woocommerce' ) ); ?>"><?php esc_html_e( 'Use WooCommerce\'s form', 'back-in-stock-notifier-for-woocommerce' ); ?></a>
				</p>
			</div>
			<?php
		}

		/**
		 * Dashboard, Plugins, WooCommerce screens and this plugin's own screens.
		 *
		 * @param WP_Screen|null $screen    Current screen.
		 * @param string         $screen_id Current screen ID.
		 * @return bool
		 */
		private function is_relevant_screen( $screen, $screen_id ) {
			return in_array( $screen_id, array( 'dashboard', 'plugins' ), true )
				|| 0 === strpos( $screen_id, 'woocommerce_page_' )
				|| ( $screen && 'cwginstocknotifier' === $screen->post_type );
		}

		/**
		 * Link that saves one choice.
		 *
		 * @param string $choice 'plugin' or 'woocommerce'.
		 * @return string
		 */
		private function choice_url( $choice ) {
			return wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::ACTION,
						'choice' => $choice,
					),
					admin_url( 'admin-post.php' )
				),
				self::ACTION
			);
		}

		public function save_choice() {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You do not have permission to perform this action.', 'back-in-stock-notifier-for-woocommerce' ), '', array( 'response' => 403 ) );
			}
			check_admin_referer( self::ACTION );

			$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
			if ( in_array( $choice, array( 'plugin', 'woocommerce' ), true ) ) {
				update_option( self::OPTION, $choice );
			}

			$referer = wp_get_referer();
			wp_safe_redirect( $referer ? $referer : admin_url( 'edit.php?post_type=cwginstocknotifier' ) );
			exit;
		}
	}

	new CWG_Instock_WC_Builtin_Form();
}
