<?php
/**
 * Subscribe form for variable products inside WooCommerce's block based
 * product area ("Add to Cart + Options").
 *
 * The classic product page receives the form of each variation as part of the
 * variation data and prints it when a variation is chosen. The block never
 * prints that data, so the form had nowhere to appear. Here the forms are added
 * after the block, inert until needed, and a small script shows the one for the
 * chosen variation. It reads the hidden variation_id field that WooCommerce
 * keeps in the block for extensions.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Public hook and class names below follow the plugin's published naming.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

if ( ! class_exists( 'CWG_Instock_Block_Product' ) ) {

	class CWG_Instock_Block_Product {

		const PRODUCT_BLOCK = 'woocommerce/add-to-cart-with-options';

		/**
		 * How many product area blocks are being rendered right now.
		 *
		 * @var int
		 */
		private static $depth = 0;

		public function __construct() {
			add_filter( 'pre_render_block', array( $this, 'enter_block' ), PHP_INT_MAX, 2 );
			add_filter( 'render_block_' . self::PRODUCT_BLOCK, array( $this, 'add_variation_forms' ), 20, 3 );
			add_filter( 'render_block_' . self::PRODUCT_BLOCK, array( $this, 'leave_block' ), PHP_INT_MAX );
		}

		/**
		 * Whether a block based product area is being rendered right now.
		 *
		 * @return bool
		 */
		public static function is_rendering() {
			return self::$depth > 0;
		}

		/**
		 * Note that a product area block starts rendering.
		 *
		 * @param string|null $pre_render Short circuit value, null to render.
		 * @param array       $block      Parsed block.
		 * @return string|null
		 */
		public function enter_block( $pre_render, $block ) {
			if ( null === $pre_render && isset( $block['blockName'] ) && self::PRODUCT_BLOCK === $block['blockName'] ) {
				++self::$depth;
			}
			return $pre_render;
		}

		/**
		 * Note that a product area block finished rendering.
		 *
		 * @param string $content Block HTML.
		 * @return string
		 */
		public function leave_block( $content ) {
			self::$depth = max( 0, self::$depth - 1 );
			return $content;
		}

		/**
		 * Add the forms of a variable product's variations after the block.
		 *
		 * @param string   $content Block HTML.
		 * @param array    $parsed  Parsed block.
		 * @param WP_Block $block   Block instance.
		 * @return string
		 */
		public function add_variation_forms( $content, $parsed = array(), $block = null ) {
			$content = (string) $content;

			// Without the field there is nothing to follow, and with the classic
			// variation data in place the form already appears by itself.
			if ( false === strpos( $content, 'name="variation_id"' ) || false !== strpos( $content, 'data-product_variations=' ) ) {
				return $content;
			}

			$product_id = $block instanceof WP_Block && isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0;
			$product    = $product_id ? wc_get_product( $product_id ) : null;

			if ( ! $product instanceof WC_Product_Variable ) {
				return $content;
			}

			$forms = $this->get_variation_forms( $product );

			if ( empty( $forms ) ) {
				return $content;
			}

			wp_enqueue_script( 'cwginstock_block_product', CWGINSTOCK_PLUGINURL . 'assets/js/block-product.js', array(), CWGINSTOCK_VERSION, true );

			// The block leaves out its own selector when nothing can be bought, so
			// shoppers still need a way to say which variation they want.
			$needs_picker = false === strpos( $content, 'variation-selector-attribute' );

			return $content . $this->get_markup( $product, $forms, $needs_picker );
		}

		/**
		 * The form of each variation that has one, by variation ID.
		 *
		 * Taken from the same variation data as the classic product page, so every
		 * visibility setting and add-on applies in the same way.
		 *
		 * @param WC_Product_Variable $product Product.
		 * @return array[] Label and HTML by variation ID.
		 */
		private function get_variation_forms( $product ) {
			$forms = array();

			foreach ( $product->get_available_variations( 'objects' ) as $variation ) {
				// Only variations that can have a form: out of stock, or on backorder.
				if ( ! $variation instanceof WC_Product_Variation || ( $variation->is_in_stock() && ! $variation->is_on_backorder( 1 ) ) ) {
					continue;
				}

				$data = $product->get_available_variation( $variation );
				$html = isset( $data['availability_html'] ) ? (string) $data['availability_html'] : '';

				// The block shows the stock status itself.
				$html = trim( str_replace( wc_get_stock_html( $variation ), '', $html ) );

				if ( '' !== $html ) {
					$forms[ $variation->get_id() ] = array(
						'label' => wc_get_formatted_variation( $variation, true, false ),
						'html'  => $html,
					);
				}
			}

			return $forms;
		}

		/**
		 * Build the container that the script fills.
		 *
		 * @param WC_Product_Variable $product      Product.
		 * @param array[]             $forms        Label and HTML by variation ID.
		 * @param bool                $needs_picker Whether to offer a variation list.
		 * @return string
		 */
		private function get_markup( $product, array $forms, $needs_picker ) {
			$picker_id = 'cwginstock-variation-' . $product->get_id();
			ob_start();
			?>
			<div class="cwginstock-block-variations" data-product_id="<?php echo esc_attr( $product->get_id() ); ?>">
				<?php if ( $needs_picker ) : ?>
					<p class="cwginstock-block-variations__picker">
						<label for="<?php echo esc_attr( $picker_id ); ?>"><?php esc_html_e( 'Choose an option to be notified about', 'back-in-stock-notifier-for-woocommerce' ); ?></label>
						<select id="<?php echo esc_attr( $picker_id ); ?>">
							<?php if ( count( $forms ) > 1 ) : ?>
								<option value=""><?php esc_html_e( 'Choose an option', 'back-in-stock-notifier-for-woocommerce' ); ?></option>
							<?php endif; ?>
							<?php foreach ( $forms as $variation_id => $form ) : ?>
								<option value="<?php echo esc_attr( $variation_id ); ?>"><?php echo esc_html( wp_strip_all_tags( $form['label'] ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
				<?php endif; ?>
				<div class="cwginstock-block-variations__form" aria-live="polite"></div>
				<?php
				foreach ( $forms as $variation_id => $form ) {
					// Same HTML that the classic product page prints for the variation.
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<template data-variation_id="' . esc_attr( $variation_id ) . '">' . do_shortcode( $form['html'] ) . '</template>';
				}
				?>
			</div>
			<?php
			return ob_get_clean();
		}
	}

	new CWG_Instock_Block_Product();
}
