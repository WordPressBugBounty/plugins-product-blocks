<?php
namespace WOPB\blocks;

defined( 'ABSPATH' ) || exit;

class Archive_Title {
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	public function get_attributes() {
		return array(
			'layout'            => '1',
			'excerptShow'       => true,
			'prefixShow'        => false,
			'showImage'         => false,
			'titleTag'          => 'h1',
			'prefixText'        => 'Sample Prefix Text: ',
			'currentPostId'     => '',
			'searchCountPrefix' => 'Show',
			'searchCountSuffix' => 'Product',
		);
	}

	/**
	 * Whether this request is a search page drawn by the WowStore Product Search builder template.
	 *
	 * The Search Count line (Prefix + result count + Suffix) is shown only there.
	 *
	 * @return bool
	 */
	private function is_search_template() {
		if ( is_admin() || ! is_search() ) {
			return false;
		}
		$page_id = wopb_function()->conditions( 'return' );
		return $page_id && 'product_search' === get_post_meta( $page_id, '_wopb_builder_type', true );
	}

	/**
	 * Number of products the search page lists, counted with the same query a Product Grid in the template builds.
	 *
	 * @return int
	 */
	private function search_result_count() {
		$args                  = wopb_function()->get_query( array( 'queryNumber' => 1 ) );
		$args['fields']        = 'ids';
		$args['no_found_rows'] = false;
		$query                 = new \WP_Query( $args );
		return (int) $query->found_posts;
	}

	public function register() {
		register_block_type(
			'product-blocks/archive-title',
			array(
				'editor_script'   => 'wopb-blocks-builder-script',
				'editor_style'    => 'wopb-blocks-editor-css',
				'render_callback' => array( $this, 'content' ),
			)
		);
	}

	public function get_data() {
		if ( is_admin() ) {
			// For Demonstration Purpose
			return array(
				'title' => 'Archive Title',
				'image' => WOPB_URL . 'assets/img/blocks/builder/builder-fallback.jpg',
				'desc'  => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit. Nam molestie aliquet molestie.',
			);
		} else {
			if ( is_archive() ) {
				if ( is_product_category() ) {
					$obj           = get_queried_object();
					$attachment_id = get_term_meta( $obj->term_id, 'thumbnail_id', true );
					return array(
						'title' => $obj->name,
						'image' => $attachment_id ? wp_get_attachment_url( $attachment_id ) : '',
						'desc'  => $obj->description,
					);
				} elseif ( is_product_tag() ) {
					$obj           = get_queried_object();
					$attachment_id = get_term_meta( $obj->term_id, 'thumbnail_id', true );
					return array(
						'title' => $obj->name,
						'image' => $attachment_id ? wp_get_attachment_url( $attachment_id ) : '',
						'desc'  => $obj->description,
					);
				} elseif ( is_product_category() || is_tag() ) {
					$obj           = get_queried_object();
					$attachment_id = get_term_meta( $obj->term_id, 'thumbnail_id', true );
					return array(
						'title' => $obj->name,
						'image' => '',
						'desc'  => $obj->description,
					);
				} elseif ( is_date() ) {
					$date = '';
					if ( is_year() ) {
						$date = get_the_date( 'Y' );
					} elseif ( is_month() ) {
						$date = get_the_date( 'F Y' );
					} elseif ( is_day() ) {
						$date = get_the_date( 'F j, Y' );
					}
					return array(
						'title' => $date,
						'image' => '',
						'desc'  => '',
					);
				} elseif ( is_author() ) {
					return array(
						'title' => get_the_author_meta( 'display_name' ),
						'image' => wopb_function()->avatar_url( get_the_author_meta( 'ID' ) ),
						'desc'  => get_the_author_meta( 'description' ),
					);
				} elseif ( is_tax() ) {
					$obj           = get_queried_object();
					$attachment_id = get_term_meta( $obj->term_id, 'thumbnail_id', true );
					return array(
						'title' => $obj->name,
						'image' => $attachment_id ? wp_get_attachment_url( $attachment_id ) : '',
						'desc'  => $obj->description,
					);
				} elseif ( is_search() ) {
					return array(
						'title' => get_search_query(),
						'image' => '',
						'desc'  => '',
					);
				}
			} elseif ( is_search() ) {
				return array(
					'title' => get_search_query(),
					'image' => '',
					'desc'  => '',
				);
			}
			return array(
				'title' => '',
				'image' => '',
				'desc'  => '',
			);
		}
	}

