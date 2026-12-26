<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'CWG_Instock_Auto_Delete' ) ) {

	class CWG_Instock_Auto_Delete {

		const AS_HOOK = 'cwg_delete_subscribers';

		const INTERVAL_OPTION = 'cwginstock_auto_delete_interval';

		const VERIFY_TRANSIENT = 'cwginstock_auto_delete_verified';

		public function __construct() {
			register_activation_hook( CWGINSTOCK_FILE, array( $this, 'register_schedule' ) );
			add_action( 'cwginstock_register_settings', array( $this, 'add_settings_field' ), 200 );
			add_action( self::AS_HOOK, array( $this, 'generate_get_subscribers' ) );
			add_action( 'before_delete_post', array( $this, 'delete_post_before' ), 10, 1 );
			add_action( 'init', array( $this, 'maybe_schedule' ), 20 );
		}

		public static function is_enabled() {
			$options = get_option( 'cwginstocksettings' );
			return isset( $options['enable_auto_delete'] ) && '1' == $options['enable_auto_delete'];
		}

		/**
		 * Keep the auto delete task in line with the settings. It only exists
		 * while Auto Delete is enabled, runs at the recurrence chosen under
		 * Troubleshoot Settings, and is recreated if it goes missing.
		 *
		 * @since 7.6.2
		 */
		public function maybe_schedule() {
			if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
				return;
			}

			$scheduled = (int) get_option( self::INTERVAL_OPTION, 0 );

			if ( ! self::is_enabled() ) {
				if ( $scheduled ) {
					self::unschedule();
					return;
				}
				// Earlier versions scheduled the task even with Auto Delete off.
				// Look for one twice a day rather than on every request.
				if ( get_transient( self::VERIFY_TRANSIENT ) ) {
					return;
				}
				set_transient( self::VERIFY_TRANSIENT, 1, 12 * HOUR_IN_SECONDS );
				if ( as_next_scheduled_action( self::AS_HOOK ) ) {
					as_unschedule_all_actions( self::AS_HOOK );
				}
				return;
			}

			$options  = get_option( 'cwginstocksettings' );
			$interval = CWG_Instock_Troubleshoot::recurrence_to_seconds( isset( $options['delete_sub_cron_recurrence'] ) ? $options['delete_sub_cron_recurrence'] : 'every_5_minutes' );

			if ( $scheduled === $interval ) {
				// Confirm the task still exists twice a day rather than on every request.
				if ( get_transient( self::VERIFY_TRANSIENT ) ) {
					return;
				}
				set_transient( self::VERIFY_TRANSIENT, 1, 12 * HOUR_IN_SECONDS );
				if ( as_next_scheduled_action( self::AS_HOOK ) ) {
					return;
				}
			}

			as_unschedule_all_actions( self::AS_HOOK );
			as_schedule_recurring_action( time() + $interval, $interval, self::AS_HOOK );
			update_option( self::INTERVAL_OPTION, $interval, false );
		}

		public static function unschedule() {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::AS_HOOK );
			}
			delete_option( self::INTERVAL_OPTION );
			delete_transient( self::VERIFY_TRANSIENT );
		}

		public function add_settings_field() {
			add_settings_section( 'cwginstock_auto_delete_section', __( 'Auto Delete Settings', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'auto_delete_section_heading' ), 'cwginstocknotifier_settings' );
			add_settings_field( 'cwg_instock_enable_auto_delete', __( 'Enable Auto Delete', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'enable_auto_delete' ), 'cwginstocknotifier_settings', 'cwginstock_auto_delete_section' );
			add_settings_field( 'cwg_instock_delete_subscribers', __( 'Delete subscribers after x days (By considering the following statuses: MAIL SENT, UNSUBSCRIBED, and PURCHASED)', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'delete_subscribers_for_x_days' ), 'cwginstocknotifier_settings', 'cwginstock_auto_delete_section' );
		}

		public function auto_delete_section_heading() {
			$autodelete_heading = __( 'After a certain number of days, delete subscribers from the following statuses: MAIL SENT, UNSUBSCRIBED, and PURCHASED', 'back-in-stock-notifier-for-woocommerce' );
			echo do_shortcode( $autodelete_heading );
		}

		public function enable_auto_delete() {
			$options = get_option( 'cwginstocksettings' );
			?>
			<input type='checkbox' name='cwginstocksettings[enable_auto_delete]' <?php isset( $options['enable_auto_delete'] ) ? checked( $options['enable_auto_delete'], 1 ) : ''; ?> value="1" />
			<?php
		}

		public function delete_subscribers_for_x_days() {
			$options          = get_option( 'cwginstocksettings' );
			$get_option_value = isset( $options['delete_subscribers_for_x_days'] ) && $options['delete_subscribers_for_x_days'] > 0 ? $options['delete_subscribers_for_x_days'] : 7;
			?>
			<input type='number' style='width: 400px;' name='cwginstocksettings[delete_subscribers_for_x_days]'
				value="<?php echo wp_kses_post( $get_option_value ); ?>" step="any" />
			<?php
		}

		/**
		 * Runs on activation. The task itself is created by maybe_schedule()
		 * on the next request, from the saved settings.
		 */
		public function register_schedule() {
			delete_option( self::INTERVAL_OPTION );
			delete_transient( self::VERIFY_TRANSIENT );
		}


		public function generate_get_subscribers() {
			$options                  = get_option( 'cwginstocksettings' );
			$check_auto_delete_enable = isset( $options['enable_auto_delete'] ) && '1' == $options['enable_auto_delete'] ? true : false;
			if ( $check_auto_delete_enable ) {
				$get_days_delete_subscriber = isset( $options['delete_subscribers_for_x_days'] ) && $options['delete_subscribers_for_x_days'] > 0 ? $options['delete_subscribers_for_x_days'] : 7; // default 7 days
				$batch_size                 = 50; // Process in batches of 50 to avoid memory issues
				$offset                     = 0;
				$deleted_count              = 0;
				$max_deletions_per_run      = 100; // Limit total deletions per run to prevent timeouts

				while ( $deleted_count < $max_deletions_per_run ) {
					$args  = array(
						'post_type'      => 'cwginstocknotifier',
						'post_status'    => array( 'cwg_unsubscribed', 'cwg_mailsent', 'cwg_converted' ),
						'fields'         => 'ids',
						'posts_per_page' => $batch_size,
						'offset'         => $offset,
						'date_query'     => array(
							'before' => gmdate( 'Y-m-d', strtotime( "-$get_days_delete_subscriber days" ) ),
						),
					);
					$posts = get_posts( $args );

					if ( empty( $posts ) ) {
						break; // No more posts to process
					}

					foreach ( $posts as $id ) {
						$logger = new CWG_Instock_Logger( 'success', "Subscriber deleted successfully via Auto Delete Settings- #$id" );
						$logger->record_log();
						wp_delete_post( $id, true );
						$deleted_count++;
						if ( $deleted_count >= $max_deletions_per_run ) {
							break; // Stop if we've reached the limit for this run
						}
					}

					$offset += $batch_size;

					// If we processed a full batch but hit the deletion limit, stop
					if ( $deleted_count >= $max_deletions_per_run ) {
						break;
					}
				}
			}
		}


		//Detect the delete post before and record it in the logger
		public function delete_post_before( $post_id ) {
			$post = get_post( $post_id );
			if ( $post && 'cwginstocknotifier' === $post->post_type ) {

				$user       = wp_get_current_user();
				$request_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
				// Which code path deleted the record: a compact list of callers.
				// Deletion audit log, not debug output: records the calling code.
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_wp_debug_backtrace_summary
				$callers = wp_debug_backtrace_summary( null, 0, false );
				$callers = is_array( $callers ) ? array_slice( $callers, 0, 10 ) : array();

				// Save log
				$log_data = array(
					'post_id' => $post_id,
					'post_title' => $post->post_title,
					'deleted_by' => $user->user_login ?? 'Unknown',
					'user_id' => $user->ID ?? 0,
					'user_ip' => $request_ip,
					'time' => current_time( 'mysql' ),
					'trace' => $callers,
				);

				$log_info = '[DELETION LOG] ' . wp_json_encode( $log_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
				$logger   = new CWG_Instock_Logger( 'success', $log_info );
				$logger->record_log();
			}
		}

	}

	new CWG_Instock_Auto_Delete();
}
