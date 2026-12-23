<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\DNSCheckValidation;
use Egulias\EmailValidator\Validation\MultipleValidationWithAnd;
use Egulias\EmailValidator\Validation\RFCValidation;

if ( ! class_exists( 'CWG_Instock_Ajax' ) ) {

	class CWG_Instock_Ajax {

		public function __construct() {
			add_action( 'rest_api_init', array( $this, 'register_rest_route' ) );
			add_action( 'wp_ajax_cwginstock_product_subscribe', array( $this, 'perform_ajax_subscription' ) );
			add_action( 'wp_ajax_nopriv_cwginstock_product_subscribe', array( $this, 'perform_ajax_subscription' ) );
			add_action( 'cwginstock_ajax_data', array( $this, 'perform_action_on_ajax_data' ), 10, 2 );
			add_action( 'cwginstock_after_insert_subscriber', array( $this, 'perform_action_after_insertion' ), 10, 2 );
			add_action( 'wp_ajax_woocommerce_json_search_tags', array( $this, 'json_search_tags' ) );
			add_action( 'wp_ajax_cwg_trigger_popup_ajax', array( $this, 'cwg_ajax_verification' ) );
			add_action( 'wp_ajax_nopriv_cwg_trigger_popup_ajax', array( $this, 'cwg_ajax_verification' ) );
		}

		public function perform_ajax_subscription() {
			if ( function_exists( 'cwg_instock_apply_request_language' ) ) {
				cwg_instock_apply_request_language();
			}

			$this->ajax_subscription();
		}

		public function ajax_subscription( $perform_security = true, $rest_api = false ) {
			if ( isset( $_POST ) ) {
				$obj         = new CWG_Instock_API();
				$array_error = array(
					'msg'  => '-1',
					'code' => 'cwg_nonce_verify_failed',
				);
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$post_data         = CWG_Instock_Signup_Guard::clean( $obj->post_data_validation( $_REQUEST ) );
				$product_id        = $post_data['product_id'];
				$get_option        = get_option( 'cwginstocksettings' );
				$check_is_security = '' != $post_data['security'] ? 'yes' : 'no';
				if ( 'no' == $check_is_security ) {
					// block ajax request as it may be a bot
					return $this->refuse( $array_error, $rest_api );
				}

				// The account is always the one that is logged in, never a posted value.
				$post_data['user_id'] = get_current_user_id();

				// With a captcha that is checked on the server the nonce is ignored, because
				// a cached page can carry an old one. In every other case, including a captcha
				// that is only half set up, the nonce has to be valid.
				if ( CWG_Instock_Bot_Protection::is_verified_on_server() ) {
					if ( ! $this->is_captcha_solved( $post_data, $get_option ) ) {
						return $this->refuse( $array_error, $rest_api );
					}
				} elseif ( $perform_security && ! check_ajax_referer( 'codewoogeek-product_id-' . $product_id, 'security', false ) && ! wp_verify_nonce( $post_data['security'], 'codewoogeek-product_id-' . $product_id ) ) {
					return $this->refuse( $array_error, $rest_api );
				}

				if ( ! CWG_Instock_API::can_sign_up_for( $product_id, $post_data['variation_id'] ) ) {
					return $this->refuse( array( 'msg' => __( 'This product is not available for stock alerts.', 'back-in-stock-notifier-for-woocommerce' ) ), $rest_api );
				}

				if ( ! CWG_Instock_Signup_Guard::is_name_allowed( $post_data['subscriber_name'] ) ) {
					return $this->refuse( array( 'msg' => __( 'Please enter your name without a web address.', 'back-in-stock-notifier-for-woocommerce' ) ), $rest_api );
				}

				// validate email address in php level
				$validator           = new EmailValidator();
				$multipleValidations = new MultipleValidationWithAnd(
					array(
						new RFCValidation(),
						new DNSCheckValidation(),
					)
				);

				$is_email_valid = $validator->isValid( $post_data['user_email'], $multipleValidations );
				if ( ! $is_email_valid ) {
					$get_option        = get_option( 'cwginstocksettings' );
					$email_valid_error = isset( $get_option['invalid_email_error'] ) && '' != $get_option['invalid_email_error'] ? $get_option['invalid_email_error'] : __( 'Please Enter Valid Email Address', 'back-in-stock-notifier-for-woocommerce' );
					wp_send_json( array( 'msg' => $email_valid_error ), 403 );
				}

				if ( CWG_Instock_Signup_Guard::is_limit_reached( $post_data['user_email'] ) ) {
					return $this->refuse( array( 'msg' => __( 'Too many signups in a short time. Please try again in an hour.', 'back-in-stock-notifier-for-woocommerce' ) ), $rest_api );
				}

				/**
				 * Action for success subscription
				 *
				 * @since 1.0.0
				 */
				do_action( 'cwginstock_ajax_data', $post_data, $rest_api );
				$success_msg     = __( 'You have successfully subscribed, we will inform you when this product back in stock', 'back-in-stock-notifier-for-woocommerce' );
				$success         = isset( $get_option['success_subscription'] ) && $get_option['success_subscription'] ? $get_option['success_subscription'] : $success_msg;
				$success_message = "<div class='cwginstocksuccess' style='color:green;'>$success</div>";
				/**
				 * Filter for HTML success subscription
				 *
				 * @since 1.0.0
				 */
				$success_message = apply_filters( 'cwginstock_success_subscription_html', $success_message, $success, $post_data );
				$array_success   = array( 'msg' => $success_message );
				if ( ! $rest_api ) {
					wp_send_json( $array_success, 200 );
				} else {
					return array(
						'msg'    => $array_success,
						'status' => 200,
					);
				}
			}
			die();
		}

		/**
		 * Refuse a signup: ends an AJAX request, or returns the response data for
		 * the REST route. The form shows the message of a 403 response.
		 *
		 * @since 7.6.1
		 * @param array $data     Response data.
		 * @param bool  $rest_api Whether this is the REST route.
		 * @return array
		 */
		private function refuse( $data, $rest_api ) {
			if ( ! $rest_api ) {
				wp_send_json( $data, 403 );
			}

			return array(
				'msg'    => $data,
				'status' => 403,
			);
		}

		/**
		 * Ask the captcha service whether the submitted answer is right.
		 *
		 * @since 7.6.1
		 * @param array $post_data Submitted data.
		 * @param array $options   Plugin settings.
		 * @return bool
		 */
		private function is_captcha_solved( $post_data, $options ) {
			if ( 'recaptcha' == CWG_Instock_Bot_Protection::get_bot_protection_type() ) {
				$response = $this->verify_recaptcha_client_response( $post_data, $options );
			} else {
				$response = $this->verify_turnstile_client_response( $post_data, $options );
			}
			if ( is_wp_error( $response ) ) {
				return false;
			}
			$body = json_decode( wp_remote_retrieve_body( $response ) );

			return is_object( $body ) && ! empty( $body->success );
		}

		public function perform_action_on_ajax_data( $post_data, $rest_api ) {
			$get_email    = $post_data['user_email'];
			$get_user_id  = $post_data['user_id'];
			$product_id   = $post_data['product_id'];
			$variation_id = $post_data['variation_id'];

			$obj = new CWG_Instock_API( $product_id, $variation_id, $get_email, $get_user_id );

			$check_is_already_subscribed = $obj->is_already_subscribed();

			if ( ! $check_is_already_subscribed ) {
				/**
				 * Filter for insert subscriber
				 *
				 * @since 1.0.0
				 */
				if ( apply_filters( 'cwginstocknotifier_insert_subscriber', true, $post_data ) ) {
					$id = $obj->insert_subscriber();
					if ( $id ) {
						$obj->insert_data( $id );
						/**
						 * Filter for insert custom meta data
						 *
						 * @since 1.0.0
						 */
						$custom_datas = apply_filters( 'cwginstocknotifier_insert_custom_meta_data', array( 'subscriber_name', 'subscriber_phone', 'subscriber_phone_meta' ) );
						$obj->insert_custom_data( $id, $post_data, $custom_datas );
						$get_count = $obj->get_subscribers_count( $product_id, 'cwg_subscribed' );
						update_post_meta( $product_id, 'cwg_total_subscribers', $get_count );
						/**
						 * Actions after a subscriber is inserted
						 *
						 * @since 1.0.0
						 */
						do_action( 'cwginstock_after_insert_subscriber', $id, $post_data );
						// logger
						$logger = new CWG_Instock_Logger( 'success', "Subscriber #$get_email successfully subscribed - #$id" );
						$logger->record_log();
					}
				} else {
					/**
					 * Double opt-in
					 *
					 * @since 1.9
					 */
					do_action( 'cwginstocknotifier_double_optin', $post_data );
				}
			} else {
				// The exact rows duplicate detection matched, keyed on the same
				// effective product or variation ID and status, so a preference
				// update can only ever touch the subscription being resubmitted.
				$subscriber_ids = array_values( array_unique( array_map( 'intval', (array) $check_is_already_subscribed ) ) );

				/**
				 * Let an existing subscriber update an optional preference, such as
				 * marketing consent, on a resubmission, without creating a
				 * duplicate waitlist row. Callbacks receive the matched rows and
				 * return true only when they verifiably changed one of them.
				 *
				 * @since 7.5.7
				 * @param bool  $updated        Whether a preference was updated so far.
				 * @param int[] $subscriber_ids Rows matched by is_already_subscribed().
				 * @param array $post_data      Submitted data.
				 */
				$preference_updated = (bool) apply_filters( 'cwginstock_already_subscribed_update_preferences', false, $subscriber_ids, $post_data );

				/**
				 * A resubmission for an email already on this product's waitlist.
				 *
				 * @since 7.5.6
				 * @since 7.5.7 Also passes the matched subscriber IDs.
				 * @param array $post_data      Submitted data.
				 * @param int[] $subscriber_ids Rows matched by is_already_subscribed().
				 */
				do_action( 'cwginstock_already_subscribed', $post_data, $subscriber_ids );

				if ( $preference_updated ) {
					$updated_msg = __( 'Your stock alert is already registered. Your email preference has been updated.', 'back-in-stock-notifier-for-woocommerce' );
					$updated     = "<div class='cwginstocksuccess' style='color:green;'>" . esc_html( $updated_msg ) . '</div>';
					/**
					 * Filter the HTML shown when an existing subscriber's preference was updated.
					 *
					 * @since 7.5.7
					 * @param string $updated     Message HTML.
					 * @param string $updated_msg Plain message.
					 * @param array  $post_data   Submitted data.
					 */
					$updated     = apply_filters( 'cwginstock_preference_updated_html', $updated, $updated_msg, $post_data );
					$updated_res = array( 'msg' => $updated );

					if ( ! $rest_api ) {
						wp_send_json( $updated_res, 200 );
					} else {
						echo wp_json_encode( $updated_res );
						die();
					}
				}

				$get_option      = get_option( 'cwginstocksettings' );
				$already_sub_msg = __( 'Seems like you have already subscribed to this product', 'back-in-stock-notifier-for-woocommerce' );
				$error           = isset( $get_option['already_subscribed'] ) && $get_option['already_subscribed'] ? $get_option['already_subscribed'] : $already_sub_msg;
				$raw_error       = $error;
				$error           = "<div class='cwginstockerror' style='color:red;'>$error</div>";
				/**
				 * Filter for HTML error subscription
				 *
				 * @since 1.0.0
				 */
				$error     = apply_filters( 'cwginstock_error_subscription_html', $error, $raw_error, $post_data );
				$error_msg = array( 'msg' => $error );

				if ( ! $rest_api ) {
					wp_send_json( $error_msg, 200 );
				} else {
					echo wp_json_encode( $error_msg );
					die();
				}
			}
		}

		// perform some action after insertion of subscriber

		public function perform_action_after_insertion( $id, $post_data ) {
			// send mail
			// settings data
			$option     = get_option( 'cwginstocksettings' );
			$is_enabled = isset( $option['enable_success_sub_mail'] ) ? $option['enable_success_sub_mail'] : 0;
			$get_email  = $post_data['user_email'];

				$mailer = new CWG_Instock_Subscription( $id );
				$status = $mailer->send();
			if ( $status ) {
				$logger = new CWG_Instock_Logger( 'success', "Mail sent to #$get_email for successful subscription - #$id" );
				$logger->record_log();
			} elseif ( 'disabled' === $mailer->get_last_send_status() ) {
				// Email disabled, nothing was attempted.
				$logger = new CWG_Instock_Logger( 'info', "Subscription email notification is disabled - confirmation mail skipped for #$get_email - #$id" );
				$logger->record_log();
			} else {
				$logger = new CWG_Instock_Logger( 'error', "Failed to send mail to #$get_email for successful subscription - #$id" );
				$logger->record_log();
			}

		}

		private function verify_recaptcha_client_response( $post, $options ) {
			$verify_url = 'https://www.google.com/recaptcha/api/siteverify';
			$site_key   = CWG_Instock_Bot_Protection::get_secret_key();
			$gresponse  = $post['security'];
			$args       = array(
				'body' => array(
					'secret'   => $site_key,
					'response' => $gresponse,
				),
			);
			$response   = wp_remote_post( $verify_url, $args );
			return $response;
		}

		private function verify_turnstile_client_response( $post, $options ) {
			// Server side check of the Turnstile token (opt in service, see readme).
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
			$verify_url = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
			$secret_key = CWG_Instock_Bot_Protection::get_turnstile_secret_key();
			$tresponse  = $post['security'];
			$args       = array(
				'body' => array(
					'secret'   => $secret_key,
					'response' => $tresponse,
				),
			);
			$response   = wp_remote_post( $verify_url, $args );
			return $response;
		}

		public static function json_search_tags() {
			ob_start();

			check_ajax_referer( 'search-tags', 'security' );

			if ( ! current_user_can( 'edit_products' ) ) {
				wp_die( -1 );
			}

			$search_text = isset( $_GET['term'] ) ? sanitize_text_field( wp_unslash( $_GET['term'] ) ) : '';

			if ( ! $search_text ) {
				wp_die();
			}

			$found_tags = array();
			$args       = array(
				'taxonomy'   => array( 'product_tag' ),
				'orderby'    => 'id',
				'order'      => 'ASC',
				'hide_empty' => true,
				'fields'     => 'all',
				'name__like' => $search_text,
			);

			$terms = get_terms( $args );

			if ( $terms ) {
				foreach ( $terms as $term ) {
					$term->formatted_name         = '';
					$term->formatted_name        .= $term->name . ' (' . $term->count . ')';
					$found_tags[ $term->term_id ] = $term;
				}
			}
			/**
			 * Filter for search tags
			 *
			 * @since 1.0.0
			 */
			// Same filter name as the WooCommerce tag search this handler mirrors.
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			wp_send_json( apply_filters( 'woocommerce_json_search_found_tags', $found_tags ) );
		}

		public function register_rest_route() {
			register_rest_route(
				'back-in-stock/v1/subscriber',
				'/create/',
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'ajax_submission_mode' ),
					'permission_callback' => array( $this, 'permission_callback' ),
				)
			);
		}

		public function permission_callback( $request ) {
			$nonce = $request->get_header( 'x_wp_nonce' );
			if ( empty( $nonce ) ) {
				return false;
			}
			// The route runs the subscribe handler with its own nonce check turned
			// off, so the REST nonce is verified here instead of merely being
			// present. The frontend sends a 'wp_rest' nonce in this header.
			if ( ! wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' ) ) {
				return new WP_Error(
					'cwg_nonce_verify_failed',
					__( 'Something went wrong, please try after sometime', 'back-in-stock-notifier-for-woocommerce' ),
					array( 'status' => 403 )
				);
			}
			return true;
		}

		public function ajax_submission_mode() {
			$request = $this->ajax_subscription( false, true );
			if ( isset( $request['msg'] ) && isset( $request['status'] ) ) {
				return new WP_REST_Response( $request['msg'], $request['status'] );
			}
		}

		public function cwg_ajax_verification() {
			// The popup form is built here, so the visitor's language has to be
			// applied before any string is produced.
			if ( function_exists( 'cwg_instock_apply_request_language' ) ) {
				cwg_instock_apply_request_language();
			}

			if ( ! isset( $_POST['security'] ) || ( isset( $_POST['security'] ) && ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['security'] ) ), 'cwg_trigger_popup_ajax' ) ) ) {
				if ( '1' == CWG_Instock_Bot_Protection::is_recaptcha_enabled() && CWG_Instock_Bot_Protection::is_recaptcha_v3() ) {
					$verify_gresponse = $this->verify_recaptcha_client_response( $_REQUEST, false );
					if ( is_wp_error( $verify_gresponse ) ) {
						esc_html_e( 'Unable to verify details, please try again after some time', 'back-in-stock-notifier-for-woocommerce' );
					} else {
						$gresponse_body   = json_decode( wp_remote_retrieve_body( $verify_gresponse ) );
						$gresponse_status = is_object( $gresponse_body ) && ! empty( $gresponse_body->success );
						if ( ! $gresponse_status || ! $this->can_open_popup() ) {
							esc_html_e( 'Unable to verify details, please try again after some time', 'back-in-stock-notifier-for-woocommerce' );
						} else {
							echo do_shortcode( $this->subscribe_form_shortcode( $_POST ) );
						}
					}
				} else {
					esc_html_e( 'Unable to verify details, please try again after some time', 'back-in-stock-notifier-for-woocommerce' );
				}
			} elseif ( ! $this->can_open_popup() ) {
				esc_html_e( 'Unable to verify details, please try again after some time', 'back-in-stock-notifier-for-woocommerce' );
			} else {
				echo do_shortcode( $this->subscribe_form_shortcode( $_POST ) );
			}
			die();
		}

		/**
		 * Whether the visitor may open the signup popup for the requested product.
		 *
		 * @since 7.6.1
		 * @return bool
		 */
		private function can_open_popup() {
			// Called after the request was verified, and only reads two IDs.
			// phpcs:disable WordPress.Security.NonceVerification.Missing
			$product_id   = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
			$variation_id = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0;
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			return CWG_Instock_API::can_sign_up_for( $product_id, $variation_id );
		}

		private function subscribe_form_shortcode( $post ) {

			$product_id   = (int) ( isset( $post['product_id'] ) ? sanitize_text_field( $post['product_id'] ) : '' );
			$variation_id = (int) ( isset( $post['variation_id'] ) ? sanitize_text_field( $post['variation_id'] ) : '' );
			$shortcode    = "[cwginstock_subscribe_form product_id='" . $product_id . "' variation_id='" . $variation_id . "']";
			return $shortcode;
		}

	}

	new CWG_Instock_Ajax();
}
