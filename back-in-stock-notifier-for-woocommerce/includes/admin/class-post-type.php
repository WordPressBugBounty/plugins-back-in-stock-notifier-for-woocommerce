<?php
/*
 * Manage Post Type
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Public function, class, hook and template variable names below are part of the
// plugin's published API (themes and add-ons use them), so they keep their names.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

if ( ! class_exists( 'CWG_Instock_Post_Type' ) ) {

	class CWG_Instock_Post_Type {

		/**
		 * New subscribers since the admin's previous visit, captured when the
		 * subscriber list loads so the "since last visit" notice can use it.
		 *
		 * @var int
		 */
		private $new_since_last_visit = 0;

		/**
		 * Previous visit time (GMT mysql string) shown in the notice.
		 *
		 * @var string
		 */
		private $last_visit_time = '';

		/**
		 * Construct the Class
		 */
		public function __construct() {
			add_action( 'init', array( $this, 'register_post_type' ) );
			add_action( 'init', array( $this, 'register_post_status' ) );
			// manage columns
			add_filter( 'manage_cwginstocknotifier_posts_columns', array( $this, 'add_columns' ) );
			add_action( 'manage_cwginstocknotifier_posts_custom_column', array( $this, 'manage_columns' ), 10, 2 );
			add_filter( 'list_table_primary_column', array( $this, 'list_table_primary_column' ), 10, 2 );
			// manage sortable columns
			add_filter( 'manage_edit-cwginstocknotifier_sortable_columns', array( $this, 'sortable_columns' ) );
			// custom css
			add_action( 'admin_enqueue_scripts', array( $this, 'custom_css' ) );
			add_filter( 'post_row_actions', array( $this, 'manage_row_actions' ), 10, 2 );
			// perform admin action
			add_action( 'admin_action_cwginstock-sendmail', array( $this, 'send_manual_mail' ) );
			// Bulk action unset edit
			add_filter( 'bulk_actions-edit-cwginstocknotifier', array( $this, 'remove_from_bulk_actions' ) );
			// handle bulk actions
			add_filter( 'handle_bulk_actions-edit-cwginstocknotifier', array( $this, 'handle_bulk_actions' ), 10, 3 );
			// mark status to mail sent
			add_action( 'cwginstocknotifier_handle_action_mark_status_sent', array( $this, 'bulk_mark_status_sent' ) );
			// mark status to subscribed
			add_action( 'cwginstocknotifier_handle_action_mark_status_subscribed', array( $this, 'bulk_mark_status_subscribed' ) );
			// mark status to unsubscribed
			add_action( 'cwginstocknotifier_handle_action_mark_status_unsubscribed', array( $this, 'bulk_mark_status_unsubscribed' ) );
			// send mail in bulk
			add_action( 'cwginstocknotifier_handle_action_send_mail', array( $this, 'bulk_send_manual_email' ) );
			add_action( 'admin_menu', array( $this, 'display_subscribers_count' ), 999 );
			add_action( 'admin_notices', array( $this, 'show_new_subscribers_notice' ) );
			add_filter( 'plugin_action_links_' . CWGSTOCKPLUGINBASENAME, array( $this, 'plugin_action_links' ) );
			// add filter option in custom post type
			add_action( 'restrict_manage_posts', array( $this, 'filter_by_subscribed_products' ) );
			add_filter( 'parse_query', array( $this, 'parse_query' ) );
			// add columns in product list table
			// manage columns
			add_filter( 'manage_product_posts_columns', array( $this, 'add_subscribers_count_column' ), 999 );
			add_action( 'manage_product_posts_custom_column', array( $this, 'show_subscribers_count' ), 999, 2 );
			add_filter( 'manage_edit-product_sortable_columns', array( $this, 'subscribers_sortable_columns' ), 999 );
			add_action( 'pre_get_posts', array( $this, 'sort_total_subscribers' ), 999 );
			add_filter( 'pre_get_posts', array( $this, 'custom_search_query' ) );
			add_filter( 'wp_untrash_post_status', array( $this, 'wp_untrash_post_status' ), 10, 3 );
			add_action( 'cwginstock_manual_email_sent', array( $this, 'manual_instock_mail_sent' ), 999, 2 );
			add_filter( 'post_date_column_status', array( $this, 'alter_date_status' ), 10, 4 );
			add_filter( 'post_date_column_time', array( $this, 'alter_subscribed_date' ), 10, 2 );
			add_filter( 'pre_get_posts', array( $this, 'display_all_statuses_in_cpt' ), 10, 1 );
			add_filter( 'posts_clauses', array( $this, 'fix_mail_sent_sorting' ), 20, 2 );
			add_filter( 'posts_clauses', array( $this, 'filter_clauses_by_stock_status' ), 21, 2 );
			add_filter( 'posts_clauses', array( $this, 'filter_clauses_by_product_category' ), 22, 2 );

		}

		/**
		 * Register Post Type
		 */
		public function register_post_type() {
			$labels = array(
				'name' => _x( 'Subscribers', 'All Subscribers', 'back-in-stock-notifier-for-woocommerce' ),
				'singular_name' => _x( 'All Subscribers', 'All Subscribers', 'back-in-stock-notifier-for-woocommerce' ),
				'menu_name' => _x( 'Instock Notifier', 'Instock Notifier', 'back-in-stock-notifier-for-woocommerce' ),
				'name_admin_bar' => _x( 'Instock Notifier', 'Name in Admin Bar', 'back-in-stock-notifier-for-woocommerce' ),
				'add_new' => _x( 'Add New Subscriber', 'add new in menu', 'back-in-stock-notifier-for-woocommerce' ),
				'add_new_item' => __( 'Add New Subscriber', 'back-in-stock-notifier-for-woocommerce' ),
				'new_item' => __( 'New Subscriber', 'back-in-stock-notifier-for-woocommerce' ),
				'edit_item' => __( 'Edit Subscriber', 'back-in-stock-notifier-for-woocommerce' ),
				'view_item' => __( 'View Subscriber', 'back-in-stock-notifier-for-woocommerce' ),
				'all_items' => __( 'All Subscribers', 'back-in-stock-notifier-for-woocommerce' ),
				'search_items' => __( 'Search Subscribers', 'back-in-stock-notifier-for-woocommerce' ),
				'parent_item_colon' => __( 'Parent:', 'back-in-stock-notifier-for-woocommerce' ),
				'not_found' => __( 'No Subscriber Found', 'back-in-stock-notifier-for-woocommerce' ),
				'not_found_in_trash' => __( 'No Subscriber found in Trash', 'back-in-stock-notifier-for-woocommerce' ),
			);

			/**
			 * Register custom post type
			 *
			 * @since 1.0.0
			 */
			$args = apply_filters(
				'cwginstock_post_type_args',
				array(
					'labels' => $labels,
					'show_ui' => true,
					'show_in_menu' => true,
					'supports' => false,
					'menu_icon' => 'data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iaXNvLTg4NTktMSI/PjxzdmcgdmVyc2lvbj0iMS4xIiBpZD0iTGF5ZXJfMSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiB4bWxuczp4bGluaz0iaHR0cDovL3d3dy53My5vcmcvMTk5OS94bGluayIgeD0iMHB4IiB5PSIwcHgiIHZpZXdCb3g9IjAgMCA0OTMuNzczIDQ5My43NzMiIHN0eWxlPSJlbmFibGUtYmFja2dyb3VuZDpuZXcgMCAwIDQ5My43NzMgNDkzLjc3MzsiIHhtbDpzcGFjZT0icHJlc2VydmUiPjxwYXRoIHN0eWxlPSJmaWxsOiM4RDk2OUU7IiBkPSJNNDc5LjI1Niw0ODUuODk2YzAsNC4zNTYtMy41MjEsNy44NzctNy44NzcsNy44NzdIMjIuMzk0Yy00LjM1NiwwLTcuODc3LTMuNTIxLTcuODc3LTcuODc3di0xMy43ODVjMC00LjM1NiwzLjUyMS03Ljg3Nyw3Ljg3Ny03Ljg3N2g0NDguOTg1YzQuMzU2LDAsNy44NzcsMy41MjEsNy44NzcsNy44NzdWNDg1Ljg5NnoiLz48cGF0aCBzdHlsZT0iZmlsbDojQUNCNUJDOyIgZD0iTTIyLjM5NCw0NjQuMjM0Yy00LjAwMSwwLTcuMTY4LDMuMDMzLTcuNjgsNi44OTJjMC41MTIsMy44NiwzLjY3OSw2Ljg5Miw3LjY4LDYuODkyaDQ0OC45ODVjNC4wMDEsMCw3LjE2OC0zLjAzMyw3LjY4LTYuODkyYy0wLjUwNC0zLjg2LTMuNjc4LTYuODkyLTcuNjgtNi44OTJIMjIuMzk0eiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNENjA5NDk7IiBkPSJNNDI0LjEyNSwxNjkuMDMxYy00Ljc1OCwwLTkuNTc4LTEuMzA4LTEzLjkwMy00LjA0OUwyNDYuODg2LDYxLjY0NUw4My41NTEsMTY0Ljk4MmMtMTIuMTcsNy42OTYtMjguMjQ3LDQuMDgtMzUuOTM1LTguMDc0Yy03LjY5Ni0xMi4xNy00LjA4LTI4LjI0Nyw4LjA4Mi0zNS45MzVMMjQ2Ljg4NiwwbDE5MS4xODEsMTIwLjk2NmMxMi4xNjIsNy42OTYsMTUuNzg1LDIzLjc3Myw4LjA4MiwzNS45MzVDNDQxLjIwMiwxNjQuNzM4LDQzMi43NjYsMTY5LjAxNSw0MjQuMTI1LDE2OS4wMzF6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0I3MDI0MzsiIGQ9Ik04My41NTEsMTY0Ljk4MkwyNDYuODg2LDYxLjY0NWwxNjMuMzM2LDEwMy4zMzdjNC4zMjQsMi43NDEsOS4xMzcsNC4wNDksMTMuOTAzLDQuMDQ5YzcuNzEyLTAuMDE2LDE1LjExNi0zLjU4NCwyMC4xODEtOS44OTNjLTEuNzU3LTIuMTUtMy43NjUtNC4xMi02LjIzMS01LjY3OUwyNDYuODg2LDMyLjQ5Mkw1NS42OTgsMTUzLjQ1OGMtMi40ODEsMS41NjctNC41MjksMy41NjgtNi4yODYsNS43NDJDNTcuNjA0LDE2OS40MDEsNzIuMjI0LDE3Mi4xNSw4My41NTEsMTY0Ljk4MnoiLz48cGF0aCBzdHlsZT0iZmlsbDojQzE3RTUyOyIgZD0iTTIyOS4xNjMsNDMyLjI3YzAsMy41MTMtMi44NDQsNi4zNzItNi4zNzIsNi4zNzJIMTE3LjM4MmMtMy41MjEsMC02LjM3Mi0yLjg1MS02LjM3Mi02LjM3MlYzMjYuODUzYzAtMy41MTMsMi44NDQtNi4zNzIsNi4zNzItNi4zNzJoMTA1LjQxN2MzLjUyMSwwLDYuMzcyLDIuODUxLDYuMzcyLDYuMzcyVjQzMi4yN0gyMjkuMTYzeiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNCNTY4NDE7IiBkPSJNMjI5LjE2MywzMjYuODUzVjQzMi4yN2MwLDMuNTEzLTIuODQ0LDYuMzcyLTYuMzcyLDYuMzcySDExNy4zODIiLz48cGF0aCBzdHlsZT0iZmlsbDojQTg2NzQzOyIgZD0iTTExMS4wMDksMzI2Ljg1M2MwLTMuNTEzLDIuODQ0LTYuMzcyLDYuMzcyLTYuMzcyaDEwNS40MTdjMy41MjEsMCw2LjM3MiwyLjg1MSw2LjM3Miw2LjM3MlY0MzIuMjdjMCwzLjUxMy0yLjg0NCw2LjM3Mi02LjM3Miw2LjM3MiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNDMTdFNTI7IiBkPSJNMzgyLjc2Myw0MzIuMjdjMCwzLjUxMy0yLjg0NCw2LjM3Mi02LjM3Miw2LjM3MkgyNzAuOTgyYy0zLjUyMSwwLTYuMzcyLTIuODUxLTYuMzcyLTYuMzcyVjMyNi44NTNjMC0zLjUxMywyLjg0NC02LjM3Miw2LjM3Mi02LjM3MmgxMDUuNDE3YzMuNTIxLDAsNi4zNzIsMi44NTEsNi4zNzIsNi4zNzJWNDMyLjI3SDM4Mi43NjN6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0I1Njg0MTsiIGQ9Ik0zODIuNzYzLDMyNi44NTNWNDMyLjI3YzAsMy41MTMtMi44NDQsNi4zNzItNi4zNzIsNi4zNzJIMjcwLjk4MiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNBODY3NDM7IiBkPSJNMjY0LjYwOSwzMjYuODUzYzAtMy41MTMsMi44NDQtNi4zNzIsNi4zNzItNi4zNzJoMTA1LjQxN2MzLjUyMSwwLDYuMzcyLDIuODUxLDYuMzcyLDYuMzcyVjQzMi4yN2MwLDMuNTEzLTIuODQ0LDYuMzcyLTYuMzcyLDYuMzcyIi8+PHBhdGggc3R5bGU9ImZpbGw6I0MxN0U1MjsiIGQ9Ik0zMDUuOTYzLDI4My45MjRjMCwzLjUxMy0yLjg0NCw2LjM3Mi02LjM3Miw2LjM3MkgxOTQuMTgyYy0zLjUyMSwwLTYuMzcyLTIuODUxLTYuMzcyLTYuMzcyVjE3OC41MDdjMC0zLjUxMywyLjg0NC02LjM3Miw2LjM3Mi02LjM3MmgxMDUuNDE3YzMuNTIxLDAsNi4zNzIsMi44NTEsNi4zNzIsNi4zNzJ2MTA1LjQxN0gzMDUuOTYzeiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNCNTY4NDE7IiBkPSJNMzA1Ljk2MywxNzguNTA3djEwNS40MTdjMCwzLjUxMy0yLjg0NCw2LjM3Mi02LjM3Miw2LjM3MkgxOTQuMTgyIi8+PHBhdGggc3R5bGU9ImZpbGw6I0E4Njc0MzsiIGQ9Ik0xODcuODA5LDE3OC41MDdjMC0zLjUxMywyLjg0NC02LjM3Miw2LjM3Mi02LjM3MmgxMDUuNDE3YzMuNTIxLDAsNi4zNzIsMi44NTEsNi4zNzIsNi4zNzJ2MTA1LjQxN2MwLDMuNTEzLTIuODQ0LDYuMzcyLTYuMzcyLDYuMzcyIi8+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PC9zdmc+',
					'capability_type' => 'post',
					'capabilities' => array(
						// Subscriber entries hold customer email addresses, so only
						// store managers may list or change them. Only the primitive
						// capabilities are mapped, WordPress derives edit_post and
						// the other per entry checks from them.
						'edit_posts' => 'manage_woocommerce',
						'edit_others_posts' => 'manage_woocommerce',
						'edit_private_posts' => 'manage_woocommerce',
						'edit_published_posts' => 'manage_woocommerce',
						'publish_posts' => 'manage_woocommerce',
						'read_private_posts' => 'manage_woocommerce',
						'delete_posts' => 'manage_woocommerce',
						'delete_others_posts' => 'manage_woocommerce',
						'delete_private_posts' => 'manage_woocommerce',
						'delete_published_posts' => 'manage_woocommerce',
						'create_posts' => 'do_not_allow', // Removes support for the "Add New" function
					),
					'map_meta_cap' => true,
				)
			);
			/**
			 * Registering post type
			 *
			 * @since 1.0.0
			 */
			do_action( 'cwginstocknotifier_register_post_type' );
			register_post_type( 'cwginstocknotifier', $args );
		}

		public function register_post_status() {
			/*
			 * (%s) is for count of specific statuses
			 */
			register_post_status(
				'cwg_mailsent',
				array(
					'label' => _x( 'Mail Sent', 'post', 'back-in-stock-notifier-for-woocommerce' ),
					'public' => false,
					'exclude_from_search' => true,
					'show_in_admin_all_list' => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count' => _n_noop( 'Mail Sent <span class="count">(%s)</span>', 'Mail Sent <span class="count">(%s)</span>', 'back-in-stock-notifier-for-woocommerce' ),
				)
			);

			register_post_status(
				'cwg_mailnotsent',
				array(
					'label' => _x( 'Failed', 'post', 'back-in-stock-notifier-for-woocommerce' ),
					'public' => false,
					'exclude_from_search' => true,
					'show_in_admin_all_list' => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count' => _n_noop( 'Failed <span class="count">(%s)</span>', 'Failed <span class="count">(%s)</span>', 'back-in-stock-notifier-for-woocommerce' ),
				)
			);

			register_post_status(
				'cwg_subscribed',
				array(
					'label' => _x( 'Subscribed', 'post', 'back-in-stock-notifier-for-woocommerce' ),
					'public' => false,
					'exclude_from_search' => true,
					'show_in_admin_all_list' => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count' => _n_noop( 'Subscribed <span class="count">(%s)</span>', 'Subscribed <span class="count">(%s)</span>', 'back-in-stock-notifier-for-woocommerce' ),
				)
			);

			register_post_status(
				'cwg_unsubscribed',
				array(
					'label' => _x( 'Unsubscribed', 'post', 'back-in-stock-notifier-for-woocommerce' ),
					'public' => false,
					'exclude_from_search' => true,
					'show_in_admin_all_list' => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count' => _n_noop( 'Unsubscribed <span class="count">(%s)</span>', 'Unsubscribed <span class="count">(%s)</span>', 'back-in-stock-notifier-for-woocommerce' ),
				)
			);

			register_post_status(
				'cwg_converted',
				array(
					'label' => _x( 'Purchased', 'post', 'back-in-stock-notifier-for-woocommerce' ),
					'public' => false,
					'exclude_from_search' => true,
					'show_in_admin_all_list' => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count' => _n_noop( 'Purchased <span class="count">(%s)</span>', 'Purchased <span class="count">(%s)</span>', 'back-in-stock-notifier-for-woocommerce' ),
				)
			);

			register_post_status(
				'cwg_queued',
				array(
					'label' => _x( 'Queued', 'post', 'back-in-stock-notifier-for-woocommerce' ),
					'public' => false,
					'exclude_from_search' => true,
					'show_in_admin_all_list' => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: count */
					'label_count' => _n_noop( 'Queued <span class="count">(%s)</span>', 'Queued <span class="count">(%s)</span>', 'back-in-stock-notifier-for-woocommerce' ),
				)
			);
		}

		/**
		 * Show a badge on the Instock Notifier menu counting NEW subscribers
		 * since this admin last opened the subscriber list. Opening the list
		 * marks them as seen and clears the badge, it returns when new
		 * subscribers arrive. Stored per user so each admin has their own count.
		 */
		public function display_subscribers_count() {
			global $menu, $pagenow, $wpdb;

			$get_option = get_option( 'cwginstocksettings' );
			if ( isset( $get_option['hide_subscribercount'] ) && '1' == $get_option['hide_subscribercount'] ) {
				return;
			}

			// Badge mode: 'new_since_visit' (default) or 'total'.
			$mode = isset( $get_option['subscriber_count_mode'] ) && '' !== $get_option['subscriber_count_mode']
				? $get_option['subscriber_count_mode']
				: 'new_since_visit';

			if ( 'total' === $mode ) {
				// Classic behaviour: always show the current subscriber total.
				$count_posts = wp_count_posts( 'cwginstocknotifier' );
				$count       = isset( $count_posts->cwg_subscribed ) ? (int) $count_posts->cwg_subscribed : 0;
				if ( 1 <= $count ) {
					foreach ( $menu as $key => $value ) {
						if ( 'edit.php?post_type=cwginstocknotifier' == $menu[ $key ][2] ) {
							// phpcs:ignore
							$menu[ $key ][0] .= ' <span class="update-plugins"><span class="plugin-count">' . $count . '</span></span>';
							return;
						}
					}
				}
				return;
			}

			$user_id = get_current_user_id();
			if ( ! $user_id ) {
				return;
			}

			$meta_key  = 'cwg_bis_subscribers_last_seen';
			$last_seen = get_user_meta( $user_id, $meta_key, true );

			// First time: start from now so existing subscribers are not counted as new.
			if ( empty( $last_seen ) ) {
				$last_seen = current_time( 'mysql', true );
				update_user_meta( $user_id, $meta_key, $last_seen );
			}

			// Are we viewing the subscriber list itself (not a submenu page)?
			// Opening it marks everything as seen and shows no badge. This only
			// reads $_GET to detect the current screen (a boolean gate); the value
			// is never used in a query, so no nonce is required. is_string() guards
			// against array input (e.g. post_type[]=) that would break sanitize_key.
			$screen_post_type = isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$screen_has_page  = isset( $_GET['page'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$on_list          = ( 'edit.php' === $pagenow && 'cwginstocknotifier' === $screen_post_type && ! $screen_has_page );

			if ( $on_list ) {
				// Capture how many are new since the previous visit (for the notice),
				// then mark everything as seen.
				// Live count for the admin menu badge; caching would show a stale number.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$this->new_since_last_visit = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cwginstocknotifier' AND post_status = 'cwg_subscribed' AND post_date_gmt > %s",
						$last_seen
					)
				);
				$this->last_visit_time = $last_seen;
				update_user_meta( $user_id, $meta_key, current_time( 'mysql', true ) );
				return;
			}

			// Count new subscribers created since the list was last opened.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'cwginstocknotifier' AND post_status = 'cwg_subscribed' AND post_date_gmt > %s",
					$last_seen
				)
			);

			if ( 1 <= $count ) {
				foreach ( $menu as $key => $value ) {
					if ( 'edit.php?post_type=cwginstocknotifier' == $menu[ $key ][2] ) {
						// Standard WordPress menu count bubble.
						// phpcs:ignore
						$menu[ $key ][0] .= ' <span class="update-plugins"><span class="plugin-count">' . $count . '</span></span>';
						return;
					}
				}
			}
		}

		/**
		 * On the subscriber list, show how many subscribers arrived since the
		 * admin's previous visit, with that visit's date and time. Nothing is
		 * shown when there are none, so it never adds noise.
		 */
		public function show_new_subscribers_notice() {
			// Only populated when the current request is the subscriber list.
			if ( $this->new_since_last_visit < 1 || empty( $this->last_visit_time ) ) {
				return;
			}

			$timestamp = strtotime( $this->last_visit_time . ' UTC' );
			if ( ! $timestamp ) {
				return;
			}

			$date_format = get_option( 'date_format' );
			$time_format = get_option( 'time_format' );
			$date_format = $date_format ? $date_format : 'Y-m-d';
			$time_format = $time_format ? $time_format : 'H:i';
			$exact       = wp_date( $date_format . ' ' . $time_format, $timestamp );

			// Friendly relative time reads better than an exact minute stamp.
			$ago = human_time_diff( $timestamp, time() );

			$count   = (int) $this->new_since_last_visit;
			$message = sprintf(
				/* translators: 1: number of new subscribers, 2: human readable time such as "2 hours" */
				_n(
					'%1$s new subscriber joined since your last visit, about %2$s ago.',
					'%1$s new subscribers joined since your last visit, about %2$s ago.',
					$count,
					'back-in-stock-notifier-for-woocommerce'
				),
				number_format_i18n( $count ),
				$ago
			);

			$view_url = admin_url( 'edit.php?post_type=cwginstocknotifier&post_status=cwg_subscribed' );
			$cta      = __( 'Review subscribers', 'back-in-stock-notifier-for-woocommerce' );

			/* translators: %s: exact date and time of the previous visit */
			$tooltip = sprintf( __( 'Your last visit: %s', 'back-in-stock-notifier-for-woocommerce' ), $exact );

			printf(
				'<div class="notice notice-info is-dismissible cwg-new-subscribers-notice"><p><span class="dashicons dashicons-bell" style="color:#2271b1;vertical-align:middle;"></span> <strong title="%s" style="cursor:help;">%s</strong> <a href="%s" style="margin-left:6px;">%s &rarr;</a></p></div>',
				esc_attr( $tooltip ),
				esc_html( $message ),
				esc_url( $view_url ),
				esc_html( $cta )
			);
		}

		public function add_columns( $columns ) {
			$newcolumns['cb'] = $columns['cb'];
			//phpcs:ignore PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
			$newcolumns['cwgimage']       = "<img width='16' height='16' src='data:image/svg+xml;base64,PD94bWwgdmVyc2lvbj0iMS4wIiBlbmNvZGluZz0iaXNvLTg4NTktMSI/PjxzdmcgdmVyc2lvbj0iMS4xIiBpZD0iTGF5ZXJfMSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIiB4bWxuczp4bGluaz0iaHR0cDovL3d3dy53My5vcmcvMTk5OS94bGluayIgeD0iMHB4IiB5PSIwcHgiIHZpZXdCb3g9IjAgMCA1MTIuMDAxIDUxMi4wMDEiIHN0eWxlPSJlbmFibGUtYmFja2dyb3VuZDpuZXcgMCAwIDUxMi4wMDEgNTEyLjAwMTsiIHhtbDpzcGFjZT0icHJlc2VydmUiPjxwYXRoIHN0eWxlPSJmaWxsOiM2OTRCNEI7IiBkPSJNODguMjIyLDE1OS42MzJjLTgyLjE0MiwwLTczLjAzNCw5OS44OS03Mi42NTksMTcyLjI3N2MwLjAxNCwyLjczNCwxLjQ0Niw1LjE5OCwzLjc4OCw2LjYxYzkuMTAyLDUuNDg3LDM0LjEsMTguMzE2LDY4Ljg3MSwxOC4zMTZzNTkuNzY5LTEyLjgyOSw2OC44NzEtMTguMzE2YzIuMzQxLTEuNDEyLDMuNzc0LTMuODc2LDMuNzg4LTYuNjFDMTYxLjI1NiwyNTkuNTIyLDE3MC4zNjQsMTU5LjYzMiw4OC4yMjIsMTU5LjYzMnoiLz48cGF0aCBzdHlsZT0iZmlsbDojNUE0MTQ2OyIgZD0iTTgyLjkzLDE1OS44MzhjLTc2LjM5NSw0LjI4My02Ny43MzMsMTAxLjI5NS02Ny4zNjcsMTcyLjA3MWMwLjAxNCwyLjczNCwxLjQ0Niw1LjE5OSwzLjc4OCw2LjYxYzkuMTAyLDUuNDg3LDM0LjEsMTguMzE2LDY4Ljg3MSwxOC4zMTZsMjAuNzU5LTE0NS4zMDgiLz48cGF0aCBzdHlsZT0iZmlsbDojNjk0QjRCOyIgZD0iTTg4LjIyMiwxNTkuNjMyYy00Ni43MDYsMC00OS45NDksNTYuNDM2LTQ5Ljk0OSw1Ni40MzZjMjYuOTIxLTQuNTQxLDQzLjQ2Myw2LjgxMSw3MC43MDgtNC41NDFMODguMjIyLDM1Ni44MzVjMzQuNzcyLDAsNTkuNzY5LTEyLjgyOSw2OC44NzEtMTguMzE2YzIuMzQxLTEuNDEyLDMuNzc0LTMuODc2LDMuNzg4LTYuNjFDMTYxLjI1NiwyNTkuNTIyLDE3MC4zNjQsMTU5LjYzMiw4OC4yMjIsMTU5LjYzMnoiLz48cGF0aCBzdHlsZT0iZmlsbDojNzg1NTUwOyIgZD0iTTE2MC44ODEsMzMxLjkwOWMwLjMyMi02Mi4yMDEsNy4wMzctMTQ0LjY1MS00My4xODMtMTY2LjYzOWMtMC44NzYsNC41NS0yLjQ2MywxNy4yNTMsMS42NjEsMjUuNDk4YzEwLjM3OSwyMC43NTksMjAuNzU5LDIwLjc1OSwzMS4xMzcsMzYuMzI3YzEwLjM3OSw1Ny4wODUtMTkuODMxLDExNy42NzQtMjkuODY1LDEyNS45MjNsMCwwYzE3Ljc3OC00LjIyOCwzMC41MjItMTAuOTE5LDM2LjQ2Mi0xNC40OTlDMTU5LjQzNCwzMzcuMTA4LDE2MC44NjcsMzM0LjY0MywxNjAuODgxLDMzMS45MDl6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U2QUY3ODsiIGQ9Ik0xNjYuODY0LDM0Ny42NTNsLTQ2LjMwNy0xOS4yOTRjLTMuODY3LTEuNjExLTYuMzg3LTUuMzktNi4zODctOS41ODF2LTEyLjU0MUg2Mi4yNzV2MTIuNTQxYzAsNC4xOTEtMi41Miw3Ljk3LTYuMzg3LDkuNTgxTDkuNTgxLDM0Ny42NTNDMy43NzksMzUwLjA3MSwwLDM1NS43NCwwLDM2Mi4wMjV2MjAuNzU5YzAsNS43MzIsNC42NDcsMTAuMzc5LDEwLjM3OSwxMC4zNzloMTU1LjY4NmM1LjczMiwwLDEwLjM3OS00LjY0NywxMC4zNzktMTAuMzc5di0yMC43NTlDMTc2LjQ0NSwzNTUuNzQsMTcyLjY2NiwzNTAuMDcxLDE2Ni44NjQsMzQ3LjY1M3oiLz48cGF0aCBzdHlsZT0iZmlsbDojRUZGMkZBOyIgZD0iTTE2Ni44NjQsMzQ3LjY1M2wtNDQuNzczLTE4LjY1NmwtMzMuODY5LDE0LjYxOGwtMzMuODY5LTE0LjYxN0w5LjU4MSwzNDcuNjU0QzMuNzc5LDM1MC4wNzEsMCwzNTUuNzQsMCwzNjIuMDI1djIwLjc1OWMwLDUuNzMyLDQuNjQ3LDEwLjM3OSwxMC4zNzksMTAuMzc5aDE1NS42ODZjNS43MzIsMCwxMC4zNzktNC42NDcsMTAuMzc5LTEwLjM3OXYtMjAuNzU5QzE3Ni40NDUsMzU1Ljc0LDE3Mi42NjYsMzUwLjA3MSwxNjYuODY0LDM0Ny42NTN6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0QyOUI2RTsiIGQ9Ik0xMTQuMTcsMzA2LjIzN0g2Mi4yNzV2MTIuNTQxYzAsNC4xOTEtMi41Miw3Ljk3LTYuMzg3LDkuNTgxbC03LjIzMiwzLjAxNEMxMDQuMDAxLDM0NS40ODUsMTE0LjE3LDMwNi4yMzcsMTE0LjE3LDMwNi4yMzd6Ii8+PGc+PHBhdGggc3R5bGU9ImZpbGw6I0U0RUFGNjsiIGQ9Ik0yNS4yOTQsMzY3LjcyOUw0LjQ2NCwzNTEuMTZDMS42NzMsMzU0LjAxNCwwLDM1Ny44NzQsMCwzNjIuMDI1djIwLjc1OWMwLDUuNzMyLDQuNjQ3LDEwLjM3OSwxMC4zNzksMTAuMzc5aDIwLjc1OXYtMTMuMjc2QzMxLjEzNywzNzUuMTU3LDI4Ljk4OCwzNzAuNjg0LDI1LjI5NCwzNjcuNzI5eiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNFNEVBRjY7IiBkPSJNMTc2LjQ0NSwzODIuNzgzdi0yMC43NTljMC00LjExOS0xLjY0NS03Ljk1Mi00LjM5Ny0xMC44bC0yMC44OTgsMTYuNTA0Yy0zLjY5MywyLjk1NC01Ljg0Myw3LjQyNy01Ljg0MywxMi4xNTd2MTMuMjc1aDIwLjc1OUMxNzEuNzk4LDM5My4xNjIsMTc2LjQ0NSwzODguNTE1LDE3Ni40NDUsMzgyLjc4M3oiLz48cGF0aCBzdHlsZT0iZmlsbDojRTRFQUY2OyIgZD0iTTg5LjAwMSwzODIuNzgzaC0xLjU1N2MtMi40MzYsMC00LjQxMS0xLjk3NS00LjQxMS00LjQxMXYtMzQuNzQ1aDEwLjM3OXYzNC43NDRDOTMuNDEyLDM4MC44MDgsOTEuNDM3LDM4Mi43ODMsODkuMDAxLDM4Mi43ODN6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U0RUFGNjsiIGQ9Ik04OC4yMjIsMzQzLjYxNkw1OC41MiwzMjEuMzRjLTEuOTA3LTEuNDMtNC42MjMtMC45NjUtNS45NDUsMS4wMThsLTUuODY5LDguODAzbDE4LjIxLDI1LjQ5NGMxLjM4NCwxLjkzOCw0LjExMiwyLjMxNyw1Ljk3MiwwLjgyOUw4OC4yMjIsMzQzLjYxNnoiLz48cGF0aCBzdHlsZT0iZmlsbDojRTRFQUY2OyIgZD0iTTg4LjIyMiwzNDMuNjE2bDI5LjcwMi0yMi4yNzZjMS45MDctMS40Myw0LjYyMy0wLjk2NSw1Ljk0NSwxLjAxOGw1Ljg2OSw4LjgwM2wtMTguMjEsMjUuNDk0Yy0xLjM4NCwxLjkzOC00LjExMiwyLjMxNy01Ljk3MiwwLjgyOUw4OC4yMjIsMzQzLjYxNnoiLz48L2c+PHBhdGggc3R5bGU9ImZpbGw6I0YwQzA4NzsiIGQ9Ik0xMTQuMTcsMjA2LjMzOUM4OC4yMjIsMjMyLjI4NiwzNy4zLDIxMS41MjcsMzcuMywyNTMuMDQzbDMuMjIyLDMwLjU4MWMwLjYyMiw2Ljg0MSw0LjU4OCwxMi45MzEsMTAuNTkxLDE2LjI2N2wyOS41NDgsMTYuNDE1YzQuNzAyLDIuNjEyLDEwLjQxOSwyLjYxMiwxNS4xMjEsMGwyOS41NDgtMTYuNDE1YzYuMDA1LTMuMzM2LDkuOTctOS40MjcsMTAuNTkxLTE2LjI2N2wzLjcyLTM2LjMyYzAuMjY1LTIuNTgyLDAuMzIxLTUuMTc5LDAuMjM0LTcuNzY5QzEzNy45MzUsMjI2LjMyNSwxMTkuMzU5LDIxNi43MTcsMTE0LjE3LDIwNi4zMzl6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U2QUY3ODsiIGQ9Ik0zNy4zLDI1My4wNDNsMy4yMjIsMzAuNTgxYzAuNjIyLDYuODQxLDQuNTg4LDEyLjkzMSwxMC41OTEsMTYuMjY3bDI5LjU0OCwxNi40MTVjMy4yNjMsMS44MTMsNy4wMDUsMi4yODIsMTAuNTY3LDEuNTc5bDAsMGMwLDAtMTQuODk3LTQuNTE1LTIzLjc2NC0yOC41MTZjLTIuNzE2LTcuMzUyLTYuNDg3LTQ2LjI3NC0zLjI0My01MS4wMzFjNi40MTItOS40MDIsNDIuMTY1LTEwLjM3OSw1Mi43MjktMjcuODIyYy0wLjUyMi0wLjY0Ny0xLjAwNC0xLjI5Ni0xLjQ0NC0xLjk0NWMtMC4wMzUtMC4wNTItMC4wNzgtMC4xMDUtMC4xMTQtMC4xNThjLTAuNDU5LTAuNjktMC44NzUtMS4zODItMS4yMjMtMi4wNzdDODguMjIyLDIzMi4yODYsMzcuMywyMTEuNTI3LDM3LjMsMjUzLjA0M3oiLz48cGF0aCBzdHlsZT0iZmlsbDojRTRFQUY2OyIgZD0iTTEyNi4xMDYsMzgyLjc4M2gtMTMuNDkzYy00Ljg3MiwwLTguODIyLDMuOTUtOC44MjIsOC44MjJ2MS41NTdoMzEuMTM3di0xLjU1N0MxMzQuOTI4LDM4Ni43MzIsMTMwLjk3OCwzODIuNzgzLDEyNi4xMDYsMzgyLjc4M3oiLz48cG9seWdvbiBzdHlsZT0iZmlsbDojRTZBRjc4OyIgcG9pbnRzPSI0NDIuNzgsMzIzLjUyNCA0NDIuNzgsMjk1LjAyMiAzNjkuNDg3LDI5NS4wMjIgMzY5LjQ4NywzMjMuNTI0IDQwNi4xMzMsMzU2LjA5OSAiLz48cGF0aCBzdHlsZT0iZmlsbDojRUZGMkZBOyIgZD0iTTQ5OS40NDMsMzM2Ljg1N2wtNTAuMzg1LTExLjg1NWMtMC43NjEtMC4xNzktMS40NjEtMC40ODMtMi4xMTUtMC44NTFsLTQwLjgxLDIzLjgwNmwtMzkuMjE4LTI0Ljk1N2MtMS4wMTYsMC45NTYtMi4yNzUsMS42NjYtMy43MDYsMi4wMDNsLTUwLjM4NSwxMS44NTVjLTcuMzU4LDEuNzMxLTEyLjU1Nyw4LjI5Ni0xMi41NTcsMTUuODU1djMxLjg5YzAsNC40OTcsMy42NDYsOC4xNDQsOC4xNDQsOC4xNDRoMTk1LjQ0N2M0LjQ5NywwLDguMTQ0LTMuNjQ2LDguMTQ0LTguMTQ0di0zMS44OUM1MTIsMzQ1LjE1Myw1MDYuOCwzMzguNTg4LDQ5OS40NDMsMzM2Ljg1N3oiLz48cGF0aCBzdHlsZT0iZmlsbDojRDI5QjZFOyIgZD0iTTM2OS40ODcsMjk1LjAyMnYzMC4wNzNjNDYuMTY1LDE2LjYzMiw3My4yOTMtMjQuOTk1LDczLjI5My0yNC45OTV2LTUuMDc4TDM2OS40ODcsMjk1LjAyMkwzNjkuNDg3LDI5NS4wMjJ6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0YwQzA4NzsiIGQ9Ik0zNTMuMiwyMDEuMzdsMy41NDksNzguMDYzYzAuMzMyLDcuMjkzLDMuOTA3LDE0LjA1NSw5Ljc0NywxOC40MzVsMTYuODM2LDEyLjYyN2M0LjIyOSwzLjE3Miw5LjM3Myw0Ljg4NiwxNC42NTgsNC44ODZoMTYuMjg3YzUuMjg2LDAsMTAuNDMtMS43MTUsMTQuNjU4LTQuODg2bDE2LjgzNi0xMi42MjdjNS44NC00LjM4LDkuNDE2LTExLjE0Myw5Ljc0Ny0xOC40MzVsMy41NDktNzguMDYzTDM1My4yLDIwMS4zN0wzNTMuMiwyMDEuMzd6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U2QUY3ODsiIGQ9Ik0zOTMuOTE4LDIxNy42NTdjMTYuMjg3LDAsNDAuNzE4LTQuMDcxLDQ2LjUxMy0xNi4yODdIMzUzLjJsMy41NDgsNzguMDYzYzAuMzMyLDcuMjkzLDMuOTA3LDE0LjA1NSw5Ljc0NywxOC40MzVsMTYuODM2LDEyLjYyN2M0LjIyOSwzLjE3Miw5LjM3Myw0Ljg4NiwxNC42NTgsNC44ODZoOC4xNDRjLTguMTQ0LDAtMjQuNDMxLTE2LjI4Ny0yNC40MzEtMzYuNjQ3YzAtOS45NTcsMC0zNi42NDYsMC00OC44NjJDMzgxLjcwMiwyMjUuODAxLDM4NS43NzQsMjE3LjY1NywzOTMuOTE4LDIxNy42NTd6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U0RUFGNjsiIGQ9Ik00ODIuMTA3LDM2Ni4zMTlsMjYuMzg1LTIzLjcwMmMyLjIxMSwyLjgsMy41MDgsNi4zMjIsMy41MDgsMTAuMDk0djMxLjg5YzAsNC40OTctMy42NDYsOC4xNDQtOC4xNDQsOC4xNDRoLTI4LjUwMnYtMTEuMjhDNDc1LjM1NCwzNzUuNjg3LDQ3Ny44MDgsMzcwLjE4MSw0ODIuMTA3LDM2Ni4zMTl6Ii8+PHBvbHlnb24gc3R5bGU9ImZpbGw6IzVCNUQ2RTsiIHBvaW50cz0iNDE2LjMxMywzOTIuNzQ1IDM5NS45NTMsMzkyLjc0NSAzOTguNDk5LDM1Ni4wOTkgNDEzLjc2OCwzNTYuMDk5ICIvPjxwYXRoIHN0eWxlPSJmaWxsOiM1MTUyNjI7IiBkPSJNNDE2LjMxMywzNDcuOTU1aC0yMC4zNnYyLjM1MmMwLDUuNDQ4LDQuNDE2LDkuODYzLDkuODYzLDkuODYzaDAuNjMyYzUuNDQ4LDAsOS44NjMtNC40MTYsOS44NjMtOS44NjN2LTIuMzUySDQxNi4zMTN6Ii8+PGc+PHBhdGggc3R5bGU9ImZpbGw6I0U0RUFGNjsiIGQ9Ik0zNjguOTE0LDMxNC40NmwzNy4yMTgsMzMuNDk2YzAsMC0xMC40MjMsNS4yNjEtMjMuMjg2LDE1Ljg2N2MtMi42NTMsMi4xODgtNi42NjcsMS4zMDEtOC4wOS0xLjgyOWwtMTcuNDg2LTM4LjQ2OGw1LjUzMi04LjI5N0MzNjQuMTgsMzEzLjE2MiwzNjcuMDY5LDMxMi43OTksMzY4LjkxNCwzMTQuNDZ6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U0RUFGNjsiIGQ9Ik00NDMuMzUxLDMxNC40NmwtMzcuMjE4LDMzLjQ5NmMwLDAsMTAuNDIzLDUuMjYxLDIzLjI4NiwxNS44NjdjMi42NTMsMi4xODgsNi42NjcsMS4zMDEsOC4wOS0xLjgyOWwxNy40ODYtMzguNDY4bC01LjUzMi04LjI5N0M0NDguMDg2LDMxMy4xNjIsNDQ1LjE5NywzMTIuNzk5LDQ0My4zNTEsMzE0LjQ2eiIvPjwvZz48cGF0aCBzdHlsZT0iZmlsbDojNzg1NTUwOyIgZD0iTTQzMC44MTgsMTc0LjM5NGwzLjgxOCwyNi45NzZjMTcuNDI1LDMuNDg1LDE5LjkzNiwzMC44MywyMC4yOTgsMzguNjQxYzAuMDY2LDEuNDE3LDAuNTE4LDIuNzg3LDEuMjg3LDMuOTc5bDYuNjQ5LDEwLjMxM2MwLDAtMi4yNzYtMTcuMDUxLDguMTQ0LTI4LjUwMkM0NzEuMDEzLDIyNS44MDEsNDc0LjU5LDE1OC4xMDcsNDMwLjgxOCwxNzQuMzk0eiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNGMEMwODc7IiBkPSJNNDY2Ljk1NCwyNTIuNTYybC00LjU5OSwxOC4zOTNjLTAuNTQ1LDIuMTc5LTIuNTAzLDMuNzA4LTQuNzQ5LDMuNzA4bDAsMGMtMi40NjksMC00LjU1MS0xLjgzOC00Ljg1OC00LjI4OGwtMi4zNTEtMTguODEyYy0wLjYyOS01LjAzMSwzLjI5NC05LjQ3NCw4LjM2My05LjQ3NGgwLjAxN0M0NjQuMjYxLDI0Mi4wODgsNDY4LjI4NCwyNDcuMjQyLDQ2Ni45NTQsMjUyLjU2MnoiLz48cGF0aCBzdHlsZT0iZmlsbDojNjk0QjRCOyIgZD0iTTM1Ny4xMDEsMTY3LjA5OWw2LjAyMyw0LjExNGMtMjcuMjMsMjAuMTA1LTIyLjE0MSw1NC41ODgtMjIuMTQxLDU0LjU4OGM4LjE0NCw4LjE0NCw4LjE0NCwyOC41MDIsOC4xNDQsMjguNTAybDguMTQ0LTguMTQ0YzAsMC0zLjE0My0yMy41MjUsMTIuMjE2LTMyLjU3NGMxNC4yNTEtOC4zOTgsMjYuNzIxLTQuMDcxLDM5LjQ0NS00LjA3MWMzNC4xMDEsMCw0My42NDUtMTIuODUyLDQxLjk5MS0yOC41MDJjLTAuODU2LTguMDk5LTEzLjIzOC0yNC45NjctNDQuNzg5LTI0LjQzMUMzOTMuMzk5LDE1Ni43OTcsMzY5LjQ4NywxNjAuNjUzLDM1Ny4xMDEsMTY3LjA5OXoiLz48cGF0aCBzdHlsZT0iZmlsbDojNUE0MTQ2OyIgZD0iTTM1NC43MjYsMjA1Ljk1MWMwLDAtNC4zMjYtMTcuMDUxLDguMzk4LTM0LjczOGMtMjcuMjMsMjAuMTA1LTIyLjE0MSw1NC41ODgtMjIuMTQxLDU0LjU4OGM4LjE0NCw4LjE0NCw4LjE0NCwyOC41MDIsOC4xNDQsMjguNTAybDguMTQ0LTguMTQ0YzAsMC0zLjE0My0yMy41MjUsMTIuMjE1LTMyLjU3NGMxNC4yNTEtOC4zOTgsMjYuNzIxLTQuMDcxLDM5LjQ0NS00LjA3MWM1LjU0NiwwLDEwLjM3OS0wLjM3MiwxNC42ODQtMS4wMDhDMzk3LjM1MywyMDkuMzg3LDM4MS44NzIsMTg5LjQ5NSwzNTQuNzI2LDIwNS45NTF6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0U2QUY3ODsiIGQ9Ik0zNDUuMzExLDI1Mi41NjJsNC41OTksMTguMzkzYzAuNTQ1LDIuMTc5LDIuNTAzLDMuNzA4LDQuNzUsMy43MDhsMCwwYzIuNDY5LDAsNC41NTEtMS44MzgsNC44NTgtNC4yODhsMi4zNTEtMTguODEyYzAuNjI5LTUuMDMxLTMuMjk0LTkuNDc0LTguMzY0LTkuNDc0aC0wLjAxN0MzNDguMDA2LDI0Mi4wODgsMzQzLjk4MSwyNDcuMjQyLDM0NS4zMTEsMjUyLjU2MnoiLz48cGF0aCBzdHlsZT0iZmlsbDojRTRFQUY2OyIgZD0iTTQ1NC45OTUsMzg0LjYwMmgtMjAuMzZjLTQuNDk3LDAtOC4xNDQsMy42NDYtOC4xNDQsOC4xNDRsMCwwaDM2LjY0NmwwLDBDNDYzLjEzOCwzODguMjQ4LDQ1OS40OTIsMzg0LjYwMiw0NTQuOTk1LDM4NC42MDJ6Ii8+PHBhdGggc3R5bGU9ImZpbGw6IzY5NEI0QjsiIGQ9Ik0yNTYuMTU1LDU3LjVjLTEzOS42NDIsMC0xMjQuMTU4LDE2OS44MTQtMTIzLjUyLDI5Mi44NzFjMC4wMjQsNC42NDcsMi40NTgsOC44MzgsNi40MzksMTEuMjM3YzE1LjQ3NCw5LjMyOCw1Ny45NywzMS4xMzcsMTE3LjA4MSwzMS4xMzdzMTAxLjYwNy0yMS44MDksMTE3LjA4MS0zMS4xMzdjMy45OC0yLjQsNi40MTUtNi41OSw2LjQzOS0xMS4yMzdDMzgwLjMxMywyMjcuMzEzLDM5NS43OTcsNTcuNSwyNTYuMTU1LDU3LjV6Ii8+PHBhdGggc3R5bGU9ImZpbGw6IzVBNDE0NjsiIGQ9Ik0yNDcuMTU3LDU3Ljg0OUMxMTcuMjg2LDY1LjEzLDEzMi4wMTEsMjMwLjA1MSwxMzIuNjM1LDM1MC4zN2MwLjAyNCw0LjY0NywyLjQ1OCw4LjgzOCw2LjQzOSwxMS4yMzdjMTUuNDc0LDkuMzI4LDU3Ljk3LDMxLjEzNywxMTcuMDgxLDMxLjEzN2wzNS4yODktMjQ3LjAyMyIvPjxwYXRoIHN0eWxlPSJmaWxsOiM2OTRCNEI7IiBkPSJNMjU2LjE1NSw1Ny41Yy03OS40LDAtODQuOTE0LDk1Ljk0Mi04NC45MTQsOTUuOTQyYzQ1Ljc2NS03LjcxOSw3My44ODYsMTEuNTc5LDEyMC4yMDMtNy43MTlsLTM1LjI4OSwyNDcuMDIzYzU5LjExMSwwLDEwMS42MDctMjEuODA5LDExNy4wODEtMzEuMTM3YzMuOTgtMi40LDYuNDE1LTYuNTksNi40MzktMTEuMjM3QzM4MC4zMTMsMjI3LjMxMywzOTUuNzk3LDU3LjUsMjU2LjE1NSw1Ny41eiIvPjxwYXRoIHN0eWxlPSJmaWxsOiM3ODU1NTA7IiBkPSJNMzc5LjY3NSwzNTAuMzcyYzAuNTQ4LTEwNS43NDIsMTEuOTYyLTI0NS45MDYtNzMuNDEtMjgzLjI4NmMtMS40ODksNy43MzYtNC4xODUsMjkuMzMxLDIuODIzLDQzLjM0OGMxNy42NDUsMzUuMjg5LDM1LjI4OSwzNS4yODksNTIuOTMzLDYxLjc1NmMxNy42NDQsOTcuMDQ1LTMzLjcxNCwyMDAuMDQ3LTUwLjc3MSwyMTQuMDY4bDAsMGMzMC4yMjItNy4xODgsNTEuODg3LTE4LjU2Miw2MS45ODUtMjQuNjQ5QzM3Ny4yMTYsMzU5LjIwOSwzNzkuNjUxLDM1NS4wMTksMzc5LjY3NSwzNTAuMzcyeiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNFNkFGNzg7IiBkPSJNMzg5Ljg0NiwzNzcuMTM3bC03OC43MjItMzIuODAxYy02LjU3NS0yLjczOS0xMC44NTgtOS4xNjQtMTAuODU4LTE2LjI4OHYtMjEuMzJoLTg4LjIyMnYyMS4zMmMwLDcuMTIzLTQuMjgzLDEzLjU0OC0xMC44NTgsMTYuMjg4bC03OC43MjIsMzIuODAxYy05Ljg2Miw0LjEwOS0xNi4yODcsMTMuNzQ2LTE2LjI4NywyNC40MzF2MzUuMjg5YzAsOS43NDQsNy45LDE3LjY0NSwxNy42NDQsMTcuNjQ1aDI2NC42NjdjOS43NDQsMCwxNy42NDQtNy45LDE3LjY0NC0xNy42NDV2LTM1LjI4OUM0MDYuMTMzLDM5MC44ODIsMzk5LjcwOCwzODEuMjQ2LDM4OS44NDYsMzc3LjEzN3oiLz48cGF0aCBzdHlsZT0iZmlsbDojQjRFMUZBOyIgZD0iTTM4OS44NDYsMzc3LjEzN2wtNzYuMTE0LTMxLjcxNGwtNTcuNTc3LDI0Ljg0OWwtNTcuNTc3LTI0Ljg0OWwtNzYuMTE0LDMxLjcxNGMtOS44NjIsNC4xMDktMTYuMjg3LDEzLjc0Ni0xNi4yODcsMjQuNDMxdjM1LjI4OWMwLDkuNzQ0LDcuOSwxNy42NDUsMTcuNjQ0LDE3LjY0NWgyNjQuNjY3YzkuNzQ0LDAsMTcuNjQ0LTcuOSwxNy42NDQtMTcuNjQ1di0zNS4yODlDNDA2LjEzMywzOTAuODgyLDM5OS43MDgsMzgxLjI0NiwzODkuODQ2LDM3Ny4xMzd6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0QyOUI2RTsiIGQ9Ik0zMDAuMjY2LDMwNi43MjhoLTg4LjIyMnYyMS4zMmMwLDcuMTIzLTQuMjgzLDEzLjU0OC0xMC44NTgsMTYuMjg4bC0xMi4yOTUsNS4xMjRDMjgyLjk3OCwzNzMuNDQ5LDMwMC4yNjYsMzA2LjcyOCwzMDAuMjY2LDMwNi43Mjh6Ii8+PGc+PHBhdGggc3R5bGU9ImZpbGw6I0EwRDJGMDsiIGQ9Ik0xNDkuMTc4LDQxMS4yNjVsLTM1LjQxMS0yOC4xNjdjLTQuNzQ0LDQuODUyLTcuNTg4LDExLjQxMy03LjU4OCwxOC40Njl2MzUuMjg5YzAsOS43NDQsNy45LDE3LjY0NCwxNy42NDQsMTcuNjQ0aDM1LjI4OXYtMjIuNTY4QzE1OS4xMSw0MjMuODkyLDE1NS40NTYsNDE2LjI4OCwxNDkuMTc4LDQxMS4yNjV6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0EwRDJGMDsiIGQ9Ik00MDYuMTMzLDQzNi44NTZ2LTM1LjI4OWMwLTcuMDAyLTIuNzk3LTEzLjUxOC03LjQ3NS0xOC4zNTlsLTM1LjUyNiwyOC4wNTdjLTYuMjc4LDUuMDIzLTkuOTMzLDEyLjYyNy05LjkzMywyMC42NjdWNDU0LjVoMzUuMjg5QzM5OC4yMzMsNDU0LjUwMSw0MDYuMTMzLDQ0Ni42MDEsNDA2LjEzMyw0MzYuODU2eiIvPjxwYXRoIHN0eWxlPSJmaWxsOiNBMEQyRjA7IiBkPSJNMjU2LjE1NSw0MzYuODU2TDI1Ni4xNTUsNDM2Ljg1NmMtNC44NzIsMC04LjgyMi0zLjk1LTguODIyLTguODIydi01Ny43NDJoMTcuNjQ0djU3Ljc0M0MyNjQuOTc3LDQzMi45MDcsMjYxLjAyNyw0MzYuODU2LDI1Ni4xNTUsNDM2Ljg1NnoiLz48cGF0aCBzdHlsZT0iZmlsbDojQTBEMkYwOyIgZD0iTTI1Ni4xNTUsMzcwLjI3MmwtNTAuNDk0LTM3Ljg3MWMtMy4yNDEtMi40MzEtNy44Ni0xLjY0LTEwLjEwNywxLjczMWwtOS45NzcsMTQuOTY2bDMwLjk1Nyw0My4zMzljMi4zNTMsMy4yOTUsNi45OTEsMy45MzgsMTAuMTUyLDEuNDA5TDI1Ni4xNTUsMzcwLjI3MnoiLz48cGF0aCBzdHlsZT0iZmlsbDojQTBEMkYwOyIgZD0iTTI1Ni4xNTUsMzcwLjI3Mmw1MC40OTQtMzcuODcxYzMuMjQxLTIuNDMxLDcuODYtMS42NCwxMC4xMDcsMS43MzFsOS45NzcsMTQuOTY2bC0zMC45NTcsNDMuMzM5Yy0yLjM1MywzLjI5NS02Ljk5MSwzLjkzOC0xMC4xNTIsMS40MDlMMjU2LjE1NSwzNzAuMjcyeiIvPjwvZz48cGF0aCBzdHlsZT0iZmlsbDojRjBDMDg3OyIgZD0iTTMwMC4yNjYsMTM2LjljLTQ0LjExMSw0NC4xMTEtMTMwLjY3OSw4LjgyMi0xMzAuNjc5LDc5LjRsNS40NzksNTEuOTg5YzEuMDU2LDExLjYyOSw3Ljc5OSwyMS45ODMsMTguMDA2LDI3LjY1M2w1MC4yMzEsMjcuOTA2YzcuOTk0LDQuNDQxLDE3LjcxMyw0LjQ0MSwyNS43MDcsMGw1MC4yMzEtMjcuOTA2YzEwLjIwNy01LjY3MiwxNi45NDktMTYuMDI1LDE4LjAwNi0yNy42NTNsNi4zMjQtNjEuNzQ1YzAuNDUtNC4zODgsMC41NDYtOC44MDMsMC4zOTctMTMuMjA4QzM0MC42NjUsMTcwLjg3OSwzMDkuMDg4LDE1NC41NDQsMzAwLjI2NiwxMzYuOXoiLz48cGF0aCBzdHlsZT0iZmlsbDojRTZBRjc4OyIgZD0iTTE2OS41ODcsMjE2LjNsNS40NzksNTEuOTg5YzEuMDU2LDExLjYyOSw3Ljc5OSwyMS45ODMsMTguMDA2LDI3LjY1M2w1MC4yMzEsMjcuOTA2YzUuNTQ3LDMuMDgxLDExLjkwOCwzLjg4LDE3Ljk2MywyLjY4NWwwLDBjMCwwLTI1LjMyNi03LjY3NC00MC4zOTgtNDguNDc3Yy00LjYxNy0xMi41LTExLjAyOC03OC42NjUtNS41MTQtODYuNzUyYzEwLjg5OS0xNS45ODUsNzEuNjgxLTE3LjY0NSw4OS42NDEtNDcuMjk4Yy0wLjg4OC0xLjEwMS0xLjcwNy0yLjIwMy0yLjQ1NS0zLjMwOGMtMC4wNjEtMC4wODktMC4xMzMtMC4xNzktMC4xOTMtMC4yNjhjLTAuNzgtMS4xNzItMS40ODgtMi4zNDgtMi4wNzktMy41M0MyNTYuMTU1LDE4MS4wMTEsMTY5LjU4NywxNDUuNzIyLDE2OS41ODcsMjE2LjN6Ii8+PHBhdGggc3R5bGU9ImZpbGw6I0EwRDJGMDsiIGQ9Ik0zMjYuNzMzLDQzNi44NTZoLTM1LjI4OWMtNC44NzIsMC04LjgyMiwzLjk1LTguODIyLDguODIydjguODIyaDUyLjkzM3YtOC44MjJDMzM1LjU1NSw0NDAuODA2LDMzMS42MDUsNDM2Ljg1NiwzMjYuNzMzLDQzNi44NTZ6Ii8+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PGc+PC9nPjxnPjwvZz48Zz48L2c+PC9zdmc+'/><p>" . __( 'Avatar', 'back-in-stock-notifier-for-woocommerce' ) . '</p>';
			$newcolumns['email']          = __( 'Email', 'back-in-stock-notifier-for-woocommerce' ); // email
			$newcolumns['status']         = __( 'Status', 'back-in-stock-notifier-for-woocommerce' );
			$newcolumns['product']        = __( 'Product', 'back-in-stock-notifier-for-woocommerce' );
			$newcolumns['userisexists']   = __( 'Registered User', 'back-in-stock-notifier-for-woocommerce' );
			$newcolumns['date']           = __( 'Subscribed on', 'back-in-stock-notifier-for-woocommerce' );
			$newcolumns['instockmail_on'] = __( 'Mail Sent on ', 'back-in-stock-notifier-for-woocommerce' );
			/**
			 * Filter for add column
			 *
			 * @since 1.0.0
			 */
			return apply_filters( 'cwginstocknotifier_columns', $newcolumns );
		}

		public function manage_columns( $column, $post_id ) {
			return $this->_manage_columns( $column, $post_id );
		}

		protected function _manage_columns( $columns, $post_id ) {
			$email = get_post_meta( $post_id, 'cwginstock_subscriber_email', true );
			$obj   = new CWG_Instock_API( 0, 0, $email );
			switch ( $columns ) {
				case 'email':
					echo esc_attr( $obj->get_subscriber_name( $post_id ) . ' ' . $email . ' ' . $obj->get_subscriber_phone( $post_id ) );
					break;
				case 'cwgimage':
					echo do_shortcode( get_avatar( $email, '32' ) );
					break;
				case 'status':
					$this->display_status( $post_id );
					break;
				case 'product':
					$obj          = new CWG_Instock_API();
					$product_name = $obj->display_product_name( $post_id );
					$pid          = get_post_meta( $post_id, 'cwginstock_pid', true );
					$prod_obj     = wc_get_product( $pid );
					if ( $prod_obj ) {
						$get_type   = $prod_obj->get_type();
						$product_id = 'variation' == $get_type ? $prod_obj->get_parent_id() : $pid;
						if ( $product_id ) {
							$permalink = esc_url_raw( admin_url( "post.php?post=$product_id&action=edit" ) );
							$permalink = " <a href='$permalink'>#{$pid} {$product_name}</a>";
							echo wp_kses_post( $permalink );
							$stock_status       = $prod_obj->get_stock_status();
							$status_map         = array(
								'instock' => array( 'label' => __( 'In Stock', 'back-in-stock-notifier-for-woocommerce' ), 'class' => 'cwg_stock_instock' ),
								'outofstock' => array( 'label' => __( 'Out of Stock', 'back-in-stock-notifier-for-woocommerce' ), 'class' => 'cwg_stock_outofstock' ),
								'onbackorder' => array( 'label' => __( 'On Backorder', 'back-in-stock-notifier-for-woocommerce' ), 'class' => 'cwg_stock_backorder' )
							);
							$status_label       = isset( $status_map[ $stock_status ]['label'] ) ? $status_map[ $stock_status ]['label'] : '';
							$status_color_class = isset( $status_map[ $stock_status ]['class'] ) ? $status_map[ $stock_status ]['class'] : '';
							echo '<br>';
							echo '<strong>' . esc_html__( 'Current Stock Status:', 'back-in-stock-notifier-for-woocommerce' ) . '</strong> <span class="' . esc_attr( $status_color_class ) . '">' . esc_html( $status_label ) . '</span>';
							if ( $prod_obj->is_in_stock() && $prod_obj->managing_stock() ) {
								echo '<br>';
								echo '<strong>' . esc_html__( 'Available Quantity:', 'back-in-stock-notifier-for-woocommerce' ) . '</strong> <span class="' . esc_attr( $status_color_class ) . '">' . esc_html( $prod_obj->get_stock_quantity() ) . '</span>';
							}
						}
					} else {
						echo wp_kses_post(
							sprintf(
								// translators: %d is the id of deleted product.
								__( 'Product #%d (deleted or not exists)', 'back-in-stock-notifier-for-woocommerce' ),
								intval( $pid )
							)
						);
					}
					break;

				case 'userisexists':
					$exists = $obj->is_user_exists();
					if ( $exists ) {
						echo wp_kses_post( "<mark class='cwgmark_exists'>" . __( 'Yes', 'back-in-stock-notifier-for-woocommerce' ) . '</mark>' );
					} else {
						echo wp_kses_post( "<mark class='cwgmark_notexists'>" . __( 'No', 'back-in-stock-notifier-for-woocommerce' ) . '</mark>' );
					}
					break;
				// Retrieves the current GMT date and time

				case 'instockmail_on':
					$cwginstock_mail_on = get_post_meta( $post_id, 'cwginstock_mail_on', true );
					if ( empty( $cwginstock_mail_on ) ) {
						$post_obj = get_post( $post_id );
						if ( $post_obj && 'cwg_mailsent' === $post_obj->post_status ) {
							$cwginstock_mail_on = strtotime( $post_obj->post_modified_gmt );
						}
					}
					if ( $cwginstock_mail_on ) {
						$date_format = get_option( 'date_format' );
						$time_format = get_option( 'time_format' );
						if ( empty( $date_format ) ) {
							$date_format = 'Y-m-d';
						}
						if ( empty( $time_format ) ) {
							$time_format = 'H:i:s';
						}
						echo esc_attr( wp_date( $date_format . ' ' . $time_format, intval( $cwginstock_mail_on ), wp_timezone() ) );
					} else {
						esc_attr_e( '---', 'back-in-stock-notifier-for-woocommerce' );
					}
					break;
				default:
					/**
					 * Action for custom column
					 *
					 * @since 1.0.0
					 */
					do_action( 'cwginstock_custom_columns', $columns, $post_id );
			}
		}

		public function alter_date_status( $status, $post, $type, $mode ) {
			if ( isset( $post->post_type ) && 'cwginstocknotifier' == $post->post_type ) {
				return esc_html__( 'Subscribed on', 'back-in-stock-notifier-for-woocommerce' );
			} else {
				return $status;
			}
		}

		public function alter_subscribed_date( $date, $post ) {
			if ( isset( $post->post_type ) && 'cwginstocknotifier' == $post->post_type ) {
				$date_format = get_option( 'date_format' );
				$time_format = get_option( 'time_format' );
				if ( empty( $date_format ) ) {
					$date_format = 'Y-m-d';
				}
				if ( empty( $time_format ) ) {
					$time_format = 'H:i:s';
				}
				return wp_date( $date_format . ' ' . $time_format, get_post_timestamp( $post ), wp_timezone() );
			} else {
				return $date;
			}
		}

		public function display_status( $id ) {
			$get_post_status = get_post_status( $id );
			switch ( $get_post_status ) {
				case 'cwg_subscribed':
					$subscribed = __( 'Subscribed', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgsubscribed'>$subscribed</mark>" );
					break;
				case 'cwg_mailsent':
					$mailsent = __( 'Mail Sent', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgmailsent'>$mailsent</mark>" );
					break;
				case 'cwg_unsubscribed':
					$unsubscribed = __( 'Unsubscribed', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgunsubscribed'>$unsubscribed</mark>" );
					break;
				case 'cwg_converted':
					$converted = __( 'Purchased', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgpurchased'>$converted</mark>" );
					break;
				case 'cwg_mailnotsent':
					$notsent = __( 'Failed', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgfailed'>$notsent</mark>" );
					break;
				case 'cwg_doubleoptin':
					$doubleoptin = __( 'Waiting for Confirmation', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgdoubleoptin'>$doubleoptin</mark>" );
					break;
				case 'cwg_queued':
					$queued = __( 'Queued', 'back-in-stock-notifier-for-woocommerce' );
					echo wp_kses_post( "<mark class='cwgmark cwgqueued'>$queued</mark>" );
					break;
				default:
					$otherstatus = $get_post_status;
					echo wp_kses_post( "<mark class='cwgmark'>$otherstatus</mark>" );
					break;
			}
		}

		public function sortable_columns( $columns ) {
			$columns['email']          = 'title';
			$columns['product']        = 'product';
			$columns['quantity']       = 'quantity';
			$columns['instockmail_on'] = 'instockmail_on';
			return $columns;
		}

		public function manage_row_actions( $actions, $post ) {
			$post_status       = get_post_status( $post->ID );
			$newactions        = array();
			$check_gdpr_eraser = get_post_meta( $post->ID, 'cwginstock_subscriber_personal_data_deleted', true );
			$post_id           = intval( $post->ID );
			if ( 'cwginstocknotifier' == $post->post_type && 'trash' != $post_status && 'yes' != $check_gdpr_eraser ) {
				$newactions['id'] = "<span class='id' style='color:#a0a0a0;'>" . __( 'ID:', 'back-in-stock-notifier-for-woocommerce' ) . " $post_id" . '</span>';

				$edit_list = admin_url( 'edit.php?post_type=cwginstocknotifier' );
				$action    = 'cwginstock-sendmail';
				$nonce     = wp_create_nonce( 'cwginstock_sendmail-' . $post_id );
				$query_arg = esc_url_raw(
					add_query_arg(
						array(
							'action' => $action,
							'post_id' => $post_id,
							'nonce' => $nonce,
						),
						$edit_list
					)
				);

				$caption                = __( 'Send Instock Mail', 'back-in-stock-notifier-for-woocommerce' );
				$sendmail               = "<a href='$query_arg' class='send_manual_email'>$caption</a>";
				$newactions['sendmail'] = $sendmail;
				if ( isset( $actions['trash'] ) ) {
					$newactions['trash'] = $actions['trash'];
				}
				/**
				 * Manage row action
				 *
				 * @since 1.0.0
				 */
				return apply_filters( 'cwginstocknotifier_row_actions', $newactions, $actions, $post );
			} elseif ( 'cwginstocknotifier' == $post->post_type && 'trash' != $post_status ) {
				if ( isset( $actions['trash'] ) ) {
					$newactions['trash'] = $actions['trash'];
				}
				$actions = $newactions;
			} elseif ( 'product' == $post->post_type ) {
				$options                    = get_option( 'cwginstocksettings' );
				$view_subscriber_visibility = isset( $options['remove_view_subscriber_count'] ) && '1' == $options['remove_view_subscriber_count'] ? false : true;
				if ( $view_subscriber_visibility ) {
					$edit_list                        = admin_url( 'edit.php?post_type=cwginstocknotifier&cwg_filter_by_products[0]=' . $post_id . '&filter_action=Filter' );
					$query_arg                        = esc_url_raw( $edit_list );
					$api                              = new CWG_Instock_API();
					$subscribers_count                = $api->get_subscribers_count( $post_id, 'any' );
					$actions['cwg_subscribers_count'] = "<a href='$query_arg'>" . __( 'View Subscribers', 'back-in-stock-notifier-for-woocommerce' ) . '( ' . $subscribers_count . ' ) </a>';
				}
			}
			return $actions;
		}

		/**
		 * Use the Email column as the primary column for the subscribers list.
		 *
		 * WordPress hides every non primary column on narrow screens and shows
		 * them behind a toggle, so the primary column is what a phone user
		 * actually sees, and it carries the row actions.
		 *
		 * This list has no title column, so without this filter WordPress falls
		 * back to the first non checkbox column, which is the avatar image. That
		 * left phone users with the row actions attached to a 32px image. The
		 * email address is the meaningful identifier on every screen size, so it
		 * is used for all devices and the responsive behaviour is left to
		 * WordPress's own width based CSS rather than user agent sniffing.
		 *
		 * @param string $default Default primary column.
		 * @param string $screen  Current screen id.
		 * @return string
		 */
		public function list_table_primary_column( $default, $screen ) {
			if ( 'edit-cwginstocknotifier' === $screen ) {
				$default = 'email';
			}
			return $default;
		}

		public function send_manual_mail() {
			// The notices library is loaded from the main plugin file only when the
			// request carries post_type in the query string. This handler uses it
			// either way, so make sure it is there rather than fataling on a request
			// that arrived without it.
			if ( ! function_exists( 'add_persistent_notice' ) && file_exists( CWGINSTOCK_PLUGINDIR . 'includes/vendor/WP_Persistent_Notices.php' ) ) {
				require_once CWGINSTOCK_PLUGINDIR . 'includes/vendor/WP_Persistent_Notices.php';
			}


			// This request has to end in a redirect. Returning early leaves the
			// request to edit.php, which treats any "action" as a bulk action and
			// answers with "The link you followed has expired" instead of anything
			// useful. The referer is deliberately not required: the nonce is what
			// makes this safe, and browsers, proxies and privacy settings strip the
			// referer often enough to break the link for real customers.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$post_id = isset( $_REQUEST['post_id'] ) ? intval( $_REQUEST['post_id'] ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce   = isset( $_REQUEST['nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) ) : '';

			if ( $post_id > 0 ) {
				if ( wp_verify_nonce( $nonce, 'cwginstock_sendmail-' . $post_id ) && current_user_can( 'manage_woocommerce' ) && current_user_can( 'edit_post', $post_id ) && 'cwginstocknotifier' === get_post_type( $post_id ) ) {
					// send mail
					$get_email      = get_post_meta( $post_id, 'cwginstock_subscriber_email', true );
					$option         = get_option( 'cwginstocksettings' );
					$mailer         = new CWG_Instock_Mail( $post_id );
					$pid            = get_post_meta( $post_id, 'cwginstock_pid', true );
					$api            = new CWG_Instock_API();
					$product_exists = wc_get_product( $pid );
					if ( $product_exists ) {
						$send_mail = $mailer->send();
						if ( $send_mail ) {
							$message = __( 'Instock mail sent to {email_id} successfully', 'back-in-stock-notifier-for-woocommerce' );
							$replace = str_replace( '{email_id}', $get_email, $message );
							if ( function_exists( 'cwg_instock_smtp_plugin_active' ) && ! cwg_instock_smtp_plugin_active() ) {
								$replace .= ' ' . __( 'Note: no SMTP plugin detected, so delivery depends on your server mail configuration. If the email does not arrive, configure an SMTP plugin.', 'back-in-stock-notifier-for-woocommerce' );
							}
							$mail_status = $api->mail_sent_status( $post_id );
							$logger      = new CWG_Instock_Logger( 'success', "Manual Instock Mail sent to #$get_email - #$post_id" );
							$logger->record_log();
							add_persistent_notice(
								array(
									'type' => 'success',
									'message' => $replace,
								)
							);
							/**
							 * Action hook for retrieving the timestamp when the manual in-stock mail is triggered
							 *
							 * @since 4.0.1
							 */
							do_action( 'cwginstock_manual_email_sent', $post_id, time() );
						} elseif ( 'disabled' === $mailer->get_last_send_status() ) {
							// Email disabled, nothing was attempted.
							$notice_msg = __( 'Instock mail was not sent because the "Back In Stock - Product Available" email notification is disabled. Enable it under WooCommerce → Settings → Emails.', 'back-in-stock-notifier-for-woocommerce' );
							$logger     = new CWG_Instock_Logger( 'info', "Instock email notification is disabled - manual mail skipped for #$get_email - #$post_id" );
							$logger->record_log();
							add_persistent_notice(
								array(
									'type' => 'warning',
									'message' => $notice_msg,
								)
							);
						} else {
							$error_msg     = __( 'Unable to send Instock mail to this {email_id}', 'back-in-stock-notifier-for-woocommerce' );
							$error_replace = str_replace( '{email_id}', $get_email, $error_msg );
							$mail_status   = $api->mail_not_sent_status( $post_id );
							$logger        = new CWG_Instock_Logger( 'error', $error_replace . " #$post_id" );
							$logger->record_log();
							add_persistent_notice(
								array(
									'type' => 'error',
									'message' => $error_replace,
								)
							);
						}
					} else {
						$error_msg     = __( 'Unable to send Instock mail to this {email_id} as stock product does not exists/deleted !!!', 'back-in-stock-notifier-for-woocommerce' );
						$error_replace = str_replace( '{email_id}', $get_email, $error_msg );
						$logger        = new CWG_Instock_Logger( 'error', $error_replace . " #$post_id" );
						$logger->record_log();
						add_persistent_notice(
							array(
								'type' => 'error',
								'message' => $error_replace,
							)
						);
					}
				} else {
					add_persistent_notice(
						array(
							'type' => 'error',
							'message' => __( 'Security check failed. The link may have expired, please reload the Subscribers page and try again.', 'back-in-stock-notifier-for-woocommerce' ),
						)
					);
				}
				$redirect = wp_get_referer();
				wp_safe_redirect( $redirect ? $redirect : admin_url( 'edit.php?post_type=cwginstocknotifier' ) );
				exit();
			}

			// Nothing usable in the request, still redirect rather than fall through.
			wp_safe_redirect( admin_url( 'edit.php?post_type=cwginstocknotifier' ) );
			exit();
		}

		public function custom_css() {
			cwg_instock_add_inline_css(
				'cwginstock-admin-list',
				'
			#cwgimage {
				width: 32px;
				text-align: center;
			}

			table.wp-list-table .column-total_subscribers {
				width: 10%;
			}

			table.wp-list-table th.column-status,
			table.wp-list-table td.column-status {
				white-space: nowrap;
				width: 120px;
			}

			table.wp-list-table td.column-status .cwgmark {
				display: inline-block;
				white-space: nowrap;
			}

			#cwgimage p {
				display: none;
			}

			.column-cwgimage p {
				display: none;
			}
		
			'
			);
		}

		public function remove_from_bulk_actions( $actions ) {
			unset( $actions['edit'] );
			$newactions      = array();
			$list_of_actions = array(
				'mark_status_sent' => __( 'Change status to Mail Sent', 'back-in-stock-notifier-for-woocommerce' ),
				'mark_status_subscribed' => __( 'Change status to Subscribed', 'back-in-stock-notifier-for-woocommerce' ),
				'mark_status_unsubscribed' => __( 'Change status to Unsubscribed', 'back-in-stock-notifier-for-woocommerce' ),
				'send_mail' => __( 'Send Email', 'back-in-stock-notifier-for-woocommerce' ),
			);
			foreach ( $list_of_actions as $key => $each_action ) {
				$newactions[ $key ] = $each_action;
			}
			$merge_actions = array_merge( $newactions, $actions );
			/**
			 * Filter for bulk actions
			 *
			 * @since 1.0.0
			 */
			return apply_filters( 'cwginstocknotifier_bulk_actions', $merge_actions );
		}

		public function handle_bulk_actions( $redirect_to, $action, $post_ids ) {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return $redirect_to;
			}

			// Every handler, including those of add-ons, gets subscriber entries only.
			$post_ids = array_values( array_filter( array_map( 'absint', (array) $post_ids ), array( 'CWG_Instock_API', 'is_subscriber' ) ) );
			if ( empty( $post_ids ) ) {
				return $redirect_to;
			}

			/**
			 * Action to handle bulk actions
			 *
			 * @since 1.0.0
			 */
			do_action( 'cwginstocknotifier_handle_action_' . $action, $post_ids );
			return $redirect_to;
		}

		public function plugin_action_links( $links ) {
			$action_links = array(
				'settings' => '<a href="' . esc_url( get_admin_url( null, 'edit.php?post_type=cwginstocknotifier&page=cwg-instock-mailer' ) ) . '">Settings</a>',
				'add-ons' => '<a href="' . esc_url( get_admin_url( null, 'edit.php?post_type=cwginstocknotifier&page=cwg-instock-extensions' ) ) . '">Add-ons</a>',
				'support' => '<a href="https://propluginslab.io/contact-us/" target="_blank">Custom Development and Support</a>',
			);
			return array_merge( $action_links, $links );
		}

		/**
		 * Add Filter Option based on subscribed product ids
		 */
		public function filter_by_subscribed_products() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['post_type'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$type = sanitize_text_field( wp_unslash( $_GET['post_type'] ) );

				if ( 'cwginstocknotifier' == $type ) {
					?>
					<select class="wc-product-search"
						data-placeholder="<?php esc_html_e( 'Filter by products', 'back-in-stock-notifier-for-woocommerce' ); ?>"
						data-allow_clear="true" tabindex="-1" aria-hidden="true" name="cwg_filter_by_products[]" multiple="multiple"
						style="width:250px;">
						<?php
						// phpcs:ignore
						$current_v = isset( $_GET['cwg_filter_by_products'] ) ? wc_clean( wp_unslash( $_GET['cwg_filter_by_products'] ) ) : array();
						if ( is_array( $current_v ) && ! empty( $current_v ) ) {
							foreach ( $current_v as $each_id ) {
								$product = wc_get_product( $each_id );
								if ( $product ) {
									printf( '<option value="%s"%s>%s</option>', intval( $each_id ), ' selected="selected"', wp_kses_post( $product->get_formatted_name() ) );
								}
							}
						}
						?>
					</select>
					<?php
					$this->render_product_category_filter();
					$this->render_stock_status_filter();
				}
			}
		}

		/**
		 * Dropdown to filter subscribers by the category of the product they
		 * subscribed to. Handy on large catalogs where filtering product by
		 * product is impractical.
		 *
		 * @since 7.4.2
		 */
		public function render_product_category_filter() {
			if ( ! taxonomy_exists( 'product_cat' ) ) {
				return;
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$selected = isset( $_GET['cwg_filter_product_cat'] ) ? absint( $_GET['cwg_filter_product_cat'] ) : 0;

			wp_dropdown_categories(
				array(
					'show_option_all' => __( 'Filter by product category', 'back-in-stock-notifier-for-woocommerce' ),
					'taxonomy'        => 'product_cat',
					'name'            => 'cwg_filter_product_cat',
					'orderby'         => 'name',
					'selected'        => $selected,
					'hierarchical'    => true,
					'depth'           => 3,
					'show_count'      => false,
					'hide_empty'      => false,
					'value_field'     => 'term_id',
				)
			);
		}

		/**
		 * Restrict the list to subscribers whose product is in the chosen
		 * category. Child categories are included, and the subscriber's parent
		 * product id is used so variation subscriptions match their product's
		 * categories.
		 *
		 * @since 7.4.2
		 * @param array    $clauses Query clauses.
		 * @param WP_Query $query   Current query.
		 * @return array
		 */
		public function filter_clauses_by_product_category( $clauses, $query ) {
			global $wpdb, $pagenow;

			if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow ) {
				return $clauses;
			}
			if ( 'cwginstocknotifier' !== $query->get( 'post_type' ) ) {
				return $clauses;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$term_id = isset( $_GET['cwg_filter_product_cat'] ) ? absint( $_GET['cwg_filter_product_cat'] ) : 0;
			if ( ! $term_id ) {
				return $clauses;
			}

			$term = get_term( $term_id, 'product_cat' );
			if ( ! $term || is_wp_error( $term ) ) {
				return $clauses;
			}

			// Include the category and everything beneath it.
			$term_ids = array_map( 'absint', array_merge( array( $term_id ), (array) get_term_children( $term_id, 'product_cat' ) ) );
			$term_ids = array_filter( array_unique( $term_ids ) );
			if ( empty( $term_ids ) ) {
				return $clauses;
			}
			$placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );

			// cwginstock_product_id is always the parent product, which is what
			// carries the product categories.
			$clauses['join'] .= "
				INNER JOIN {$wpdb->postmeta} cwgcatmeta
					ON ( {$wpdb->posts}.ID = cwgcatmeta.post_id AND cwgcatmeta.meta_key = 'cwginstock_product_id' )
				INNER JOIN {$wpdb->term_relationships} cwgcattr
					ON ( cwgcattr.object_id = CAST( cwgcatmeta.meta_value AS UNSIGNED ) )
				INNER JOIN {$wpdb->term_taxonomy} cwgcattt
					ON ( cwgcattt.term_taxonomy_id = cwgcattr.term_taxonomy_id AND cwgcattt.taxonomy = 'product_cat' )
			";

			// $placeholders is built only from %d tokens counted off $term_ids, and every
			// id is bound through prepare(), so no user value reaches the SQL directly.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$clauses['where']  .= $wpdb->prepare( " AND cwgcattt.term_id IN ($placeholders) ", $term_ids );
			$clauses['groupby'] = "{$wpdb->posts}.ID";

			return $clauses;
		}

		/**
		 * Dropdown to filter subscribers by the current stock status of the
		 * product they subscribed to.
		 *
		 * @since 7.4.0
		 */
		public function render_stock_status_filter() {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$selected = isset( $_GET['cwg_filter_stock_status'] ) ? sanitize_key( wp_unslash( $_GET['cwg_filter_stock_status'] ) ) : '';
			$options  = self::get_stock_status_filter_options();
			?>
			<select name="cwg_filter_stock_status" style="width:220px;">
				<option value=""><?php esc_html_e( 'Filter by stock status', 'back-in-stock-notifier-for-woocommerce' ); ?></option>
				<?php foreach ( $options as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
		}

		/**
		 * Available stock status filter choices.
		 *
		 * @since 7.4.0
		 * @return array
		 */
		public static function get_stock_status_filter_options() {
			return array(
				'instock'         => __( 'In stock', 'back-in-stock-notifier-for-woocommerce' ),
				'below_threshold' => __( 'In stock but below notification threshold', 'back-in-stock-notifier-for-woocommerce' ),
				'outofstock'      => __( 'Out of stock', 'back-in-stock-notifier-for-woocommerce' ),
				'onbackorder'     => __( 'On backorder', 'back-in-stock-notifier-for-woocommerce' ),
				'deleted'         => __( 'Product deleted / not found', 'back-in-stock-notifier-for-woocommerce' ),
			);
		}

		/**
		 * Apply the stock status filter by joining WooCommerce's own indexed
		 * product lookup table against the subscriber's product id.
		 *
		 * @since 7.4.0
		 * @param array    $clauses Query clauses.
		 * @param WP_Query $query   Current query.
		 * @return array
		 */
		public function filter_clauses_by_stock_status( $clauses, $query ) {
			global $wpdb, $pagenow;

			if ( ! is_admin() || ! $query->is_main_query() || 'edit.php' !== $pagenow ) {
				return $clauses;
			}
			if ( 'cwginstocknotifier' !== $query->get( 'post_type' ) ) {
				return $clauses;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( ! isset( $_GET['cwg_filter_stock_status'] ) || '' === $_GET['cwg_filter_stock_status'] ) {
				return $clauses;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$status  = sanitize_key( wp_unslash( $_GET['cwg_filter_stock_status'] ) );
			$allowed = self::get_stock_status_filter_options();
			if ( ! isset( $allowed[ $status ] ) ) {
				return $clauses;
			}

			$lookup = $wpdb->prefix . 'wc_product_meta_lookup';

			// Join the subscriber's product id (variation id when present) to the lookup table.
			$clauses['join'] .= "
				LEFT JOIN {$wpdb->postmeta} cwgpidmeta
					ON ( {$wpdb->posts}.ID = cwgpidmeta.post_id AND cwgpidmeta.meta_key = 'cwginstock_pid' )
				LEFT JOIN {$lookup} cwglookup
					ON ( cwglookup.product_id = CAST( cwgpidmeta.meta_value AS UNSIGNED ) )
			";

			switch ( $status ) {
				case 'deleted':
					$clauses['where'] .= ' AND cwglookup.product_id IS NULL ';
					break;

				case 'below_threshold':
					$options   = get_option( 'cwginstocksettings', array() );
					$threshold = isset( $options['set_stock_quantity_for_instock_mail'] ) ? (float) $options['set_stock_quantity_for_instock_mail'] : 0;
					if ( $threshold > 0 ) {
						$clauses['where'] .= $wpdb->prepare(
							" AND cwglookup.stock_status = 'instock' AND cwglookup.stock_quantity IS NOT NULL AND cwglookup.stock_quantity < %f ",
							$threshold
						);
					} else {
						// No threshold configured, show in stock items so the list is not silently empty.
						$clauses['where'] .= " AND cwglookup.stock_status = 'instock' ";
					}
					break;

				default:
					$clauses['where'] .= $wpdb->prepare( ' AND cwglookup.stock_status = %s ', $status );
					break;
			}

			$clauses['groupby'] = "{$wpdb->posts}.ID";

			return $clauses;
		}

		// for parse query based on filter by product selection

		public function parse_query( $query ) {
			global $pagenow;
			if ( ! is_admin() ) {
				return;
			}

			$orderby = $query->get( 'orderby' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_GET['post_type'] ) ) {
				// phpcs:ignore
				$type = sanitize_text_field( wp_unslash( $_GET['post_type'] ) );
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( 'cwginstocknotifier' == $type && is_admin() && 'edit.php' == $pagenow && isset( $_GET['cwg_filter_by_products'] ) && ! empty( $_GET['cwg_filter_by_products'] ) && is_array( $_GET['cwg_filter_by_products'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended
					$product_array = array_map( 'intval', $_GET['cwg_filter_by_products'] );
					if ( $product_array ) {

						$meta_query = array(
							'relation' => 'OR',
							array(
								'key' => 'cwginstock_pid',
								'value' => $product_array,
								'compare' => 'IN',
							),
							array(
								'key' => 'cwginstock_product_id',
								'value' => $product_array,
								'compare' => 'IN',
							),
						);
						// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						$query->query_vars['meta_query'] = $meta_query;
					}
				}
				if ( 'cwginstocknotifier' == $type && is_admin() && 'edit.php' == $pagenow && 'product' == $orderby ) {
					// for orderby just order based on product id
					$query->set( 'meta_key', 'cwginstock_pid' );
					$query->set( 'orderby', 'meta_value_num' );
				}
			}
		}

		public function bulk_mark_status_sent( $post_ids ) {
			$count     = count( $post_ids );
			$stock_api = new CWG_Instock_API();
			if ( is_array( $post_ids ) && ! empty( $post_ids ) ) {
				foreach ( $post_ids as $each_id ) {
					$stock_api->mail_sent_status( $each_id );
					/**
					 * Action for change bulk status (MAIL SENT)
					 *
					 * @since 1.0.0
					 */
					do_action( 'cwg_instock_bulk_status_action', $each_id, 'cwg_mailsent' );

					/**
					 * Action for manual email sent (MAIL SENT)
					 *
					 * @since 4.1.0
					 */
					do_action( 'cwginstock_manual_email_sent', $each_id, time() );
					$logger = new CWG_Instock_Logger( 'success', "Manual changed status to Mail Sent - $each_id" );
					$logger->record_log();
				}

				add_persistent_notice(
					array(
						'type' => 'success',
						/* translators: %s:  */
						'message' => sprintf( __( '%s - Data(s) Manually marked status to Mail Sent', 'back-in-stock-notifier-for-woocommerce' ), $count ),
					)
				);
			}
		}

		public function bulk_mark_status_subscribed( $post_ids ) {
			$count     = count( $post_ids );
			$stock_api = new CWG_Instock_API();
			if ( is_array( $post_ids ) && ! empty( $post_ids ) ) {
				foreach ( $post_ids as $each_id ) {
					$stock_api->subscriber_subscribed( $each_id );
					/**
					 * Action for change bulk status (SUBSCRIBED)
					 *
					 * @since 1.0.0
					 */
					do_action( 'cwg_instock_bulk_status_action', $each_id, 'cwg_subscribed' );
					$logger = new CWG_Instock_Logger( 'success', "Manual changed status to Subscribe - $each_id" );
					$logger->record_log();
				}

				add_persistent_notice(
					array(
						'type' => 'success',
						/* translators: %s:  */
						'message' => sprintf( __( '%s - Data(s) Manually marked status to Subscribed', 'back-in-stock-notifier-for-woocommerce' ), $count ),
					)
				);
			}
		}

		public function bulk_mark_status_unsubscribed( $post_ids ) {
			$count     = count( $post_ids );
			$stock_api = new CWG_Instock_API();
			if ( is_array( $post_ids ) && ! empty( $post_ids ) ) {
				foreach ( $post_ids as $each_id ) {
					$stock_api->subscriber_unsubscribed( $each_id );
					/**
					 * Action for change bulk status (UNSUBSCRIBED)
					 *
					 * @since 1.0.0
					 */
					do_action( 'cwg_instock_bulk_status_action', $each_id, 'cwg_unsubscribed' );
					$logger = new CWG_Instock_Logger( 'success', "Manual changed status to Unsubscribe - $each_id" );
					$logger->record_log();
				}

				add_persistent_notice(
					array(
						'type' => 'success',
						/* translators: %s: count */
						'message' => sprintf( __( '%s - Data(s) Manually marked status to Unsubscribed', 'back-in-stock-notifier-for-woocommerce' ), $count ),
					)
				);
			}
		}


		public function bulk_send_manual_email( $post_ids ) {
			$get_email  = '';
			$sent       = 0;
			$failed     = 0;
			$skipped    = 0;
			$not_exists = 0;
			$count      = count( $post_ids );
			$stock_api  = new CWG_Instock_API();
			if ( is_array( $post_ids ) && ! empty( $post_ids ) ) {
				$logger = new CWG_Instock_Logger( 'success', "Bulk Email process started for data #$count" );
				$logger->record_log();
				foreach ( $post_ids as $post_id ) {
					$get_email      = get_post_meta( $post_id, 'cwginstock_subscriber_email', true );
					$option         = get_option( 'cwginstocksettings' );
					$mailer         = new CWG_Instock_Mail( $post_id );
					$pid            = get_post_meta( $post_id, 'cwginstock_pid', true );
					$api            = new CWG_Instock_API();
					$product_exists = wc_get_product( $pid );
					if ( $product_exists ) {
						$send_mail = $mailer->send();
						if ( $send_mail ) {
							$message     = __( 'Instock mail sent to {email_id} successfully', 'back-in-stock-notifier-for-woocommerce' );
							$replace     = str_replace( '{email_id}', $get_email, $message );
							$mail_status = $api->mail_sent_status( $post_id );
							$logger      = new CWG_Instock_Logger( 'success', "Bulk mail sent to #$get_email - #$post_id" );
							$logger->record_log();
							$sent++;
						} elseif ( 'disabled' === $mailer->get_last_send_status() ) {
							// Email disabled, nothing was attempted.
							$logger = new CWG_Instock_Logger( 'info', "Instock email notification is disabled - bulk mail skipped for #$get_email - #$post_id" );
							$logger->record_log();
							$skipped++;
						} else {
							$error_msg     = __( 'Unable to send Instock mail to this {email_id}', 'back-in-stock-notifier-for-woocommerce' );
							$error_replace = str_replace( '{email_id}', $get_email, $error_msg );
							$mail_status   = $api->mail_not_sent_status( $post_id );
							$logger        = new CWG_Instock_Logger( 'error', $error_replace . " #$post_id" );
							$logger->record_log();
							$failed++;
						}
					} else {
						$error_msg     = __( 'Unable to send Instock mail to this {email_id} as stock product does not exists/deleted !!!', 'back-in-stock-notifier-for-woocommerce' );
						$error_replace = str_replace( '{email_id}', $get_email, $error_msg );
						$logger        = new CWG_Instock_Logger( 'error', $error_replace . " #$post_id" );
						$logger->record_log();
						$not_exists++;
					}
				}

				$final_notice  = __( 'Bulk Email: ', 'back-in-stock-notifier-for-woocommerce' );
				$final_notice .= $count > 0 ? "Total = $count" : '';
				$final_notice .= $sent > 0 ? " Sent = $sent" : '';
				$final_notice .= $failed > 0 ? " Failed = $failed" : '';
				$final_notice .= $skipped > 0 ? " Skipped (email disabled) = $skipped" : '';
				$final_notice .= $not_exists > 0 ? " Product not Exists = $not_exists" : '';
				if ( $sent > 0 && function_exists( 'cwg_instock_smtp_plugin_active' ) && ! cwg_instock_smtp_plugin_active() ) {
					$final_notice .= ' ' . __( 'Note: no SMTP plugin detected, so delivery depends on your server mail configuration.', 'back-in-stock-notifier-for-woocommerce' );
				}

				$logger = new CWG_Instock_Logger( 'info', $final_notice );
				$logger->record_log();

				add_persistent_notice(
					array(
						'type' => 'success',
						'message' => $final_notice,
					)
				);
			}
		}

		public function add_subscribers_count_column( $columns ) {
			$options = get_option( 'cwginstocksettings' );
			$columns = is_array( $columns ) ? $columns : array();
			if ( isset( $options['show_subscribers_count_column'] ) && 1 == $options['show_subscribers_count_column'] ) {
				$date_columns = isset( $columns['date'] ) ? $columns['date'] : array();
				unset( $columns['date'] );
				$columns['total_subscribers'] = __( 'Subscribers Count', 'back-in-stock-notifier-for-woocommerce' );
				$columns['date']              = $date_columns;
			}
			return $columns;
		}

		public function show_subscribers_count( $columns, $post_id ) {
			$options = get_option( 'cwginstocksettings' );
			if ( isset( $options['show_subscribers_count_column'] ) && 1 == $options['show_subscribers_count_column'] ) {
				if ( 'total_subscribers' == $columns ) {
					$edit_list         = admin_url( 'edit.php?post_type=cwginstocknotifier&cwg_filter_by_products[0]=' . $post_id . '&post_status=cwg_subscribed&filter_action=Filter' );
					$query_arg         = esc_url_raw( $edit_list );
					$api               = new CWG_Instock_API();
					$subscribers_count = intval( $api->get_subscribers_count( $post_id, 'cwg_subscribed' ) );
					$get_data          = intval( get_post_meta( $post_id, 'cwg_total_subscribers', true ) );
					if ( $get_data != $subscribers_count ) {
						update_post_meta( $post_id, 'cwg_total_subscribers', $subscribers_count );
					} else {
						add_post_meta( $post_id, 'cwg_total_subscribers', $subscribers_count, true );
					}
					if ( $subscribers_count > 0 ) {
						echo wp_kses_post( "<a href='$query_arg'> $subscribers_count </a>" );
					} else {
						echo intval( $subscribers_count );
					}
				}
			}
		}

		public function subscribers_sortable_columns( $columns ) {
			$columns['total_subscribers'] = 'total_subscribers';
			return $columns;
		}

		public function sort_total_subscribers( $query ) {
			if ( ! is_admin() ) {
				return;
			}

			$orderby = $query->get( 'orderby' );
			if ( 'total_subscribers' == $orderby ) {
				$query->set( 'meta_key', 'cwg_total_subscribers' );
				$query->set( 'orderby', 'meta_value_num' );
			}

			
		}

		public function fix_mail_sent_sorting( $clauses, $query ) {

			if ( ! is_admin() || ! $query->is_main_query() ) {
				return $clauses;
			}

			if ( 'cwginstocknotifier' !== $query->get( 'post_type' ) ) {
				return $clauses;
			}

			global $wpdb;

			$orderby = $query->get( 'orderby' );
			$order   = strtoupper( $query->get( 'order' ) ) === 'ASC' ? 'ASC' : 'DESC';

			/*
			 |--------------------------------------------------------------------------
			 | MAIL SENT DATE SORT
			 |--------------------------------------------------------------------------
			 */
			if ( 'instockmail_on' === $orderby ) {

				$clauses['join'] .= "
            LEFT JOIN {$wpdb->postmeta} cwgmailmeta
            ON ({$wpdb->posts}.ID = cwgmailmeta.post_id
            AND cwgmailmeta.meta_key = 'cwginstock_mail_on')
        ";

				$clauses['orderby'] = "
            CASE
                WHEN cwgmailmeta.meta_value IS NULL
                     OR cwgmailmeta.meta_value = ''
                     OR cwgmailmeta.meta_value = '0'
                THEN 1 ELSE 0
            END,
            CAST(cwgmailmeta.meta_value AS UNSIGNED) $order
        ";

				return $clauses;
			}

			if ( 'quantity' === $orderby ) {

				$clauses['join'] .= "
            LEFT JOIN {$wpdb->postmeta} cwgqtymeta
            ON ({$wpdb->posts}.ID = cwgqtymeta.post_id
            AND cwgqtymeta.meta_key = 'cwginstock_custom_quantity')
        ";

				$clauses['orderby'] = "
            CASE
                WHEN cwgqtymeta.meta_value IS NULL
                     OR cwgqtymeta.meta_value = ''
                     OR cwgqtymeta.meta_value = '0'
                THEN 1 ELSE 0
            END,
            CAST(cwgqtymeta.meta_value AS UNSIGNED) $order
        ";

				return $clauses;
			}

			return $clauses;
		}



		public function custom_search_query( $query ) {
			$post_type = 'cwginstocknotifier';
			if ( ! is_admin() ) {
				return;
			}
			if ( isset( $query->query['post_type'] ) ) {
				if ( $query->query['post_type'] != $post_type ) {
					return;
				}
				$custom_fields          = array(
					'cwginstock_subscriber_name',
					'cwginstock_subscriber_email',
					'cwginstock_subscriber_phone',
					'cwginstock_pid',
				);
				$searchterm             = $query->query_vars['s'];
				$query->query_vars['s'] = '';
				if ( '' != $searchterm ) {
					$meta_query = array( 'relation' => 'OR' );
					foreach ( $custom_fields as $cf ) {
						array_push(
							$meta_query,
							array(
								'key' => $cf,
								'value' => $searchterm,
								'compare' => 'cwginstock_pid' == $cf ? '=' : 'LIKE',
							)
						);
					}
					$query->set( 'meta_query', $meta_query );
				}
				;
			}
		}

		public function wp_untrash_post_status( $new_status, $post_id, $previous_status ) {
			$post_type = array( 'post_type' => 'cwginstocknotifier' );

			if ( in_array( get_post_type( $post_id ), $post_type, true ) ) {
				$new_status = $previous_status;
			}

			return $new_status;
		}

		public function manual_instock_mail_sent( $subscriber_id, $action_triggered_time ) {
			update_post_meta( $subscriber_id, 'cwginstock_mail_on', $action_triggered_time );
		}
		/**
		 * Include all cwg_ statuses in the "All" view of CPT admin list table.
		 *
		 * @param WP_Query $query
		 */
		public function display_all_statuses_in_cpt( $query ) {
			// Only in admin and main query
			if ( ! is_admin() || ! $query->is_main_query() ) {
				return;
			}

			// Only for the custom CPT
			if ( isset( $query->query['post_type'] ) && 'cwginstocknotifier' === $query->query['post_type'] ) {

				// Only modify the "All" view (no post_status filter)
				if ( empty( $query->query['post_status'] ) ) {

					// Include all statuses starting with 'cwg_'
					$cwg_statuses = array_filter( get_post_stati(), function ( $status ) {
						return strpos( $status, 'cwg_' ) === 0;
					} );

					$query->set( 'post_status', $cwg_statuses );
				}
			}
		}
	}

	new CWG_Instock_Post_Type();
}
