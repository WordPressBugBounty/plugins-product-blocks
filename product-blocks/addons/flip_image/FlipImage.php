<?php
/**
 * FlipImage Addons Core.
 *
 * @package WOPB\FlipImage
 * @since v.1.1.0
 */

namespace WOPB;

defined( 'ABSPATH' ) || exit;

class FlipImage {

	private $mobile_disable         = '';
	private $animation_type         = '';
	private $group_variable_disable = '';
	private $image_source           = '';

	public function __construct() {
		$this->mobile_disable         = wopb_function()->get_setting( 'flip_mobile_device_disable' );
		$this->animation_type         = wopb_function()->get_setting( 'flip_animation_type' );
		$this->group_variable_disable = wopb_function()->get_setting( 'flip_group_variable_disable' );
		$this->image_source           = wopb_function()->get_setting( 'flip_image_source' );
		if ( ! $this->animation_type ) {
			$this->animation_type = 'fade_in';
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'add_flip_image_scripts' ) );
		if ( 'feature' === $this->image_source ) {
			add_action( 'add_meta_boxes', array( $this, 'feature_image_add_metabox' ) );
			add_action( 'save_post', array( $this, 'feature_image_save' ), 10, 1 );
		}

		add_filter( 'wp_get_attachment_image', array( $this, 'flip_image_default_callback' ), 10, 1 );

		add_filter( 'wopb_flip_image', array( $this, 'flip_image_callback' ), 10, 3 );
	}

	/**
	 * Flip Image Script
	 *
	 * @return NULL
	 * @since v.3.1.5
	 */
	public function flip_image_callback( $output, $product, $size = 'full' ) {
		$image_id = '';
		if ( 'yes' === $this->group_variable_disable && in_array( $product->get_type(), array( 'grouped', 'variable' ) ) ) {
			return '';
		}
		if ( 'yes' === $this->mobile_disable ) {
			if ( wp_is_mobile() ) {
				return;
			}
		}

		if ( 'feature' === $this->image_source ) {
			$image_id = get_post_meta( $product->get_id(), '_flip_image_id', true );
		} else {
			$attachment_ids = $product->get_gallery_image_ids();
			$image_id       = isset( $attachment_ids[0] ) ? $attachment_ids[0] : '';
		}

		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, $size ) : '';
		if ( ! $image_url ) {
			return '';
		}

		if ( ! is_admin() ) {
			if ( ! wp_script_is( 'wopb-flip-image-script', 'registered' ) ) {
				$this->add_flip_image_scripts();
			}
			wp_enqueue_script( 'wopb-flip-image-script' );
		}
		return '<img class="wopb-flip-image wopb-' . esc_attr( $this->animation_type ) . '" alt="' . esc_attr( $product->get_name() ) . '" src="' . esc_url( $image_url ) . '" />';
	}

	/**
	 * Flip Image Script
	 *
	 * @return NULL
	 * @since v.3.1.5
	 */
	public function add_flip_image_scripts() {
		wp_enqueue_style( 'wopb-animation-css', WOPB_URL . 'assets/css/animation.min.css', array(), WOPB_VER );
		wp_enqueue_style( 'wopb-flip-image-style', WOPB_URL . 'addons/flip_image/css/flip_image.min.css', array(), WOPB_VER );
		// Enqueued by flip_image_callback() once a flip image is printed; flip_image.js does not use wp.apiFetch.
		wp_register_script( 'wopb-flip-image-script', WOPB_URL . 'addons/flip_image/js/flip_image.js', array( 'jquery' ), WOPB_VER, true );
	}


	/**
	 * Default Shop Page Image Flip
	 *
	 * @return null
	 * @since v.3.1.5
	 */
	public function flip_image_default_callback( $html ) {
		global $woocommerce_loop, $product;

		if ( ! $product instanceof \WC_Product ) {
			return $html;
		}
		// only work for shop page, category page, tag page, product page(recommended products section).
		// (add more if needed.)
		// otherwise return.
		if (
			! (
				is_shop() ||
				is_product() ||
				is_archive() ||
				is_product_tag() ||
				is_product_category()
			)
		) {
			return $html;
		}
		// if not an woocommerce loop then return. may add more checks later.
		if ( ! $woocommerce_loop ) {
			return $html;
		}

		return $html . $this->flip_image_callback( '', $product );
	}


	/**
	 * Flip Image Meta Box Register
	 *
	 * @return NULL
	 * @since v.1.1.0
	 */
	public function feature_image_add_metabox() {
		add_meta_box(
			'flipimage-feature-image',
			'<div class="wopb-single-product-meta-box"><img src="' . esc_url( WOPB_URL . 'assets/img/logo-sm.svg' ) . '" /><span>' . esc_html__( 'Flip Image', 'product-blocks' ) . '</span></div>',
			array( $this, 'feature_image_metabox' ),
			'product',
			'side',
			'low'
		);
	}

	/**
	 * Flip Image Meta Box
	 *
	 * @param $post
	 * @return NULL
	 * @since v.1.1.0
	 */
	public function feature_image_metabox( $post ) {
		$image_id       = get_post_meta( $post->ID, '_flip_image_id', true );
		$thumbnail_html = $image_id ? wp_get_attachment_image( $image_id, array( 254, 254 ) ) : ''; ?>
		<div class="wopb-flip-image">
			<?php wp_nonce_field( 'wopb_flip_image_save', 'wopb_flip_image_nonce' ); ?>
			<?php
			if ( $thumbnail_html ) {
				echo wp_kses_post( $thumbnail_html );
			} else {
				echo '<img class="hidden" src=""/>';
			}
			?>
			<p class="hide-if-no-js">
				<a href="javascript:;" id="<?php echo esc_attr( $thumbnail_html ? 'remove_feature_image_button' : 'upload_feature_image_button' ); ?>" data-uploader_title="<?php esc_attr_e( 'Select Flip Image', 'product-blocks' ); ?>" data-uploader_button_text="<?php esc_attr_e( 'Set Flip Image', 'product-blocks' ); ?>">
					<?php
					if ( $thumbnail_html ) {
						echo esc_html__( 'Remove Flip Image', 'product-blocks' );
					} else {
						echo esc_html__( 'Set Flip Image Source', 'product-blocks' );
					}
					?>
				</a>
			</p>
			<input type="hidden" id="upload_feature_image" name="_flip_image" value="<?php echo esc_attr( $image_id ); ?>" />
		</div>
		<?php
	}

	/**
	 * Flip Image Save From Meta Box
	 *
	 * @param $post_id
	 * @return NULL
	 * @since v.1.1.0
	 */
	public function feature_image_save( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || 'product' !== get_post_type( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['wopb_flip_image_nonce'] ) || ! is_string( $_POST['wopb_flip_image_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wopb_flip_image_nonce'] ) ), 'wopb_flip_image_save' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST['_flip_image'] ) ) {
			$image_id = absint( wp_unslash( $_POST['_flip_image'] ) );
			if ( $image_id ) {
				update_post_meta( $post_id, '_flip_image_id', $image_id );
			} else {
				delete_post_meta( $post_id, '_flip_image_id' );
			}
		}
	}
}
