<?php
/**
 * Quickview Addons Core.
 *
 * @package WOPB\Quickview
 * @since v.1.1.0
 */

namespace WOPB;

defined( 'ABSPATH' ) || exit;

/**
 * Quickview class.
 */
class Quickview {


	/**
	 * Setup class.
	 *
	 * @since v.1.1.0
	 */

	private $is_mobile;

	private $allowed_html_tag;

	public function __construct() {
		$position_filters       = $this->button_position_filters();
		$quick_view_position    = wopb_function()->get_setting( 'quick_view_position' );
		$this->is_mobile        = wp_is_mobile();
		$this->allowed_html_tag = wopb_function()->allowed_html_tags();

		add_action( 'wc_ajax_wopb_quickview', array( $this, 'wopb_quickview_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_quickview', array( $this, 'wopb_quickview_callback' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'add_quickview_scripts' ) );

		// Quick view in default woocommerce shop pages
		if ( isset( $position_filters[ $quick_view_position ] ) ) {
			add_filter( $position_filters[ $quick_view_position ], array( $this, 'quick_view_in_cart' ), 20, 2 );
		}
		if ( 'shortcode' === $quick_view_position ) {
			add_shortcode( 'wopb_quick_view_button', array( $this, 'quick_view_shortcode' ) );
		}

		add_filter(
			'wopb_active_modal',
			array( $this, 'filter_modal_loaders' )
		);
		add_action( 'wopb_save_settings', array( $this, 'generate_css' ), 10, 1 ); // CSS Generator

		add_filter( 'wopb_grid_quickview', array( $this, 'get_grid_quick_view' ), 10, 4 );
	}


	/**
	 * QuickView HTML
	 *
	 * @since v.4.0.0
	 * @return STRING
	 */
	public function get_grid_quick_view( $output, $post, $post_id, $position = '' ) {
		$this->enqueue_quickview_assets();
		$modal_wrapper_class  = 'wopb-quick-view-wrapper wopb-layout-' . wopb_function()->get_setting( 'quick_view_layout' );
		$click_action_setting = wopb_function()->get_setting( 'quick_view_click_action' );
		$modal_wrapper_class .= ( 'right_sidebar' === $click_action_setting || 'left_sidebar' === $click_action_setting ) ? ' wopb-sidebar-wrap wopb-' . $click_action_setting : '';
		$quick_view_text      = wopb_function()->get_setting( 'quick_view_text' );

		$html           = '<div
            class="wopb-quickview-btn wopb_meta_svg_con"
            data-list="' . esc_attr( implode( ',', wopb_function()->get_ids( $post ) ) ) . '"
            data-postid="' . esc_attr( $post_id ) . '"
            data-modal_wrapper_class="' . esc_attr( $modal_wrapper_class ) . '"
            data-open-animation="wopb-' . esc_attr( wopb_function()->get_setting( 'quick_view_open_animation' ) ) . '"
            data-close-animation="wopb-' . esc_attr( wopb_function()->get_setting( 'quick_view_close_animation' ) ) . '"
            data-modal-loader="' . esc_attr( wopb_function()->get_setting( 'quick_view_loader' ) ) . '"
            defaultWooPage="">';
			$html       .= '<span class="wopb-tooltip-text">';
				$html .= wopb_function()->svg_icon( wopb_function()->get_setting( 'quick_view_button_icon' ) );
		if ( $quick_view_text ) {
			$tooltipPosition = $position ? sanitize_html_class( $position ) : 'left';
			$html           .= '<span class="wopb-tooltip-text-' . esc_attr( $tooltipPosition ) . '">';
				$html       .= esc_html( $quick_view_text );
			$html           .= '</span>';
		}
			$html .= '</span>';
		$html       .= '</div>';

		return $output . wp_kses( $html, wopb_function()->allowed_html_tags() );
	}


	/**
	 * Quickview Addons Initial Setup Action
	 *
	 * @return NULL
	 * @since v.2.1.8
	 */
	public function add_quickview_scripts() {
		// WooCommerce's gallery and variation scripts stay global: WooCommerce prints their settings
		// (wc_single_product_params) in the head, which a script enqueued mid-page misses.
		// Slick and the Quick View script are only registered here and enqueued by
		// enqueue_quickview_assets() when a page actually prints a Quick View button.
		wp_enqueue_script( 'wc-add-to-cart-variation' );
		wp_enqueue_script( 'wc-single-product' );
		wp_enqueue_script( 'flexslider' );

		wp_enqueue_style( 'wopb-modal-css', WOPB_URL . 'assets/css/modal.min.css', array(), WOPB_VER );
		wp_enqueue_style( 'wopb-animation-css', WOPB_URL . 'assets/css/animation.min.css', array(), WOPB_VER );
		wp_enqueue_style( 'wopb-quickview-style', WOPB_URL . 'addons/quick_view/css/quick_view.min.css', array(), WOPB_VER );
		wp_register_style( 'wopb-slick-style', WOPB_URL . 'assets/css/slick.css', array(), WOPB_VER );
		wp_register_style( 'wopb-slick-theme-style', WOPB_URL . 'assets/css/slick-theme.css', array(), WOPB_VER );
		wp_register_script( 'wopb-slick-script', WOPB_URL . 'assets/js/slick.min.js', array( 'jquery' ), WOPB_VER, true );
		wp_register_script( 'wopb-quickview', WOPB_URL . 'addons/quick_view/js/quickview.js', array( 'jquery' ), WOPB_VER, true ); // quickview.js does not use wp.apiFetch.

		wp_localize_script(
			'wopb-quickview',
			'wopb_quickview',
			array(
				'ajax'                    => admin_url( 'admin-ajax.php' ),
				'security'                => wp_create_nonce( 'wopb-nonce' ),
				'isVariationSwitchActive' => wopb_function()->get_setting( 'wopb_variation_swatches' ),
			)
		);
	}

	/**
	 * Enqueue the Quick View scripts once a button is printed
	 *
	 * Called from the button builders, so pages without a Quick View button don't load Slick.
	 * Scripts enqueued while the page renders print in the footer.
	 *
	 * @since 4.6.5
	 * @return void
	 */
	public function enqueue_quickview_assets() {
		if ( is_admin() || wp_script_is( 'wopb-quickview', 'enqueued' ) ) {
			return;
		}
		if ( ! wp_script_is( 'wopb-quickview', 'registered' ) ) {
			$this->add_quickview_scripts();
		}
		wp_enqueue_style( 'wopb-slick-style' );
		wp_enqueue_style( 'wopb-slick-theme-style' );
		wp_enqueue_script( 'wopb-slick-script' );
		wp_enqueue_script( 'wopb-quickview' );
	}


	/**
	 * Quickview Addons Initial Setup Action
	 *
	 * @return NULL
	 * @since v.1.1.0
	 */
	public function initial_setup() {
		$settings = wopb_function()->get_setting();
		// Set Default Value
		$initial_data = array(
			'quick_view_mobile_enable'        => '',
			'quick_view_shop_enable'          => 'yes',
			'quick_view_archive_enable'       => 'yes',
			'quick_view_click_action'         => 'popup',
			'quick_view_loader'               => 'loader_1',
			'quick_view_open_animation'       => 'zoom_in',
			'quick_view_close_animation'      => 'zoom_out',
			'quick_view_product_navigation'   => 'yes',

			'quick_view_text'                 => __( 'Quick View', 'product-blocks' ),
			'quick_view_position'             => 'bottom_cart',
			'quick_view_button_icon_enable'   => 'yes',
			'quick_view_button_icon'          => 'quick_view_3',
			'quick_view_button_icon_position' => 'before_text',

			'quick_view_contents'             => $this->quick_view_contents( 'default' ),
			'quick_view_image_type'           => 'image_with_gallery',
			'quick_view_image_gallery'        => 'bottom',
			'quick_view_image_pagination'     => 'line',
			'quick_view_image_effect'         => 'yes',
			'quick_view_image_effect_type'    => 'zoom',
			'quick_view_image_hover_icon'     => 'zoom_1',

			'quick_view_buy_now'              => 'yes',
			'quick_view_thumbnail_freeze'     => 'yes',
			'quick_view_close_button'         => 'yes',
			'quick_view_close_add_to_cart'    => 'yes',

			'quick_view_layout'               => 1,
			'quick_view_preset'               => '1',

			'quick_view_btn_typo'             => array(
				'size'        => 14,
				'bold'        => false,
				'italic'      => false,
				'underline'   => false,
				'color'       => 'rgba(7, 7, 7, 1)',
				'hover_color' => 'rgba(255, 23, 107, 1)',
			),
			'quick_view_btn_bg'               => array(
				'bg'       => '',
				'hover_bg' => '',
			),
			'quick_view_btn_padding'          => array(
				'top'    => 0,
				'bottom' => 0,
				'left'   => 0,
				'right'  => 0,
			),
			'quick_view_btn_border'           => array(
				'border' => 0,
				'color'  => '',
			),
			'quick_view_btn_radius'           => 0,
			'quick_view_icon_size'            => 16,
			'quick_view_btn_align'            => '',

			'quick_view_modal_bg'             => '#FFFFFF',
			'quick_view_title_typo'           => array(
				'size'        => 14,
				'bold'        => false,
				'italic'      => false,
				'underline'   => false,
				'color'       => '#070707',
				'hover_color' => '',
			),
			'quick_view_content_inner_gap'    => 15,
			'quick_view_thumbnail_ratio'      => 'default',
			'quick_view_thumbnail_height'     => 350,
			'quick_view_thumbnail_width'      => 400,
			'quick_view_modal_btn_typo'       => array(
				'size'        => 14,
				'bold'        => false,
				'italic'      => false,
				'underline'   => false,
				'color'       => '#ffffff',
				'hover_color' => '#ff176b',
			),
			'quick_view_modal_btn_border'     => array(
				'border' => 1,
				'color'  => '#ff176b',
			),
			'quick_view_modal_btn_bg'         => array(
				'bg'       => '#ff176b',
				'hover_bg' => '#ffffff',
			),
		);
		foreach ( $initial_data as $key => $val ) {
			if ( ! isset( $settings[ $key ] ) ) {
				wopb_function()->set_setting( $key, $val );
			}
		}
		$this->generate_css( 'wopb_quickview' );
	}

	/**
	 * Quickview Add Action Callback.
	 *
	 * @return null
	 * @since v.1.1.0
	 */
	public function wopb_quickview_callback() {
		if ( empty( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			return;
		}
		$params = array(
			'post_id'   => isset( $_POST['postid'] ) ? absint( wp_unslash( $_POST['postid'] ) ) : 0,
			'post_list' => isset( $_POST['postList'] ) ? sanitize_text_field( wp_unslash( $_POST['postList'] ) ) : '',
		);
		if ( ! wopb_function()->can_view_product( $params['post_id'] ) ) {
			return;
		}
		$image_effect      = wopb_function()->get_setting( 'quick_view_image_effect' );
		$image_effect_type = wopb_function()->get_setting( 'quick_view_image_effect_type' );
		?>
		<div class="wopb-modal-header">
			<?php if ( wopb_function()->get_setting( 'quick_view_close_button' ) === 'yes' ) { ?>
				<a class="wopb-modal-close" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Close', 'product-blocks' ); ?>">
					<?php echo wp_kses( wopb_function()->svg_icon( 'close' ), $this->allowed_html_tag ); ?>
				</a>
			<?php } ?>
		</div>
		<div
			class="wopb-modal-body"
			data-outside_click="yes"
			data-product_id="<?php echo esc_attr( $params['post_id'] ); ?>"
			data-modal_close_after_cart="<?php echo esc_attr( wopb_function()->get_setting( 'quick_view_close_add_to_cart' ) ); ?>"
		>
			<div class="woocommerce-message wopb-d-none" role="alert"></div>
			<?php $this->quick_view_content( $params ); ?>
		</div>
		<?php if ( 'yes' === $image_effect && 'popup' === $image_effect_type ) { ?>
			<div class="wopb-quick-view-zoom wopb-zoom-2 wopb-d-none">
				<a class="wopb-zoom-close wopb-modal-close-icon" role="button" tabindex="0" aria-label="<?php esc_attr_e( 'Close', 'product-blocks' ); ?>"></a>
				<img alt="Zoom Image" src="">
			</div>
			<?php
		}
		if ( wopb_function()->get_setting( 'quick_view_product_navigation' ) === 'yes' && $params['post_list'] ) {
			$this->quick_view_navigation( $params );
		}
		die();
	}

	/**
	 * Allowed HTML for the WooCommerce add to cart form: the shared form list plus what WooCommerce
	 * and add-ons print there (variation image template, hidden file inputs, SVG icons, styled controls).
	 *
	 * @return array
	 */
	private function allowed_cart_html() {
		return wopb_function()->allowed_form_html(
			array(
				'template' => array(
					'id'     => true,
					'class'  => true,
					'data-*' => true,
				),
				'input'    => array(
					'hidden' => true,
					'style'  => true,
				),
				'select'   => array(
					'hidden' => true,
					'style'  => true,
				),
				'button'   => array( 'style' => true ),
				'textarea' => array( 'style' => true ),
				'div'      => array(
					'hidden'        => true,
					'readonly'      => true,
					'aria-relevant' => true,
				),
				'img'      => array(
					'itemprop'      => true,
					'fetchpriority' => true,
				),
				'svg'      => array(
					'aria-hidden' => true,
					'focusable'   => true,
					'role'        => true,
				),
				'g'        => array( 'data-*' => true ),
				'path'     => array(
					'data-*'    => true,
					'fill-rule' => true,
				),
			)
		);
	}

	/**
	 * Quick View Navigation
	 *
	 * @since v.3.1.5
	 * @param $params
	 * @return null
	 */
	public function quick_view_navigation( $params ) {
		?>
		<div class="wopb-quick-view-navigation wopb-d-none">
			<?php
			$p_id     = explode( ',', $params['post_list'] );
			$search   = array_search( $params['post_id'], $p_id );
			$previous = isset( $p_id[ $search - 1 ] ) ? $p_id[ $search - 1 ] : '';
			$next     = isset( $p_id[ $search + 1 ] ) ? $p_id[ $search + 1 ] : '';

			foreach ( array( 'previous', 'next' ) as $key => $type ) {
				$thumbnail = get_post_thumbnail_id( ${$type} );
				if ( ${$type} && wopb_function()->can_view_product( ${$type} ) ) {
					?>
					<div
						class="wopb-nav-arrow wopb-quick-view-<?php echo esc_attr( $type ); ?>"
						data-list="<?php echo esc_attr( $params['post_list'] ); ?>"
						data-postid="<?php echo esc_attr( ${$type} ); ?>"
						data-modal-loader="<?php echo esc_attr( wopb_function()->get_setting( 'quick_view_loader' ) ); ?>">
						<span class="wopb-nav-icon">
							<?php echo wp_kses( wopb_function()->svg_icon( 'previous' === $type ? 'leftAngle2' : 'rightAngle2' ), $this->allowed_html_tag ); ?>
						</span>
						<div class="wopb-quick-view-btn-image">
							<?php
							if ( $thumbnail ) {
								$t_img = wp_get_attachment_image_src( $thumbnail, 'thumbnail' );
								if ( isset( $t_img[0] ) ) {
									?>
									<img src="<?php echo esc_url( $t_img[0] ); ?>" />
								<?php } ?>
							<?php } ?>
							<span class="wopb-nav-title"><?php echo esc_html( get_the_title( ${$type} ) ); ?></span>
						</div>
					</div>
				<?php } ?>
			<?php } ?>
		</div>
		<?php
	}

	/**
	 * Quick View Contents
	 *
	 * @since v.3.1.5
	 * @param $params
	 * @return null
	 */
	public function quick_view_content( $params = array() ) {
		global $post;
		$post_id = $params['post_id'];
		$post    = get_post( $post_id, OBJECT );
		setup_postdata( $post );
		$product = wc_get_product( $post_id );

		$view_contents     = wopb_function()->get_setting( 'quick_view_contents' );
		$content_keys      = array_column( $view_contents, 'key' );
		$quick_view_layout = wopb_function()->get_setting( 'quick_view_layout' );
		$content_class     = ' wopb-' . $product->get_type() . '-product';

		$rating_count = $product->get_rating_count();
		$review_count = $product->get_review_count();
		$average      = $product->get_average_rating();

		if ( 2 == $quick_view_layout ) {
			?>
			<div class="wopb-product-info">
				<?php
					woocommerce_template_single_title();
					echo '<div class="woocommerce-product-rating">';
						echo wp_kses_post( wc_get_rating_html( $average, $rating_count ) );
						echo '<span class="woocommerce-review-link">';
							echo '(<span class="count">' . esc_html( $review_count ) . '</span> ' . esc_html__( 'customer review', 'product-blocks' ) . ')';
						echo '</span>';
					echo '</div>';
				?>
			</div>
		<?php } ?>

		<div class="wopb-main-section">
			<?php
			if ( in_array( 'image', $content_keys ) ) {
				$this->quick_view_image( $product );
			}
			?>
			<div class="wopb-quick-view-content <?php echo esc_attr( $content_class ); ?>">
				<?php
				foreach ( $view_contents as $content ) {
					switch ( $content['key'] ) {
						case 'title':
							if ( 2 != $quick_view_layout ) {
								woocommerce_template_single_title();
							}
							break;
						case 'rating':
							if ( in_array( $quick_view_layout, array( 1, 4, 5 ) ) ) {
								woocommerce_template_single_rating();
							} elseif ( 3 == $quick_view_layout ) {
								?>
								<div class="wopb-rating-info">
									<?php
									woocommerce_template_single_rating();
									$this->stock_status( $product );
									?>
								</div>
								<?php
							}
							break;
						case 'price':
							if ( $product->get_price() ) {
								$save_percentage = ( $product->get_sale_price() && (float) $product->get_regular_price() > 0 ) ? round( ( $product->get_regular_price() - $product->get_sale_price() ) / $product->get_regular_price() * 100 ) . '%' : '';
								echo '<div>';
									woocommerce_template_single_price();
								if ( $save_percentage ) {
									echo '<span class="wopb-discount-percentage">' . esc_html( $save_percentage ) . '</span>';
								}
									echo '</div>';
							}
							break;
						case 'description':
							woocommerce_template_single_excerpt();
							break;
						case 'stock_status':
							if ( 3 != $quick_view_layout ) {
								$this->stock_status( $product );
							}
							break;
						case 'add_to_cart':
							echo '<div>';
								$wopb_buffer_level_1 = ob_get_level();
								ob_start();
							try {
								add_action( 'woocommerce_before_quantity_input_field', array( $this, 'quick_view_before_add_to_cart_quantity' ) );
								add_action( 'woocommerce_after_quantity_input_field', array( $this, 'quick_view_after_add_to_cart_quantity' ) );
								// The modal already has its own stock line; don't print WooCommerce's a second time.
								$content_keys = wp_list_pluck( $view_contents, 'key' );
								$shows_stock  = 3 == $quick_view_layout ? in_array( 'rating', $content_keys, true ) : in_array( 'stock_status', $content_keys, true ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- the layout setting may be a string or an int.
								if ( $shows_stock ) {
									add_filter( 'woocommerce_get_stock_html', '__return_empty_string', 99 );
								}
								woocommerce_template_single_add_to_cart();
								remove_filter( 'woocommerce_get_stock_html', '__return_empty_string', 99 );
								echo wp_kses( ob_get_clean(), $this->allowed_cart_html() );
							} finally {
								while ( ob_get_level() > $wopb_buffer_level_1 ) {
									if ( ! ob_end_clean() ) {
										break;
									}
								}
							}
								echo '<div class="wopb-cart-bottom">' . wp_kses( apply_filters( 'wopb_quick_view_bottom_cart', '', $product->get_id() ), wopb_function()->allowed_html_tags() ) . '</div>';
							if ( wopb_function()->get_setting( 'quick_view_buy_now' ) && ! $product->is_type( array( 'external', 'variable' ) ) ) {
								$wopb_buffer_level_2 = ob_get_level();
								ob_start();
								try {
									$this->quick_buy_now_button();
									echo wp_kses( ob_get_clean(), $this->allowed_cart_html() );
								} finally {
									while ( ob_get_level() > $wopb_buffer_level_2 ) {
										if ( ! ob_end_clean() ) {
											break;
										}
									}
								}
							}
								echo '</div>';
							break;
						case 'meta':
							woocommerce_template_single_meta();
							break;
						case 'view_details':
							echo '<a class="wopb-product-details" href="' . esc_url( $product->get_permalink() ) . '">' . esc_html__( 'View Full Product Details', 'product-blocks' ) . '</a>';
							break;
						case 'social_share':
							$this->social_share( $product );
							break;
						case 'campaign_count':
						case 'delivery_info':
						case 'payment_info':
							break;
						default:
							break;
					}
				}
				?>
			</div>
		</div>
		<?php
		wp_reset_postdata();
	}

	/**
	 * Product Stock Status
	 *
	 * @param $product
	 * @return null
	 * @since v.3.1.5
	 */
	public function stock_status( $product ) {

		?>
		<div class="wopb-product-stock-status">
			<?php
			$availability = $product->get_availability();
			if ( $product->get_stock_status() === 'instock' ) {
				// Show WooCommerce's own text ("10 in stock") when it has one, so the modal matches the product page.
				$in_stock_text = ! empty( $availability['availability'] ) ? $availability['availability'] : __( 'In Stock', 'product-blocks' );
				echo '<span class="wopb-product-in-stock">' . esc_html( $in_stock_text ) . '</span>';
			} elseif ( $product->get_stock_status() === 'onbackorder' ) {
				echo '<span class="wopb-product-in-stock">' . esc_html( ! empty( $availability['availability'] ) ? $availability['availability'] : __( 'Available on backorder', 'product-blocks' ) ) . '</span>';
			} elseif ( $product->get_stock_status() === 'outofstock' ) {
				echo '<span class="wopb-product-out-stock">' . esc_html__( 'Out of stock', 'product-blocks' ) . '</span>';
			}
			?>
		</div>
		<?php
	}

	/**
	 * Quick View Buy Now Button
	 *
	 * @since v.3.1.5
	 * @return null
	 */
	public function quick_buy_now_button() {
		global $product;
		?>
		<div>
			<a
				class="wopb-quickview-buy-btn single_add_to_cart_button button alt"
				value="<?php echo esc_attr( $product->get_ID() ); ?>"
				data-cart_type="buy_now"
				data-redirect="<?php echo esc_url( wc_get_checkout_url() ); ?>"
			>
				<?php echo esc_html__( 'Buy Now', 'product-blocks' ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Quick View Image
	 *
	 * @since v.3.1.5
	 * @param $params
	 * @return null
	 */
	public function quick_view_image( $product ) {
		$image_effect = wopb_function()->get_setting( 'quick_view_image_effect' );
		$image_effect_type = wopb_function()->get_setting( 'quick_view_image_effect_type' );
		$image_wrapper_class = wopb_function()->get_setting( 'quick_view_thumbnail_freeze' ) === 'yes' && ! $this->is_mobile ? ' wopb-image-sticky' : '';
		?>
		<div class="wopb-quick-view-image <?php echo esc_attr( $image_wrapper_class ); ?>">
			<div class="<?php echo esc_attr( $image_wrapper_class ); ?>">
			<?php
			if (
					'yes' === $image_effect &&
					'zoom' === $image_effect_type &&
					! $this->is_mobile
				) {
				?>
				<div class="wopb-zoom-image-outer wopb-zoom-1">
					<div class="wopb-zoom-image-inner">
						<img alt="Zoom Image">
					</div>
				</div>
				<?php
			}
				$slick_html = array( new QuickviewRenderProductGalleryCallback( $product ), 'render_product_gallery' );
			$gallery_classes = array( $this, 'gallery_class_names' );
			add_filter( 'wc_get_template', array( $this, 'product_image_template' ), 20, 5 );
			add_action( 'woocommerce_product_thumbnails', $slick_html );
			add_filter( 'woocommerce_single_product_image_gallery_classes', $gallery_classes );
			add_filter( 'woocommerce_single_product_image_thumbnail_html', array( $this, 'hide_thumbnail_html' ), 10, 2 );
			woocommerce_show_product_images();
			remove_filter( 'woocommerce_single_product_image_gallery_classes', $gallery_classes );
			remove_filter( 'woocommerce_single_product_image_thumbnail_html', array( $this, 'hide_thumbnail_html' ), 10, 2 );
			remove_action( 'woocommerce_product_thumbnails', $slick_html );
			?>
		</div>
		<?php
	}

	/**
	 * Before Quantity
	 *
	 * @since v.3.1.5
	 * @return null
	 */
	public function quick_view_before_add_to_cart_quantity() {
		echo '<span class="wopb-add-to-cart-minus">' . wp_kses( wopb_function()->svg_icon( 'minus_2' ), wopb_function()->allowed_html_tags() ) . '</span>';
	}

	/**
	 * After Quantity
	 *
	 * @since v.3.1.5
	 * @param $params
	 * @return null
	 */
	public function quick_view_after_add_to_cart_quantity() {
		echo '<span class="wopb-add-to-cart-plus">' . wp_kses( wopb_function()->svg_icon( 'plus_3' ), wopb_function()->allowed_html_tags() ) . '</span>';
	}

	/**
	 * Product social share icons
	 *
	 * @since v.3.1.5
	 * @param $product
	 * @return null
	 *
	 */
	public function social_share( $product ) {
		$link = $product->get_permalink();
		?>
		<div class="wopb-product-social-share">
			<span><?php echo esc_html__( 'Social Share', 'product-blocks' ); ?></span>
			<a href="<?php echo esc_url( 'https://www.facebook.com/sharer.php?u=' . $link ); ?>" target="_blank" class="wopb-share-facebook">
				<?php echo wp_kses( wopb_function()->svg_icon( 'facebook' ), $this->allowed_html_tag ); ?>
			</a>
			<a href="<?php echo esc_url( 'https://www.linkedin.com/sharing/share-offsite/?url=' . $link ); ?>" target="_blank" class="wopb-share-linkedin">
				<?php echo wp_kses( wopb_function()->svg_icon( 'linkedin' ), $this->allowed_html_tag ); ?>
			</a>
			<a href="<?php echo esc_url( 'https://twitter.com/share?url=' . $link ); ?>" target="_blank" class="wopb-share-twitter">
				<?php echo wp_kses( wopb_function()->svg_icon( 'twitter' ), $this->allowed_html_tag ); ?>
			</a>
			<a href="<?php echo esc_url( 'https://pinterest.com/pin/create/link/?url=' . $link ); ?>" target="_blank" class="wopb-share-pinterest">
				<?php echo wp_kses( wopb_function()->svg_icon( 'pinterest' ), $this->allowed_html_tag ); ?>
			</a>
			<a href="<?php echo esc_url( 'https://web.skype.com/share?url=' . $link ); ?>" target="_blank" class="wopb-share-skype">
				<?php echo wp_kses( wopb_function()->svg_icon( 'skype' ), $this->allowed_html_tag ); ?>
			</a>
		</div>
		<?php
	}

	/**
	 * Quick View Button
	 *
	 * @return null
	 * @since v.3.1.5
	 */
	public function quick_view_shortcode( $atts = array() ) {
		// [wopb_quick_view_button id="123"] works anywhere; without an id it needs a product in the loop.
		$atts       = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), 'wopb_quick_view_button' );
		$product_id = absint( $atts['id'] ) ? absint( $atts['id'] ) : get_the_ID();
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			return '';
		}
		$wopb_buffer_level_3 = ob_get_level();
		ob_start();
		try {
			$this->quick_view_button( $product_id );
			return wp_kses( ob_get_clean(), wopb_function()->allowed_html_tags() );
		} finally {
			while ( ob_get_level() > $wopb_buffer_level_3 ) {
				if ( ! ob_end_clean() ) {
					break;
				}
			}
		}
	}

	public function quick_view_button( $product_id = 0 ) {
		global $wp_query;
		$params = array(
			'source'  => 'default',
			'post'    => new \WP_Query( $wp_query->query_vars ),
			'post_id' => $product_id ? absint( $product_id ) : get_the_ID(),
		);
		echo wp_kses( (string) $this->get_quick_view( $params ), wopb_function()->allowed_html_tags() );
	}

	/**
	 * QuickView HTML
	 *
	 * @since v.1.1.0
	 * @return STRING
	 */
	public function get_quick_view( $params = array() ) {
		if ( wopb_function()->get_setting( 'quickview_mobile_disable' ) !== 'yes' || ! wp_is_mobile() ) {
			$this->enqueue_quickview_assets();
			$output = '';

			$modal_wrapper_class        = 'wopb-quick-view-wrapper wopb-layout-' . wopb_function()->get_setting( 'quick_view_layout' );
			$click_action_setting       = wopb_function()->get_setting( 'quick_view_click_action' );
			$quick_view_icon            = wopb_function()->svg_icon( wopb_function()->get_setting( 'quick_view_button_icon' ) );
			$quick_view_icon_position   = wopb_function()->get_setting( 'quick_view_button_icon_position' );
			$button_icon_enable         = isset( $params['icon'] ) ? $params['icon'] : wopb_function()->get_setting( 'quick_view_button_icon_enable' );
			$button_class               = 'wopb-quickview-btn wopb-quick-addon-btn';

			$default_woo            = ( isset( $params['source'] ) && 'default' === $params['source'] ) ? 'yes' : '';
			$before_text            = ( 'yes' === $button_icon_enable && 'before_text' === $quick_view_icon_position ) ? $quick_view_icon : '';
			$after_text             = ( 'yes' === $button_icon_enable && 'after_text' === $quick_view_icon_position ) ? $quick_view_icon : '';
			$quick_view_text        = wopb_function()->get_setting( 'quick_view_text' );
			$modal_wrapper_class    .= ( 'right_sidebar' === $click_action_setting || 'left_sidebar' === $click_action_setting ) ? ' wopb-sidebar-wrap wopb-' . $click_action_setting : '';

			$output .= '<span class="wopb-quick-btn-wrap">';
				$output .= '<span
                    class="' . esc_attr( $button_class ) . '"
                    data-list="' . esc_attr( implode( ',', wopb_function()->get_ids( $params['post'] ) ) ) . '"
                    data-postid="' . esc_attr( $params['post_id'] ) . '"
                    data-modal_wrapper_class="' . esc_attr( $modal_wrapper_class ) . '"
                    data-open-animation="wopb-' . esc_attr( wopb_function()->get_setting( 'quick_view_open_animation' ) ) . '"
                    data-close-animation="wopb-' . esc_attr( wopb_function()->get_setting( 'quick_view_close_animation' ) ) . '"
                    data-modal-loader="' . esc_attr( wopb_function()->get_setting( 'quick_view_loader' ) ) . '"
                    defaultWooPage ="' . esc_attr( $default_woo ) . '">';

			if ( isset( $params['tooltip'] ) && $params['tooltip'] ) {
				$output .= '<span class="wopb-tooltip-text">';
				$output .= $quick_view_icon;
				if ( $quick_view_text ) {
							$output .= '<span class="' . ( in_array( $params['layout'], $params['position'] ) ? 'wopb-tooltip-text-left' : 'wopb-tooltip-text-top' ) . '">';
								$output .= esc_html( $quick_view_text );
							$output .= '</span>';
				}
				$output .= '</span>';
			} else {
				$output .= $before_text . esc_html( $quick_view_text ) . $after_text;
			}
				$output .= '</span>';
			$output .= '</span>';

			return wp_kses( $output, wopb_function()->allowed_html_tags() );
		}
	}

	/**
	 * Quick View Button in Default Shop Page
	 *
	 * @param $content
	 * @param $args
	 * @return null
	 * @since v.3.1.5
	 */
	public function quick_view_in_cart( $content, $args ) {
		if ( ! wopb_function()->is_builder() &&
			(
				( wopb_function()->get_setting( 'quick_view_shop_enable' ) === 'yes' && is_shop() ) ||
				( wopb_function()->get_setting( 'quick_view_archive_enable' ) === 'yes' && is_archive() )
			) ) {
			global $product;
			$wopb_buffer_level_4 = ob_get_level();
			ob_start();
			try {
				$this->quick_view_button();
				return $content . wp_kses( ob_get_clean(), wopb_function()->allowed_html_tags() );
			} finally {
				while ( ob_get_level() > $wopb_buffer_level_4 ) {
					if ( ! ob_end_clean() ) {
						break;
					}
				}
			}
		}
		return $content;
	}

	/**
	 * Quick Button Position Filters
	 *
	 * @since v.3.1.5
	 * @return array
	 */
	public function button_position_filters() {
		return array(
			'top_cart'    => 'wopb_top_add_to_cart_loop',
			'before_cart' => 'wopb_before_add_to_cart_loop',
			'after_cart'  => 'wopb_after_add_to_cart_loop',
			'bottom_cart' => 'wopb_bottom_add_to_cart_loop',
			'above_image' => 'wopb_before_shop_loop_title',
		);
	}

	/**
	 * Quick View Content Item
	 *
	 * @since v.3.1.5
	 * @param $default
	 * @return array
	 */
	public function quick_view_contents( $default = '' ) {
		$default_options = array(
			array(
				'key'   => 'image',
				'label' => __( 'Image', 'product-blocks' ),
			),
			array(
				'key'   => 'title',
				'label' => __( 'Title', 'product-blocks' ),
			),
			array(
				'key'   => 'rating',
				'label' => __( 'Rating', 'product-blocks' ),
			),
			array(
				'key'   => 'price',
				'label' => __( 'Price', 'product-blocks' ),
			),
			array(
				'key'   => 'description',
				'label' => __( 'Description', 'product-blocks' ),
			),
			array(
				'key'   => 'stock_status',
				'label' => __( 'Stock Status', 'product-blocks' ),
			),
			array(
				'key'   => 'add_to_cart',
				'label' => __( 'Add To Cart', 'product-blocks' ),
			),
			array(
				'key'   => 'meta',
				'label' => __( 'Meta', 'product-blocks' ),
			),
			array(
				'key'   => 'view_details',
				'label' => __( 'View Details', 'product-blocks' ),
			),
			array(
				'key'   => 'social_share',
				'label' => __( 'Social Share', 'product-blocks' ),
			),
		);
		$options = array(
			array(
				'key'   => '',
				'label' => __( 'Select Column', 'product-blocks' ),
			),
			...$default_options,
		);
		return $default && 'default' === $default ? $default_options : $options;
	}

	/**
	 * Dynamic CSS
	 *
	 * @since v.3.1.5
	 * @return string
	 */
	public function generate_css( $key ) {
		if ( 'wopb_quickview' === $key ) {
			$settings = wopb_function()->get_setting();
			$btn_style = array_merge( (array) ( ! empty( $settings['quick_view_btn_typo'] ) ? $settings['quick_view_btn_typo'] : array() ), (array) ( ! empty( $settings['quick_view_btn_bg'] ) ? $settings['quick_view_btn_bg'] : array() ) );
			$modal_btn_style = array_merge( (array) ( ! empty( $settings['quick_view_modal_btn_typo'] ) ? $settings['quick_view_modal_btn_typo'] : array() ), (array) ( ! empty( $settings['quick_view_modal_btn_bg'] ) ? $settings['quick_view_modal_btn_bg'] : array() ) );

			$css = '';
			$btn_align = wopb_function()->sanitize_css_keyword( $settings['quick_view_btn_align'] ?? '', array( 'flex-start', 'center', 'flex-end' ) );
			if ( ! empty( $btn_align ) ) {
				$css .= '.wopb-quick-btn-wrap{';
					$css .= 'display: inline-flex;';
					$css .= 'justify-content: ' . $btn_align . ';';
				$css .= '}';
			}
			$css .= '.wopb-quickview-btn.wopb-quick-addon-btn {';
				$css .= wopb_function()->convert_css( 'general', $btn_style );
				$css .= wopb_function()->convert_css( 'border', $settings['quick_view_btn_border'] );
				$css .= wopb_function()->convert_css( 'radius', $settings['quick_view_btn_radius'] );
				$css .= 'padding: ' . wopb_function()->convert_css( 'dimension', $settings['quick_view_btn_padding'] ) . ';';
			$css .= '}';
			$css .= '.wopb-quickview-btn.wopb-quick-addon-btn:hover {';
				$css .= wopb_function()->convert_css( 'hover', $btn_style );
			$css .= '}';
			$css .= '.wopb-quickview-btn.wopb-quick-addon-btn svg{';
				$icon_size = wopb_function()->sanitize_css_number( $settings['quick_view_icon_size'] ?? '' );
				$css .= 'height: ' . ( ! empty( $icon_size ) ? $icon_size : '16' ) . 'px;';
				$css .= 'width: ' . ( ! empty( $icon_size ) ? $icon_size : '16' ) . 'px;';
			$css .= '}';

			$css .= 'body .wopb-quick-view-wrapper .wopb-modal-content,';
			$css .= 'body .wopb-popup-body:has(.wopb-quick-view-wrapper),';
			$css .= 'body .wopb-quick-view-wrapper .wopb-zoom-image-outer.wopb-zoom-1,';
			$css .= 'body .wopb-quick-view-image div.wopb-image-sticky,';
			$css .= 'body .wopb-quick-view-image.wopb-image-sticky {';
				$modal_bg = wopb_function()->sanitize_css_color( $settings['quick_view_modal_bg'] ?? '' );
				$css .= ! empty( $modal_bg ) ? ( 'background-color: ' . $modal_bg . ';' ) : '';
			$css .= '}';

			$css .= '.wopb-quick-view-wrapper .product_title {';
				$css .= wopb_function()->convert_css( 'general', $settings['quick_view_title_typo'] );
			$css .= '}';
			$css .= '.wopb-quick-view-wrapper .product_title:hover {';
				$css .= wopb_function()->convert_css( 'hover', $settings['quick_view_title_typo'] );
			$css .= '}';

			$inner_gap = wopb_function()->sanitize_css_number( $settings['quick_view_content_inner_gap'] ?? '' );
			if ( ! empty( $inner_gap ) ) {
				$css .= '.wopb-quick-view-wrapper .wopb-quick-view-content,';
				$css .= '.wopb-quick-view-wrapper .wopb-product-info {';
					$css .= 'gap: ' . $inner_gap . 'px;';
				$css .= '}';

				$css .= '.wopb-quick-view-wrapper .single_add_to_cart_button.wopb-quickview-buy-btn {';
					$css .= 'margin-top: ' . $inner_gap . 'px;';
				$css .= '}';
			}

			if ( ! empty( $settings['quick_view_thumbnail_ratio'] ) && 'custom' === $settings['quick_view_thumbnail_ratio'] ) {
				$thumbnail_width  = wopb_function()->sanitize_css_number( $settings['quick_view_thumbnail_width'] ?? '' );
				$thumbnail_height = wopb_function()->sanitize_css_number( $settings['quick_view_thumbnail_height'] ?? '' );
				if ( ! empty( $thumbnail_width ) ) {
					$css .= '.wopb-quick-view-wrapper .wopb-quick-view-image{';
						$css .= ! empty( $thumbnail_width ) ? ( 'max-width: ' . $thumbnail_width . 'px !important;' ) : '';
					$css .= '}';
				}
				if ( ! empty( $thumbnail_width ) ) {
					$css .= '.wopb-quick-view-gallery .wopb-thumbnail .wopb-quick-slider img{';
						$css .= ! empty( $thumbnail_height ) ? ( 'max-height: ' . $thumbnail_height . 'px !important;' ) : '';
					$css .= '}';
				}
			}

			$css .= '.wopb-quick-view-wrapper form.cart button.single_add_to_cart_button,';
			$css .= '.wopb-quick-view-wrapper .single_add_to_cart_button.wopb-quickview-buy-btn,';
			$css .= '.wopb-quick-view-wrapper .wopb-compare-btn.wopb-compare-shop-btn,';
			$css .= '.wopb-quick-view-wrapper .wopb-wishlist-add.wopb-wishlist-shop-btn,';
			$css .= '.wopb-quick-view-wrapper .wopb-chunk-price-label{';
				$css .= wopb_function()->convert_css( 'general', $modal_btn_style );
				$css .= wopb_function()->convert_css( 'border', $settings['quick_view_modal_btn_border'] );
			$css .= '}';
			$css .= '.wopb-quick-view-wrapper form.cart button.single_add_to_cart_button:hover,';
			$css .= '.wopb-quick-view-wrapper .single_add_to_cart_button.wopb-quickview-buy-btn:hover,';
			$css .= '.wopb-quick-view-wrapper .wopb-compare-btn.wopb-compare-shop-btn:hover,';
			$css .= '.wopb-quick-view-wrapper .wopb-wishlist-add.wopb-wishlist-shop-btn:hover,';
			$css .= '.wopb-quick-view-wrapper .wopb-chunk-price-label:hover{';
				$css .= wopb_function()->convert_css( 'hover', $modal_btn_style );
				$css .= wopb_function()->convert_css( 'border', $settings['quick_view_modal_btn_border'] );
			$css .= '}';

			wopb_function()->update_css( $key, 'add', $css );
		}
	}

	/** Named WordPress hook callback. */
	public function filter_modal_loaders( array $loaders ) {
		if ( ! in_array( $modal_loader = wopb_function()->get_setting( 'quick_view_loader' ), $loaders ) ) {
			$loaders[] = $modal_loader;
		}
		return $loaders;
	}

	/** Named WordPress hook callback. */
	public function gallery_class_names( $classes ) {
		return $classes;
	}

	/** Named WordPress hook callback. */
	public function product_image_template( $template, $template_name, $args, $template_path, $default_path ) {
		if ( 'single-product/product-image.php' === $template_name ) {
			return WC_ABSPATH . 'templates/single-product/product-image.php';
		}
		return $template;
	}

	/** Named WordPress hook callback. */
	public function hide_thumbnail_html() {
		return '';
	}
}


/** Holds the render context for a removable, named hook callback. */
class QuickviewRenderProductGalleryCallback {
	private $product;

	public function __construct( $product ) {
		$this->product = $product;
	}

	public function render_product_gallery() {
		$product = $this->product;
					$image_type = wopb_function()->get_setting( 'quick_view_image_type' );
					$quick_image_gallery = 'wopb-' . wopb_function()->get_setting( 'quick_view_image_gallery' );
					$quick_image_pagination = wopb_function()->get_setting( 'quick_view_image_pagination' );
					$save_percentage = ( $product->get_sale_price() && (float) $product->get_regular_price() > 0 ) ? round( ( $product->get_regular_price() - $product->get_sale_price() ) / $product->get_regular_price() * 100 ) . '%' : '';
					$attachment = $product->get_image_id();
					$gallery    = $product->get_gallery_image_ids();
					$all_id = array();
		if ( ! empty( $attachment ) ) {
			$all_id[] = $attachment;
		}
		if ( ! empty( $gallery ) ) {
			$all_id = array_merge( $all_id, $gallery );
		}
					$image_full = $image_thumb = '';
					$gallery_thumbnail = wc_get_image_size( 'gallery_thumbnail' );
					$thumbnail_size = apply_filters( 'woocommerce_gallery_thumbnail_size', array( $gallery_thumbnail['width'], $gallery_thumbnail['height'] ) );
					$full_size = apply_filters( 'woocommerce_gallery_full_size', apply_filters( 'woocommerce_product_thumbnails_large_size', 'full' ) );
		foreach ( $all_id as $key => $attachment_id ) {
			$thumbnail_src = wp_get_attachment_image_src( $attachment_id, $thumbnail_size );
			$full_src = wp_get_attachment_image_src( $attachment_id, $full_size );
			$alt_text = trim( wp_strip_all_tags( get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ) );
			$image_full .= '<div>';
			$image_full .= '<a>';
			$image_full .= '<img class="wopb-main-image" src="' . esc_url( $full_src[0] ) . '" alt="' . esc_attr( $alt_text ) . '" data-width="' . esc_attr( $full_src[1] ) . '" data-height="' . esc_attr( $full_src[2] ) . '"/>';
			$image_full .= '</a>';
			$image_full .= '</div>';
			$image_thumb .= '<div>';
			$image_thumb .= '<img src="' . esc_url( $thumbnail_src[0] ) . '" alt="' . esc_attr( $alt_text ) . '" />';
			$image_thumb .= '</div>';
		}
					$slider_attr = '';
					$image_class = $image_type;
					$image_class .= ' wopb-' . wopb_function()->get_setting( 'quick_view_thumbnail_ratio' );
		if ( count( $all_id ) > 1 ) {
			$nav_html = '';
			$nav_class = '';
			$dot = '';
			$position = '';
			if ( 'image_with_gallery' === $image_type ) {
				$image_class .= $nav_class .= ' ' . $quick_image_gallery;
				$position = wopb_function()->get_setting( 'quick_view_image_gallery' );
				if ( $image_thumb ) {
					$nav_html = $image_thumb;
				}
			} elseif ( 'image_with_pagination' === $image_type ) {
				$image_class .= $nav_class .= ' ' . $quick_image_pagination;
				$dot = 'line' === $quick_image_pagination || 'dot' === $quick_image_pagination ? true : $dot;
			}
			$slider_attr = wc_implode_html_attributes(
				array(
					'data-arrow' => true,
					'data-dots'  => $dot,
				)
			);
		}
		?>
				<div class="wopb-quick-view-gallery <?php echo esc_attr( $image_class ); ?>">
					<div class="wopb-thumbnail">
						<div
							class="<?php echo count( $all_id ) > 1 ? 'wopb-quick-slider' : ''; ?>"
							<?php echo wp_kses( $slider_attr, wopb_function()->allowed_html_tags() ); ?>
						>
							<?php
							if ( $image_full ) {
								echo wp_kses( $image_full, wopb_function()->allowed_html_tags() );}
							?>
						</div>
						<?php if ( $save_percentage ) { ?>
							<span class="wopb-quick-view-sale">
								<span><?php echo esc_html__( 'Sale!', 'product-blocks' ); ?></span>
							</span>
						<?php } ?>
					</div>
					<?php
					if ( isset( $nav_html ) && $nav_html ) {
						?>
						<div
							class="wopb-quick-slider-nav<?php echo esc_attr( $nav_class ); ?>"
							data-arrow="true"
							data-collg="4"
							data-colmd="4"
							data-colsm="3"
							data-colxs="3"
							data-position="<?php echo esc_attr( $position ); ?>"
						>
						<?php
						echo wp_kses( $nav_html, wopb_function()->allowed_html_tags() );
						?>
						</div>
					<?php } ?>
				</div>
			</div>
		<?php
	}
}
