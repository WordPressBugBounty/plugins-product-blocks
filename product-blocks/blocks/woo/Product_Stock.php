<?php
namespace WOPB\blocks;

defined( 'ABSPATH' ) || exit;

class Product_Stock {

	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function register() {
		register_block_type(
			'product-blocks/product-stock',
			array(
				'editor_script'   => 'wopb-blocks-builder-script',
				'editor_style'    => 'wopb-blocks-editor-css',
				'render_callback' => array( $this, 'content' ),
			)
		);
	}

	public function content( $attr ) {
		global $product;
		$product       = wc_get_product(); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WooCommerce's own $product global, not plugin-defined.
		$block_name    = 'product-stock';
		$wraper_before = $wraper_after = $content = '';

		$allowed_html_tags = wopb_function()->allowed_html_tags();

		if ( ! empty( $product ) ) {
			// Other plugins filter availability and may drop keys (e.g. booking products).
			$availability = wp_parse_args(
				(array) $product->get_availability(),
				array(
					'availability' => '',
					'class'        => '',
				)
			);
			$stock_status = $product->get_stock_status();

			// Block defaults are not saved, so fall back to the editor defaults.
			$attr = wp_parse_args(
				(array) $attr,
				array(
					'stockInLabel'   => 'In Stock',
					'stockOutLabel'  => 'Out of Stock',
					'stockBackLabel' => 'Available on backorder',
				)
			);

			// The default English labels are shown translated; custom labels stay as typed.
			$labels = array(
				'instock'     => 'In Stock' === $attr['stockInLabel'] ? __( 'In Stock', 'product-blocks' ) : $attr['stockInLabel'],
				'outofstock'  => 'Out of Stock' === $attr['stockOutLabel'] ? __( 'Out of Stock', 'product-blocks' ) : $attr['stockOutLabel'],
				'onbackorder' => 'Available on backorder' === $attr['stockBackLabel'] ? __( 'Available on backorder', 'product-blocks' ) : $attr['stockBackLabel'],
			);

			// Tracked in-stock products keep WooCommerce's remaining quantity text, e.g. "5 in stock".
			$show_quantity = 'instock' === $stock_status && $product->managing_stock() && $availability['availability'];

			if ( ! $show_quantity && ! empty( $labels[ $stock_status ] ) ) {
				$availability['availability'] = wp_kses( $labels[ $stock_status ], $allowed_html_tags );
			} elseif ( empty( $availability['availability'] ) ) {
				return '';
			}

			$stock_html = '';
			if ( ! empty( $availability['availability'] ) ) {
				$stock_html = '<p class="stock ' . esc_attr( $availability['class'] ) . '">' . wp_kses_post( $availability['availability'] ) . '</p>';
			}

			if ( has_filter( 'woocommerce_stock_html' ) ) {
				wc_deprecated_function( 'The woocommerce_stock_html filter', '', 'woocommerce_get_stock_html' );
				$stock_html = apply_filters( 'woocommerce_stock_html', $stock_html, $availability['availability'], $product );
			}
			// Themes such as Astra rebuild this HTML from get_availability(); give them the block's label too.
			$label_filter = static function ( $text, $item ) use ( $product, $availability ) {
				return ( $item && $item->get_id() === $product->get_id() ) ? $availability['availability'] : $text;
			};
			add_filter( 'woocommerce_get_availability_text', $label_filter, 99, 2 );
			$stock_html = apply_filters( 'woocommerce_get_stock_html', $stock_html, $product );
			remove_filter( 'woocommerce_get_availability_text', $label_filter, 99 );

				$attr['className'] = ! empty( $attr['className'] ) ? preg_replace( '/[^A-Za-z0-9_ -]/', '', $attr['className'] ) : '';

				$wraper_before     .= '<div ' . ( isset( $attr['advanceId'] ) ? 'id="' . esc_attr( sanitize_html_class( $attr['advanceId'] ) ) . '" ' : '' ) . ' class="wp-block-product-blocks-' . esc_attr( $block_name ) . ' wopb-block-' . esc_attr( sanitize_html_class( $attr['blockId'] ) ) . ' ' . esc_attr( $attr['className'] ) . '">';
					$wraper_before .= '<div class="wopb-product-wrapper">';

			if ( ! empty( $stock_html ) ) {
				$content .= wp_kses( $stock_html, $allowed_html_tags );
			}

					$wraper_after .= '</div>';
				$wraper_after     .= '</div>';
		}

		return $wraper_before . $content . $wraper_after;
	}
}
