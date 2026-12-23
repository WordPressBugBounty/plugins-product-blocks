<?php
/**
 * Compatibility Action.
 *
 * @package WOPB\Notice
 * @since v.1.1.0
 */
namespace WOPB;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks class.
 */
class Blocks {

	/**
	 * Setup class.
	 *
	 * @since v.1.1.0
	 */
	private $all_blocks;

	/**
	 * Setup class.
	 *
	 * @since v.1.1.0
	 */
	public function __construct() {
		// Late enough for add-ons to hook `wopb_blocks`, still before the blocks register on `init`.
		if ( did_action( 'plugins_loaded' ) && ! doing_action( 'plugins_loaded' ) ) {
			$this->blocks();
		} else {
			add_action( 'plugins_loaded', array( $this, 'blocks' ), 20 );
		}
		add_action( 'wc_ajax_wopb_load_more', array( $this, 'wopb_load_more_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_load_more', array( $this, 'wopb_load_more_callback' ) );
		add_action( 'wc_ajax_wopb_filter', array( $this, 'wopb_filter_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_filter', array( $this, 'wopb_filter_callback' ) );
		add_action( 'wc_ajax_wopb_pagination', array( $this, 'wopb_pagination_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_pagination', array( $this, 'wopb_pagination_callback' ) );
		add_action( 'wp_ajax_wopb_addcart', array( $this, 'wopb_addcart_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_addcart', array( $this, 'wopb_addcart_callback' ) );
		add_action( 'wp_ajax_wopb_checkout_login', array( $this, 'wopb_checkout_login_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_checkout_login', array( $this, 'wopb_checkout_login_callback' ) );
		add_action( 'wp_ajax_wopb_share_count', array( $this, 'wopb_share_count_callback' ) );
		add_action( 'wp_ajax_nopriv_wopb_share_count', array( $this, 'wopb_share_count_callback' ) );
		// Nonce Generating Callback
		add_action( 'wp_ajax_wopb_get_nonce', array( $this, 'wopb_get_nonce_callback' ) ); // Nonce Generating Callback
		add_action( 'wp_ajax_nopriv_wopb_get_nonce', array( $this, 'wopb_get_nonce_callback' ) ); // Nonce Generating Callback

		// When a WOPB builder template is active (shop/archive), override posts_per_page
		// with the queryNumber configured on the grid/list block in that template.
		// On pages where no WOPB template is active, leave WooCommerce defaults untouched.
		add_action( 'woocommerce_product_query', array( $this, 'set_global_posts_per_page' ) );
	}

	public function set_global_posts_per_page( $q ) {
		$builder_post_id = wopb_function()->is_builder();
		if ( ! $builder_post_id ) {
			return;
		}
		$query_number = $this->get_builder_query_number( (int) $builder_post_id );

		// if the block in this page is one of grid or list by our plugin and query number is available, set it to query.
		if ( $query_number > 0 ) {
			$q->set( 'posts_per_page', $query_number );
		}
	}

	public function wopb_addcart_callback() {
		if ( ! isset( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			return;
		}
		$product_id  = isset( $_POST['postid'] ) ? sanitize_text_field( wp_unslash( $_POST['postid'] ) ) : '';
		// WooCommerce expects a number; a non-numeric value would end in a fatal error on every cart calculation.
		$quantity    = isset( $_POST['quantity'] ) ? wc_stock_amount( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 1;
		// Like WooCommerce: an empty or zero quantity adds one item; a negative one is refused by add_to_cart() below.
		$quantity    = $quantity ? $quantity : 1;
		$variationId = isset( $_POST['variationId'] ) ? sanitize_text_field( wp_unslash( $_POST['variationId'] ) ) : '';

		$variation = isset( $_POST['variation'] ) ? wopb_function()->sanitize_cart_variation( $product_id, $variationId, map_deep( wp_unslash( $_POST['variation'] ), 'sanitize_text_field' ) ) : array();

		$cart_type = isset( $_POST['cartType'] ) ? sanitize_text_field( wp_unslash( $_POST['cartType'] ) ) : '';

		if ( $product_id && ! wopb_function()->can_view_product( $product_id ) ) {
			wp_send_json_error( __( 'This product is not available.', 'product-blocks' ) );
		}
		if ( $product_id ) {
			global $woocommerce;
			if ( 'buy_now' === $cart_type ) {
				WC()->cart->empty_cart();
			}
			$passed_validation = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variationId, $variation );
			$cart_item_key     = $passed_validation ? WC()->cart->add_to_cart( $product_id, $quantity, $variationId, $variation ) : false;

			if ( ! $cart_item_key ) {
				// Send WooCommerce's reason (out of stock, sold individually...) and keep it off the next page.
				$messages = array();
				foreach ( wc_get_notices( 'error' ) as $notice ) {
					$text = is_array( $notice ) && isset( $notice['notice'] ) ? $notice['notice'] : $notice;
					// Plain text: the toast inserts it with .text(), so entities such as &#8217; must be decoded here.
					$text = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );
					if ( '' !== $text ) {
						$messages[] = $text;
					}
				}
				wc_clear_notices();
				wp_send_json_error( $messages ? implode( ' ', $messages ) : __( 'The product could not be added to the cart. Please try again.', 'product-blocks' ) );
			}

			$wopb_buffer_level_1 = ob_get_level();
			ob_start();
			try {
				woocommerce_mini_cart();
				$mini_cart = ob_get_clean();
			} finally {
				while ( ob_get_level() > $wopb_buffer_level_1 ) {
					if ( ! ob_end_clean() ) {
						break;
					}
				}
			}

			$data = array(
				'message'   => wc_add_to_cart_message( $product_id, $quantity, true ),
				'fragments' => apply_filters(
					'woocommerce_add_to_cart_fragments',
					array( 'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>' )
				),
				'cart_hash' => WC()->cart->get_cart_hash(),
				'success'   => true,
				/* translators: %s: Product name. */
				'notice'    => sprintf( __( '“%s” has been added to your cart.', 'product-blocks' ), html_entity_decode( wp_strip_all_tags( get_the_title( $variationId ? $variationId : $product_id ) ), ENT_QUOTES, get_bloginfo( 'charset' ) ) ),
				'cart_url'  => wc_get_cart_url(),
				'cart_text' => __( 'View cart', 'product-blocks' ),
			);

			wp_send_json( $data );
		}
	}

	/**
	 * Require Blocks.
	 *
	 * @since v.1.0.0
	 * @return NULL
	 */
	public function blocks() {
		// Divi and Elementor render their previews through admin-ajax.php, which carries no WowStore nonce. The action is read only on AJAX requests and only compared with those two builders' action names.
		$request     = wp_doing_ajax() && isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only: only compared with known builder action names to decide whether blocks register; nothing is saved.
		$host        = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$host_url    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_url( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$request_url = ( isset( $_SERVER['HTTPS'] ) && sanitize_text_field( wp_unslash( $_SERVER['HTTPS'] ) ) === 'on' ? 'https' : 'http' ) . '://' . $host . $host_url;
		if (
			(
				is_admin() &&
				'et_fb_ajax_render_shortcode' !== $request && // Divi Module Check
				wopb_function()->get_screen( 'action' ) !== 'elementor' && // Elementor Widget Check
				'elementor_ajax' !== $request // Elementor Widget Check
			) || strpos( $request_url, '/wopb_builder/' ) !== false
		) {
			return;
		}

		$settings = wopb_function()->get_setting();
		$blocks   = array(
			'image'                                   => 'Image',
			'heading'                                 => 'Heading',
			'product_grid_1'                          => 'Product_Grid_1',
			'product_grid_2'                          => 'Product_Grid_2',
			'product_grid_3'                          => 'Product_Grid_3',
			'product_list_1'                          => 'Product_List_1',
			'product_category_1'                      => 'Product_Category_1',
			'product_category_2'                      => 'Product_Category_2',
			'product_slider'                          => 'Product_Slider',
			'menu_wishlist'                           => 'Menu_Wishlist',
			'menu_compare'                            => 'Menu_Compare',
			'builder_cart_table'                      => 'Cart_Table',
			'builder_cart_total'                      => 'Cart_Total',
			'builder_free_shipping_progress_bar'      => 'Free_Shipping_Progress_Bar',
			'builder_checkout_login'                  => 'Checkout_Login',
			'builder_checkout_billing'                => 'Checkout_Billing',
			'builder_checkout_shipping'               => 'Checkout_Shipping',
			'builder_checkout_additional_information' => 'Checkout_Additional_Information',
			'builder_checkout_coupon'                 => 'Checkout_Coupon',
			'builder_checkout_payment_method'         => 'Checkout_Payment_Method',
			'builder_checkout_order_review'           => 'Checkout_Order_Review',
			'builder_my_account'                      => 'My_Account',
			'builder_archive_title'                   => 'Archive_Title',
			'builder_product_title'                   => 'Product_Title',
			'builder_product_short_description'       => 'Product_Short',
			'builder_product_price'                   => 'Product_Price',
			'builder_product_description'             => 'Product_Description',
			'builder_product_stock'                   => 'Product_Stock',
			'builder_product_image'                   => 'Product_Image',
			'builder_product_meta'                    => 'Product_Meta',
			'builder_product_additional_info'         => 'Product_Additional_Info',
			'builder_product_cart'                    => 'Product_Cart',
			'builder_product_review'                  => 'Product_Review',
			'builder_product_breadcrumb'              => 'Product_Breadcrumb',
			'builder_product_rating'                  => 'Product_Rating',
			'builder_product_tab'                     => 'Product_Tab',
			'builder_thankyou_order_conformation'     => 'Order_Conformation',
			'builder_thankyou_address'                => 'Thankyou_Address',
			'builder_thankyou_order_details'          => 'Thankyou_Order_Details',
			'builder_thankyou_order_payment'          => 'Order_Payment',
			'builder_social_share'                    => 'Social_Share',
		);

		/**
		 * Filters the blocks free registers.
		 *
		 * @param array $blocks Block slug => class name in the `WOPB\blocks` namespace.
		 */
		$blocks = apply_filters( 'wopb_blocks', $blocks );

		spl_autoload_register(
			function ( $class ) {
				if ( strpos( $class, 'WOPB\blocks' ) === 0 ) {
						$source = WOPB_PATH . 'blocks/' . explode( '\\', $class )[2] . '.php';
					if ( file_exists( $source ) ) {
						include_once $source;
					} else {
						$source = WOPB_PATH . 'blocks/woo/' . explode( '\\', $class )[2] . '.php';
						if ( file_exists( $source ) ) {
							include_once $source;
						}
					}
				}
			}
		);

		foreach ( $blocks as $id => $block ) {
			if ( ! isset( $settings[ $id ] ) || 'yes' === $settings[ $id ] ) {
				$obj = '\WOPB\blocks\\' . $block;
				if ( class_exists( $obj ) ) {
					new $obj();
				}
			}
		}
	}

	/**
	 * Blocks a public AJAX request may render: those of a widget block, or of a post the visitor may read
	 *
	 * The three callbacks below answer visitors, so a draft, private or password-protected post, a post of a
	 * type with no public page, an inactive widget, or an ID that doesn't exist, gives nothing. Builder
	 * templates, synced patterns (`wp_block`) and saved templates are the exception to "no public page":
	 * their blocks render inside public pages, so a grid placed in one keeps its pagination, load more and filter.
	 *
	 * @since 4.6.0
	 * @param string|int $post_id         Post that holds the block.
	 * @param string     $widget_block_id Key of the block in the `widget_block` option, if it is a widget.
	 * @return array Parsed blocks, empty when there is nothing the visitor may see.
	 */
	private function get_ajax_blocks( $post_id, $widget_block_id = '' ) {
		if ( $widget_block_id ) {
			$widgets = get_option( 'widget_block' );
			if ( ! is_array( $widgets ) || ! isset( $widgets[ $widget_block_id ]['content'] ) ) {
				return array();
			}
			if ( ! $this->is_widget_block_active( $widget_block_id ) ) {
				return array();
			}
			return parse_blocks( $widgets[ $widget_block_id ]['content'] );
		}

		$post = get_post( absint( $post_id ) );
		if ( ! $post || ! has_blocks( $post->post_content ) ) {
			return array();
		}
		// A post type with no public page, such as a custom one for internal data, has no blocks to show visitors.
		// Builder templates, synced patterns and saved templates have no page of their own but render inside public pages, so they stay.
		$embedded_types = array( 'wopb_builder', 'wp_block', 'wopb_templates' );
		if ( ! in_array( $post->post_type, $embedded_types, true ) && ! is_post_type_viewable( $post->post_type ) ) {
			return array();
		}
		// An unregistered post type (e.g. wopb_builder while the Builder add-on is off) cannot be checked with edit_post.
		if ( 'publish' !== $post->post_status && ( ! post_type_exists( $post->post_type ) || ! current_user_can( 'edit_post', $post->ID ) ) ) {
			return array();
		}
		if ( post_password_required( $post ) ) {
			return array();
		}
		return parse_blocks( $post->post_content );
	}

	/**
	 * Blocks of the active theme's published templates and template parts
	 *
	 * A grid placed with the Site Editor (page template, header, archive template) lives in a
	 * `wp_template` or `wp_template_part`, not in the page whose ID the browser sends. When the block
	 * is not in that page, the AJAX callbacks look here. Only the active theme's published templates
	 * are read; their blocks render on public pages anyway.
	 *
	 * @since 4.6.5
	 * @return array Parsed blocks of every template and template part that holds a WowStore block.
	 */
	private function get_template_blocks() {
		if ( ! function_exists( 'get_block_templates' ) || ! wp_is_block_theme() ) {
			return array();
		}
		$blocks = array();
		foreach ( array( 'wp_template', 'wp_template_part' ) as $template_type ) {
			foreach ( get_block_templates( array(), $template_type ) as $template ) {
				if ( 'publish' !== $template->status || false === strpos( (string) $template->content, '<!-- wp:product-blocks/' ) ) {
					continue;
				}
				$blocks = array_merge( $blocks, parse_blocks( $template->content ) );
			}
		}
		return $blocks;
	}

	/**
	 * Whether a block widget sits in a widget area, and so shows on the site
	 *
	 * @since 4.6.0
	 * @param string|int $widget_block_id Key of the block in the `widget_block` option.
	 * @return bool
	 */
	private function is_widget_block_active( $widget_block_id ) {
		$sidebars = wp_get_sidebars_widgets(); // phpcs:ignore Generic.PHP.ForbiddenFunctions.Found -- read-only: WordPress has no public function that says which widget area holds a block widget.
		unset( $sidebars['wp_inactive_widgets'] );
		foreach ( $sidebars as $widgets ) {
			if ( is_array( $widgets ) && in_array( 'block-' . $widget_block_id, $widgets, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Load More Action.
	 *
	 * @since v.1.0.0
	 * @return NULL
	 */
	public function wopb_load_more_callback() {
		if ( ! isset( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			return;
		}
		$paged         = isset( $_POST['paged'] ) ? sanitize_text_field( wp_unslash( $_POST['paged'] ) ) : '';
		$blockId       = isset( $_POST['blockId'] ) ? sanitize_text_field( wp_unslash( $_POST['blockId'] ) ) : '';
		$postId        = isset( $_POST['postId'] ) ? sanitize_text_field( wp_unslash( $_POST['postId'] ) ) : '';
		$blockRaw      = isset( $_POST['blockName'] ) ? sanitize_text_field( wp_unslash( $_POST['blockName'] ) ) : '';
		$builder       = isset( $_POST['builder'] ) ? sanitize_text_field( wp_unslash( $_POST['builder'] ) ) : '';
		$blockName     = str_replace( '_', '/', $blockRaw );
		$widgetBlockId = isset( $_POST['widgetBlockId'] ) ? sanitize_text_field( wp_unslash( $_POST['widgetBlockId'] ) ) : '';
		if ( $paged && $blockId && $postId && $blockName ) {
			$raw_filter_attributes = isset( $_POST['filterAttributes'] ) ? map_deep( wp_unslash( $_POST['filterAttributes'] ), 'sanitize_text_field' ) : array();
			$filterAttributes      = wopb_function()->rest_sanitize_params( ! empty( $raw_filter_attributes ) && is_array( $raw_filter_attributes ) ? $raw_filter_attributes : array() );
			$params                = array(
				'filterAttributes' => $filterAttributes,
				'ajax_source'      => 'pagination',
			);
			$blocks                = $this->get_ajax_blocks( $postId, $widgetBlockId );
			if ( $blocks ) {
				$this->block_return( $blocks, $paged, $blockId, $blockRaw, $blockName, $builder, $params );
			}
			// Not in the page: the grid may sit in a Site Editor template or template part.
			if ( ! $widgetBlockId ) {
				$this->block_return( $this->get_template_blocks(), $paged, $blockId, $blockRaw, $blockName, $builder, $params );
			}
		}
	}

	/**
	 * Filter Callback of the Blocks
	 *
	 * @param $blocks, $paged, $blockId, $blockRaw, $blockName, $builder, $params
	 * @return STRING
	 * @since v.2.1.4
	 */
	public function block_return( $blocks, $paged, $blockId, $blockRaw, $blockName, $builder, $params = array(), $search = '', $archive_builder = null ) {
		foreach ( $blocks as $key => $value ) {
			if ( $blockName == $value['blockName'] ) {
				if ( $value['attrs']['blockId'] == $blockId ) {
					$objName                 = str_replace( ' ', '_', ucwords( join( ' ', explode( '-', explode( '/', $blockName )[1] ) ) ) );
					$obj                     = '\WOPB\blocks\\' . $objName;
					if ( ! class_exists( $obj ) ) {
						continue;
					}
					$newObj                  = new $obj();
					$attr                    = $newObj->get_attributes( true );
					$value['attrs']['paged'] = $paged;
					if ( $builder ) {
						$value['attrs']['builder'] = $builder;
					}
					if ( $search && strlen( $search ) ) {
						$value['attrs']['is_search'] = $search;
					}
					if ( ! empty( $archive_builder ) ) {
						$value['attrs']['is_archive'] = $archive_builder;
					}

					if ( isset( $params['filterAttributes'] ) && $params['filterAttributes'] ) {
						$attr = array_merge( $attr, $params['filterAttributes'] );
					}
					$attr = array_merge( $attr, $value['attrs'] );
					if ( $params['ajax_source'] ) {
						$attr['ajax_source'] = $params['ajax_source'];
					}
					echo wp_kses( $newObj->content( $attr, true ), wopb_function()->allowed_html_tags() );
					die();
				}
			}
			if ( ! empty( $value['innerBlocks'] ) ) {
				$this->block_return( $value['innerBlocks'], $paged, $blockId, $blockRaw, $blockName, $builder, $params, $search, $archive_builder );
			}
		}
	}


	public function filter_block_return( $blocks, $blockId, $blockRaw, $blockName, $params = array() ) {
		foreach ( $blocks as $key => $value ) {
			if ( $blockName == $value['blockName'] ) {
				if ( $value['attrs']['blockId'] == $blockId ) {
					/**
					 * Filters the re-rendered block HTML of an AJAX source free doesn't render itself.
					 *
					 * @param string $html   Block HTML; return a non-empty string to use it instead of free's.
					 * @param string $source The AJAX source, e.g. `filter`.
					 * @param array  $params The request params, with `block_id`, `block_name` and `attrs` (the block's saved attributes) added.
					 */
					$html = apply_filters(
						'wopb_ajax_block_content',
						'',
						isset( $params['ajax_source'] ) ? $params['ajax_source'] : '',
						array_merge(
							$params,
							array(
								'block_id'   => $value['attrs']['blockId'],
								'block_name' => $value['blockName'],
								'attrs'      => $value['attrs'],
							)
						)
					);
					if ( is_string( $html ) && '' !== $html ) {
						echo wp_kses( $html, wopb_function()->allowed_html_tags() );
						die();
					}
					$objName = str_replace( ' ', '_', ucwords( join( ' ', explode( '-', explode( '/', $blockName )[1] ) ) ) );
					$obj     = '\WOPB\blocks\\' . $objName;
					if ( ! class_exists( $obj ) ) {
						continue;
					}
					$newObj       = new $obj();
					$attr         = $newObj->get_attributes( true );
					$attr         = array_merge( $attr, $params );
					$attr         = array_merge( $attr, $value['attrs'] );
					echo wp_kses( $newObj->content( $attr, true ), wopb_function()->allowed_html_tags() );
					die();
				}
			}
			if ( ! empty( $value['innerBlocks'] ) ) {
				$this->filter_block_return( $value['innerBlocks'], $blockId, $blockRaw, $blockName, $params );
			}
		}
	}

	/**
	 * Filter Callback.
	 *
	 * @since v.1.0.0
	 * @return NULL
	 */
	public function wopb_filter_callback() {
		if ( ! isset( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			return;
		}
		$taxtype = isset( $_POST['taxtype'] ) ? sanitize_text_field( wp_unslash( $_POST['taxtype'] ) ) : '';

		$blockId  = isset( $_POST['blockId'] ) ? sanitize_text_field( wp_unslash( $_POST['blockId'] ) ) : '';
		$postId   = isset( $_POST['postId'] ) ? sanitize_text_field( wp_unslash( $_POST['postId'] ) ) : '';
		$taxonomy = isset( $_POST['taxonomy'] ) ? sanitize_text_field( wp_unslash( $_POST['taxonomy'] ) ) : '';
		$blockRaw = isset( $_POST['blockName'] ) ? sanitize_text_field( wp_unslash( $_POST['blockName'] ) ) : '';

		$blockName     = str_replace( '_', '/', $blockRaw );
		$widgetBlockId = isset( $_POST['widgetBlockId'] ) ? sanitize_text_field( wp_unslash( $_POST['widgetBlockId'] ) ) : '';

		$params = array(
			'page_post_id' => $postId,
			'current_url'  => isset( $_POST['currentUrl'] ) ? esc_url_raw( wp_unslash( $_POST['currentUrl'] ) ) : '',
			'queryTax'     => $taxtype,
			'ajax_source'  => 'filter',
		);

		if ( 'product_cat' === $taxtype && $taxonomy ) {
			$params['queryCatAction'] = array( $taxonomy );
		}
		if ( 'product_tag' === $taxtype && $taxonomy ) {
			$params['queryTagAction'] = array( $taxonomy );
		}
		if ( $taxonomy ) {
			if ( strpos( $taxonomy, 'custom_action#' ) !== false ) {
				$params['custom_action'] = $taxonomy;
			}
		}
		if ( $taxtype ) {
			$blocks = $this->get_ajax_blocks( $postId, $widgetBlockId );
			if ( $blocks ) {
				$this->filter_block_return( $blocks, $blockId, $blockRaw, $blockName, $params );
			}
			// Not in the page: the grid may sit in a Site Editor template or template part.
			if ( ! $widgetBlockId ) {
				$this->filter_block_return( $this->get_template_blocks(), $blockId, $blockRaw, $blockName, $params );
			}
		}
	}

	/**
	 * Pagination Callback.
	 *
	 * @since v.1.0.0
	 * @return NULL
	 */
	public function wopb_pagination_callback() {
		if ( ! isset( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			return;
		}

		$isSearch = isset( $_POST['isSearch'] ) ? sanitize_text_field( wp_unslash( $_POST['isSearch'] ) ) : '';

		$paged           = isset( $_POST['paged'] ) ? sanitize_text_field( wp_unslash( $_POST['paged'] ) ) : '';
		$blockId         = isset( $_POST['blockId'] ) ? sanitize_text_field( wp_unslash( $_POST['blockId'] ) ) : '';
		$postId          = isset( $_POST['postId'] ) ? sanitize_text_field( wp_unslash( $_POST['postId'] ) ) : '';
		$blockRaw        = isset( $_POST['blockName'] ) ? sanitize_text_field( wp_unslash( $_POST['blockName'] ) ) : '';
		$builder         = isset( $_POST['builder'] ) ? sanitize_text_field( wp_unslash( $_POST['builder'] ) ) : '';
		$archive_builder = isset( $_POST['is_archive'] ) ? sanitize_text_field( wp_unslash( $_POST['is_archive'] ) ) : '';

		$blockName = str_replace( '_', '/', $blockRaw );

		$widgetBlockId = isset( $_POST['widgetBlockId'] ) ? sanitize_text_field( wp_unslash( $_POST['widgetBlockId'] ) ) : '';
		$params        = array(
			'ajax_source' => 'pagination',
		);

		// The browser sends an array; anything else would fatal in array_merge() later.
		if ( isset( $_POST['filterAttributes'] ) && is_array( $_POST['filterAttributes'] ) ) {
			$params['filterAttributes'] = map_deep( wp_unslash( $_POST['filterAttributes'] ), 'sanitize_text_field' );
		}

		if ( $paged ) {
			$blocks = $this->get_ajax_blocks( $postId, $widgetBlockId );
			if ( $blocks ) {
				$this->block_return( $blocks, $paged, $blockId, $blockRaw, $blockName, $builder, $params, $isSearch, $archive_builder );
			}
			// Not in the page: the grid may sit in a Site Editor template or template part.
			if ( ! $widgetBlockId ) {
				$this->block_return( $this->get_template_blocks(), $paged, $blockId, $blockRaw, $blockName, $builder, $params, $isSearch, $archive_builder );
			}
		}
	}

	/**
	 * Checkout Login
	 *
	 * @since v.4.0.0
	 * @return void
	 */
	public function wopb_checkout_login_callback() {
		if ( ! isset( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			wp_send_json( array( 'default' => __( 'Invalid request. Please reload the page and try again.', 'product-blocks' ) ), 403 );
		}

		$username = isset( $_POST['username'] ) ? sanitize_text_field( wp_unslash( $_POST['username'] ) ) : '';
		$password = isset( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A password must reach wp_signon() unchanged.
		$remember = isset( $_POST['rememberme'] ) ? sanitize_text_field( wp_unslash( $_POST['rememberme'] ) ) : '';

		$errors = array();

		if ( empty( $username ) ) {
			$errors['username'] = __( 'Username or Email is required.', 'product-blocks' );
			wp_send_json( $errors, 422 );
		}
		if ( empty( $password ) ) {
			$errors['password'] = __( 'Password is required.', 'product-blocks' );
			wp_send_json( $errors, 422 );
		}

		// The nonce is public, so it does not stop password guessing. Throttle failed attempts
		// per visitor and account, and per visitor overall, before checking the password.
		$throttle_keys = $this->get_login_throttle_keys( $username );
		if ( $this->is_login_throttled( $throttle_keys ) ) {
			wp_send_json( array( 'default' => __( 'Too many failed login attempts. Please wait a few minutes and try again.', 'product-blocks' ) ), 429 );
		}

		try {
			$creds = array(
				'user_login'    => trim( $username ),
				'user_password' => $password,
				'remember'      => $remember,
			);

			$validation_error = new \WP_Error();
			$validation_error = apply_filters( 'woocommerce_process_login_errors', $validation_error, $creds['user_login'], $creds['user_password'] );
			if ( $validation_error->get_error_code() ) {
				wp_send_json( array( 'default' => wp_kses_post( $validation_error->get_error_message() ) ), 422 );
			}

			// Perform the login.
			$user = wp_signon( apply_filters( 'woocommerce_login_credentials', $creds ), is_ssl() );

			if ( is_wp_error( $user ) ) {
				$this->record_failed_login( $throttle_keys );
				do_action( 'woocommerce_login_failed' );
				wp_send_json( array( 'default' => wp_kses_post( $user->get_error_message() ) ), 422 );
			}

			// Match WooCommerce's enrollment flow only after credentials succeed.
			$blog_id = get_current_blog_id();
			if ( is_multisite() && ! is_user_member_of_blog( $user->ID, $blog_id ) ) {
				/**
				 * Whether an authenticated checkout shopper may join the current site.
				 *
				 * @param bool     $allowed Allow enrollment, matching WooCommerce's default.
				 * @param \WP_User $user    Authenticated user.
				 * @param int      $blog_id Current site ID.
				 */
				if ( ! apply_filters( 'wopb_checkout_login_allow_site_enrollment', true, $user, $blog_id ) ) {
					wp_clear_auth_cookie();
					wp_send_json( array( 'default' => __( 'This account cannot join this site through checkout.', 'product-blocks' ) ), 403 );
				}
				$membership = add_user_to_blog( $blog_id, $user->ID, 'customer' );
				if ( is_wp_error( $membership ) ) {
					wp_clear_auth_cookie();
					wp_send_json( array( 'default' => __( 'Your account could not be added to this site.', 'product-blocks' ) ), 500 );
				}
			}

			$this->clear_failed_logins( $throttle_keys );
			wp_send_json_success( array( 'success' => true ) );
		} catch ( \Exception $e ) {
			wp_send_json( array( 'default' => wp_kses_post( $e->getMessage() ) ), 500 );
		}
	}

	/**
	 * Transient keys that count failed checkout logins: one per visitor and account, one per visitor.
	 * Only REMOTE_ADDR is used, because forwarded-for headers can be set by the visitor.
	 *
	 * @param string $username The login or email that was typed.
	 * @return array
	 */
	private function get_login_throttle_keys( $username ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return array(
			'wopb_login_fail_' . md5( $ip . '|' . strtolower( trim( $username ) ) ) => 5,
			'wopb_login_fail_ip_' . md5( $ip ) => 20,
		);
	}

	/**
	 * Whether any failed-login counter has reached its limit.
	 *
	 * @param array $keys Transient key => failed attempts allowed.
	 * @return bool
	 */
	private function is_login_throttled( $keys ) {
		foreach ( $keys as $key => $limit ) {
			if ( (int) get_transient( $key ) >= $limit ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add one failed attempt to every counter.
	 *
	 * @param array $keys Transient key => failed attempts allowed.
	 */
	private function record_failed_login( $keys ) {
		foreach ( array_keys( $keys ) as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * A good login clears the account counter, but not the visitor-wide one.
	 *
	 * @param array $keys Transient key => failed attempts allowed.
	 */
	private function clear_failed_logins( $keys ) {
		delete_transient( key( $keys ) );
	}

	/**
	 * Share count callback
	 *
	 * @since v.1.0.0
	 * @return STRING
	 */
	public function wopb_share_count_callback() {
		if ( ! isset( $_REQUEST['wpnonce'] ) || ! is_string( $_REQUEST['wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['wpnonce'] ) ), 'wopb-nonce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid request.', 'product-blocks' ) ), 403 );
		}

		// Visitors who are not logged in can share too, so this stays public. The nonce is not
		// authorization, so only count shares of a product the visitor is allowed to view.
		$post_id = isset( $_POST['postId'] ) ? absint( wp_unslash( $_POST['postId'] ) ) : 0;
		if ( ! wopb_function()->can_view_product( $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'product-blocks' ) ), 404 );
		}

		// The count comes from the stored value, never from the browser.
		$count = absint( get_post_meta( $post_id, 'wopb_share_count', true ) ) + 1;
		update_post_meta( $post_id, 'wopb_share_count', $count );
		return wp_send_json_success(
			array(
				'success' => true,
				'count'   => $count,
			)
		);
	}

	/**
	 * Nonce Generation Callback
	 *
	 * @since v.4.4.1
	 *
	 * @return STRING The AJAX response.
	 */
	public function wopb_get_nonce_callback() {
		nocache_headers();
		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( 'wopb-nonce' ),
			)
		);
	}

	/**
	 * Retrieve the queryNumber from the first product grid/list block
	 * found in a builder post's block tree.
	 *
	 * Since we are using first block, if a user is using multiple blocks
	 * will behave abnormally for 2nd block.
	 *
	 * @param int $post_id Builder post ID.
	 * @return int queryNumber, or 0 when not found.
	 */
	private function get_builder_query_number( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || ! has_blocks( $post->post_content ) ) {
			return 0;
		}
		return $this->find_query_number_in_blocks( parse_blocks( $post->post_content ) );
	}

	/**
	 * Recursively search a block tree for the first product grid/list block
	 * and return its queryNumber attribute.
	 *
	 * @param array $blocks Parsed blocks array.
	 * @return int queryNumber, or 0 when not found.
	 */
	private function find_query_number_in_blocks( $blocks ) {
		$product_blocks = array(
			'product-blocks/product-grid-1',
			'product-blocks/product-grid-2',
			'product-blocks/product-grid-3',
			'product-blocks/product-list-1',
		);
		foreach ( $blocks as $block ) {

			if ( in_array( $block['blockName'], $product_blocks, true ) ) {

				$should_use_query_number = ( $block['attrs']['queryNumber'] ?? 0 ) > 0 &&
											! ( $block['attrs']['paginationAjax'] ?? false ) &&
											( $block['attrs']['paginationShow'] ?? false );

				return $should_use_query_number ? (int) $block['attrs']['queryNumber'] : 0;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$found = $this->find_query_number_in_blocks( $block['innerBlocks'] );
				if ( $found > 0 ) {
					return $found;
				}
			}
		}
		return 0;
	}
}
