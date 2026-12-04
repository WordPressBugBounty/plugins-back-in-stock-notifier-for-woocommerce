<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Public function, class, hook and template variable names below are part of the
// plugin's published API (themes and add-ons use them), so they keep their names.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

if ( ! class_exists( 'CWG_Instock_Marketing_Consent' ) ) {

	/**
	 * Optional, unchecked marketing-consent checkbox on the subscribe form.
	 *
	 * A stock-alert request and marketing consent are different things. When this
	 * checkbox is enabled and a visitor ticks it, the choice is stored as the
	 * generic ppl_bis_marketing_consent subscriber meta. Every marketing-platform
	 * add-on (MailerLite, Mailchimp, Klaviyo and so on) reads that one meta before
	 * adding the person to an audience, so a stock-alert request on its own never
	 * enrols anybody in marketing. The checkbox never blocks the stock alert.
	 */
	class CWG_Instock_Marketing_Consent {

		/**
		 * Subscriber meta key read by the marketing-platform add-ons.
		 */
		const META_KEY = 'ppl_bis_marketing_consent';

		/**
		 * Meta holding the consent evidence: time, wording, version and source.
		 */
		const EVIDENCE_KEY = 'ppl_bis_marketing_consent_evidence';

		/**
		 * API helper.
		 *
		 * @var CWG_Instock_API
		 */
		private $api;

		public function __construct() {
			$settings  = get_option( 'cwginstock_marketing_consent_settings' );
			$is_enable = isset( $settings['enable_consent'] ) ? $settings['enable_consent'] : false;

			add_action( 'cwginstock_register_settings', array( $this, 'register_settings' ), 215 );
			add_action( 'cwginstock_settings_default', array( $this, 'default_values' ) );

			// Record the choice on every insert. Guarded by the setting inside,
			// so nothing is written while the feature is off.
			add_action( 'cwginstock_after_insert_subscriber', array( $this, 'store_consent' ), 10, 2 );
			add_filter( 'cwginstock_already_subscribed_update_preferences', array( $this, 'update_existing_consent' ), 10, 3 );

			if ( $is_enable ) {
				add_action( 'cwg_instock_after_email_field', array( $this, 'show_consent_frontend' ), 25, 2 );
			}

			$this->api = new CWG_Instock_API();
		}

		public function register_settings() {
			// phpcs:ignore PluginCheck.CodeAnalysis.SettingSanitization.register_settingDynamic
			register_setting( 'cwginstocknotifier_settings', 'cwginstock_marketing_consent_settings', array( $this, 'sanitize_data' ) );
			add_settings_section( 'cwginstock_section_marketing_consent', __( 'Marketing Consent Checkbox in Subscribe Form', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'section_heading' ), 'cwginstocknotifier_settings' );
			add_settings_field( 'cwg_instock_enable_consent', __( 'Enable Marketing Consent in Subscribe Form', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'enable_consent' ), 'cwginstocknotifier_settings', 'cwginstock_section_marketing_consent' );
			add_settings_field( 'cwg_instock_consent_text', __( 'Text for Marketing Consent - this will appear next to the checkbox frontend', 'back-in-stock-notifier-for-woocommerce' ), array( $this, 'consent_text' ), 'cwginstocknotifier_settings', 'cwginstock_section_marketing_consent' );
		}

		public function section_heading() {
			esc_html_e( 'An optional, unchecked marketing-consent checkbox, separate from the I Agree checkbox. When a visitor ticks it the subscriber is recorded as having given marketing consent, which the marketing-platform add-ons require before adding them to an audience. It never blocks the stock alert.', 'back-in-stock-notifier-for-woocommerce' );
		}

		public function enable_consent() {
			$options = get_option( 'cwginstock_marketing_consent_settings' );
			?>
			<input type='checkbox' name='cwginstock_marketing_consent_settings[enable_consent]' <?php isset( $options['enable_consent'] ) ? checked( $options['enable_consent'], 1 ) : ''; ?> value="1" />
			<p><i><?php esc_html_e( 'Select this option to show an unchecked marketing-consent checkbox in the subscribe form.', 'back-in-stock-notifier-for-woocommerce' ); ?></i></p>
			<?php
		}

		public function consent_text() {
			$options = get_option( 'cwginstock_marketing_consent_settings' );
			$text    = isset( $options['consent_text'] ) ? $options['consent_text'] : '';
			?>
			<textarea rows="5" cols="50" name="cwginstock_marketing_consent_settings[consent_text]"><?php echo do_shortcode( $this->api->sanitize_textarea_field( $text ) ); ?></textarea>
			<?php
		}

		/**
		 * Render the checkbox in the subscribe form.
		 *
		 * @param int $product_id   Product ID.
		 * @param int $variation_id Variation ID.
		 * @return void
		 */
		public function show_consent_frontend( $product_id, $variation_id ) {
			$options   = get_option( 'cwginstock_marketing_consent_settings' );
			$is_enable = isset( $options['enable_consent'] ) ? $options['enable_consent'] : false;
			$text      = isset( $options['consent_text'] ) && '' != $options['consent_text'] ? $options['consent_text'] : false;

			if ( $is_enable && $text ) {
				?>
				<div class="cwg_marketing_consent_checkbox"> <label for="cwg_marketing_consent_input"> <input type="checkbox"
							id="cwg_marketing_consent_input" class="cwg_marketing_consent_input" value="1" name="cwg_marketing_consent_input">
						<?php echo do_shortcode( $text ); ?>
					</label> </div>
				<?php
			}
		}

		/**
		 * Store the choice as the shared consent meta, when the feature is on.
		 *
		 * @param int   $id        Subscriber post ID.
		 * @param array $post_data Submitted subscribe data.
		 * @return void
		 */
		public function store_consent( $id, $post_data ) {
			$this->record_consent( (int) $id, $post_data, 'subscribe_form' );
		}

		/**
		 * Record a marketing-consent decision with auditable evidence.
		 *
		 * Stores the decision bit the add-ons read, plus when it was given, the
		 * exact wording and a version of it, and the submission source. On a
		 * transition into consent it signals the marketing add-ons so a held row
		 * is retried.
		 *
		 * @param int    $id        Subscriber post ID.
		 * @param array  $post_data Submitted data.
		 * @param string $source    Where the decision came from.
		 * @return bool True when the decision was written.
		 */
		private function record_consent( $id, $post_data, $source ) {
			$options   = get_option( 'cwginstock_marketing_consent_settings' );
			$is_enable = isset( $options['enable_consent'] ) ? $options['enable_consent'] : false;

			if ( ! $is_enable || (int) $id <= 0 ) {
				return false;
			}

			$id       = (int) $id;
			$granted  = self::is_affirmative( $post_data );
			$decision = $granted ? '1' : '0';
			$wording  = isset( $options['consent_text'] ) ? (string) $options['consent_text'] : '';
			$evidence = array(
				'granted'      => $granted ? 1 : 0,
				'time_gmt'     => gmdate( 'Y-m-d H:i:s' ),
				'text'         => $wording,
				'text_version' => md5( $wording ),
				'source'       => (string) $source,
			);

			$had_decision = metadata_exists( 'post', $id, self::META_KEY );
			$had_evidence = metadata_exists( 'post', $id, self::EVIDENCE_KEY );
			$was          = (string) get_post_meta( $id, self::META_KEY, true );
			$was_evidence = get_post_meta( $id, self::EVIDENCE_KEY, true );

			// The return values are not trusted: update_post_meta() also returns
			// false for an unchanged value. What counts is what was stored, so each
			// value is read back from the database.
			//
			// The evidence is written and confirmed first, and the decision only
			// after that. A save that fails part way, even when the database also
			// refuses the rollback, can then at worst leave new evidence beside the
			// earlier decision. It can never leave a new decision without the
			// evidence for it, and the add-ons honour consent only when the two
			// agree.
			update_post_meta( $id, self::EVIDENCE_KEY, $evidence );

			if ( ! self::stored_evidence_matches( $id, $evidence ) ) {
				self::restore_meta( $id, self::EVIDENCE_KEY, $had_evidence, $was_evidence );

				return false;
			}

			update_post_meta( $id, self::META_KEY, $decision );

			if ( ! self::stored_matches( $id, $decision, $evidence ) ) {
				// Decision first, so a refused evidence restore cannot strand a new
				// decision. Then the evidence, so the earlier record is whole again.
				self::restore_meta( $id, self::META_KEY, $had_decision, $was );
				self::restore_meta( $id, self::EVIDENCE_KEY, $had_evidence, $was_evidence );

				return false;
			}

			// Only on a transition into consent, so add-ons are not nudged on
			// every save.
			if ( $granted && '1' !== $was ) {
				/**
				 * Marketing consent became affirmative for a subscriber.
				 *
				 * @since 7.5.6
				 * @param int $id Subscriber post ID.
				 */
				do_action( 'ppl_bis_marketing_consent_granted', (int) $id );
			}

			return true;
		}

		/**
		 * Whether the decision and evidence now stored match what was intended.
		 *
		 * Reads past the object cache, so a write the database refused is not
		 * mistaken for a saved one.
		 *
		 * @param int    $id       Subscriber post ID.
		 * @param string $decision Intended decision, '1' or '0'.
		 * @param array  $evidence Intended evidence.
		 * @return bool
		 */
		private static function stored_matches( $id, $decision, array $evidence ) {
			if ( ! self::stored_evidence_matches( $id, $evidence ) ) {
				return false;
			}

			$stored_decision = get_post_meta( $id, self::META_KEY, false );

			return 1 === count( $stored_decision ) && (string) $stored_decision[0] === $decision;
		}

		/**
		 * Whether the evidence now stored is exactly the intended evidence.
		 *
		 * @param int   $id       Subscriber post ID.
		 * @param array $evidence Intended evidence.
		 * @return bool
		 */
		private static function stored_evidence_matches( $id, array $evidence ) {
			wp_cache_delete( $id, 'post_meta' );

			$stored_evidence = get_post_meta( $id, self::EVIDENCE_KEY, false );

			return 1 === count( $stored_evidence ) && $stored_evidence[0] === $evidence;
		}

		/**
		 * Put a meta value back to its earlier state after a failed save.
		 *
		 * @param int    $id      Subscriber post ID.
		 * @param string $key     Meta key.
		 * @param bool   $existed Whether the key existed before the save.
		 * @param mixed  $value   Earlier value.
		 * @return void
		 */
		private static function restore_meta( $id, $key, $existed, $value ) {
			if ( $existed ) {
				update_post_meta( $id, $key, $value );
			} else {
				delete_post_meta( $id, $key );
			}

			wp_cache_delete( $id, 'post_meta' );
		}

		/**
		 * Whether the submission carries an affirmative marketing-consent choice.
		 *
		 * @param array $post_data Submitted data.
		 * @return bool
		 */
		private static function is_affirmative( $post_data ) {
			$raw = isset( $post_data['marketing_consent'] ) ? $post_data['marketing_consent'] : '';

			return in_array( (string) $raw, array( '1', 'true', 'yes', 'on' ), true );
		}

		/**
		 * Grant consent for an existing subscriber who resubmitted the form, on
		 * exactly the rows duplicate detection matched, without creating a
		 * duplicate waitlist row.
		 *
		 * This path only ever grants. An unticked or missing box is not a
		 * withdrawal: the box is unchecked by default on every render, and the
		 * form sends the same value whether the box was left unticked or was not
		 * shown at all, so it cannot express an intentional opt-out. A stored
		 * consent is therefore never lowered here. Marketing consent is withdrawn
		 * through the marketing platform's own unsubscribe link, and leaving the
		 * waitlist goes through the normal cancellation path.
		 *
		 * @param bool  $updated        Whether a preference was updated so far.
		 * @param int[] $subscriber_ids Rows matched by is_already_subscribed().
		 * @param array $post_data      Submitted data.
		 * @return bool True when at least one matched row was updated.
		 */
		public function update_existing_consent( $updated, $subscriber_ids = array(), $post_data = array() ) {
			$options   = get_option( 'cwginstock_marketing_consent_settings' );
			$is_enable = isset( $options['enable_consent'] ) ? $options['enable_consent'] : false;

			if ( ! $is_enable || ! is_array( $post_data ) || ! self::is_affirmative( $post_data ) ) {
				return (bool) $updated;
			}

			$email = isset( $post_data['user_email'] ) ? sanitize_email( (string) $post_data['user_email'] ) : '';

			if ( '' === $email ) {
				return (bool) $updated;
			}

			$wording = isset( $options['consent_text'] ) ? (string) $options['consent_text'] : '';

			foreach ( array_unique( array_map( 'intval', (array) $subscriber_ids ) ) as $row_id ) {
				if ( $row_id <= 0 || 'cwginstocknotifier' !== get_post_type( $row_id ) ) {
					continue;
				}

				// Defensive: a matched row must belong to the submitted address.
				if ( 0 !== strcasecmp( (string) get_post_meta( $row_id, 'cwginstock_subscriber_email', true ), $email ) ) {
					continue;
				}

				// Already granted against the current wording: nothing changes, so
				// the original grant evidence stands and no update is reported.
				$evidence = get_post_meta( $row_id, self::EVIDENCE_KEY, true );
				$version  = is_array( $evidence ) && isset( $evidence['text_version'] ) ? (string) $evidence['text_version'] : '';

				if ( '1' === (string) get_post_meta( $row_id, self::META_KEY, true ) && md5( $wording ) === $version ) {
					continue;
				}

				if ( $this->record_consent( $row_id, $post_data, 'subscribe_form_resubmit' ) ) {
					$updated = true;
				}
			}

			return (bool) $updated;
		}

		public function default_values() {
			$get_option = get_option( 'cwginstock_marketing_consent_settings', array() );

			if ( ! isset( $get_option['consent_text'] ) ) {
				$get_option['consent_text'] = 'Yes, I would also like to receive marketing emails. You can unsubscribe at any time.';
			}

			if ( ! isset( $get_option['enable_consent'] ) ) {
				$get_option['enable_consent'] = 0;
			}

			add_option( 'cwginstock_marketing_consent_settings', $get_option );
		}

		public function sanitize_data( $input ) {
			$textarea_field = array( 'consent_text' );

			if ( is_array( $input ) && ! empty( $input ) ) {
				foreach ( $input as $key => $value ) {
					if ( ! is_array( $value ) ) {
						if ( in_array( $key, $textarea_field, true ) ) {
							$input[ $key ] = $this->api->sanitize_textarea_field( $value );
						} else {
							$input[ $key ] = $this->api->sanitize_text_field( $value );
						}
					}
				}
			}

			return $input;
		}
	}

	$instock_marketing_consent = new CWG_Instock_Marketing_Consent();
}
