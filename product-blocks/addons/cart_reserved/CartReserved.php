<?php
/**
 * Cart Reserved Timer Addons Core.
 *
 * @package WOPB\CartReserved
 * @since v.3.2.0
 */

namespace WOPB;

defined( 'ABSPATH' ) || exit;

/**
 * CartReserved class.
 */
class CartReserved {

	/**
	 * Setup class.
	 *
	 * @since v.3.2.0
	 */
	public function __construct() {
		add_action( 'wp', array( $this, 'cart_reserved_action' ) ); // Cart Reserved Timer Action
		add_action( 'woocommerce_add_to_cart', array( $this, 'set_cookie_after_add_cart' ), 10, 6 ); // Set The Cookie For Every Add to Cart Button Trigger
		add_action( 'wopb_save_settings', array( $this, 'generate_css' ), 10, 1 ); // CSS Generator

		// Set Cookie If By Default Cookie Are Not Set
		if ( ! isset( $_COOKIE['wopb_cart_reserved_timer'] ) && absint( wopb_function()->get_setting( 'cart_reserved_time' ) ) ) {
			$this->set_cookie_after_add_cart();
		}
	}

	/**
	 * Each Add To Cart Set the Cookies
	 *
	 * @return void
	 * @since v.3.2.0
	 */
	public function set_cookie_after_add_cart() {
		if ( ! headers_sent() ) {
			setcookie( 'wopb_cart_reserved_timer', round( microtime( true ) * 1000 ), time() + ( (int) ( wopb_function()->get_setting( 'cart_reserved_time' ) ) * 60 ), '/' );
		} else {
			trigger_error( 'Reserved Timer Cookies not set for headers request sending issue', E_USER_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error -- intentional production diagnostic for a genuinely broken cookie-set attempt, not leftover debug code.
		}
	}

	/**
	 * Cart Reserved Timer Action
	 *
	 * @return void
	 * @since v.3.2.0
	 */
	public function cart_reserved_action() {
		if ( wc_get_page_id( 'cart' ) == get_the_ID() ) {
			if ( ! WC()->cart->is_empty() && wopb_function()->get_setting( 'wopb_cart_reserved' ) === 'true' ) {
				add_filter( 'wopb_common_script', '__return_true' );
			}
			if ( wc_post_content_has_shortcode( 'woocommerce_cart' ) || wopb_function()->is_builder() ) {
				add_action( 'woocommerce_before_cart_contents', array( $this, 'cart_content_hook' ) );
			} else {
				add_filter( 'the_content', array( $this, 'the_content_hook' ) );
			}
		}
	}

	/**
	 * Cart Reserved Timer Content Hook
	 *
	 * @return string
	 * @since v.3.2.0
	 */
	public function the_content_hook( $content ) {
		return $this->content( $content );
	}

	/**
	 * Cart Reserved Timer Before Cart Content Hook
	 *
	 * @return void
	 * @since v.3.2.0
	 */
	public function cart_content_hook() {
		echo wp_kses( $this->content(), wopb_function()->allowed_html_tags() );
	}

	/**
	 * Cart Reserved Timer Custom Message
	 *
	 * @param $content
	 * @return string
	 * @since v.3.2.0
	 */
	public function content( $content = '' ) {
		// Minutes; a stored non-numeric value would make the arithmetic below fatal on PHP 8, so it counts as off.
		$reserved_time = absint( wopb_function()->get_setting( 'cart_reserved_time' ) );
		if (
			WC()->cart->is_empty() ||
			! $reserved_time ||
			( isset( $_COOKIE['wopb_cart_reserved_timer'] ) && '0' == $_COOKIE['wopb_cart_reserved_timer'] )
		) {
			return $content;
		}
		if ( $reserved_time ) {
			$countTime = ( isset( $_COOKIE['wopb_cart_reserved_timer'] ) ? (int) sanitize_text_field( wp_unslash( $_COOKIE['wopb_cart_reserved_timer'] ) ) : 0 ) + ( $reserved_time * 60000 );
			$distance  = $countTime - ( time() * 1000 );
			$hours     = (int) floor( ( $distance % ( 1000 * 60 * 60 * 24 ) ) / ( 1000 * 60 * 60 ) );
			$minutes   = (int) floor( ( $distance % ( 1000 * 60 * 60 ) ) / ( 1000 * 60 ) );
			$seconds   = (int) floor( ( $distance % ( 1000 * 60 ) ) / 1000 );

			$timer_message       = explode( '{time}', wopb_function()->get_setting( 'cart_reserved_time_msg' ) );
			$cart_reversed_icons = wopb_function()->get_setting( 'cart_reserved_icon' );
			$cart_icon           = array(
				'fire'   => '🔥',
				'watch'  => '⏱️',
				'bell'   => '🔔',
				'timer'  => '⏳',
				'rocket' => '🚀',
				'bomb'   => '🧨',
				'blast'  => '💥',
			);

			$html          = '<div class="wopb-cart-reserved" data-expire="' . esc_attr( $reserved_time ) . '">';
				$html     .= '<div class="wopb-cart-reserved-icon"> ' . esc_html( isset( $cart_icon[ $cart_reversed_icons ] ) ? $cart_icon[ $cart_reversed_icons ] : '' ) . ' </div>';
				$html     .= '<div class="wopb-cart-reserved-content">';
					$html .= '<div class="wopb-cart-reserved-message">' . wp_kses_post( wopb_function()->get_setting( 'cart_reserved_msg' ) ) . '</div>';
					$html .= '<div class="wopb-cart-reserved-timer"> ' . ( isset( $timer_message[0] ) ? wp_kses_post( $timer_message[0] ) : '' ) . ' <div class="wopb-cart-time">' . ( $hours > 0 ? ( $hours > 9 ? esc_attr( $hours ) . ':' : '0' . $hours . ':' ) : '' ) . esc_attr( $minutes > 9 ? $minutes : '0' . $minutes ) . ':' . esc_attr( $seconds > 9 ? $seconds : '0' . $seconds ) . '</div> ' . ( isset( $timer_message[1] ) ? wp_kses_post( $timer_message[1] ) : '' ) . ' </div>';
				$html     .= '</div>';
			$html         .= '</div>';
			return wp_kses( $html, wopb_function()->allowed_html_tags() ) . $content;
		}
	}

	/**
	 * CSS Generator
	 *
	 * @param $key
	 * @return void
	 * @since v.3.2.0
	 */
	public function generate_css( $key ) {
		if ( 'wopb_cart_reserved' === $key && method_exists( wopb_function(), 'convert_css' ) ) {
			$settings = wopb_function()->get_setting();
			$css      = '.wopb-cart-reserved {';
				$bg           = wopb_function()->sanitize_css_color( $settings['cart_reserved_bg']['bg'] ?? '' );
				$border_width = wopb_function()->sanitize_css_number( $settings['cart_reserved_border']['border'] ?? '' );
				$css         .= 'background-color: ' . ( ! empty( $bg ) ? $bg : '#e2e2e2' ) . ';';
				$css         .= isset( $settings['cart_reserved_padding'] ) ? 'padding: ' . wopb_function()->sanitize_css_number( $settings['cart_reserved_padding'] ) . 'px;' : '';
				$css         .= 'border: ' .
					( ! empty( $border_width )
						? $border_width
						: 0
					) . 'px dashed ' .
					wopb_function()->sanitize_css_color( $settings['cart_reserved_border']['color'] ?? '' ) . ';';
				$css .= wopb_function()->convert_css( 'radius', $settings['cart_reserved_radius'] ?? '' );
			$css     .= '}';
			$css     .= '.wopb-cart-reserved:hover {';
				$hover_bg = wopb_function()->sanitize_css_color( $settings['cart_reserved_bg']['hover_bg'] ?? '' );
				$css     .= ! empty( $hover_bg ) ? 'background-color: ' . $hover_bg . ';' : '';
			$css     .= '}';

			$css     .= '.wopb-cart-reserved-message {';
				$css .= wopb_function()->convert_css( 'general', $settings['cart_reserved_msg_typo'] );
			$css     .= '}';
			$css     .= '.wopb-cart-reserved-message:hover {';
				$css .= wopb_function()->convert_css( 'hover', $settings['cart_reserved_msg_typo'] );
			$css     .= '}';

			$css     .= '.wopb-cart-reserved-timer {';
				$css .= wopb_function()->convert_css( 'general', $settings['cart_reserved_typo'] );
			$css     .= '}';
			$css     .= '.wopb-cart-reserved-timer:hover {';
				$css .= wopb_function()->convert_css( 'hover', $settings['cart_reserved_typo'] );
			$css     .= '}';
			$css     .= '.wopb-cart-time {';
				$css .= isset( $settings['cart_reserved_timer_color']['color'] ) ? 'color: ' . wopb_function()->sanitize_css_color( $settings['cart_reserved_timer_color']['color'] ) . ';' : '';
			$css     .= '}';
			$css     .= '.wopb-cart-time:hover {';
				$css .= isset( $settings['cart_reserved_timer_color']['hover_color'] ) ? 'color: ' . wopb_function()->sanitize_css_color( $settings['cart_reserved_timer_color']['hover_color'] ) . ';' : '';
			$css     .= '}';
			$css     .= '.wopb-cart-reserved-icon {';
				$icon_size = wopb_function()->sanitize_css_number( $settings['cart_reserved_icon_size'] ?? '' );
				$css      .= 'font-size: ' . ( ! empty( $icon_size ) ? $icon_size : 25 ) . 'px;';
			$css     .= '}';

			wopb_function()->update_css( $key, 'add', $css );
		}
	}
}
