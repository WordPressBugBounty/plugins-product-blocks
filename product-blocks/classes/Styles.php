<?php
/**
 * Styles Add and Style REST API Action.
 *
 * @package WOPB\Styles
 * @since v.1.0.0
 */

namespace WOPB;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/BlockStyles.php';

/**
 * Styles class.
 */
class Styles {

	/**
	 * Setup class.
	 *
	 * @since v.1.0.0
	 */

	private $changed_wp_block = '';
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'save_block_css_callback' ) );

		add_action( 'after_delete_post', array( $this, 'wopb_delete_post_callback' ), 10, 2 ); // Delete Plugin Data CSS file delete Action
		add_action( 'enqueue_block_editor_assets', array( $this, 'productx_global_css' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_the_wowstore_block_css' ) );
		add_action( 'wp_head', array( $this, 'print_shortcode_template_css' ), 9999 ); // Saved template CSS for [product_blocks] in the page: in the head, after the theme's and the Customizer's CSS, as when it printed in the footer.
		add_action( 'wopb_enqueue_wowstore_block_css', array( $this, 'wopb_enqueue_wowstore_block_css_callback' ), 10, 1 ); // action to enqueue the block css
		add_filter( 'render_block', array( $this, 'render_block_callback' ), 10, 2 ); // render block to enqueue corresponding css
		add_action( 'wp_loaded', array( $this, 'maybe_regenerate_addon_css' ), 20 ); // After the add-ons load on `wp_loaded` (10).

		// Pages without WowStore or WooCommerce output skip the add-on files; they come back if such output shows up later.
		add_action( 'wp_enqueue_scripts', array( $this, 'trim_frontend_assets' ), 100000 ); // After Initialization::re_enqueue_wc_scripts (99999).
		add_filter( 'render_block', array( $this, 'restore_assets_for_block' ), 9, 2 );
		add_filter( 'do_shortcode_tag', array( $this, 'restore_assets_for_shortcode' ), 10, 2 );
		add_action( 'woocommerce_before_shop_loop_item', array( $this, 'restore_trimmed_assets' ) );
		add_action( 'switch_theme', array( $this, 'flush_late_asset_pages' ) );
		// Page builder templates (headers, footers, theme parts) with WowStore output are listed once and cached.
		add_action( 'save_post', array( $this, 'flush_builder_template_cache' ) );
		add_action( 'deleted_post', array( $this, 'flush_builder_template_cache' ) );
		add_action( 'transition_post_status', array( $this, 'flush_builder_template_cache_on_status' ), 10, 3 );
		add_action( 'added_post_meta', array( $this, 'flush_builder_template_cache_on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'flush_builder_template_cache_on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'flush_builder_template_cache_on_meta' ), 10, 3 );
	}

	/**
	 * Script and style handles taken out by trim_frontend_assets().
	 *
	 * @var array
	 */
	private $trimmed_assets = array(
		'scripts' => array(),
		'styles'  => array(),
	);

	/**
	 * Whether WowStore or WooCommerce product output has rendered in this request.
	 *
	 * Block themes render the whole page before `wp_head`, so this is how
	 * trim_frontend_assets() learns about output that already rendered.
	 *
	 * @var bool
	 */
	private $output_seen = false;

	/**
	 * Dequeue the WowStore front-end files on pages that cannot use them.
	 *
	 * @since v.4.6.11
	 * @return void
	 */
	public function trim_frontend_assets() {
		if ( is_admin() || $this->output_seen || $this->page_needs_frontend_assets() ) {
			return;
		}
		$prefixes = array( WOPB_URL );
		if ( defined( 'WOPB_PRO_URL' ) ) {
			$prefixes[] = WOPB_PRO_URL;
		}
		$registries = array(
			'scripts' => wp_scripts(),
			'styles'  => wp_styles(),
		);
		foreach ( $registries as $type => $dependencies ) {
			foreach ( $dependencies->queue as $handle ) {
				$src = isset( $dependencies->registered[ $handle ] ) ? (string) $dependencies->registered[ $handle ]->src : '';
				foreach ( $prefixes as $prefix ) {
					if ( '' !== $src && 0 === strpos( $src, $prefix ) ) {
						$this->trimmed_assets[ $type ][] = $handle;
						break;
					}
				}
			}
		}
		array_map( 'wp_dequeue_script', $this->trimmed_assets['scripts'] );
		array_map( 'wp_dequeue_style', $this->trimmed_assets['styles'] );
	}

	/**
	 * Enqueue the trimmed files again; late ones are printed in the footer.
	 *
	 * @since v.4.6.11
	 * @return void
	 */
	public function restore_trimmed_assets() {
		$this->output_seen = true;
		if ( ( $this->trimmed_assets['scripts'] || $this->trimmed_assets['styles'] ) && did_action( 'wp_head' ) ) {
			// The page scan missed output printed by theme or plugin PHP; load the files up front next time.
			$this->remember_late_asset_page();
		}
		array_map( 'wp_enqueue_script', $this->trimmed_assets['scripts'] );
		array_map( 'wp_enqueue_style', $this->trimmed_assets['styles'] );
		$this->trimmed_assets = array(
			'scripts' => array(),
			'styles'  => array(),
		);
	}

	/**
	 * Option that lists the pages where WowStore output showed up after the files were trimmed.
	 */
	const LATE_ASSET_PAGES = 'wopb_late_asset_pages';

	/**
	 * Key of the current front-end page for the late-asset list.
	 *
	 * @return string
	 */
	private function late_asset_page_key() {
		if ( is_404() ) {
			return '404';
		}
		if ( is_search() ) {
			return 'search';
		}
		$object = get_queried_object();
		if ( $object instanceof \WP_Post ) {
			return 'post-' . $object->ID;
		}
		if ( $object instanceof \WP_Term ) {
			return 'term-' . $object->term_id;
		}
		if ( $object instanceof \WP_User ) {
			return 'author';
		}
		if ( is_front_page() || is_home() ) {
			return 'home';
		}
		if ( is_post_type_archive() ) {
			return 'archive-' . get_query_var( 'post_type' );
		}
		return is_date() ? 'date' : 'other';
	}

	/**
	 * Remember that the current page needs the files, so later visits load them in the head.
	 *
	 * The list is capped; past the cap trimming is turned off, because the page scan
	 * cannot see the output on this site.
	 *
	 * @return void
	 */
	private function remember_late_asset_page() {
		$pages = get_option( self::LATE_ASSET_PAGES, array() );
		$pages = is_array( $pages ) ? $pages : array();
		if ( ! empty( $pages['all'] ) ) {
			return;
		}
		$key = $this->late_asset_page_key();
		if ( isset( $pages[ $key ] ) ) {
			return;
		}
		$pages[ $key ] = 1;
		if ( count( $pages ) > 200 ) {
			$pages = array( 'all' => 1 );
		}
		update_option( self::LATE_ASSET_PAGES, $pages, false );
	}

	/**
	 * Clear the late-asset list when the theme changes.
	 *
	 * @return void
	 */
	public function flush_late_asset_pages() {
		delete_option( self::LATE_ASSET_PAGES );
	}

	/**
	 * Restore the files when a WowStore block renders on a page that was trimmed.
	 *
	 * @since v.4.6.11
	 * @param string $block_content Block HTML.
	 * @param array  $block         Parsed block.
	 * @return string
	 */
	public function restore_assets_for_block( $block_content, $block ) {
		if ( ! empty( $block['blockName'] ) && 0 === strpos( $block['blockName'], 'product-blocks/' ) ) {
			$this->restore_trimmed_assets();
		}
		return $block_content;
	}

	/**
	 * Restore the files when a WowStore shortcode runs on a page that was trimmed.
	 *
	 * @since v.4.6.11
	 * @param string $output Shortcode output.
	 * @param string $tag    Shortcode name.
	 * @return string
	 */
	public function restore_assets_for_shortcode( $output, $tag ) {
		if ( 0 === strpos( (string) $tag, 'wopb' ) || 'product_blocks' === $tag ) {
			$this->restore_trimmed_assets();
		}
		return $output;
	}

	/**
	 * Whether the current front-end page can show WowStore output.
	 *
	 * When unsure it says yes, so nothing a shopper uses goes missing.
	 *
	 * @since v.4.6.11
	 * @return bool
	 */
	private function page_needs_frontend_assets() {
		/**
		 * Filters whether the WowStore front-end files load on the current page.
		 *
		 * @since 4.6.11
		 * @param bool $needs True when the page can show WowStore or WooCommerce output.
		 */
		return (bool) apply_filters( 'wopb_load_frontend_assets', $this->detect_frontend_asset_need() );
	}

	/**
	 * Look for WowStore or WooCommerce output on the current page.
	 *
	 * @return bool
	 */
	private function detect_frontend_asset_need() {
		if ( is_customize_preview() || is_preview() ) {
			return true;
		}
		// Page builders' live editors.
		foreach ( array( 'elementor-preview', 'et_fb', 'fl_builder', 'bricks', 'ct_builder', 'vc_editable' ) as $flag ) {
			if ( isset( $_GET[ $flag ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only checks whether a page builder's editor flag is present.
				return true;
			}
		}
		if ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) ) {
			return true;
		}
		// Pages where WowStore output showed up after the files were trimmed before.
		$late_pages = get_option( self::LATE_ASSET_PAGES, array() );
		if ( is_array( $late_pages ) && $late_pages && ( ! empty( $late_pages['all'] ) || isset( $late_pages[ $this->late_asset_page_key() ] ) ) ) {
			return true;
		}
		$functions = wopb_function();
		// Sales Push Notification can show on any page; its page rules run in the browser.
		if ( 'true' === $functions->get_setting( 'wopb_sales_notification' ) ) {
			return true;
		}
		// Wishlist and Compare menu items show on every page once a menu location is chosen.
		$menu_items = array(
			'wishlist_nav_enable'     => array( 'wishlist_nav_shortcode', 'wishlist_nav_location' ),
			'compare_nav_menu_enable' => array( 'compare_nav_menu_shortcode', 'compare_nav_menu_location' ),
		);
		foreach ( $menu_items as $enable_key => $keys ) {
			if ( 'yes' === $functions->get_setting( $enable_key ) && 'yes' !== $functions->get_setting( $keys[0] ) && $functions->get_setting( $keys[1] ) ) {
				return true;
			}
		}
		foreach ( array( 'wishlist_page', 'compare_page' ) as $page_key ) {
			$page_id = (int) $functions->get_setting( $page_key );
			if ( $page_id && is_page( $page_id ) ) {
				return true;
			}
		}
		if ( $functions->is_builder() || $functions->conditions( 'header' ) || $functions->conditions( 'footer' ) ) {
			return true;
		}
		// Site-wide page builder templates (Elementor Pro theme builder, Beaver Themer, Divi, Bricks…).
		if ( $this->builder_template_needs_assets() ) {
			return true;
		}

		$markup = $this->get_page_markup();
		if ( $markup['unsure'] ) {
			return true;
		}

		// An Elementor template with WowStore output can be placed anywhere with Elementor's shortcode.
		if ( false !== stripos( $markup['content'], '[elementor-template' ) && $this->builder_templates_of_type( 'elementor_library' ) ) {
			return true;
		}

		return $this->has_wowstore_markup( $markup['content'] );
	}

	/**
	 * Markup of the current page's block template (with its template parts and patterns), queried posts,
	 * active widgets and the synced patterns they use. Built once per request.
	 *
	 * @var array|null
	 */
	private $page_markup = null;

	/**
	 * Read the markup that can show on the current front-end page.
	 *
	 * @return array {
	 *     @type bool   $unsure  True when some of it cannot be read: a template part or pattern that cannot be
	 *                           loaded, a queried product, or a page builder layout kept outside post_content.
	 *     @type string $content The markup.
	 * }
	 */
	private function get_page_markup() {
		if ( null !== $this->page_markup ) {
			return $this->page_markup;
		}
		global $wp_query, $_wp_current_template_content;
		$unsure    = false;
		$content   = '';
		$templates = array();
		if ( ! empty( $_wp_current_template_content ) ) {
			$content .= $this->expand_template_parts( $_wp_current_template_content, $unsure );
		}
		$posts = isset( $wp_query->posts ) ? (array) $wp_query->posts : array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			if ( 'product' === $post->post_type ) {
				$unsure = true;
			}
			// Page builder layouts keep their widgets outside post_content.
			$elementor = 'builder' === get_post_meta( $post->ID, '_elementor_edit_mode', true );
			$beaver    = (bool) get_post_meta( $post->ID, '_fl_builder_enabled', true );
			$other     = 'on' === get_post_meta( $post->ID, '_et_pb_use_builder', true ) || get_post_meta( $post->ID, '_bricks_page_content_2', true ) || get_post_meta( $post->ID, 'ct_builder_shortcodes', true ) || get_post_meta( $post->ID, 'ct_builder_json', true ) || get_post_meta( $post->ID, '_breakdance_data', true );
			if ( $beaver ) {
				$templates = array_merge( $templates, $this->beaver_builder_template_ids( $post->ID ) );
			}
			if ( $other || ( $elementor && $beaver ) || ( ! $elementor && get_post_meta( $post->ID, '_elementor_edit_mode', true ) ) ) {
				$unsure   = true;
				$content .= $this->builder_shortcode_text( $post );
			} elseif ( $elementor || $beaver ) {
				$layout = $elementor ? $this->static_elementor_layout( $post->ID ) : $this->static_beaver_builder_layout( $post->ID );
				if ( null === $layout ) {
					$unsure = true;
				} else {
					// The unslashed copy lets shortcodes stored as id=\"12\" in the layout data be read.
					$content .= $layout . "\n" . stripslashes( $layout );
				}
			}
			$content .= $post->post_content;
		}
		$content .= $this->active_widget_content();

		$this->page_markup = array(
			'unsure'    => $unsure,
			'content'   => $this->expand_synced_patterns( $this->expand_synced_patterns( $content ) ),
			'templates' => array_values( array_unique( $templates ) ),
		);
		return $this->page_markup;
	}

	/**
	 * The saved templates a page builder layout shows, as [product_blocks] shortcode text.
	 *
	 * Bricks keeps its elements in post meta, and the WowStore Divi module names its template in
	 * its own shortcode, so the plain content scan misses both; read this way, their CSS prints
	 * in the head instead of after the element.
	 *
	 * @since v.4.6.11
	 * @param \WP_Post $post Post shown on the page.
	 * @return string Shortcode text, one per line, or ''.
	 */
	private function builder_shortcode_text( $post ) {
		$post_id = (int) $post->ID;
		$text    = '';
		// WowStore Divi module: [wopb_productx_template templates="123"].
		if ( false !== strpos( $post->post_content, 'wopb_productx_template' ) && preg_match_all( '/wopb_productx_template[^\]]*?templates=[^0-9\]]{0,3}(\d+)/', $post->post_content, $modules ) ) {
			foreach ( array_unique( $modules[1] ) as $template_id ) {
				$text .= "\n" . '[product_blocks id="' . absint( $template_id ) . '"]';
			}
		}
		$sources = array( array( $post_id, '_bricks_page_content_2' ) );
		if ( class_exists( '\Bricks\Database' ) && isset( \Bricks\Database::$active_templates ) && is_array( \Bricks\Database::$active_templates ) ) {
			$keys = array(
				'header'  => '_bricks_page_header_2',
				'content' => '_bricks_page_content_2',
				'footer'  => '_bricks_page_footer_2',
			);
			foreach ( $keys as $area => $key ) {
				$template_id = isset( \Bricks\Database::$active_templates[ $area ] ) ? absint( \Bricks\Database::$active_templates[ $area ] ) : 0;
				if ( $template_id && $template_id !== $post_id ) {
					$sources[] = array( $template_id, $key );
				}
			}
		}
		foreach ( $sources as $source ) {
			$data = get_post_meta( $source[0], $source[1], true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			array_walk_recursive(
				$data,
				function ( $value ) use ( &$text ) {
					if ( is_string( $value ) && false !== stripos( $value, '[product_blocks' ) ) {
						$text .= "\n" . $value;
					}
				}
			);
		}
		return $text;
	}

	/**
	 * Elementor widgets that only show their own settings (text, media, links), never products or other content.
	 *
	 * @return string[]
	 */
	private function static_elementor_widgets() {
		return array( 'heading', 'text-editor', 'image', 'button', 'spacer', 'divider', 'icon', 'icon-box', 'image-box', 'icon-list', 'star-rating', 'rating', 'counter', 'progress', 'testimonial', 'tabs', 'accordion', 'toggle', 'alert', 'social-icons', 'google_maps', 'html', 'shortcode', 'video', 'menu-anchor', 'image-carousel', 'image-gallery', 'nested-tabs', 'nested-accordion', 'text-path' );
	}

	/**
	 * Beaver Builder modules that only show their own settings (text, media, links), never products or other content.
	 *
	 * @return string[]
	 */
	private function static_beaver_builder_modules() {
		return array( 'rich-text', 'heading', 'photo', 'button', 'button-group', 'html', 'separator', 'icon', 'icon-group', 'video', 'audio', 'callout', 'cta', 'numbers', 'list', 'box', 'accordion', 'tabs', 'map', 'testimonials' );
	}

	/**
	 * The Elementor layout of a post when it holds only static widgets, so its settings can be read as markup.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Layout data, or null when a widget, dynamic tag or embedded template could show other content.
	 */
	private function static_elementor_layout( $post_id ) {
		$data     = get_post_meta( $post_id, '_elementor_data', true );
		$elements = is_string( $data ) ? json_decode( $data, true ) : $data;
		if ( '' === $data || array() === $data ) {
			return '';
		}
		if ( ! is_array( $elements ) || ! $this->elementor_elements_are_static( $elements ) ) {
			return null;
		}
		return str_replace( '\/', '/', (string) wp_json_encode( $elements ) );
	}

	/**
	 * Whether Elementor elements (and their children) are layout elements or static widgets only.
	 *
	 * @param array $elements Decoded `_elementor_data` elements.
	 * @param int   $depth    Nesting level.
	 * @return bool
	 */
	private function elementor_elements_are_static( $elements, $depth = 0 ) {
		if ( $depth > 20 ) {
			return false;
		}
		foreach ( $elements as $element ) {
			if ( ! is_array( $element ) || empty( $element['elType'] ) ) {
				return false;
			}
			// Dynamic tags can fill any setting with other content (for example a shortcode's output).
			if ( ! empty( $element['settings']['__dynamic__'] ) ) {
				return false;
			}
			if ( 'widget' === $element['elType'] ) {
				if ( empty( $element['widgetType'] ) || ! in_array( $element['widgetType'], $this->static_elementor_widgets(), true ) ) {
					return false;
				}
			} elseif ( ! in_array( $element['elType'], array( 'section', 'column', 'container' ), true ) ) {
				return false;
			}
			if ( ! empty( $element['elements'] ) && ( ! is_array( $element['elements'] ) || ! $this->elementor_elements_are_static( $element['elements'], $depth + 1 ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The Beaver Builder layout of a post when it holds only static modules, so its settings can be read as markup.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Layout data, or null when a module or saved (global) row/module could show other content.
	 */
	private function static_beaver_builder_layout( $post_id ) {
		$nodes = get_post_meta( $post_id, '_fl_builder_data', true );
		if ( ! is_array( $nodes ) ) {
			return null;
		}
		foreach ( $nodes as $node ) {
			if ( ! is_object( $node ) || empty( $node->type ) || ! empty( $node->template_id ) || ! empty( $node->template_node_id ) ) {
				return null;
			}
			if ( 'module' === $node->type ) {
				$type = isset( $node->settings->type ) ? $node->settings->type : '';
				if ( ! in_array( $type, $this->static_beaver_builder_modules(), true ) ) {
					return null;
				}
			} elseif ( ! in_array( $node->type, array( 'row', 'column-group', 'column' ), true ) ) {
				return null;
			}
		}
		return str_replace( '\/', '/', (string) wp_json_encode( $nodes ) );
	}

	/**
	 * Saved templates shown by the WowStore Beaver Builder modules of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int[]
	 */
	private function beaver_builder_template_ids( $post_id ) {
		$nodes = get_post_meta( $post_id, '_fl_builder_data', true );
		$ids   = array();
		foreach ( is_array( $nodes ) ? $nodes : array() as $node ) {
			if ( ! is_object( $node ) || ! isset( $node->type, $node->settings->type, $node->settings->template ) || 'module' !== $node->type ) {
				continue;
			}
			// "beaverbuilder" is the module's slug in layouts saved before 4.6.11 (PostX uses it too).
			if ( in_array( $node->settings->type, array( 'wopb-beaver-builder', 'beaverbuilder' ), true ) && is_numeric( $node->settings->template ) && 'wopb_templates' === get_post_type( (int) $node->settings->template ) ) {
				$ids[] = (int) $node->settings->template;
			}
		}
		return $ids;
	}

	/**
	 * Post IDs whose block CSS the WowStore blocks in some markup enqueue when they render (their currentPostId).
	 *
	 * @param string $content Block markup.
	 * @return int[]
	 */
	private function block_css_post_ids( $content ) {
		$ids = array();
		if ( preg_match_all( '/<!-- wp:product-blocks\/[a-z0-9-]+ \{[^\n]*?"currentPostId":"?(\d+)/', (string) $content, $matches ) ) {
			$ids = array_map( 'intval', $matches[1] );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Enqueue, in the head, the CSS that saved templates on the page would otherwise enqueue only while
	 * they render (so it printed after them, in the footer): templates shown by `[product_blocks]`
	 * shortcodes in the page markup, and by WowStore Beaver Builder modules in the page's layout.
	 *
	 * The same calls run again when the templates render; enqueueing twice does nothing.
	 *
	 * @since v.4.6.11
	 * @return void
	 */
	public function print_shortcode_template_css() {
		self::print_late_styles( array( $this, 'enqueue_shortcode_template_css' ) );
	}

	/**
	 * Run a callback that enqueues styles and print the new ones right away.
	 *
	 * Used late in the head, after the theme's and the Customizer's CSS, so the CSS keeps the
	 * cascade position it had when it printed in the footer, without the unstyled flash.
	 *
	 * @since v.4.6.11
	 * @param callable $callback Enqueues the styles.
	 * @return void
	 */
	public static function print_late_styles( $callback ) {
		$queue = wp_styles()->queue;
		call_user_func( $callback );
		$new = array_values( array_diff( wp_styles()->queue, $queue ) );
		if ( $new ) {
			wp_print_styles( $new );
		}
	}

	/**
	 * Enqueue the CSS of the saved templates, synced patterns and Beaver Builder modules in the page.
	 *
	 * @since v.4.6.11
	 * @return void
	 */
	public function enqueue_shortcode_template_css() {
		if ( is_admin() ) {
			return;
		}
		$markup = $this->get_page_markup();
		// [product_blocks]: the shortcode's own enqueue, then the blocks' (render_block_callback), as when it renders.
		if ( class_exists( '\WOPB\Shortcode' ) && shortcode_exists( 'product_blocks' ) && false !== stripos( $markup['content'], '[product_blocks' ) && preg_match_all( '/' . get_shortcode_regex( array( 'product_blocks' ) ) . '/', $markup['content'], $matches, PREG_SET_ORDER ) ) {
			$done = array();
			foreach ( $matches as $match ) {
				if ( '[' === $match[1] && ']' === $match[6] ) {
					continue; // Escaped [[product_blocks]] does not run.
				}
				$atts = shortcode_parse_atts( $match[3] );
				$id   = isset( $atts['id'] ) && is_numeric( $atts['id'] ) ? absint( $atts['id'] ) : 0;
				if ( ! $id || isset( $done[ $id ] ) || count( $done ) >= 20 ) {
					continue;
				}
				$done[ $id ] = true;
				$template    = Shortcode::get_renderable_post( $id );
				if ( $template ) {
					Shortcode::enqueue_template_css( $id );
					$this->enqueue_block_css_of( $template->post_content );
				}
			}
		}
		// Synced patterns in the page content: their blocks enqueue their CSS when the_content() runs.
		$post = is_singular() ? get_queried_object() : null;
		if ( $post instanceof \WP_Post && ! post_password_required( $post ) && false !== strpos( $post->post_content, '<!-- wp:block ' ) ) {
			$this->enqueue_block_css_of( $this->published_synced_patterns( $post->post_content ) );
		}
		// Beaver Builder module: it runs the template's blocks, which enqueue their CSS (render_block_callback).
		if ( $markup['templates'] && 'true' === wopb_function()->get_setting( 'wopb_beaver_builder' ) && class_exists( 'FLBuilder' ) ) {
			foreach ( array_slice( $markup['templates'], 0, 20 ) as $id ) {
				$template = get_post( $id );
				// The module shows its template even while the Saved Templates add-on is off, so the CSS must load then too.
				if ( $template && 'publish' === $template->post_status && 'wopb_templates' === $template->post_type ) {
					$this->enqueue_block_css_of( $template->post_content );
				}
			}
		}
	}

	/**
	 * Markup of the published synced patterns used in some markup, nested ones included.
	 *
	 * @param string $content Block markup.
	 * @param int    $depth   Nesting level.
	 * @return string
	 */
	private function published_synced_patterns( $content, $depth = 0 ) {
		$markup = '';
		if ( $depth < 5 && preg_match_all( '/<!-- wp:block \{"ref":(\d+)/', $content, $refs ) ) {
			foreach ( array_unique( $refs[1] ) as $ref ) {
				$pattern = get_post( (int) $ref );
				if ( $pattern && 'wp_block' === $pattern->post_type && 'publish' === $pattern->post_status && '' === $pattern->post_password ) {
					$markup .= $pattern->post_content . $this->published_synced_patterns( $pattern->post_content, $depth + 1 );
				}
			}
		}
		return $markup;
	}

	/**
	 * Enqueue the block CSS the WowStore blocks in some markup enqueue when they render.
	 *
	 * @param string $content Block markup.
	 * @return void
	 */
	private function enqueue_block_css_of( $content ) {
		foreach ( $this->block_css_post_ids( $content ) as $post_id ) {
			do_action(
				'wopb_enqueue_wowstore_block_css',
				array(
					'post_id' => $post_id,
					'css'     => '',
				)
			);
		}
	}

	/**
	 * Whether markup holds a WowStore block or shortcode, or WooCommerce product output.
	 *
	 * @param string $content Post, template or widget markup.
	 * @return bool
	 */
	private function has_wowstore_markup( $content ) {
		// WooCommerce hooks its Mini-Cart and Customer Account blocks into block theme headers; they never show products.
		$content = preg_replace( '/<!-- \/?wp:woocommerce\/(?:mini-cart|customer-account)(?: \{.*?\})? \/?-->/s', '', (string) $content );
		$needles = array( 'wp:product-blocks/', 'wp:woocommerce/', '[wopb', '[product', '[woocommerce', '[add_to_cart', '[recent_products', '[featured_products', '[sale_products', '[best_selling_products', '[top_rated_products' );
		foreach ( $needles as $needle ) {
			if ( false !== stripos( $content, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Add the markup of the template parts and patterns a block template uses, nested ones included.
	 *
	 * @param string $template Block template markup.
	 * @param bool   $unsure   Set to true when a template part or pattern cannot be read (for example one a plugin adds).
	 * @param int    $depth    Nesting level.
	 * @return string
	 */
	private function expand_template_parts( $template, &$unsure, $depth = 0 ) {
		if ( $depth > 5 ) {
			$unsure = true;
			return $template;
		}
		$content = $template;
		if ( preg_match_all( '/<!-- wp:template-part (\{.*?\}) \/?-->/', $template, $parts ) ) {
			foreach ( array_unique( $parts[1] ) as $attrs ) {
				$attrs = json_decode( $attrs, true );
				if ( empty( $attrs['slug'] ) || ! is_string( $attrs['slug'] ) ) {
					$unsure = true;
					continue;
				}
				$theme = ! empty( $attrs['theme'] ) && is_string( $attrs['theme'] ) ? $attrs['theme'] : get_stylesheet();
				$part  = get_block_template( $theme . '//' . $attrs['slug'], 'wp_template_part' );
				if ( ! $part ) {
					// A part from a plugin or another theme that cannot be read here.
					$unsure = true;
					continue;
				}
				if ( ! empty( $part->content ) ) {
					$content .= $this->expand_template_parts( $part->content, $unsure, $depth + 1 );
				}
			}
		}
		if ( preg_match_all( '/<!-- wp:pattern \{[^}]*"slug":"([^"]+)"/', $template, $patterns ) ) {
			foreach ( array_unique( $patterns[1] ) as $slug ) {
				$pattern = class_exists( '\WP_Block_Patterns_Registry' ) ? \WP_Block_Patterns_Registry::get_instance()->get_registered( $slug ) : null;
				if ( ! isset( $pattern['content'] ) ) {
					$unsure = true;
					continue;
				}
				$content .= $this->expand_template_parts( $pattern['content'], $unsure, $depth + 1 );
			}
		}
		return $content;
	}

	/**
	 * Page builder template post types that can show on many pages, with the fields that hold their layout.
	 *
	 * @return array Post type => list of meta keys ('post_content' for the post content).
	 */
	private function builder_template_sources() {
		return array(
			'elementor_library'   => array( '_elementor_data' ),               // Elementor / Elementor Pro theme builder.
			'elementor-hf'        => array( '_elementor_data' ),               // Elementor Header & Footer Builder.
			'astra-advanced-hook' => array( '_elementor_data', 'post_content' ), // Astra Pro custom layouts.
			'fl-theme-layout'     => array( '_fl_builder_data' ),              // Beaver Themer.
			'et_header_layout'    => array( 'post_content' ),                  // Divi theme builder.
			'et_body_layout'      => array( 'post_content' ),
			'et_footer_layout'    => array( 'post_content' ),
			'bricks_template'     => array( '_bricks_page_header_2', '_bricks_page_content_2', '_bricks_page_footer_2' ),
			'ct_template'         => array( 'ct_builder_shortcodes', 'ct_builder_json' ), // Oxygen.
			'breakdance_header'   => array( '_breakdance_data' ),
			'breakdance_footer'   => array( '_breakdance_data' ),
			'breakdance_template' => array( '_breakdance_data' ),
		);
	}

	/**
	 * Published page builder templates that hold WowStore or WooCommerce product output.
	 *
	 * Built once and cached until such a template is saved or deleted.
	 *
	 * @return array {
	 *     @type bool  $unsure    True when there were too many templates to read.
	 *     @type array $templates Post ID => array( post_type, Elementor template type ).
	 * }
	 */
	private function builder_templates_with_wowstore() {
		$cached = get_transient( 'wopb_builder_templates_with_wowstore' );
		if ( is_array( $cached ) && isset( $cached['templates'] ) ) {
			return $cached;
		}
		$limit   = 300;
		$sources = $this->builder_template_sources();
		$ids     = get_posts(
			array(
				'post_type'              => array_keys( $sources ),
				'post_status'            => 'publish',
				'numberposts'            => $limit,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);
		$result  = array(
			'unsure'    => count( $ids ) >= $limit,
			'templates' => array(),
		);
		if ( $ids ) {
			_prime_post_caches( $ids, false, true );
		}
		foreach ( $ids as $id ) {
			$post_type = get_post_type( $id );
			$markup    = '';
			foreach ( isset( $sources[ $post_type ] ) ? $sources[ $post_type ] : array() as $field ) {
				$value   = 'post_content' === $field ? get_post_field( 'post_content', $id ) : get_post_meta( $id, $field, true );
				$markup .= is_string( $value ) ? $value : maybe_serialize( $value );
			}
			if ( $this->has_builder_wowstore_markup( $markup ) ) {
				$result['templates'][ (int) $id ] = array( $post_type, (string) get_post_meta( $id, '_elementor_template_type', true ) );
			}
		}
		set_transient( 'wopb_builder_templates_with_wowstore', $result, DAY_IN_SECONDS );
		return $result;
	}

	/**
	 * Whether page builder data holds a WowStore widget/module, block or shortcode, or WooCommerce product output.
	 *
	 * @param string $markup Builder data (JSON, serialized data or shortcodes).
	 * @return bool
	 */
	private function has_builder_wowstore_markup( $markup ) {
		if ( '' === $markup ) {
			return false;
		}
		$markup = str_replace( '\/', '/', $markup );
		// Builder widget/module names: Elementor, Oxygen, Beaver Builder, Divi, Elementor Pro WooCommerce widgets.
		$needles = array( 'productx-blocks', 'productx-templates', 'product_blocks', 'product-blocks', '"beaver_builder"', 'wopb_', 'woocommerce-products', 'wc-archive-products', 'woocommerce-product-' );
		foreach ( $needles as $needle ) {
			if ( false !== stripos( $markup, $needle ) ) {
				return true;
			}
		}
		return $this->has_wowstore_markup( $markup );
	}

	/**
	 * IDs of the cached WowStore templates of one builder post type.
	 *
	 * @param string $post_type Template post type.
	 * @return int[]
	 */
	private function builder_templates_of_type( $post_type ) {
		$ids = array();
		foreach ( $this->builder_templates_with_wowstore()['templates'] as $id => $info ) {
			if ( $post_type === $info[0] ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/**
	 * Whether a page builder template that can show on the current page holds WowStore output.
	 *
	 * Elementor Pro's display conditions are checked; for other builders any published template counts.
	 *
	 * @return bool
	 */
	private function builder_template_needs_assets() {
		$cache = $this->builder_templates_with_wowstore();
		if ( $cache['unsure'] ) {
			return true;
		}
		$elementor = array();
		foreach ( $cache['templates'] as $id => $info ) {
			if ( ! post_type_exists( $info[0] ) ) {
				continue; // The builder is not active, so its templates do not show.
			}
			if ( 'elementor_library' !== $info[0] ) {
				return true; // No condition check for this builder: load.
			}
			$elementor[ $id ] = $info[1];
		}
		if ( ! $elementor ) {
			return false;
		}
		$active = self::get_elementor_location_template_ids();
		if ( null === $active ) {
			return true; // Elementor Pro's conditions could not be read.
		}
		if ( array_intersect( $active, array_keys( $elementor ) ) ) {
			return true;
		}
		// A section/container template with WowStore output embedded in an active header, footer or theme template.
		foreach ( $active as $id ) {
			$data = (string) get_post_meta( $id, '_elementor_data', true );
			preg_match_all( '/"(?:template_id|templateID)":"?(\d+)|elementor-template id=\\\\?["\']?(\d+)/', $data, $refs );
			$refs = array_map( 'intval', array_filter( array_merge( $refs[1], $refs[2] ) ) );
			if ( array_intersect( $refs, array_keys( $elementor ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Elementor theme builder templates (header, footer, single, archive, popup) whose display conditions match the current page.
	 *
	 * Without Elementor Pro, templates of those types with saved display conditions count, because another
	 * plugin may show them.
	 *
	 * @since v.4.6.11
	 * @return int[]|null Template IDs, or null when Elementor Pro's conditions cannot be read.
	 */
	public static function get_elementor_location_template_ids() {
		static $ids = null;
		if ( null !== $ids ) {
			return $ids;
		}
		if ( ! did_action( 'elementor/loaded' ) ) {
			$ids = array();
			return $ids;
		}
		if ( class_exists( '\ElementorPro\Modules\ThemeBuilder\Module' ) ) {
			try {
				$manager = \ElementorPro\Modules\ThemeBuilder\Module::instance()->get_conditions_manager();
				$found   = array();
				foreach ( array( 'header', 'footer', 'single', 'archive', 'popup' ) as $location ) {
					$found = array_merge( $found, array_keys( (array) $manager->get_documents_for_location( $location ) ) );
				}
				$ids = array_values( array_unique( array_map( 'intval', $found ) ) );
			} catch ( \Throwable $e ) {
				return null;
			}
			return $ids;
		}
		$cached = get_transient( 'wopb_elementor_location_templates' );
		if ( is_array( $cached ) ) {
			$ids = array_map( 'intval', $cached );
			return $ids;
		}
		$ids = get_posts(
			array(
				'post_type'     => 'elementor_library',
				'post_status'   => 'publish',
				'numberposts'   => 100,
				'fields'        => 'ids',
				'no_found_rows' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Elementor Pro is not active; the result is cached until an Elementor template changes.
				'meta_query'    => array(
					array(
						'key'     => '_elementor_template_type',
						'value'   => array( 'header', 'footer', 'single', 'single-post', 'single-page', 'archive', 'search-results', 'error-404', 'product', 'product-archive', 'popup' ),
						'compare' => 'IN',
					),
					array(
						'key'     => '_elementor_conditions',
						'compare' => 'EXISTS',
					),
				),
			)
		);
		$ids = array_map( 'intval', $ids );
		set_transient( 'wopb_elementor_location_templates', $ids, DAY_IN_SECONDS );
		return $ids;
	}

	/**
	 * Forget the cached list of page builder templates when one is saved or deleted.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function flush_builder_template_cache( $post_id ) {
		$sources = $this->builder_template_sources();
		if ( isset( $sources[ get_post_type( $post_id ) ] ) ) {
			delete_transient( 'wopb_builder_templates_with_wowstore' );
			delete_transient( 'wopb_elementor_location_templates' );
		}
	}

	/**
	 * Forget the cached template list when a page builder template is published, unpublished or trashed.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 * @return void
	 */
	public function flush_builder_template_cache_on_status( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof \WP_Post ) {
			$this->flush_builder_template_cache( $post->ID );
		}
	}

	/**
	 * Forget the cached template list when a page builder template's layout data changes.
	 *
	 * @param int|int[] $meta_id  Meta ID(s).
	 * @param int       $post_id  Post ID.
	 * @param string    $meta_key Meta key.
	 * @return void
	 */
	public function flush_builder_template_cache_on_meta( $meta_id, $post_id, $meta_key ) {
		$sources = $this->builder_template_sources();
		$type    = get_post_type( $post_id );
		if ( isset( $sources[ $type ] ) && ( in_array( $meta_key, $sources[ $type ], true ) || in_array( $meta_key, array( '_elementor_template_type', '_elementor_conditions' ), true ) ) ) {
			delete_transient( 'wopb_builder_templates_with_wowstore' );
			delete_transient( 'wopb_elementor_location_templates' );
		}
	}

	/**
	 * Add the markup of the synced patterns used in some markup.
	 *
	 * @param string $content Markup.
	 * @return string
	 */
	private function expand_synced_patterns( $content ) {
		if ( preg_match_all( '/<!-- wp:block \{"ref":(\d+)/', $content, $refs ) ) {
			foreach ( array_unique( $refs[1] ) as $ref ) {
				$pattern = get_post( (int) $ref );
				if ( $pattern && 'wp_block' === $pattern->post_type ) {
					$content .= $pattern->post_content;
				}
			}
		}
		return $content;
	}

	/**
	 * Markup of the block, text and HTML widgets in the active sidebars.
	 *
	 * @return string
	 */
	private function active_widget_content() {
		$content = '';
		foreach ( (array) get_option( 'sidebars_widgets', array() ) as $sidebar => $widgets ) {
			if ( 'wp_inactive_widgets' === $sidebar || ! is_array( $widgets ) || ! is_active_sidebar( $sidebar ) ) {
				continue;
			}
			foreach ( $widgets as $widget_id ) {
				if ( 0 === strpos( $widget_id, 'woocommerce_' ) ) {
					return '[woocommerce';
				}
				if ( preg_match( '/^(block|text|custom_html)-(\d+)$/', $widget_id, $match ) ) {
					$instances = get_option( 'widget_' . $match[1], array() );
					$instance  = isset( $instances[ (int) $match[2] ] ) ? (array) $instances[ (int) $match[2] ] : array();
					$content  .= isset( $instance['content'] ) ? $instance['content'] : ( isset( $instance['text'] ) ? $instance['text'] : '' );
				}
			}
		}
		return $content;
	}

	/**
	 * Rebuild the add-on CSS once after the plugin is updated.
	 *
	 * The `wopb_generated_css` option is only rebuilt when add-on settings are saved, so CSS
	 * stored by an older version would keep values saved before they were checked by type.
	 * This runs each enabled add-on's CSS generator again and drops the CSS of add-ons that
	 * are turned off, the same as saving the settings does.
	 *
	 * @since 4.6.1
	 * @return void
	 */
	public function maybe_regenerate_addon_css() {
		if ( WOPB_VER === get_option( 'wopb_generated_css_version' ) ) {
			return;
		}
		// Only the settings fields load on the settings screen, not the add-ons' generators.
		if ( is_admin() && 'wopb-settings' === wopb_function()->get_screen() ) {
			return;
		}
		// Mark it first, so a failing generator can't make every request retry.
		update_option( 'wopb_generated_css_version', WOPB_VER );

		$css = get_option( 'wopb_generated_css' );
		if ( ! is_string( $css ) || ! preg_match_all( '/\/\*([a-z0-9_]+)_start\*\//', $css, $matches ) ) {
			return;
		}
		foreach ( array_unique( $matches[1] ) as $key ) {
			if ( 'true' !== wopb_function()->get_setting( $key ) ) {
				wopb_function()->update_css( $key, 'delete' );
				continue;
			}
			$old_block = preg_match( '/\/\*' . $key . '_start\*\/(.*?)\/\*' . $key . '_stop\*\//s', $css, $block ) ? $block[1] : '';
			// A generator that warns (e.g. settings never saved) could build less CSS than the site has now.
			$failed = false;
			set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Catches the add-on generator's warnings so they aren't printed mid-request.
				function () use ( &$failed ) {
					$failed = true;
					return true;
				},
				E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
			);
			try {
				do_action( 'wopb_save_settings', $key );
			} catch ( \Throwable $e ) {
				$failed = true;
			} finally {
				restore_error_handler();
			}
			// Keep the CSS the site already had; it's rebuilt when the settings are saved.
			if ( $failed ) {
				wopb_function()->update_css( $key, 'add', $old_block );
			}
		}
	}

	/**
	 * Enqueue The Block Style based on block( wp_block, fse_template, wp_template, wp_template_part )
	 *
	 * @param $block_content
	 * @param $block
	 * @return NULL
	 * @since v.4.0.4
	 */
	public function render_block_callback( $block_content, $block ) {
		if ( isset( $block['blockName'] ) &&
			strpos( $block['blockName'], 'product-blocks/' ) === 0
			&& ! empty( $block['attrs']['currentPostId'] )
		) {
			do_action(
				'wopb_enqueue_wowstore_block_css',
				array(
					'post_id' => $block['attrs']['currentPostId'],
					'css'     => '',
				)
			);
		}
		return $block_content;
	}

	/**
	 * Enqueue The Block Style
	 *
	 * @since v.4.0.4
	 * @return NULL
	 */
	public function enqueue_the_wowstore_block_css() {
		$this->productx_global_css( 'front' );
		wopb_function()->front_common_script();
		// Pro 2.1.7 and older still add '__return_true' to the old 'productx_common_script' name.
		if ( apply_filters( 'wopb_common_script', (bool) has_filter( 'productx_common_script' ) ) || isset( $_GET['et_fb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: Divi's front-end builder URL flag only registers scripts; Divi builder URLs cannot carry a nonce.
			wopb_function()->register_scripts_common();
		}
		if ( is_admin() ) {
			return;
		}
		$css     = '';
		$post_id = wopb_function()->get_ID();
		if ( $this->is_verified_css_preview( $post_id ) ) {
			$blocks = get_transient( '_wopb_preview_blocks_' . $post_id );
			if ( is_array( $blocks ) ) {
				$css = BlockStyles::generate( $blocks );
			}
		}
		do_action(
			'wopb_enqueue_wowstore_block_css',
			array(
				'post_id' => $post_id,
				'css'     => $css,
			)
		);
	}

	/**
	 * Whether unsaved preview CSS may be shown on this request.
	 *
	 * Needs the preview nonce WordPress core adds to preview links
	 * (`post_preview_{ID}`) and edit access to the post whose CSS is shown.
	 *
	 * @param int $post_id Post whose preview CSS would be printed.
	 * @return bool
	 */
	private function is_verified_css_preview( $post_id ) {
		if ( ! isset( $_GET['preview_id'], $_GET['preview_nonce'] ) ) {
			return false;
		}
		if ( ! is_string( $_GET['preview_id'] ) || ! is_string( $_GET['preview_nonce'] ) ) {
			return false;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['preview_nonce'] ) ), 'post_preview_' . absint( $_GET['preview_id'] ) ) ) {
			return false;
		}
		if ( ! $post_id ) {
			return false;
		}
		// map_meta_cap() raises a notice for posts of an unregistered type (wopb_builder while the Builder add-on is off).
		$post_type = get_post_type( (int) $post_id );
		if ( ! $post_type || ! post_type_exists( $post_type ) ) {
			return false;
		}
		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Enqueue The Block Style
	 *
	 * @param $data
	 * @return NULL
	 * @since v.4.0.4
	 */
	public function wopb_enqueue_wowstore_block_css_callback( $data ) {
		// The ID can come from a block attribute, so only a post ID or 'wopb-widget' names a CSS file.
		$post_id = isset( $data['post_id'] ) ? $this->get_css_post_id( $data['post_id'] ) : false;
		if ( ! $post_id ) {
			return;
		}
		if ( wp_style_is( "wopb-post-{$post_id}", 'enqueued' ) ) {
			return;
		}
		// Generate from structured controls even when an older caller supplies raw CSS.
		$css = BlockStyles::get_post_css( $post_id );
		if ( $this->is_verified_css_preview( $post_id ) ) {
			$blocks = get_transient( '_wopb_preview_blocks_' . $post_id );
			if ( is_array( $blocks ) ) {
				$css = BlockStyles::generate( $blocks );
			}
		}
		if ( $post_id ) {
			if ( $css ) {
				wopb_function()->register_scripts_common();
				$dependencies = array();
				foreach ( array( 'dashicons', 'wopb-slick-style', 'wopb-slick-theme-style', 'wopb-blocks-rtl-css', 'wopb-style', 'wopb-css' ) as $handle ) {
					if ( wp_style_is( $handle, 'registered' ) ) {
						$dependencies[] = $handle;
					}
				}
				if ( method_exists( wopb_function(), 'enqueue_inline_style' ) ) {
					wopb_function()->enqueue_inline_style( "wopb-post-{$post_id}", $css, $dependencies );
				} else {
					wp_register_style( "wopb-post-{$post_id}", false, $dependencies, WOPB_VER );
					wp_enqueue_style( "wopb-post-{$post_id}" );
					wp_add_inline_style( "wopb-post-{$post_id}", $css );
				}
			}
		}

		$post_type = get_post_type( $post_id );
		if ( 'wopb_builder' === $post_type && class_exists( 'UAGB_Helper' ) ) {
			do_action( 'wopb_enqueue_plugin_css', $post_id );
		}
	}

	/**
	 * Delete Plugin Data CSS file delete Action
	 *
	 * @param $post_id
	 * @param $post
	 * @return STRING
	 * @since v.4.0.4
	 */
	public function wopb_delete_post_callback( $post_id, $post ) {
		$upload          = wp_upload_dir();
		$upload_dir      = $upload['basedir'];
		$upload_dir_path = $upload_dir . "/product-blocks/wopb-css-{$post_id}.css";
		if ( file_exists( $upload_dir_path ) ) {
			wp_delete_file( $upload_dir_path );
		}
	}

	/**
	 * REST API Action
	 *
	 * @since v.1.0.0
	 * @return NULL
	 */
	public function save_block_css_callback() {
		register_rest_route(
			'wopb/v1',
			'/save_block_css/',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_block_content_css' ),
					'permission_callback' => array( $this, 'can_save_block_css' ),
					'args'                => array(),
				),
			)
		);
		register_rest_route(
			'wopb/v1',
			'/get_other_post_content/',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'get_other_post_content_callback' ),
					'permission_callback' => array( $this, 'can_get_post_content' ),
					'args'                => array(),
				),
			)
		);
		register_rest_route(
			'wopb/v1',
			'/action_option/',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'global_settings_action' ),
					'permission_callback' => array( $this, 'can_access_global_settings' ),
					'args'                => array(),
				),
			)
		);
	}

	/**
	 * Authorize CSS changes for the requested post or shared widget styles.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return bool
	 */
	public function can_save_block_css( $request ) {
		$post_id = $this->get_css_post_id( $request->get_param( 'post_id' ) );
		if ( false === $post_id ) {
			return false;
		}
		if ( 'wopb-widget' === $post_id ) {
			return current_user_can( 'manage_options' );
		}
		if ( ! get_post( $post_id ) ) {
			return false;
		}
		if ( in_array( get_post_type( $post_id ), array( 'wp_template', 'wp_template_part' ), true ) && ! current_user_can( 'edit_theme_options' ) ) {
			return false;
		}
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Read the CSS target from a `post_id` request value.
	 *
	 * Only 'wopb-widget', a positive integer or its exact digit string are
	 * accepted, so values such as "12abc", "012", true or 12.5 are rejected
	 * instead of being cast to another post ID.
	 *
	 * @param mixed $post_id Raw request value.
	 * @return int|string|false Post ID, 'wopb-widget', or false when invalid.
	 */
	private function get_css_post_id( $post_id ) {
		if ( 'wopb-widget' === $post_id ) {
			return $post_id;
		}
		if ( ! is_int( $post_id ) && ! is_string( $post_id ) ) {
			return false;
		}
		$id = (int) $post_id;
		return ( $id > 0 && (string) $id === (string) $post_id ) ? $id : false;
	}

	/**
	 * Authorize access to editable post content.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return bool
	 */
	public function can_get_post_content( $request ) {
		$post_id = $request->get_param( 'postId' );
		return is_scalar( $post_id ) && ctype_digit( (string) $post_id ) && get_post( (int) $post_id ) && current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Allow editors to read defaults and administrators to change global settings.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return bool
	 */
	public function can_access_global_settings( $request ) {
		$type = $request->get_param( 'type' );
		if ( ! is_string( $type ) ) {
			return false;
		}
		$type = wopb_function()->rest_sanitize_params( $type );
		return current_user_can( in_array( $type, array( 'set', 'regenerate_font' ), true ) ? 'manage_options' : 'edit_posts' );
	}

	/**
	 * Disable Google Font Callback
	 *
	 * * @since v.2.5.5
	 *
	 * @return STRING
	 */
	public function disable_google_font_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wp_filesystem;
		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . '/wp-admin/includes/file.php';
			WP_Filesystem();
		}

		$upload_dir_url = wp_upload_dir();
		$dir            = trailingslashit( $upload_dir_url['basedir'] ) . 'product-blocks/';
		$css_dir        = glob( $dir . '*.css' );
		// Custom Font
		$custom_fonts = array();
		if ( wopb_function()->get_setting( 'wopb_custom_font' ) === 'true' ) {
			$args  = array(
				'post_type'   => 'wopb_custom_font',
				'post_status' => 'publish',
				'numberposts' => -1,
				'order'       => 'ASC',
			);
			$posts = get_posts( $args );
			if ( $posts ) {
				foreach ( $posts as $post ) {
					if ( ! empty( $post->post_title ) ) {
						$custom_fonts[] = $post->post_title;
					}
				}
			}
		}
		wp_reset_postdata();
		// system font
		$exclude_typo = array( 'Arial', 'Tahoma', 'Verdana', 'Helvetica', 'Times New Roman', 'Trebuchet MS', 'Georgia' );

		// Custom Font Exclude
		$fonts = get_posts(
			array(
				'post_type'   => 'wopb_custom_font',
				'post_status' => 'publish',
				'numberposts' => 10,
			)
		);
		if ( count( $fonts ) > 0 ) {
			foreach ( $fonts as $font ) {
				$exclude_typo[] = $font->post_title;
			}
		}

		// Font titles are user text: quote them so they match literally.
		$keep_fonts = array();
		foreach ( array_unique( array_merge( $custom_fonts, $exclude_typo ) ) as $font_name ) {
			$keep_fonts[] = preg_quote( $font_name, '/' );
		}
		$exclude_typo = implode( '|', $keep_fonts );

		if ( count( $css_dir ) > 0 ) {
			foreach ( $css_dir as $key => $value ) {
				$css        = $wp_filesystem->get_contents( $value );
				$filter_css = preg_replace( '/(@import)[\w\s:\/?=,;.\'()+]*;/m', '', $css ); // Remove Import Font
				$final_css  = preg_replace( '/(font-family:)((?!' . $exclude_typo . ')[\w\s:,\\\'-])*;/mi', '', $filter_css ); // Font Replace Except Default Font
				if ( null !== $final_css ) {
					$wp_filesystem->put_contents( $value, $final_css ); // Update CSS File
				}
			}
		}

		global $wpdb;
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $wpdb->postmeta WHERE `meta_key`=%s", '_wopb_css' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-only action (disabling Google Fonts) that rewrites every post's stored block CSS, so it must read the current rows.
		if ( ! empty( $results ) ) {
			foreach ( $results as $key => $value ) {
				$filter_css = preg_replace( '/(@import)[\w\s:\/?=,;.\'()+]*;/m', '', $value->meta_value ); // Remove Import Font
				$final_css  = preg_replace( '/(font-family:)((?!' . $exclude_typo . ')[\w\s:,\\\'-])*;/mi', '', $filter_css ); // Font Replace Except Default Font
				if ( null !== $final_css ) {
					update_post_meta( $value->post_id, '_wopb_css', wp_slash( $final_css ) );
				}
			}
		}

		return array(
			'success' => true,
			'data'    => __( 'CSS Updated!', 'product-blocks' ),
		);
	}

	/**
	 * Get and Set WowStore Global Settings
	 *
	 * @since v.2.4.24
	 * @param OBJECT | Request Param of the REST API
	 * @return ARRAY | Array of the Custom Message
	 */
	public function global_settings_action( $server ) {
		$post = $server->get_params();
		if ( ! isset( $post['type'] ) || ! is_string( $post['type'] ) || ! in_array( $post['type'], array( 'get', 'set', 'regenerate_font' ), true ) || array_diff( array_keys( $post ), array( 'type', 'data', '_locale', '_wpnonce' ) ) ) {
			return new \WP_Error( 'wopb_invalid_style_action', __( 'Invalid global style action.', 'product-blocks' ), array( 'status' => 400 ) );
		}
		if ( ! $this->can_access_global_settings( $server ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You cannot change global styles.', 'product-blocks' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$post = $server->get_params();
		if ( isset( $post['type'] ) ) {
			$type = wopb_function()->rest_sanitize_params( $post['type'] );
			if ( 'set' === $type ) {
				$data = $this->sanitize_global_settings( isset( $post['data'] ) ? $post['data'] : null );
				if ( is_wp_error( $data ) ) {
					return $data;
				}
				update_option( 'productx_global', $data );
				return array( 'success' => true );
			} elseif ( 'regenerate_font' === $type ) {
				return $this->disable_google_font_callback();
			} else {
				// Older options may contain CSS fields or controls saved before validation.
				$saved    = get_option( 'productx_global', array() );
				$settings = array();
				foreach ( is_array( $saved ) ? $saved : array() as $key => $value ) {
					$setting = $this->sanitize_global_settings( array( $key => $value ) );
					if ( ! is_wp_error( $setting ) ) {
						$settings = array_merge( $settings, $setting );
					}
				}
				return array(
					'success' => true,
					'data'    => $settings,
				);
			}
		} else {
			return array( 'success' => false );
		}
	}

	/**
	 * Accept the palette, editor width and breakpoint fields used by the editor.
	 *
	 * @param mixed $data Global settings input.
	 * @return array|\WP_Error
	 */
	private function sanitize_global_settings( $data ) {
		$error = new \WP_Error( 'wopb_invalid_global_styles', __( 'Invalid global style settings.', 'product-blocks' ), array( 'status' => 400 ) );
		if ( ! is_array( $data ) || count( $data ) > 14 ) {
			return $error;
		}
		$dimensions = array(
			'editorWidth'  => array( 500, 3000 ),
			'breakpointSm' => array( 600, 1200 ),
			'breakpointXs' => array( 300, 1000 ),
		);
		foreach ( $data as $key => $value ) {
			if ( preg_match( '/^presetColor[1-9]$/D', (string) $key ) ) {
				$color = $this->sanitize_preset_color( $value );
				if ( '' === $color ) {
					return $error;
				}
				$data[ $key ] = sanitize_text_field( $color );
			} elseif ( isset( $dimensions[ $key ] ) ) {
				if ( ! ( is_int( $value ) || is_string( $value ) ) || ! ctype_digit( (string) $value ) || (int) $value < $dimensions[ $key ][0] || (int) $value > $dimensions[ $key ][1] ) {
					return $error;
				}
				$data[ $key ] = (int) $value;
			} elseif ( 'editorType' === $key ) {
				if ( ! is_string( $value ) || ! in_array( $value, array( 'default', 'fullscreen', 'custom' ), true ) ) {
					return $error;
				}
			} elseif ( 'productxColorOnly' !== $key || ! is_bool( $value ) ) {
				return $error;
			}
		}
		return $data;
	}

	/**
	 * Return a preset color if it is a hex, rgb(), rgba() or 'transparent' value.
	 *
	 * @param mixed $value Color from the request or the saved option.
	 * @return string The trimmed color, or '' when it is not a valid color.
	 */
	private function sanitize_preset_color( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 100 ) {
			return '';
		}
		$value = trim( $value );
		if ( sanitize_hex_color( $value ) || 'transparent' === $value ) {
			return $value;
		}
		if ( preg_match( '/^rgba?\(\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})\s*,\s*([0-9]{1,3})(?:\s*,\s*(0(?:\.[0-9]+)?|1(?:\.0+)?|\.[0-9]+))?\s*\)$/D', $value, $matches ) && (int) $matches[1] <= 255 && (int) $matches[2] <= 255 && (int) $matches[3] <= 255 && ( ( 0 === strpos( $value, 'rgba(' ) ) === isset( $matches[4] ) ) ) {
			return $value;
		}
		return '';
	}

	/**
	 * Saved preset color, or the default when it is missing or not a valid color.
	 *
	 * Options saved before the color check was added are checked again here.
	 *
	 * @param mixed  $global   Saved `productx_global` option.
	 * @param int    $index    Preset number, 1 to 9.
	 * @param string $fallback Default color.
	 * @return string
	 */
	private function get_preset_color( $global, $index, $fallback ) {
		$color = is_array( $global ) && isset( $global[ 'presetColor' . $index ] ) ? $this->sanitize_preset_color( $global[ 'presetColor' . $index ] ) : '';
		return '' !== $color ? $color : $fallback;
	}


	/**
	 * Save Import CSS in the top of the File
	 *
	 * @since v.1.0.0
	 * @param OBJECT | Request Param of the REST API
	 * @return ARRAY/Exception | Array of the Custom Message
	 */
	public function save_block_content_css( $request ) {

		$params     = $request->get_params();
		$boolean_values = array( true, false, 0, 1, '0', '1', 'true', 'false' );
		if ( ! isset( $params['post_id'], $params['has_block'] ) || ! ( is_int( $params['post_id'] ) || is_string( $params['post_id'] ) ) || ! in_array( $params['has_block'], $boolean_values, true ) || ( array_key_exists( 'preview', $params ) && ! in_array( $params['preview'], $boolean_values, true ) ) ) {
			return new \WP_Error( 'wopb_invalid_css', __( 'Provide valid block controls and save options.', 'product-blocks' ), array( 'status' => 400 ) );
		}
		if ( ! $this->can_save_block_css( $request ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You cannot edit these styles.', 'product-blocks' ), array( 'status' => rest_authorization_required_code() ) );
		}
		// Same value the permission check authorized.
		$post_id = $this->get_css_post_id( $request->get_param( 'post_id' ) );
		if ( false === $post_id ) {
			return new \WP_Error( 'wopb_invalid_css', __( 'Provide valid block CSS and save options.', 'product-blocks' ), array( 'status' => 400 ) );
		}
		if ( array_key_exists( 'block_css', $params ) || ! isset( $params['blocks'] ) || ! BlockStyles::valid_blocks( $params['blocks'] ) ) {
			return new \WP_Error( 'wopb_invalid_css', __( 'Send structured block controls instead of a stylesheet.', 'product-blocks' ), array( 'status' => 400 ) );
		}
		$generated_css = BlockStyles::generate( $params['blocks'] );
		$has_block  = '' !== $generated_css;
		$is_preview = isset( $params['preview'] ) ? rest_sanitize_boolean( $params['preview'] ) : '';
		$is_widget  = 'wopb-widget' === $post_id;
		if ( $is_preview ) {
			set_transient( '_wopb_preview_blocks_' . $post_id, $params['blocks'], 3600 );
			return array(
				'success' => true,
				'preview' => true,
			);
		}
		try {
			$upload_dir_url = wp_upload_dir();
			$dir            = trailingslashit( $upload_dir_url['basedir'] ) . 'product-blocks/';
			if ( $has_block ) {
				$wopb_block_css = $generated_css;
				// Preview Check is handled above without changing published caches.

				global $wp_filesystem;
				if ( ! $wp_filesystem ) {
					require_once ABSPATH . 'wp-admin/includes/file.php';
				}
				if ( $is_widget ) {
					update_option( $post_id, $wopb_block_css );
				} else {
					$post_id = (int) $post_id;
					update_post_meta( $post_id, '_wopb_active', 'yes' );
					update_post_meta( $post_id, '_wopb_css', $wopb_block_css );
				}
				wopb_function()->set_setting( 'save_version', wp_rand( 1, 1000 ) );
				$filename = "wopb-css-{$post_id}.css";

				WP_Filesystem( false, $upload_dir_url['basedir'], true );
				if ( ! $wp_filesystem->is_dir( $dir ) ) {
					$wp_filesystem->mkdir( $dir );
				}
				if ( ! $wp_filesystem->put_contents( $dir . $filename, $wopb_block_css ) ) {
					throw new \Exception( __( 'CSS can not be saved due to permission!!!', 'product-blocks' ) );
				}
				return array(
					'success' => true,
					'message' => __( 'WowStore css file has been updated.', 'product-blocks' ),
				);

			} else {
				if ( $is_widget ) {
					update_option( $post_id, '' );
				} else {
					$post_id = (int) $post_id;
					delete_post_meta( $post_id, '_wopb_active' );
					delete_post_meta( $post_id, '_wopb_css' );
				}
				$filename = "wopb-css-{$post_id}.css";
				if ( file_exists( $dir . $filename ) ) {
					wp_delete_file( $dir . $filename );
				}
				return array(
					'success' => true,
					'message' => __( 'Data Delete Done', 'product-blocks' ),
				);
			}
		} catch ( \Exception $e ) {
			return array(
				'success' => false,
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * Get Post Content for other Posts while performing css save
	 *
	 * @since v.1.0.0
	 * @param OBJECT | Request Param of the REST API
	 * @return ARRAY/Exception | Array of the Custom Message
	 */
	public function get_other_post_content_callback( $server ) {
		$post        = $server->get_params();
		$post_id     = isset( $post['postId'] ) ? sanitize_text_field( $post['postId'] ) : '';
		$c_post_type = get_post_type( $post_id );
		if ( $this->can_get_post_content( $server ) ) {
			if ( 'wp_block' === $c_post_type ) {
				$this->handle_wpblock_current_id( $post_id );
			}
			return array(
				'success' => true,
				'data'    => get_post( $post_id )->post_content,
				'message' => __( 'Data retrive done', 'product-blocks' ),
			);
		} else {
			return array(
				'success' => false,
				'message' => __( 'Data not found!!', 'product-blocks' ),
			);
		}
	}
	/**
	 * Handle WP Block postid
	 *
	 * @since v.4.0.4
	 * @param OBJECT | Request Param of the REST API
	 * @return ARRAY/Exception | Array of the Custom Message
	 */
	public function handle_wpblock_current_id( $post_id ) {
		$this->changed_wp_block = '';
		$post                   = get_post( $post_id );
		$post_content           = $post->post_content;

		// Parse the blocks
		$blocks         = parse_blocks( $post_content );
		$updated_blocks = $this->update_block_attributes_func( $blocks, $post_id );
		if ( $this->changed_wp_block ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => serialize_blocks( $updated_blocks ),
				)
			);
		}
	}
	/**
	 * Handle WP Block postid save
	 *
	 * @since v.4.0.4
	 * @param OBJECT | Request Param of the REST API
	 * @return ARRAY/Exception | Array of the Custom Message
	 */
	public function update_block_attributes_func( $blocks, $post_id ) {
		foreach ( $blocks as &$block ) {
			if ( is_string( $block['blockName'] ?? null ) && 0 === strpos( $block['blockName'], 'product-blocks/' ) && isset( $block['attrs']['currentPostId'] ) && $post_id != $block['attrs']['currentPostId'] ) {
				$this->changed_wp_block = true;
				$block['attrs']         = array_merge( $block['attrs'], array( 'currentPostId' => $post_id ) );
			}
			// Recursively update inner blocks
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->update_block_attributes_func( $block['innerBlocks'], $post_id );
			}
		}
		return $blocks;
	}


	/**
	 * Set Global Color Codes
	 *
	 * @since v.2.3.7
	 * @return NULL
	 */
	public function productx_global_css( $src = '' ) {
		// Preset CSS
		$global     = get_option( 'productx_global', array() );
		$custom_css = ':root {
			--productx-color1: ' . $this->get_preset_color( $global, 1, '#037fff' ) . ';
			--productx-color2: ' . $this->get_preset_color( $global, 2, '#026fe0' ) . ';
			--productx-color3: ' . $this->get_preset_color( $global, 3, '#071323' ) . ';
			--productx-color4: ' . $this->get_preset_color( $global, 4, '#132133' ) . ';
			--productx-color5: ' . $this->get_preset_color( $global, 5, '#34495e' ) . ';
			--productx-color6: ' . $this->get_preset_color( $global, 6, '#787676' ) . ';
			--productx-color7: ' . $this->get_preset_color( $global, 7, '#f0f2f3' ) . ';
			--productx-color8: ' . $this->get_preset_color( $global, 8, '#f8f9fa' ) . ';
			--productx-color9: ' . $this->get_preset_color( $global, 9, '#ffffff' ) . ';
			}';

		// Addon Genetarate CSS Added
		if ( 'front' === $src ) {
			$addon_css = get_option( 'wopb_generated_css' );
			if ( $addon_css ) {
				$custom_css .= $addon_css;
			}
		}

		wp_register_style( 'productx-global-style', false, array(), WOPB_VER );
		wp_enqueue_style( 'productx-global-style' );
		wp_add_inline_style( 'productx-global-style', wp_strip_all_tags( wp_unslash( $custom_css ) ) );
	}
}
