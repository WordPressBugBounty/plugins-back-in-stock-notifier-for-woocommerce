<?php
/**
 * Checks on what a visitor sends with the subscribe form.
 *
 * @package back-in-stock-notifier-for-woocommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CWG_Instock_Signup_Guard' ) ) {

	/**
	 * Keeps the text that ends up in store emails short and plain, and limits how
	 * many signups one visitor can send in an hour.
	 *
	 * @since 7.6.1
	 */
	class CWG_Instock_Signup_Guard {

		const NAME_LENGTH = 60;

		const NOTICE = 'cwginstock_signup_limit_reached';

		public function __construct() {
			add_action( 'admin_notices', array( $this, 'show_limit_notice' ) );
		}

		/**
		 * Bring the submitted fields into the shape the rest of the plugin expects.
		 *
		 * @param array $post_data Submitted data, already sanitized.
		 * @return array
		 */
		public static function clean( $post_data ) {
			foreach ( array( 'product_id', 'variation_id' ) as $key ) {
				$post_data[ $key ] = isset( $post_data[ $key ] ) && is_scalar( $post_data[ $key ] ) ? (int) $post_data[ $key ] : 0;
			}
			foreach ( array( 'security', 'user_email', 'subscriber_name', 'subscriber_phone', 'custom_quantity' ) as $key ) {
				$post_data[ $key ] = isset( $post_data[ $key ] ) && is_scalar( $post_data[ $key ] ) ? (string) $post_data[ $key ] : '';
			}

			$post_data['subscriber_name']  = trim( mb_substr( $post_data['subscriber_name'], 0, self::NAME_LENGTH ) );
			$post_data['subscriber_phone'] = trim( substr( preg_replace( '/[^0-9+().\/#*\s-]/', '', $post_data['subscriber_phone'] ), 0, 40 ) );
			$post_data['custom_quantity']  = is_numeric( $post_data['custom_quantity'] ) ? substr( $post_data['custom_quantity'], 0, 10 ) : '';

			return $post_data;
		}

		/**
		 * Whether a name can be used in store emails. Web addresses are refused,
		 * so the emails cannot carry a stranger's link.
		 *
		 * @param string $name Submitted name.
		 * @return bool
		 */
		public static function is_name_allowed( $name ) {
			$allowed = ! preg_match( '~://|\bwww\.|[a-z0-9-]\.(?:com|net|org|info|biz|shop|store|online|site|xyz)\b~i', $name );

			/**
			 * Filter whether a submitted name is accepted.
			 *
			 * @since 7.6.1
			 * @param bool   $allowed Whether the name is accepted.
			 * @param string $name    Submitted name.
			 */
			return (bool) apply_filters( 'cwginstock_is_name_allowed', $allowed, $name );
		}

		/**
		 * Count this signup and tell whether it is one too many.
		 *
		 * Two counters run for an hour each: one per visitor address, high enough
		 * for an office or a mobile network behind one address, and one per email
		 * address, so nobody's mailbox can be flooded.
		 *
		 * @param string $email Submitted email address.
		 * @return bool
		 */
		public static function is_limit_reached( $email ) {
			if ( current_user_can( 'manage_woocommerce' ) ) {
				return false;
			}

			/**
			 * Filter the number of signups accepted per hour. 0 switches a limit off.
			 *
			 * @since 7.6.1
			 * @param array $limits 'visitor' per visitor address, 'email' per email address.
			 */
			$limits = (array) apply_filters(
				'cwginstock_signup_limits',
				array(
					'visitor' => 100,
					'email'   => 20,
				)
			);

			$visitor_limit = isset( $limits['visitor'] ) ? (int) $limits['visitor'] : 0;
			$email_limit   = isset( $limits['email'] ) ? (int) $limits['email'] : 0;
			$visitor       = self::get_visitor_address();

			if ( '' !== $visitor && $visitor_limit > 0 ) {
				// A local address means a proxy on the own network passes on every
				// visitor of the shop, so the limit is for all of them together.
				if ( ! filter_var( $visitor, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					$visitor_limit *= 10;
				}
				if ( self::count_up( 'visitor|' . self::get_network( $visitor ) ) > $visitor_limit ) {
					self::report_limit( $visitor_limit );
					return true;
				}
			}

			return $email_limit > 0 && self::count_up( 'email|' . strtolower( $email ) ) > $email_limit;
		}

		/**
		 * The address the request came from. Headers such as X-Forwarded-For can
		 * be made up by the visitor, so they are not used unless a shop behind a
		 * trusted proxy does so through the filter.
		 *
		 * @return string
		 */
		private static function get_visitor_address() {
			$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

			/**
			 * Filter the visitor address used for the signup limit.
			 *
			 * @since 7.6.1
			 * @param string $address IP address.
			 */
			$address = (string) apply_filters( 'cwginstock_signup_visitor_address', $address );

			return filter_var( $address, FILTER_VALIDATE_IP ) ? $address : '';
		}

		/**
		 * One IPv6 connection has a whole /64 network, so that is what is counted.
		 *
		 * @param string $address Valid IP address.
		 * @return string
		 */
		private static function get_network( $address ) {
			$packed = inet_pton( $address );

			return is_string( $packed ) && 16 === strlen( $packed ) ? bin2hex( substr( $packed, 0, 8 ) ) : $address;
		}

		/**
		 * Raise a counter that starts again after an hour. Only a keyed hash of
		 * the address is stored.
		 *
		 * @param string $what What is counted.
		 * @return int The new count.
		 */
		private static function count_up( $what ) {
			$key     = 'cwg_signups_' . substr( wp_hash( $what, 'nonce' ), 0, 32 );
			$counter = get_transient( $key );
			$now     = time();

			if ( ! is_array( $counter ) || ! isset( $counter['count'], $counter['until'] ) || $counter['until'] <= $now ) {
				$counter = array(
					'count' => 0,
					'until' => $now + HOUR_IN_SECONDS,
				);
			}
			++$counter['count'];
			set_transient( $key, $counter, $counter['until'] - $now );

			return $counter['count'];
		}

		/**
		 * Leave a trace for the store owner, once a day.
		 *
		 * @param int $limit The limit that was reached.
		 */
		private static function report_limit( $limit ) {
			if ( get_transient( self::NOTICE ) ) {
				return;
			}
			set_transient( self::NOTICE, $limit, DAY_IN_SECONDS );
			$logger = new CWG_Instock_Logger( 'warning', "Signup limit reached: more than $limit signups in an hour from one visitor address" );
			$logger->record_log();
		}

		public function show_limit_notice() {
			$limit = (int) get_transient( self::NOTICE );
			if ( $limit < 1 || ! self::is_plugin_screen() ) {
				return;
			}
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: number of signups */
						__( 'More than %s stock alert signups arrived from one address within an hour, so further ones from there were refused for the rest of that hour. This is usually a bot. If your shop is behind a proxy or CDN, all visitors can seem to come from one address: ask your host to pass on the real visitor address, or change the limit with the cwginstock_signup_limits filter.', 'back-in-stock-notifier-for-woocommerce' ),
						number_format_i18n( $limit )
					)
				)
			);
		}

		/**
		 * Whether a store manager is looking at one of this plugin's screens.
		 *
		 * @return bool
		 */
		public static function is_plugin_screen() {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			return $screen && false !== strpos( $screen->id, 'cwginstock' ) && current_user_can( 'manage_woocommerce' );
		}
	}

	new CWG_Instock_Signup_Guard();
}
