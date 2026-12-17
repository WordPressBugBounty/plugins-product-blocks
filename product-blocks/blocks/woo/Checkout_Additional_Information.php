<?php
namespace WOPB\blocks;

defined( 'ABSPATH' ) || exit;

class Checkout_Additional_Information {
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function get_attributes() {
		return array(
			'showTitle'     => true,
			'sectionTitle'  => 'Additional Information',
			'currentPostId' => '',
		);
	}

	public function register() {
		register_block_type(
			'product-blocks/checkout-additional-information',
			array(
				'editor_script'   => 'wopb-blocks-builder-script',
				'editor_style'    => 'wopb-blocks-editor-css',
				'render_callback' => array( $this, 'content' ),
			)
		);
	}

	public function content( $attr, $noAjax = false ) {
		$attr = wp_parse_args( $attr, $this->get_attributes() );

		if ( is_checkout() ) {
			$wraper_before = $wraper_after = $content = '';
			$block_name    = 'checkout-additional-information';

			if ( function_exists( 'WC' ) ) {
				$attr['className'] = ! empty( $attr['className'] ) ? preg_replace( '/[^A-Za-z0-9_ -]/', '', $attr['className'] ) : '';

				$wraper_before     .= '<div ' . ( isset( $attr['advanceId'] ) ? 'id="' . esc_attr( sanitize_html_class( $attr['advanceId'] ) ) . '" ' : '' ) . ' class="wp-block-product-blocks-' . esc_attr( $block_name ) . ' wopb-block-' . esc_attr( sanitize_html_class( $attr['blockId'] ) ) . ' ' . esc_attr( $attr['className'] ) . '">';
					$wraper_before .= '<div class="wopb-product-wrapper">';

				if ( ! is_admin() ) {
					if ( isset( WC()->customer ) ) {
						$wopb_buffer_level_1 = ob_get_level();
						ob_start();
						try {
							require_once WOPB_PATH . 'blocks/woo/checkout/additional_information/Template.php';
							$content .= wopb_function()->kses_form_html(
								ob_get_clean(),
								wopb_function()->allowed_form_html(
									array(
										'noscript' => array(),
										'wc-order-attribution-inputs' => array(),
										'span'     => array( 'translate' => true ),
									)
								)
							);
						} finally {
							while ( ob_get_level() > $wopb_buffer_level_1 ) {
								if ( ! ob_end_clean() ) {
									break;
								}
							}
						}
					}
				}

					$wraper_after .= '</div>';
				$wraper_after     .= '</div>';
			}

			return $wraper_before . $content . $wraper_after;
		}
	}
}
