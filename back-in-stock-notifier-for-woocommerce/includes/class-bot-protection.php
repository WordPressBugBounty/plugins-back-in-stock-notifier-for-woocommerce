<?php
/**
 * Bot Protection for Subscribe Form
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CWG_Instock_Bot_Protection' ) ) {

	class CWG_Instock_Bot_Protection {

		private $options;

		public function __construct() {
			$options = get_option( 'cwginstocksettings' );
			add_action( 'cwg_instock_after_email_field', array( $this, 'add_captcha_to_subscribe_form' ), 10, 2 );
			add_filter( 'cwgstock_submit_attr', array( $this, 'disable_attr_on_recaptcha' ), 10, 3 );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_script' ), 999 );

			add_action( 'cwginstock_register_settings', array( $this, 'add_settings_field' ), 150 );
			add_filter( 'cwginstock_localization_array', array( $this, 'add_localize_data' ) );
			add_action( 'cwginstock_after_submit_button', array( $this, 'google_credit' ), 10, 2 );
			add_action( 'admin_notices', array( $this, 'show_setup_notice' ) );
		}

		public function add_captcha_to_subscribe_form( $product_id, $variation_id ) {
			$bool = true;
			if ( self::get_bot_protection_type() == 'recaptcha' ) {
				// recaptcha
				if ( self::is_recaptcha_enabled() == '1' ) {
					if ( ! self::is_recaptcha_v3() ) {
						$variation_id = intval( $variation_id );
						$options      = $this->options;
						/**
						 * Filter for bypassing reCAPTCHA in the subscribe form.
						 *
						 * @since 1.0.0
						 */
						if ( $variation_id > 0 && apply_filters( 'cwginstock_bypass_recaptcha', $bool, $product_id, $variation_id ) ) {
							?>
							<div id="cwg-google-recaptcha"></div>
							<?php
						} else {
							?>
							<div class="g-recaptcha" data-sitekey="<?php echo do_shortcode( $this->get_site_key() ); ?>"
								data-callback="cwginstock_recaptcha_callback"></div>
							<?php
						}
					}
					wp_enqueue_script( 'recaptcha' );
				}
			} else {
				// turnstile
				if ( self::is_turnstile_enabled() == '1' ) {
					/**
					 * Filter for bypassing reCAPTCHA in the subscribe form.
					 *
					 * @since 1.0.0
					 */
					if ( $variation_id > 0 && apply_filters( 'cwginstock_bypass_recaptcha', $bool, $product_id, $variation_id ) ) {
						?>
						<div id="cwg-turnstile-captcha"></div>
						<?php
					} else {
						?>
						<div class="cf-turnstile" data-theme="light"
							data-sitekey="<?php echo do_shortcode( self::get_turnstile_site_key() ); ?>"
							data-callback="cwginstock_turnstile_callback"></div>
						<?php
					}
					wp_enqueue_script( 'turnstile' );
				}
			}
		}

		public function disable_attr_on_recaptcha( $attr, $product_id, $variation_id ) {
			if ( self::get_bot_protection_type() == 'recaptcha' && self::is_recaptcha_enabled() == '1' ) {
				$attr = "disabled='disabled' ";
			} elseif ( self::get_bot_protection_type() == 'turnstile' && self::is_turnstile_enabled() == '1' ) {
				$attr = "disabled='disabled' ";
			}
			return $attr;
		}

		public function enqueue_script() {
			if ( self::get_bot_protection_type() == 'recaptcha' ) {
				if ( '1' == self::is_recaptcha_enabled() ) {
					if ( ! self::is_recaptcha_v3() ) {
						// phpcs:ignore
						wp_enqueue_script( 'recaptcha', 'https://www.google.com/recaptcha/api.js', array(), CWGINSTOCK_VERSION, array() );
					} else {
						$site_key = $this->get_site_key();
						// phpcs:ignore
						wp_enqueue_script( 'recaptcha', add_query_arg( 'render', rawurlencode( (string) $site_key ), 'https://www.google.com/recaptcha/api.js' ), array(), CWGINSTOCK_VERSION, array() );
					}
				}
			} else {
				if ( '1' == self::is_turnstile_enabled() ) {
					// api.js is shared with other plugins (Fluent Forms, Contact Form 7 and
					// others). Cloudflare's turnstile.ready() throws when the script is
					// loaded with async or defer, so it is loaded as a plain footer script,
					// which still does not block rendering. No version is appended so the
					// URL stays exactly as Cloudflare publishes it.
					// Cloudflare Turnstile is an optional third party service, off by
					// default, loaded only when the admin turns it on and documented in
					// the readme External services section.
					// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion, PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent
					wp_enqueue_script( 'turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true );
				}
			}
		}

		public function add_settings_field() {
			add_settings_section( 'cwginstock_section_bot_protection', __( 'Bot Protection', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'bot_protection_settings_heading' ), 'cwginstocknotifier_settings' );
			add_settings_field( 'cwg_instock_bot_protection_through', __( 'Bot Protection through', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'bot_protection_through' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );

			add_settings_field( 'cwg_instock_enable_recaptcha', __( 'Enable Google reCAPTCHA in Subscribe Form', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'enable_recaptcha' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_select_recaptcha_version', __( 'Select Google reCAPTCHA version', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'select_recaptcha_version' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_recaptcha_sitekey', __( 'Google reCAPTCHA v2 Site Key', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'recaptcha_site_key' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_enable_gcaptcha_verify', __( 'Verify Google reCAPTCHA response in Server Side - this will ignore nonce validation', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'enable_recaptcha_verify' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_recaptcha_secret', __( 'Google reCAPTCHA v2 Secret Key(this is required when you want to verify reCAPTCHA response in server side)', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'recaptcha_secret_key' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );

			// v3
			add_settings_field( 'cwg_instock_recaptcha_vthree_sitekey', __( 'Google reCAPTCHA v3 Site Key', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'recaptcha_vthree_site_key' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_recaptcha_vthree_secret', __( 'Google reCAPTCHA v3 Secret Key', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'recaptcha_vthree_secret_key' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_recaptcha_vthree_hide_badge', __( 'Hide Google v3 reCAPTCHA badge in website', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'recaptcha_vthree_badge_hide' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );

			// turnstile
			add_settings_field( 'cwg_instock_enable_turnstile', __( 'Enable Turnstile in Subscribe Form', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'enable_turnstile' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_turnstile_site_key', __( 'Turnstile Site Key', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'turnstile_site_key' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
			add_settings_field( 'cwg_instock_turnstile_secret_key', __( 'Turnstile Secret Key', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'turnstile_secret_key' ), 'cwginstocknotifier_settings', 'cwginstock_section_bot_protection' );
		}

		public function bot_protection_through() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<select name="cwginstocksettings[bot_protection_via]" class="cwg_bot_protection_via">
				<option value="google_recaptcha" <?php selected( isset( $options['bot_protection_via'] ) && 'google_recaptcha' === $options['bot_protection_via'] ); ?>>
					<?php esc_html_e( 'Google reCAPTCHA', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</option>
				<option value="turnstile" <?php selected( isset( $options['bot_protection_via'] ) && 'turnstile' === $options['bot_protection_via'] ); ?>>
					<?php esc_html_e( 'Turnstile', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</option>
			</select>
			<?php
		}

		public function bot_protection_settings_heading() {
			// Links to the providers' own pages, shown as text in the settings; nothing is loaded from them.
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
			$url             = __( 'Add Google reCAPTCHA to the Subscribe Form - Check this link for more information: https://www.google.com/recaptcha/ about Google reCAPTCHA. Or add Cloudflare Turnstile Captcha to the Subscribe Form - check this link for more information: https://www.cloudflare.com/products/turnstile/', 'back-in-stock-notifier-for-woocommerce' );
			$additional_info = __( 'Additionally, enabling Bot Protection via either "Google reCAPTCHA" or "Turnstile" will resolve the "Something went wrong, please try again after some time" error.<br><i>Note: Server-side validation is required for Google reCAPTCHA v2 and Turnstile to ensure proper functionality and security of the Bot Protection mechanism.</i>', 'back-in-stock-notifier-for-woocommerce' );
			echo '<p>' . wp_kses_post( $url ) . '</p>';
			echo '<p>' . wp_kses_post( $additional_info ) . '</p>';
		}

		public function enable_recaptcha() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input class='cwg_google_recaptcha' type='checkbox' name='cwginstocksettings[enable_recaptcha]' <?php isset( $options['enable_recaptcha'] ) ? checked( $options['enable_recaptcha'], 1 ) : ''; ?> value="1" />
			<p><i>
					<?php esc_html_e( 'Select this option to enable reCAPTCHA in Subscribe Form(site key required for this option)', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</i></p>
			<?php
		}

		public function select_recaptcha_version() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<select class="cwg_google_recaptcha cwg_instock_recaptcha_version" name="cwginstocksettings[select_recaptcha_version]"
				style="width:65px;">
				<option value="v2" <?php echo isset( $options['select_recaptcha_version'] ) && 'v2' == $options['select_recaptcha_version'] ? 'selected=selected' : ''; ?>>
					<?php esc_html_e( 'v2', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</option>
				<option value="v3" <?php echo isset( $options['select_recaptcha_version'] ) && 'v3' == $options['select_recaptcha_version'] ? 'selected=selected' : ''; ?>>
					<?php esc_html_e( 'v3', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</option>
			</select>
			<?php
		}

		public function enable_recaptcha_verify() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input class="cwg_google_recaptcha cwg_instock_recaptcha_v2" type='checkbox'
				name='cwginstocksettings[enable_recaptcha_verify]' <?php isset( $options['enable_recaptcha_verify'] ) ? checked( $options['enable_recaptcha_verify'], 1 ) : ''; ?> value="1" />
			<p><i>
					<?php esc_html_e( 'By Default this option is unchecked means reCAPTCHA verified in client side and WP Nonce Verification in server side, if you check this option then reCAPTCHA Verification can take place in both Client/Server Side(validate again client reCAPTCHA response) and ignore WP Nonce', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</i></p>
			<?php
		}

		public function recaptcha_site_key() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='text' class="cwg_google_recaptcha cwg_instock_recaptcha_v2" style='width: 400px;'
				name='cwginstocksettings[recaptcha_site_key]'
				value='<?php echo wp_kses_post( isset( $options['recaptcha_site_key'] ) ? $options['recaptcha_site_key'] : '' ); ?>' />
			<?php
		}

		public function recaptcha_secret_key() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='text' class="cwg_google_recaptcha cwg_instock_recaptcha_v2" style='width: 400px;'
				name='cwginstocksettings[recaptcha_secret_key]'
				value='<?php echo esc_attr( self::mask_secret( isset( $options['recaptcha_secret_key'] ) ? $options['recaptcha_secret_key'] : '' ) ); ?>' autocomplete='off' />
			<p><i>
					<?php esc_html_e( "reCAPTCHA Secret Key required only when you enabled this option - 'Verify reCAPTCHA response in Server Side', otherwise it is optional", 'back-in-stock-notifier-for-woocommerce' ); ?>
				</i></p>
			<?php
		}

		public function recaptcha_vthree_site_key() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='text' class="cwg_google_recaptcha cwg_instock_recaptcha_v3" style='width: 400px;'
				name='cwginstocksettings[recaptcha_v3_site_key]'
				value='<?php echo wp_kses_post( isset( $options['recaptcha_v3_site_key'] ) ? $options['recaptcha_v3_site_key'] : '' ); ?>' />
			<?php
		}

		public function recaptcha_vthree_secret_key() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='text' class="cwg_google_recaptcha cwg_instock_recaptcha_v3" style='width: 400px;'
				name='cwginstocksettings[recaptcha_v3_secret_key]'
				value='<?php echo esc_attr( self::mask_secret( isset( $options['recaptcha_v3_secret_key'] ) ? $options['recaptcha_v3_secret_key'] : '' ) ); ?>' autocomplete='off' />
			<?php
		}

		public function recaptcha_vthree_badge_hide() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input class="cwg_google_recaptcha cwg_instock_recaptcha_v3" type='checkbox'
				name='cwginstocksettings[recaptchav3_badge_hide]' <?php isset( $options['recaptchav3_badge_hide'] ) ? checked( $options['recaptchav3_badge_hide'], 1 ) : ''; ?> value="1" />
			<?php
		}

		public static function get_bot_protection_type() {
			$options        = get_option( 'cwginstocksettings' );
			$check_bot_type = isset( $options['bot_protection_via'] ) && 'turnstile' == $options['bot_protection_via'] ? 'turnstile' : 'recaptcha';
			return $check_bot_type;
		}

		public static function is_turnstile_enabled() {
			$options    = get_option( 'cwginstocksettings' );
			$is_enabled = isset( $options['enable_turnstile'] ) && '1' == $options['enable_turnstile'] ? '1' : '2';
			return $is_enabled;
		}

		public static function is_recaptcha_enabled() {
			$options    = get_option( 'cwginstocksettings' );
			$is_enabled = isset( $options['enable_recaptcha'] ) && '1' == $options['enable_recaptcha'] ? '1' : '2';
			return $is_enabled;
		}

		public static function is_recaptcha_v3() {
			$options     = get_option( 'cwginstocksettings' );
			$get_version = isset( $options['select_recaptcha_version'] ) && 'v3' == $options['select_recaptcha_version'] ? true : false;
			return $get_version;
		}

		public function get_site_key() {
			$options  = get_option( 'cwginstocksettings' );
			$site_key = isset( $options['recaptcha_site_key'] ) && '' != $options['recaptcha_site_key'] ? $options['recaptcha_site_key'] : '';
			if ( self::is_recaptcha_v3() ) {
				$site_key = isset( $options['recaptcha_v3_site_key'] ) && '' != $options['recaptcha_v3_site_key'] ? $options['recaptcha_v3_site_key'] : '';
			}
			return $site_key;
		}

		public static function get_secret_key() {
			$options    = get_option( 'cwginstocksettings' );
			$secret_key = isset( $options['recaptcha_secret_key'] ) && '' != $options['recaptcha_secret_key'] ? $options['recaptcha_secret_key'] : '';
			if ( self::is_recaptcha_v3() ) {
				$secret_key = isset( $options['recaptcha_v3_secret_key'] ) && '' != $options['recaptcha_v3_secret_key'] ? $options['recaptcha_v3_secret_key'] : '';
			}
			return $secret_key;
		}

		public static function get_turnstile_site_key() {
			$options  = get_option( 'cwginstocksettings' );
			$site_key = isset( $options['turnstile_site_key'] ) && '' != $options['turnstile_site_key'] ? $options['turnstile_site_key'] : '';
			return $site_key;
		}

		public static function get_turnstile_secret_key() {
			$options    = get_option( 'cwginstocksettings' );
			$secret_key = isset( $options['turnstile_secret_key'] ) && '' != $options['turnstile_secret_key'] ? $options['turnstile_secret_key'] : '';
			return $secret_key;
		}

		/**
		 * Whether signups are checked with the captcha service on the server.
		 * When this is false the normal form token has to be valid instead.
		 *
		 * @since 7.6.1
		 * @return bool
		 */
		public static function is_verified_on_server() {
			if ( 'turnstile' == self::get_bot_protection_type() ) {
				return '1' == self::is_turnstile_enabled() && '' != self::get_turnstile_secret_key();
			}
			$options = get_option( 'cwginstocksettings' );
			$verify  = self::is_recaptcha_v3() || ( isset( $options['enable_recaptcha_verify'] ) && '1' == $options['enable_recaptcha_verify'] );

			return '1' == self::is_recaptcha_enabled() && $verify && '' != self::get_secret_key();
		}

		/**
		 * What is missing in the bot protection settings, empty when nothing is.
		 *
		 * @since 7.6.1
		 * @return string
		 */
		public function get_setup_problem() {
			$options = get_option( 'cwginstocksettings' );

			if ( 'turnstile' == self::get_bot_protection_type() ) {
				if ( '1' != self::is_turnstile_enabled() ) {
					return __( 'Turnstile is selected, but "Enable Turnstile in Subscribe Form" is not ticked, so the form has no captcha.', 'back-in-stock-notifier-for-woocommerce' );
				}
				if ( '' == self::get_turnstile_site_key() || '' == self::get_turnstile_secret_key() ) {
					return __( 'Turnstile is switched on, but the site key or the secret key is missing, so it cannot check signups.', 'back-in-stock-notifier-for-woocommerce' );
				}
				return '';
			}

			if ( '1' != self::is_recaptcha_enabled() ) {
				return '';
			}
			$needs_secret = self::is_recaptcha_v3() || ( isset( $options['enable_recaptcha_verify'] ) && '1' == $options['enable_recaptcha_verify'] );
			if ( '' == $this->get_site_key() || ( $needs_secret && '' == self::get_secret_key() ) ) {
				return __( 'Google reCAPTCHA is switched on, but the site key or the secret key of the selected version is missing, so it cannot check signups.', 'back-in-stock-notifier-for-woocommerce' );
			}
			return '';
		}

		/**
		 * Tell the store owner about half finished bot protection settings, on
		 * this plugin's own screens.
		 *
		 * @since 7.6.1
		 */
		public function show_setup_notice() {
			if ( ! CWG_Instock_Signup_Guard::is_plugin_screen() ) {
				return;
			}
			$problem = $this->get_setup_problem();
			if ( '' === $problem ) {
				return;
			}
			printf(
				'<div class="notice notice-warning"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'Bot protection is not finished.', 'back-in-stock-notifier-for-woocommerce' ),
				esc_html( $problem ),
				esc_url( admin_url( 'edit.php?post_type=cwginstocknotifier&page=cwg-instock-mailer' ) ),
				esc_html__( 'Open the settings', 'back-in-stock-notifier-for-woocommerce' )
			);
		}

		/**
		 * A saved secret key as shown in the settings: only its last characters.
		 *
		 * @since 7.6.1
		 * @param string $secret Saved key.
		 * @return string
		 */
		public static function mask_secret( $secret ) {
			$secret = (string) $secret;
			if ( '' === $secret ) {
				return '';
			}
			return str_repeat( '*', 12 ) . ( strlen( $secret ) > 12 ? substr( $secret, -4 ) : '' );
		}

		/**
		 * Keep the saved secret keys when the settings form sends back the masked
		 * value. An empty field still removes the key.
		 *
		 * @since 7.6.1
		 * @param array $input Submitted settings.
		 * @return array
		 */
		public static function keep_masked_secrets( $input ) {
			$options = get_option( 'cwginstocksettings' );
			foreach ( array( 'recaptcha_secret_key', 'recaptcha_v3_secret_key', 'turnstile_secret_key' ) as $key ) {
				if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) && 0 === strpos( $input[ $key ], str_repeat( '*', 12 ) ) ) {
					$input[ $key ] = isset( $options[ $key ] ) ? $options[ $key ] : '';
				}
			}
			return $input;
		}

		public function add_localize_data( $already_loaded ) {
			$options                                    = get_option( 'cwginstocksettings' );
			$already_loaded['get_bot_type']             = self::get_bot_protection_type();
			$already_loaded['enable_recaptcha']         = self::is_recaptcha_enabled();
			$already_loaded['recaptcha_site_key']       = $this->get_site_key();
			$already_loaded['enable_recaptcha_verify']  = ! ( self::is_recaptcha_v3() ) && isset( $options['enable_recaptcha_verify'] ) && '1' == $options['enable_recaptcha_verify'] ? '1' : '2';
			$already_loaded['recaptcha_secret_present'] = self::get_secret_key() != '' ? 'yes' : 'no';
			$already_loaded['is_v3_recaptcha']          = self::is_recaptcha_v3() ? 'yes' : 'no';
			// turnstile
			$already_loaded['enable_turnstile']   = self::is_turnstile_enabled();
			$already_loaded['turnstile_site_key'] = self::get_turnstile_site_key();
			// Without a secret key the form keeps its normal token.
			$already_loaded['turnstile_secret_present'] = self::get_turnstile_secret_key() != '' ? 'yes' : 'no';
			return $already_loaded;
		}

		public function google_credit( $product_id, $variation_id ) {
			$get_option = get_option( 'cwginstocksettings' );
			if ( self::get_bot_protection_type() == 'recaptcha' ) {
				if ( self::is_recaptcha_enabled() == '1' ) {
					$is_v3                  = self::is_recaptcha_v3() ? 'yes' : 'no';
					$hide_recaptchav3_badge = 'yes' == $is_v3 && isset( $get_option['recaptchav3_badge_hide'] ) && '' != $get_option['recaptchav3_badge_hide'] ? true : false;
					if ( $hide_recaptchav3_badge ) {
						?>
						<div class="cwginstock_google_credit">
							<small>
								<?php esc_html_e( 'This site is protected by reCAPTCHA and the Google', 'back-in-stock-notifier-for-woocommerce' ); ?>
								<a href="https://policies.google.com/privacy">
									<?php esc_html_e( 'Privacy Policy', 'back-in-stock-notifier-for-woocommerce' ); ?>
								</a> <?php esc_html_e( 'and', 'back-in-stock-notifier-for-woocommerce' ); ?>
								<a href="https://policies.google.com/terms">
									<?php esc_html_e( 'Terms of Service', 'back-in-stock-notifier-for-woocommerce' ); ?>
								</a> <?php esc_html_e( 'apply.', 'back-in-stock-notifier-for-woocommerce' ); ?>
							</small>
						</div>
						<?php
					}
				}
			}
		}

		public function enable_turnstile() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='checkbox' class="cwg_instock_turnstile" name='cwginstocksettings[enable_turnstile]' <?php checked( isset( $options['enable_turnstile'] ) && 1 == $options['enable_turnstile'] ); ?> value="1" />
			<p><i>
					<?php esc_html_e( 'Select this option to enable Turnstile in Subscribe Form(site key required for this option)', 'back-in-stock-notifier-for-woocommerce' ); ?>
				</i></p>
			<?php
		}

		public function turnstile_site_key() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='text' class="cwg_instock_turnstile" style='width: 400px;' name='cwginstocksettings[turnstile_site_key]'
				value='<?php echo esc_attr( isset( $options['turnstile_site_key'] ) ? $options['turnstile_site_key'] : '' ); ?>' />
			<?php
		}

		public function turnstile_secret_key() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='text' class="cwg_instock_turnstile" style='width: 400px;' name='cwginstocksettings[turnstile_secret_key]'
				value='<?php echo esc_attr( self::mask_secret( isset( $options['turnstile_secret_key'] ) ? $options['turnstile_secret_key'] : '' ) ); ?>' autocomplete='off' />

			<?php
		}

	}

	new CWG_Instock_Bot_Protection();
}

