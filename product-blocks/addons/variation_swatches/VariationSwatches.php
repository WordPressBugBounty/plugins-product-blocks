<?php
/**
 * Variation Swatches Addons Core.
 *
 * @package WOPB\Variation Swatches
 * @since v.2.2.7
 */

namespace WOPB;

defined( 'ABSPATH' ) || exit;

/**
 * Variation Swatches class.
 */
class VariationSwatches {


	/**
	 * Setup class.
	 *
	 * @since v.2.2.7
	 */
	protected $attribute_types;
	const COLOR = 'color';
	const IMAGE = 'image';
	const LABEL = 'label';

	private static $tax_cache = array();

	/**
	 * Available variations already built in this request, by product ID.
	 *
	 * @var array
	 */
	private static $variations_cache = array();

	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'add_variation_swatches_scripts' ) );

		$this->attribute_types = array(
			self::COLOR => 'Color',
			self::IMAGE => 'Image',
			self::LABEL => 'Label',
		);

		// Manage Attribute Term (Create attribute term column, column content, field)
		$this->manage_attribute_term();

		// Attribute Type Dropdown in Admin Product Attribute
		add_filter( 'product_attributes_type_selector', array( $this, 'create_attribute_type' ) );

		// Save Custom Term Meta of Attribute
		add_action( 'created_term', array( $this, 'save_term_meta' ), 10, 2 );
		add_action( 'edit_term', array( $this, 'save_term_meta' ), 10, 2 );

		// Set Product Option Term in Product Attribute
		add_action( 'woocommerce_product_option_terms', array( $this, 'set_product_option_terms' ), 20, 3 );

		// Change Variation Dropdown HTML for Variation Swatch
		add_filter( 'woocommerce_dropdown_variation_attribute_options_html', array( $this, 'variation_swatch_html' ), 200, 2 );

		// Ajax Add To Cart Mechanism For Variation Swatches Loop Product
		add_action( 'wc_ajax_wopb_variation_loop_add_cart', array( $this, 'wopb_loop_add_to_cart_ajax' ) );
		add_action( 'wp_ajax_nopriv_wopb_variation_loop_add_cart', array( $this, 'wopb_loop_add_to_cart_ajax' ) );

		// Thickbox.
		add_thickbox();

		// Show Variation Swatch in shop, archive page for default WooCommerce
		$this->swatchesInWcListingPage();

		add_filter( 'woocommerce_available_variation', array( $this, 'available_variation' ), 100, 3 );
		// CSS Generator
		add_action( 'wopb_save_settings', array( $this, 'generate_css' ), 10, 1 );

		add_filter( 'wopb_variation_switcher', array( $this, 'loop_variation_form' ), 10, 2 );
	}

	/**
	 * Filter Hook for Available Variation
	 *
	 * @since v.2.7.1
	 * @param $variation_data
	 * @param $product
	 * @param $variation
	 * @return ARRAY
	 */
	public function available_variation( $variation_data, $product, $variation ) {
		$variation_data['wopb_deal'] = wopb_function()->get_deals( $variation, 'Days|Hours|Minutes|Seconds' );
		return $variation_data;
	}


	/**
	 * Variation Swatches Script Add
	 *
	 * @return NULL
	 * @since v.2.2.7
	 */
	public function add_variation_swatches_scripts() {
		wp_enqueue_style( 'wopb-variation-swatches-style', WOPB_URL . 'addons/variation_swatches/css/variation_swatches.css', array(), WOPB_VER );
		wp_enqueue_script( 'wopb-variation-swatches', WOPB_URL . 'addons/variation_swatches/js/variation_swatches.js', array( 'jquery' ), WOPB_VER, true );
		wp_enqueue_script( 'wc-add-to-cart-variation' );
	}

	/**
	 * Variation Swatches Addons Initial Setup Action
	 *
	 * @return NULL
	 * @since v.2.2.7
	 */
	public function initial_setup() {
		// Set Default Value
		$initial_data = array(
			'variation_switch_heading'             => 'yes',
			'variation_switch_tooltip_enable'      => 'yes',
			'variation_switch_shape_style'         => 'circle',
			'variation_switch_label_is_background' => 'yes',
			'variation_switch_dropdown_to_button'  => 'yes',
			'variation_switch_width'               => '35',
			'variation_switch_height'              => '35',
			'variation_image_width'                => '35',
			'variation_image_height'               => '28',
			'variation_switch_position'            => 'before_cart',
			'variation_align_shop'                 => '',
			'variation_label_typo'                 => array(
				'size'      => 15,
				'bold'      => 500,
				'italic'    => false,
				'underline' => false,
				'color'     => 'rgba(7, 7, 7, 1)',
			),
		);
		foreach ( $initial_data as $key => $val ) {
			wopb_function()->set_setting( $key, $val );
		}
	}

	/**
	 * Create Custom Dropdown Attribute Type in Product Attribute
	 *
	 * @return ARRAY
	 * @since v.2.2.7
	 */
	public function create_attribute_type( $types ) {
		$types = array_merge( $types, $this->attribute_types );
		return $types;
	}

	/**
	 * Manage Attribute Term in Product Attribute
	 *
	 * @return NULL
	 * @since v.2.2.7
	 */
	public function manage_attribute_term() {
		$types                = $this->attribute_types;
		$attribute_taxonomies = wc_get_attribute_taxonomies();

		if ( empty( $attribute_taxonomies ) ) {
			return;
		}
		foreach ( $attribute_taxonomies as $taxonomy ) {
			if ( isset( $types[ $taxonomy->attribute_type ] ) ) {
				if ( $taxonomy->attribute_type === self::COLOR ) {
					$column = 'color_attribute_column';

				} elseif ( $taxonomy->attribute_type === self::IMAGE ) {
					$column = 'image_attribute_column';
				} elseif ( $taxonomy->attribute_type === self::LABEL ) {
					$column = 'label_attribute_column';
				}
				add_filter( 'manage_edit-pa_' . $taxonomy->attribute_name . '_columns', array( $this, $column ) );
				add_filter( 'manage_pa_' . $taxonomy->attribute_name . '_custom_column', array( $this, 'create_attribute_column_content' ), 10, 3 );
				add_action( 'pa_' . $taxonomy->attribute_name . '_add_form_fields', array( $this, 'create_attribute_field' ) );
				add_action( 'pa_' . $taxonomy->attribute_name . '_edit_form_fields', array( $this, 'edit_attribute_field' ), 10, 2 );
			}
		}
	}

	/**
	 * Create Color Column in Product Attribute Term
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function color_attribute_column( $columns ) {
		$column_head = $this->attribute_types[ self::COLOR ];
		return $this->create_attribute_column( $columns, $column_head );
	}

	/**
	 * Create Image Column in Product Attribute Term
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function image_attribute_column( $columns ) {
		$column_head = $this->attribute_types[ self::IMAGE ];
		return $this->create_attribute_column( $columns, $column_head );
	}

	/**
	 * Create Label Column in Product Attribute Term
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function label_attribute_column( $columns ) {
		$column_head = $this->attribute_types[ self::LABEL ];
		return $this->create_attribute_column( $columns, $column_head );
	}

	/**
	 * Column Creation Function in Product Attribute
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function create_attribute_column( $columns, $column_head = '' ) {
		$new_columns = array();
		if ( isset( $columns['cb'] ) ) {
			$new_columns['cb'] = $columns['cb'];
		}
		$new_columns['custom_column'] = $column_head;
		unset( $columns['cb'] );

		return $new_columns + $columns;
	}

	/**
	 * Create Attribute Column Content in Product Attribute Term
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function create_attribute_column_content( $columns, $column, $term_id ) {
		if ( 'custom_column' !== $column ) {
			return $columns;
		}

		// The taxonomy comes from the term itself, not from the request.
		$term      = get_term( $term_id );
		$attribute = $this->get_taxonomy_attribute( $term instanceof \WP_Term ? $term->taxonomy : '' );
		$attribute_value = get_term_meta( $term_id, $attribute->attribute_type, true );

		switch ( $attribute->attribute_type ) {
			case self::COLOR:
				echo '<div class="wopb-attribute-swatch-color" style="background-color:' . esc_attr( sanitize_hex_color( $attribute_value ) ) . ';"></div>';
				break;
			case self::IMAGE:
				$image = $attribute_value ? wp_get_attachment_image_src( $attribute_value ) : '';
				$image = $image ? $image[0] : WOPB_URL . 'assets/img/wopb-fallback-img.png';
				echo '<img class="wopb-attribute-swatch-image" src="' . esc_url( $image ) . '"/>';
				break;
			case self::LABEL:
				echo '<div>' . esc_html( $attribute_value ) . '</div>';
				break;
		}

		return $columns;
	}

	/**
	 * Create Attribute Form Field in Product Attribute Term
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function create_attribute_field( $taxonomy ) {
		$attribute = $this->get_taxonomy_attribute( $taxonomy );
		$this->attribute_fields( $attribute->attribute_type, '', 'add' );
	}

	/**
	 * Edit Attribute Form Field in Product Attribute Term
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function edit_attribute_field( $term, $taxonomy ) {
		$attribute       = $this->get_taxonomy_attribute( $taxonomy );
		$attribute_value = get_term_meta( $term->term_id, $attribute->attribute_type, true );
		$this->attribute_fields( $attribute->attribute_type, $attribute_value, 'edit' );
	}

	/**
	 * Save Attribute Term Data
	 *
	 * @return NULL
	 * @since v.2.2.7
	 */
	public function save_term_meta( $term_id, $tt_id ) {
		// The add-term form sends "_wpnonce_add-tag"; the edit-term form sends "_wpnonce" for "update-tag_{term_id}".
		$add_nonce  = isset( $_POST['_wpnonce_add-tag'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce_add-tag'] ) ) : '';
		$edit_nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $add_nonce, 'add-tag' ) && ! wp_verify_nonce( $edit_nonce, 'update-tag_' . absint( $term_id ) ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		foreach ( $this->attribute_types as $key => $value ) {
			if ( ! isset( $_POST[ $key ] ) ) {
				continue;
			}
			if ( $key == self::COLOR ) {
				update_term_meta( $term_id, $key, sanitize_hex_color( wp_unslash( $_POST[ $key ] ) ) );
			} else {
				update_term_meta( $term_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) );
			}
		}
	}

	/**
	 * Attribute Form Field Creation Function
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function attribute_fields( $attribute_type, $attribute_value, $form_type ) {
		$attribute_types = $this->attribute_types;
		if ( ! isset( $attribute_types[ $attribute_type ] ) ) {
			return;
		}

		$is_edit_form = 'edit' === $form_type;
		echo '<' . tag_escape( $is_edit_form ? 'tr' : 'div' ) . ' class="form-field form-required">';
		if ( $is_edit_form ) {
			echo '<th>';
		}
		echo '<label for="term-' . esc_attr( $attribute_type ) . '">' . esc_html( $attribute_types[ $attribute_type ] ) . '</label>';
		if ( $is_edit_form ) {
			echo '</th><td>';
		}

		switch ( $attribute_type ) {
			case self::COLOR:
				?>
				<input class="wopb-color-picker" id="term-<?php echo esc_attr( $attribute_type ); ?>" name="<?php echo esc_attr( $attribute_type ); ?>" value="<?php echo esc_attr( $attribute_value ); ?>"/>
				<?php
				break;

			case self::IMAGE:
				$image = $attribute_value ? wp_get_attachment_image_src( $attribute_value ) : '';
				$image = $image ? $image[0] : WOPB_URL . 'assets/img/wopb-fallback-img.png';
				?>
				<div class="wopb-term-img-thumbnail" id="wopb-term-img-thumbnail">
					<img src="<?php echo esc_url( $image ); ?>"/>
				</div>
				<div>
					<input type="hidden" id="wopb-term-img-input" name="<?php echo esc_attr( $attribute_type ); ?>" value="<?php echo esc_attr( $attribute_value ); ?>"/>
					<a class="button" id="wopb-term-upload-img-btn">
						<?php esc_html_e( 'Upload Image', 'product-blocks' ); ?>
					</a>
					<a class="button <?php echo esc_attr( empty( $attribute_value ) ? 'wopb-d-none' : '' ); ?>" id="wopb-term-img-remove-btn">
						<?php esc_html_e( 'Remove', 'product-blocks' ); ?>
					</a>
				</div>
				<?php
				break;

			case self::LABEL:
				?>
				<input type="text" id="term-<?php echo esc_attr( $attribute_type ); ?>" name="<?php echo esc_attr( $attribute_type ); ?>" value="<?php echo esc_attr( $attribute_value ); ?>"/>
				<?php
				break;
			default:
		}

		if ( $is_edit_form ) {
			echo '</td></tr>';
		} else {
			echo '</div>';
		}
	}

	/**
	 * Set Dropdown Option Term in Product Attribute Selection
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function set_product_option_terms( $taxonomy, $index, $attribute ) {
		if ( ! array_key_exists( $taxonomy->attribute_type, $this->attribute_types ) ) {
			return;
		}
		global $thepostid;
		$product_id = $thepostid;
		// WooCommerce re-renders the attribute rows through its "save-attributes" AJAX request, which names the product in "post_id".
		$security = isset( $_POST['security'] ) ? sanitize_text_field( wp_unslash( $_POST['security'] ) ) : '';
		if ( isset( $_POST['post_id'] ) && wp_verify_nonce( $security, 'save-attributes' ) ) {
			$product_id = absint( sanitize_text_field( wp_unslash( $_POST['post_id'] ) ) );
		}
		$all_terms  = get_terms(
			array(
				'taxonomy'   => $attribute->get_taxonomy(),
				'orderby'    => 'name',
				'hide_empty' => false,
			)
		);
		?>

		<select
			multiple="multiple"
			data-placeholder="<?php esc_attr_e( 'Select terms', 'product-blocks' ); ?>"
			class="multiselect attribute_values wc-enhanced-select"
			name="attribute_values[<?php echo esc_attr( $index ); ?>][]"
		>
			<?php
			if ( $all_terms ) {
				foreach ( $all_terms as $term ) {
					echo '<option value="' . esc_attr( $term->term_id ) . '" ' . selected( has_term( absint( $term->term_id ), $attribute->get_taxonomy(), $product_id ), true, false ) . '>'
							. esc_html( apply_filters( 'woocommerce_product_attribute_term_name', $term->name, $term ) ) .
						'</option>';
				}
			}
			?>
		</select>

		<button class="button plus select_all_attributes"><?php esc_html_e( 'Select all', 'product-blocks' ); ?></button>
		<button class="button minus select_no_attributes"><?php esc_html_e( 'Select none', 'product-blocks' ); ?></button>
		<button class="button fr plus add_new_attribute" data-type="<?php echo esc_attr( $taxonomy->attribute_type ); ?>">
			<?php esc_html_e( 'Add new', 'product-blocks' ); ?>
		</button>
		<?php
	}

	/**
	 * A product's available variations, built once per request.
	 *
	 * The loop form needs them, and so does each attribute's dropdown, so
	 * without this a product with three attributes builds the list four times.
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return array
	 */
	private static function get_available_variations( $product ) {
		$id = $product->get_id();
		if ( ! isset( self::$variations_cache[ $id ] ) ) {
			self::$variations_cache[ $id ] = $product->get_available_variations();
		}
		return self::$variations_cache[ $id ];
	}

	/**
	 * Change Variation Dropdown HTML
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function variation_swatch_html( $html, $args ) {
		$attribute_types    = $this->attribute_types;
		$taxonomy_attribute = $this->get_taxonomy_attribute( $args['attribute'] );

		$options               = $args['options'];
		$product               = $args['product'];
		$attribute             = $args['attribute'];
		$get_variation_product = self::get_available_variations( $product );

		$terms = wc_get_product_terms( $product->get_id(), $attribute, array( 'fields' => 'all' ) );

		$custom_style = '';
		if ( ! empty( $taxonomy_attribute->attribute_type ) && array_key_exists( $taxonomy_attribute->attribute_type, $attribute_types ) && $taxonomy_attribute->attribute_type != self::LABEL && wopb_function()->get_setting( 'variation_switch_shape_style' ) === 'circle' ) {
			$custom_style .= 'border-radius: 50%;';
		}

		if ( ! empty( $taxonomy_attribute ) && array_key_exists( $taxonomy_attribute->attribute_type, $attribute_types ) ) {
			$class              = "wopb-variation-selector wopb-variation-select-{$taxonomy_attribute->attribute_type}";
			$variation_swatches = '';

			if ( empty( $options ) && ! empty( $product ) && ! empty( $attribute ) ) {
				$attributes = $product->get_variation_attributes();
				$options    = $attributes[ $attribute ];
			}

			if ( ! empty( $options ) && $product && taxonomy_exists( $attribute ) ) {
				$i = 0;
				foreach ( $terms as $term ) {
					++$i;
					if ( in_array( $term->slug, $options ) ) {
						$selected = sanitize_title( $args['selected'] ) == $term->slug ? 'selected' : '';
						$name     = apply_filters( 'woocommerce_variation_option_name', $term->name );
						$tooltip  = '';
						if ( wopb_function()->get_setting( 'variation_switch_tooltip_enable' ) === 'yes' ) {
							$tooltip .= '<span class="wopb-variation-swatch-tooltip">' . wp_kses_post( $term->description ? $term->description : $name ) . '</span>';
						}

						$variation_enable = self::variation_enable_check( $get_variation_product, $term, $attribute, $taxonomy_attribute );
						if (
							! empty( $variation_enable ) &&
							$variation_enable['variation_check'] &&
							empty( $variation_enable['variation_id'] )
						) {
							continue;
						}
						$data_variation_id = ! empty( $variation_enable['variation_id'] ) ? $variation_enable['variation_id'] : '';

						switch ( $taxonomy_attribute->attribute_type ) {
							case self::COLOR:
								$bg_color            = sanitize_hex_color( get_term_meta( $term->term_id, $taxonomy_attribute->attribute_type, true ) );
								$bg_color            = $bg_color ? $bg_color : '#000000';
								$hex_color           = ltrim( $bg_color, '#' );
								if ( 3 === strlen( $hex_color ) ) {
									$hex_color = $hex_color[0] . $hex_color[0] . $hex_color[1] . $hex_color[1] . $hex_color[2] . $hex_color[2];
								}
								list($r, $g, $b)     = sscanf( $hex_color, '%02x%02x%02x' );
								$color               = "rgba($r,$g,$b,0.5)";
								$swatch_style        = $custom_style . "background-color: $bg_color; color: $color;";
								$variation_swatches .= sprintf(
									'<span class="wopb-swatch wopb-swatch-color wopb-swatch-%s %s" style="%s" data-value="%s" data-name="%s" data-variation_id="%s">%s</span>',
									esc_attr( $term->slug ),
									esc_attr( $selected ),
									esc_attr( safecss_filter_attr( $swatch_style ) ),
									esc_attr( $term->slug ),
									esc_attr( $name ),
									esc_attr( $data_variation_id ),
									wp_kses_post( $tooltip )
								);
								break;

							case self::IMAGE:
								/**
								 * Filters the image URL of an image swatch. Empty falls back to the term's image.
								 *
								 * @since 4.6.0
								 * @param string     $image        Image URL, '' by default.
								 * @param \WP_Term   $term         Attribute term.
								 * @param int|string $variation_id ID of the variation the swatch selects, or ''.
								 */
								$image = apply_filters( 'wopb_swatch_image', '', $term, $data_variation_id );

								if ( empty( $image ) ) {
									$image = get_term_meta( $term->term_id, $taxonomy_attribute->attribute_type, true );
									$image = $image ? wp_get_attachment_image_src( $image ) : '';
									$image = $image ? $image[0] : WOPB_URL . 'assets/img/wopb-fallback-img.png';
								}

								$variation_swatches .= sprintf(
									'<span class="wopb-swatch wopb-swatch-image swatch-%s %s" data-value="%s" data-name="%s" data-variation_id="%s"><img src="%s" alt="%s">%s</span>',
									esc_attr( $term->slug ),
									esc_attr( $selected ),
									esc_attr( $term->slug ),
									esc_attr( $name ),
									esc_attr( $data_variation_id ),
									esc_url( $image ),
									esc_attr( $name ),
									wp_kses_post( $tooltip )
								);
								break;

							case self::LABEL:
								$label           = get_term_meta( $term->term_id, $taxonomy_attribute->attribute_type, true );
								$label           = $label ? $label : $name;
								$label_class     = '';
								$label_separator = '';
								if ( wopb_function()->get_setting( 'variation_switch_label_is_background' ) !== 'yes' ) {
									$label_class = ' wopb-label-only-text';
									if ( $i != count( $terms ) ) {
										$label_separator = '<span class="wopb-variation-swatch-separator"> - </span>';
									}
								}
								$variation_swatches .= sprintf(
									'<span class="wopb-swatch wopb-swatch-label' . $label_class . ' swatch-%s %s" style="%s" data-value="%s" data-name="%s" data-variation_id="%s">%s%s</span>%s',
									esc_attr( $term->slug ),
									esc_attr( $selected ),
									esc_attr( safecss_filter_attr( $custom_style ) ),
									esc_attr( $term->slug ),
									esc_attr( $name ),
									esc_attr( $data_variation_id ),
									esc_html( $label ),
									wp_kses_post( $tooltip ),
									wp_kses_post( $label_separator )
								);
								break;
						}
					}
				}
			}
		} elseif ( wopb_function()->get_setting( 'variation_switch_dropdown_to_button' ) === 'yes' ) {
			$class              = "wopb-variation-selector wopb-variation-select-{$attribute}";
			$variation_swatches = '';
			$i                  = 0;
			foreach ( $options as $option ) {
				++$i;
				$term             = get_term_by( 'slug', $option, $attribute );
				$variation_enable = self::variation_enable_check( $get_variation_product, $term ? $term : $option, $attribute, array() );

				if (
					! empty( $variation_enable ) &&
					$variation_enable['variation_check'] &&
					empty( $variation_enable['variation_id'] )
				) {
					continue;
				}
				$label           = $term ? $term->name : $option;
				$label_class     = '';
				$label_separator = '';
				$selected        = ( sanitize_title( $option ) == sanitize_title( $args['selected'] ) ) ? 'selected' : '';
				$tooltip         = '';
				if ( wopb_function()->get_setting( 'variation_switch_tooltip_enable' ) === 'yes' ) {
					$tooltip .= '<span class="wopb-variation-swatch-tooltip">' . esc_html( $label ) . '</span>';
				}
				if ( wopb_function()->get_setting( 'variation_switch_label_is_background' ) !== 'yes' ) {
					$label_class = ' wopb-label-only-text';
					if ( $i != count( $options ) ) {
						$label_separator = '<span class="wopb-variation-swatch-separator"> - </span>';
					}
				}
				$variation_swatches .= sprintf(
					'<span class="wopb-swatch wopb-swatch-label' . $label_class . ' swatch-%s %s" style="%s" data-value="%s" data-name="%s">%s%s</span>%s',
					esc_attr( $option ),
					$selected,
					esc_attr( safecss_filter_attr( $custom_style ) ),
					esc_attr( $option ),
					esc_attr( $label ),
					esc_html( $label ),
					$tooltip,
					$label_separator
				);
			}
		} else {
			return $html;
		}

		if ( ! empty( $variation_swatches ) ) {
			$class                 .= ' wopb-d-none';
			$variation_content      = '<div class="wopb-variation-swatches" data-attribute_name="attribute_' . esc_attr( $attribute ) . '">';
				$variation_content .= $variation_swatches;
			$variation_content     .= '</div>';
			$html                   = '<div class="' . esc_attr( $class ) . '">' . $html . '</div>' . $variation_content;
		}

		return $html;
	}

	/**
	 * Show Variation Switcher in shop, archive, product grid
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function swatchesInWcListingPage() {
		if ( wopb_function()->get_setting( 'variation_switch_shop_page_enable' ) ) {
			$position = wopb_function()->get_setting( 'variation_switch_position' );
			if ( 'before_title' === $position || 'after_title' === $position ) {
				$current_theme = wopb_function()->get_theme_name();
				if ( 'before_title' === $position ) {
					if ( 'astra' === $current_theme ) {
						add_action( 'astra_woo_shop_title_before', array( $this, 'swatches_shop_loop_item_title' ) );
					} else {
						add_action( 'woocommerce_shop_loop_item_title', array( $this, 'swatches_shop_loop_item_title' ), 0 );
					}
				} elseif ( 'after_title' === $position ) {
					if ( 'astra' === $current_theme ) {
						add_action( 'astra_woo_shop_title_after', array( $this, 'swatches_shop_loop_item_title' ) );
					} else {
						add_action( 'woocommerce_shop_loop_item_title', array( $this, 'swatches_shop_loop_item_title' ), 9999 );
					}
				}
			} elseif ( 'before_cart' === $position ) {
				add_filter( 'wopb_top_add_to_cart_loop', array( $this, 'swatches_show_loop_add_to_cart' ), 50, 2 );
			} elseif ( 'after_cart' === $position ) {
				add_filter( 'wopb_bottom_add_to_cart_loop', array( $this, 'swatches_show_loop_add_to_cart' ), 10, 2 );
			}
		}
		add_filter( 'woocommerce_get_price_html', array( $this, 'swatches_show_loop_item_price' ), 100, 2 );
	}

	/**
	 * Show Variation Switcher Before/After Title in Loop Product
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function swatches_shop_loop_item_title() {
		global $product;
		$content = '';
		if ( $product->is_type( 'variable' ) && ! wopb_function()->is_builder() ) {
			if ( wopb_function()->get_setting( 'variation_switch_position' ) === 'before_title' ) {
				$content = $this->loop_variation_form( '', $product );
			} elseif ( wopb_function()->get_setting( 'variation_switch_position' ) === 'after_title' ) {
				$content = $this->loop_variation_form( '', $product );
			}
		}
		echo wp_kses(
			$content,
			wopb_function()->allowed_html_tags(
				array(
					'select' => array(
						'id'         => true,
						'required'   => true,
						'aria-label' => true,
					),
				)
			)
		);
	}

	/**
	 * Show Variation Switcher Before/After Price in Loop Product
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function swatches_show_loop_item_price( $price, $product ) {
		if ( $product->is_type( 'variable' ) && ! wopb_function()->is_builder() ) {
			if ( is_shop() || is_archive() || is_product() ) {
				$price = '<div class="wopb-variation-switcher-price">' . $price . '</div>';
				if ( wc_get_loop_prop( 'total' ) && wopb_function()->get_setting( 'variation_switch_position' ) === 'before_price' ) {
					$price = $this->loop_variation_form( '', $product ) . $price;
				} elseif ( wc_get_loop_prop( 'total' ) && wopb_function()->get_setting( 'variation_switch_position' ) === 'after_price' ) {
					$price = $price . $this->loop_variation_form( '', $product );
				}
			}
		}

		return $price;
	}

	/**
	 * Show Variation Switcher Before/After Add To Cart Button in Loop Product
	 *
	 * @return string
	 * @since v.2.2.7
	 */
	public function swatches_show_loop_add_to_cart( $content, $product ) {
		if ( $product->is_type( 'variable' ) && ! wopb_function()->is_builder() ) {
			$html = $this->loop_variation_form( '', $product );
			return $content . $html;
		}
		return $content;
	}

	/**
	 * Show Variation Selection Form in Loop Product
	 *
	 * @param $html
	 * @param $product
	 * @return string
	 * @since v.2.2.7
	 */
	public function loop_variation_form( $html, $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$default_woo     = false;
			$variation_class = 'variations_form wopb-loop-variations-form';
			if ( ( is_shop() || is_archive() ) && ! wopb_function()->is_builder() ) {
				$variation_class .= ' wopb-woo-default';
				$default_woo      = true;
			}
			$attributes     = $product->get_variation_attributes();
			$attribute_keys = array_keys( $attributes );
			$data_variation = '';
			if ( ! is_admin() ) {
				// Like WooCommerce's own form: above the threshold, variations load by AJAX instead of in the page.
				$threshold            = (int) apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product );
				$available_variations = count( $product->get_children() ) <= $threshold ? self::get_available_variations( $product ) : false;
				$data_variation       = 'data-product_variations="' . esc_attr( wp_json_encode( $available_variations ) ) . '"';
			}
			$html         .= '<div class="' . esc_attr( $variation_class ) . '" data-product_id="' . esc_attr( $product->get_id() ) . '" ' . $data_variation . '>';
				$html     .= '<table class="variations" cellspacing="0">';
					$html .= '<tbody>';
			foreach ( $attributes as $attribute => $attribute_options ) {
				$html               .= '<tr>';
				$html               .= '<td class="value">';
				$wopb_buffer_level_1 = ob_get_level();
				ob_start();
				try {
					wc_dropdown_variation_attribute_options(
						array(
							'options'    => $attribute_options,
							'attribute'  => $attribute,
							'product'    => $product,
							'selected'   => '',
							'is_archive' => true,
							// WooCommerce's default id is the attribute name (e.g. "pa_color"), repeated by every card on the page.
							'id'         => wp_unique_id( 'wopb-' . sanitize_title( $attribute ) . '-' . $product->get_id() . '-' ),
						)
					);
					$dropdown_variation_attribute = ob_get_clean();
				} finally {
					while ( ob_get_level() > $wopb_buffer_level_1 ) {
						if ( ! ob_end_clean() ) {
							break;
						}
					}
				}
				$html .= $dropdown_variation_attribute;
				if ( end( $attribute_keys ) === $attribute ) {
					$html .= wp_kses_post( apply_filters( 'woocommerce_reset_variations_link', '<a class="reset_variations" href="#">' . esc_html__( 'Clear', 'product-blocks' ) . '</a>' ) );
				}
				$html .= '</td>';
				$html .= '</tr>';
			}
					$html .= '</tbody>';
				$html     .= '</table>';
			$html         .= '</div>';

			if ( ! $default_woo ) {
				$html = '<div>' . $html . '</div>';
			}
			return $html;
		}
	}

	/**
	 * Add To Cart Ajax in Loop Product
	 *
	 * @return HTML
	 * @since v.2.2.7
	 */
	public function wopb_loop_add_to_cart_ajax() {
		if ( ! isset( $_POST['product_id'] ) ||
			! isset( $_POST['wopb_nonce'] ) ||
			! is_string( $_POST['wopb_nonce'] ) ||
			! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['wopb_nonce'] ) ), 'wopb-nonce' )
		) {
			return;
		}

		$product_id        = apply_filters( 'woocommerce_add_to_cart_product_id', absint( sanitize_text_field( wp_unslash( $_POST['product_id'] ) ) ) );
		if ( ! $product_id || ! wopb_function()->can_view_product( $product_id ) ) {
			return;
		}
		$quantity          = ! empty( $_POST['quantity'] ) ? wc_stock_amount( absint( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) ) : 1;
		$product_status    = get_post_status( $product_id );
		$variation_id      = ! empty( $_POST['variation_id'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['variation_id'] ) ) ) : 0;
		$variation         = ! empty( $_POST['variation'] ) ? wopb_function()->sanitize_cart_variation( $product_id, $variation_id, map_deep( wp_unslash( $_POST['variation'] ), 'sanitize_text_field' ) ) : array();
		$passed_validation = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation );

		if ( $passed_validation && false !== WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation ) && 'publish' === $product_status ) {
			do_action( 'woocommerce_ajax_added_to_cart', $product_id );

			if ( get_option( 'woocommerce_cart_redirect_after_add' ) === 'yes' ) {
				wc_add_to_cart_message( array( $product_id => $quantity ), true );
			}
			\WC_AJAX::get_refreshed_fragments();

		} else {
			// If there was an error adding to the cart, redirect to the product page to show any errors.
			$data = array(
				'error'       => true,
				'product_url' => apply_filters( 'woocommerce_cart_redirect_after_error', get_permalink( $product_id ), $product_id ),
			);

			wp_send_json( $data );
		}
	}

	/**
	 * Query for Get Taxonomy Attribute
	 *
	 * @return STRING
	 * @since v.2.2.7
	 */
	public function get_taxonomy_attribute( $taxonomy ) {
		global $wpdb;
		$attribute = substr( $taxonomy, 3 );

		if ( isset( self::$tax_cache[ $attribute ] ) ) {
			return self::$tax_cache[ $attribute ];
		}

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $wpdb->prefix . 'woocommerce_attribute_taxonomies WHERE attribute_name = %s', $attribute ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one prepared read of the swatch attribute's row (its type) from WooCommerce's attribute table; cached in self::$tax_cache for the request.

		if ( null !== $row ) {
			self::$tax_cache[ $attribute ] = $row;
		}

		return $row;
	}

	/**
	 * Check Variation Enabled
	 *
	 * @param $product
	 * @param $term
	 * @param $attribute
	 * @param $taxonomy_attribute
	 * @return array
	 * @since v.3.1.13
	 */
	public function variation_enable_check( $get_variation_product = array(), $term = null, $attribute = '', $taxonomy_attribute = array() ) {
		$variation_check = true;
		$variation_id    = '';
		foreach ( $get_variation_product as $available_variation ) {
			if ( isset( $available_variation['attributes'][ 'attribute_' . strtolower( $attribute ) ] ) ) {
				$attr_name = $available_variation['attributes'][ 'attribute_' . strtolower( $attribute ) ];
				if (
					! empty( $term ) && (
						( is_object( $term ) && $term->slug == $attr_name ) ||
						( is_string( $term ) && $term == $attr_name ) ||
						( empty( $attr_name ) )
					)
				) {
					$variation_id = $available_variation['variation_id'];
					// A color or image swatch selects the first matching variation that has its own image.
					if (
						! empty( $taxonomy_attribute ) &&
						(
							$taxonomy_attribute->attribute_type == self::COLOR ||
							$taxonomy_attribute->attribute_type == self::IMAGE
						) &&
						// The variation's own image, without the parent product's fallback: what get_image_id( 'edit' ) reads.
						0 !== (int) get_post_meta( $available_variation['variation_id'], '_thumbnail_id', true )
					) {
						break;
					}
				}
			} else {
				$variation_check = false;
			}
		}
		return array(
			'variation_check' => $variation_check,
			'variation_id'    => $variation_id,
		);
	}

	/**
	 * CSS Generator
	 *
	 * @since v.4.0.0
	 * @return void
	 */
	public function generate_css( $key ) {
		if ( 'wopb_variation_swatches' === $key ) {
			$settings = wopb_function()->get_setting();
			$css      = '.variations_form .wopb-variation-swatches .wopb-swatch {';
				$css .= 'min-width: ' . absint( $settings['variation_switch_width'] ?? 35 ) . 'px;';
				$css .= 'min-height: ' . absint( $settings['variation_switch_height'] ?? 35 ) . 'px;';
			$css     .= '}';
			$css     .= '.variations_form .wopb-variation-swatches .wopb-swatch img {';
				$css .= 'width: ' . absint( $settings['variation_image_width'] ?? 35 ) . 'px;';
				$css .= 'height: ' . absint( $settings['variation_image_height'] ?? 28 ) . 'px;';
			$css     .= '}';
			if ( isset( $settings['variation_align_shop'] ) && in_array( $settings['variation_align_shop'], array( 'flex-start', 'center', 'flex-end' ), true ) ) {
				$css     .= '.wopb-loop-variations-form.wopb-woo-default {';
					$css .= 'justify-content: ' . $settings['variation_align_shop'] . ';';
				$css     .= '}';
			}
			if ( ! empty( $settings['variation_switch_shape_style'] ) && 'circle' === $settings['variation_switch_shape_style'] ) {
				$css     .= '.wopb-variation-swatches .wopb-swatch.wopb-swatch-image,';
				$css     .= '.wopb-variation-swatches .wopb-swatch.wopb-swatch-image img {';
					$css .= 'border-radius: 50%;';
				$css     .= '}';
			}
			$css     .= '.variations_form table.variations:has(.wopb-variation-swatches) th.label label {';
				$css .= wopb_function()->convert_css( 'general', $settings['variation_label_typo'] );
			$css     .= '}';

			wopb_function()->update_css( $key, 'add', $css );
		}
	}
}