	public function content( $attr, $noAjax ) {
		$data              = $this->get_data(); // Dummy
		$block_name        = 'archive-title';
		$wraper_before     = $wraper_after = $post_loop = '';
		$attr              = wp_parse_args( $attr, $this->get_attributes() );
		$attr['titleTag']  = in_array( $attr['titleTag'], wopb_function()->allowed_block_tags(), true ) ? $attr['titleTag'] : 'h1';
		$attr['className'] = ! empty( $attr['className'] ) ? preg_replace( '/[^A-Za-z0-9_ -]/', '', $attr['className'] ) : '';
		$attr['align']     = ! empty( $attr['align'] ) ? preg_replace( '/[^A-Za-z0-9_ -]/', '', $attr['align'] ) : '';

		$wraper_before     .= '<div ' . ( isset( $attr['advanceId'] ) ? 'id="' . esc_attr( sanitize_html_class( $attr['advanceId'] ) ) . '" ' : '' ) . ' class="wp-block-product-blocks-' . esc_attr( $block_name ) . ' wopb-block-' . esc_attr( sanitize_html_class( $attr['blockId'] ) ) . '' . esc_attr( $attr['align'] ) . '' . esc_attr( $attr['className'] ) . '">';
			$wraper_before .= '<div class="wopb-block-wrapper">';
			$wraper_before .= '<div class="wopb-block-archive-title wopb-archive-layout-' . esc_attr( $attr['layout'] ) . '">';

			$prefix = ( $attr['prefixShow'] && $attr['prefixText'] ) ? '<span class="wopb-archive-prefix">' . esc_html( $attr['prefixText'] ) . '</span> ' : '';

			$name = ( $data['title'] ) ? '<' . esc_attr( $attr['titleTag'] ) . ' class="wopb-archive-name">' . $prefix . wopb_function()->escape_shortcodes( esc_html( $data['title'] ) ) . '</' . esc_attr( $attr['titleTag'] ) . '>' : '';

			$excerpt = ( $attr['excerptShow'] && $data['desc'] ) ? '<div class="wopb-archive-desc">' . wp_kses_post( $data['desc'] ) . '</div>' : '';

		// Product Search template: the excerpt (empty on search pages) shows Prefix + result count + Suffix.
		if ( $attr['excerptShow'] && $this->is_search_template() ) {
			$count_parts = array();
			$count_text  = array();
			$count       = $this->search_result_count();
			// The default words are translated and the suffix follows the count ("1 Product", "3 Products").
			$count_pre   = 'Show' === $attr['searchCountPrefix'] ? __( 'Show', 'product-blocks' ) : $attr['searchCountPrefix'];
			$count_suf   = 'Product' === $attr['searchCountSuffix'] ? _n( 'Product', 'Products', $count, 'product-blocks' ) : $attr['searchCountSuffix'];
			foreach ( array( $count_pre, null, $count_suf ) as $part ) {
				if ( null === $part ) {
					$count_parts[] = '<span class="wopb-archive-count">' . esc_html( number_format_i18n( $count ) ) . '</span>';
					$count_text[]  = (string) $count;
				} elseif ( is_string( $part ) && '' !== trim( $part ) ) {
					$count_parts[] = esc_html( trim( $part ) );
					$count_text[]  = trim( $part );
				}
			}
			$data['desc'] = implode( ' ', $count_text );
			$excerpt      = '<div class="wopb-archive-desc wopb-archive-search-count">' . implode( ' ', $count_parts ) . '</div>';
		}

			$img = ( $attr['showImage'] && $data['image'] ) ? '<img class="wopb-archive-image" src="' . esc_url( $data['image'] ) . '" alt="' . wopb_function()->escape_shortcodes( esc_attr( $data['title'] ) ) . '"/>' : '';

			/**
			 * Filters the inner markup of a block, so an extension can draw a layout this plugin doesn't have.
			 *
			 * @param string $html       The block's own markup (Layout 1).
			 * @param string $block_name Block slug, e.g. 'archive-title'.
			 * @param array  $attr       Block attributes.
			 * @param array  $parts      Escaped pieces of the markup and the unescaped `data` they came from.
			 */
			$post_loop .= wp_kses(
				apply_filters(
					'wopb_block_layout_html',
					$img . $name . $excerpt,
					$block_name,
					$attr,
					array(
						'data'    => $data,
						'image'   => $img,
						'name'    => $name,
						'excerpt' => $excerpt,
					)
				),
				wopb_function()->allowed_html_tags()
			);

			$wraper_after .= '</div>';
			$wraper_after .= '</div>';
		$wraper_after     .= '</div>';

		return $wraper_before . $post_loop . $wraper_after;
	}
}
