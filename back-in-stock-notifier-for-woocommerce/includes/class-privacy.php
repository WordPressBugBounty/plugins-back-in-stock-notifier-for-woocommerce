<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'CWG_Instock_Notifier_Privacy' ) ) {

	class CWG_Instock_Notifier_Privacy {

		public function __construct() {
			add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_instock_notifier_exporter' ) );
			add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_instock_notifier_eraser' ) );
		}

		public function register_instock_notifier_exporter( $exporters ) {
			$exporters['back-in-stock-notifier'] = array(
				'exporter_friendly_name' => _x( 'Back In Stock Notifier', 'GDPR Privacy', 'back-in-stock-notifier-for-woocommerce' ),
				'callback' => array( $this, 'back_in_stock_notifier_exporter' ),
			);
			return $exporters;
		}

		public function register_instock_notifier_eraser( $erasers ) {
			$erasers['back-in-stock-notifier'] = array(
				'eraser_friendly_name' => _x( 'Back In Stock Notifier', 'GDPR Privacy', 'back-in-stock-notifier-for-woocommerce' ),
				'callback' => array( $this, 'back_in_stock_notifier_eraser' ),
			);
			return $erasers;
		}

		/**
		 * Entries handled per request of the WordPress privacy tools.
		 */
		const EXPORT_BATCH = 100;
		const ERASE_BATCH  = 50;

		/**
		 * Subscriber entries that belong to an email address, in every status,
		 * including Trash and statuses of an add-on that is switched off.
		 *
		 * The address has to match exactly, apart from upper and lower case. The
		 * title repeats the address, and only counts when the entry itself has
		 * none, or had it removed by an earlier erase request.
		 *
		 * @since 7.6.1
		 * @param string $email_address Email address.
		 * @param int    $limit         Number of entries.
		 * @param int    $offset        Entries to skip.
		 * @return int[]
		 */
		private function get_entries( $email_address, $limit, $offset = 0 ) {
			global $wpdb;

			$email_address = trim( (string) $email_address );
			$anon_email    = wp_privacy_anonymize_data( 'email' );
			if ( ! is_email( $email_address ) || 0 === strcasecmp( $email_address, $anon_email ) ) {
				return array();
			}

			// The binary comparison is needed because the database treats accented
			// and plain letters as equal.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
					LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'cwginstock_subscriber_email'
					WHERE p.post_type = 'cwginstocknotifier'
					AND (
						CAST( LOWER( m.meta_value ) AS BINARY ) = CAST( LOWER( %s ) AS BINARY )
						OR (
							CAST( LOWER( p.post_title ) AS BINARY ) = CAST( LOWER( %s ) AS BINARY )
							AND ( m.meta_value IS NULL OR m.meta_value IN ( '', %s ) )
						)
					)
					ORDER BY p.ID ASC LIMIT %d OFFSET %d",
					$email_address,
					$email_address,
					$anon_email,
					$limit,
					$offset
				)
			);

			return array_map( 'intval', $ids );
		}

		public function back_in_stock_notifier_exporter( $email_address, $page = 1 ) {
			$page         = max( 1, (int) $page );
			$to_be_export = array();
			$ids          = $this->get_entries( $email_address, self::EXPORT_BATCH, ( $page - 1 ) * self::EXPORT_BATCH );
			foreach ( $ids as $id ) {
				$each_post = get_post( $id );
				if ( ! $each_post ) {
					continue;
				}
				$to_be_export[] = array(
					'group_id' => 'back_in_stock_notifier',
					'group_label' => _x( 'Back In Stock Notifier Lists', 'GDPR privacy', 'back-in-stock-notifier-for-woocommerce' ),
					'item_id' => 'back_in_stock_notifier-' . $id,
					'data' => $this->data_to_export( $each_post ),
				);
			}
			return array(
				'data' => $to_be_export,
				'done' => count( $ids ) < self::EXPORT_BATCH,
			);
		}

		public function back_in_stock_notifier_eraser( $email_address, $page = 1 ) {
			$removed = 0;
			// Erased entries no longer match the address, so every request starts
			// at the first one that is left, whatever page is asked for.
			$ids = $this->get_entries( $email_address, self::ERASE_BATCH );
			foreach ( $ids as $id ) {
				if ( $this->erase_entry( $id, $email_address ) ) {
					$removed++;
				}
			}

			$retained = $removed < count( $ids );
			$messages = array();
			if ( $retained ) {
				$messages[] = __( 'Some back in stock subscriptions could not be erased.', 'back-in-stock-notifier-for-woocommerce' );
			}

			return array(
				'items_removed' => $removed > 0,
				'items_retained' => $retained,
				'messages' => $messages,
				// Stop as well when nothing could be erased, instead of asking forever.
				'done' => count( $ids ) < self::ERASE_BATCH || 0 === $removed,
			);
		}

		/**
		 * Remove the personal data from one entry. The entry itself stays, without
		 * a person attached, so the product's numbers remain right.
		 *
		 * @since 7.6.1
		 * @param int    $id            Subscriber post ID.
		 * @param string $email_address Address the request is for.
		 * @return bool
		 */
		private function erase_entry( $id, $email_address ) {
			$anon_email = wp_privacy_anonymize_data( 'email', $email_address );
			$waiting    = array( 'cwg_subscribed', 'cwg_queued', 'cwg_doubleoptin' );
			$status     = get_post_status( $id );

			update_post_meta( $id, 'cwginstock_subscriber_email', $anon_email );
			update_post_meta( $id, 'cwginstock_user_id', 0 );
			$personal_keys = array(
				'cwginstock_subscriber_name',
				'cwginstock_subscriber_phone',
				'cwginstock_subscriber_phone_meta',
				CWG_Instock_Marketing_Consent::META_KEY,
				CWG_Instock_Marketing_Consent::EVIDENCE_KEY,
				'_wp_desired_post_slug',
			);
			foreach ( $personal_keys as $key ) {
				delete_post_meta( $id, $key );
			}
			$this->erase_coupon_address( $id, $email_address, $anon_email );

			// Nobody is waiting any more, so no email is attempted on a restock, not
			// even after the entry is restored from Trash.
			if ( in_array( get_post_meta( $id, '_wp_trash_meta_status', true ), $waiting, true ) ) {
				update_post_meta( $id, '_wp_trash_meta_status', 'cwg_unsubscribed' );
			}

			// The title and the slug are made from the email address too.
			$updated = wp_update_post(
				array(
					'ID' => $id,
					'post_title' => $anon_email,
					'post_name' => 'subscriber-' . $id,
					'post_status' => in_array( $status, $waiting, true ) ? 'cwg_unsubscribed' : $status,
				)
			);
			if ( ! $updated || is_wp_error( $updated ) || $anon_email !== get_post_meta( $id, 'cwginstock_subscriber_email', true ) ) {
				return false;
			}
			update_post_meta( $id, 'cwginstock_subscriber_personal_data_deleted', 'yes' );

			$product_id = (int) get_post_meta( $id, 'cwginstock_product_id', true );
			if ( $product_id && in_array( $status, $waiting, true ) ) {
				$api = new CWG_Instock_API();
				update_post_meta( $product_id, 'cwg_total_subscribers', $api->get_subscribers_count( $product_id, 'cwg_subscribed' ) );
			}

			/**
			 * The personal data of a subscriber entry was erased. Add-ons that keep
			 * more data with an entry can remove it here.
			 *
			 * @since 7.6.1
			 * @param int $id Subscriber post ID.
			 */
			do_action( 'cwginstock_subscriber_personal_data_erased', $id );

			return true;
		}

		/**
		 * A coupon made for this entry can be locked to the address. It keeps a
		 * lock, so nobody else can use it.
		 *
		 * @param int    $id            Subscriber post ID.
		 * @param string $email_address Address the request is for.
		 * @param string $anon_email    Replacement.
		 */
		private function erase_coupon_address( $id, $email_address, $anon_email ) {
			$code      = (string) get_post_meta( $id, CWG_Instock_Auto_Coupon::CODE_META, true );
			$coupon_id = '' !== $code ? wc_get_coupon_id_by_code( $code ) : 0;
			if ( ! $coupon_id || (int) get_post_meta( $coupon_id, 'cwginstock_subscriber_id', true ) !== $id ) {
				return;
			}
			$coupon = new WC_Coupon( $coupon_id );
			$emails = $coupon->get_email_restrictions();
			if ( in_array( strtolower( $email_address ), array_map( 'strtolower', $emails ), true ) ) {
				$coupon->set_email_restrictions( array( $anon_email ) );
				$coupon->save();
			}
		}

		public function update_data( $id, $title ) {
			$args = array(
				'ID' => $id,
				'post_title' => $title,
			);
			wp_update_post( $args );
		}

		public function data_to_export( $each_post ) {
			$email          = get_post_meta( $each_post->ID, 'cwginstock_subscriber_email', true );
			$to_be_export   = array();
			$to_be_export[] = array(
				'name' => 'Created',
				'value' => $each_post->post_date,
			);
			$to_be_export[] = array(
				'name' => 'Email',
				'value' => $email ? $email : $each_post->post_title,
			);
			$to_be_export[] = array(
				'name' => 'Name',
				'value' => get_post_meta( $each_post->ID, 'cwginstock_subscriber_name', true ),
			);
			$to_be_export[] = array(
				'name' => 'Phone',
				'value' => get_post_meta( $each_post->ID, 'cwginstock_subscriber_phone', true ),
			);

			if ( metadata_exists( 'post', $each_post->ID, CWG_Instock_Marketing_Consent::META_KEY ) ) {
				$to_be_export[] = array(
					'name' => 'Marketing consent',
					'value' => '1' === (string) get_post_meta( $each_post->ID, CWG_Instock_Marketing_Consent::META_KEY, true ) ? 'Yes' : 'No',
				);
			}

			$to_be_export[] = array(
				'name' => 'Status',
				'value' => get_post_status( $each_post->ID ),
			);
			$obj            = new CWG_Instock_API();
			$product_name   = $obj->display_product_name( $each_post->ID );
			$product_id     = get_post_meta( $each_post->ID, 'cwginstock_product_id', true );
			$variation_id   = get_post_meta( $each_post->ID, 'cwginstock_variation_id', true );
			$intvariation   = intval( $variation_id );

			$to_be_export[] = array(
				'name' => 'Product ID',
				'value' => $product_id,
			);

			$to_be_export[] = array(
				'name' => 'Variation ID',
				'value' => $intvariation,
			);

			$to_be_export[] = array(
				'name' => 'Product Name',
				'value' => $product_name,
			);

			return $to_be_export;
		}

	}

	new CWG_Instock_Notifier_Privacy();
}
