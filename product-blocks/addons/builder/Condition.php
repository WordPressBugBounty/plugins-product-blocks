<?php
namespace WOPB;

defined( 'ABSPATH' ) || exit;

class Condition {
	private $header_id      = '';
	private $footer_id      = '';
	private $theme_name     = '';
	private $is_block_theme = '';
	public function __construct() {
		add_action( 'wp', array( $this, 'checkfor_header_footer' ), 999 );
		add_filter( 'template_include', array( $this, 'include_builder_files' ), 999 );
		add_filter( 'pre_handle_404', array( $this, 'keep_builder_pagination' ), 10, 2 );
	}

	/**
	 * Keep paged builder URLs (e.g. /shop/page/4/) from 404ing when the main
	 * query has fewer pages than a WowStore grid on the builder template.
	 *
	 * @param bool     $preempt  Whether to short-circuit 404 handling.
	 * @param WP_Query $wp_query The main query.
	 * @return bool
	 */
	public function keep_builder_pagination( $preempt, $wp_query ) {
		if ( $preempt || is_admin() || ! $wp_query instanceof \WP_Query ) {
			return $preempt;
		}
		$paged = max( (int) $wp_query->get( 'paged' ), (int) $wp_query->get( 'page' ) );
		if ( $paged < 2 ) {
			return $preempt;
		}
		$builder_id = wopb_function()->is_builder();
		if ( ! $builder_id ) {
			return $preempt;
		}
		$builder = get_post( $builder_id );
		if ( ! $builder || false === strpos( $builder->post_content, '<!-- wp:product-blocks/' ) ) {
			return $preempt;
		}
		// Only keep pages a grid can really reach; /shop/page/99/ past the last product stays a 404.
		$per_page = $this->smallest_grid_page_size( parse_blocks( $builder->post_content ), max( 1, (int) $wp_query->get( 'posts_per_page' ) ) );
		if ( $per_page ) {
			$count_args = array_merge(
				$wp_query->query_vars,
				array(
					'paged'          => 1,
					'page'           => '',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => false,
				)
			);
			// A plain search (?s= without post_type) also counts posts and pages; the template's grids list products only.
			if ( $wp_query->is_search() ) {
				$count_args['post_type'] = 'product';
			}
			$count      = new \WP_Query( $count_args );
			if ( $paged > (int) ceil( (int) $count->found_posts / $per_page ) ) {
				// Past the last product: a 404 even when the main query (e.g. a plain search) still has posts there.
				$wp_query->set_404();
				status_header( 404 );
				nocache_headers();
				return true;
			}
		}
		status_header( 200 );
		return true;
	}

	/**
	 * Smallest products-per-page of the WowStore product grids and lists in a block tree.
	 *
	 * A grid without its own queryNumber renders its default of 6, or fewer when the main query
	 * shows fewer per page, so its reachable pages are never cut short.
	 *
	 * @param array $blocks       Parsed blocks.
	 * @param int   $query_number Products per page of the main query.
	 * @return int 0 when the tree has no product grid or list.
	 */
	private function smallest_grid_page_size( $blocks, $query_number ) {
		$smallest = 0;
		foreach ( $blocks as $block ) {
			if ( ! empty( $block['blockName'] ) && preg_match( '#^product-blocks/product-(grid-\d|list-\d)$#', $block['blockName'] ) ) {
				$size     = isset( $block['attrs']['queryNumber'] ) ? max( 1, (int) $block['attrs']['queryNumber'] ) : min( 6, $query_number );
				$smallest = $smallest ? min( $smallest, $size ) : $size;
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$inner = $this->smallest_grid_page_size( $block['innerBlocks'], $query_number );
				if ( $inner ) {
					$smallest = $smallest ? min( $smallest, $inner ) : $inner;
				}
			}
		}
		return $smallest;
	}

	public function checkfor_header_footer() {
		$this->theme_name     = get_template();
		$this->is_block_theme = wp_is_block_theme();
		$conditions           = $this->published_conditions();
		$header_id            = wopb_function()->conditions( 'header', $conditions );
		$footer_id            = wopb_function()->conditions( 'footer', $conditions );
		global $WOPB_HEADER_ID;
		global $WOPB_FOOTER_ID;

		if ( $header_id ) {
			$WOPB_HEADER_ID  = $header_id;
			$this->header_id = $header_id;
			do_action(
				'wopb_enqueue_wowstore_block_css',
				array(
					'post_id' => $header_id,
					'css'     => '',
				)
			);
			if ( $this->is_block_theme ) {
				add_action( 'wp_head', array( $this, 'wopb_header_builder_template' ) );
			} else {
				switch ( $this->theme_name ) {
					case 'astra':
						remove_all_actions( 'astra_header' );
						add_action( 'astra_header', array( $this, 'wopb_header_builder_template' ) );
						break;
					default:
						add_action( 'get_header', array( $this, 'wopb_header_builder_template' ) );
				}
			}
		}
		if ( $footer_id ) {
			$WOPB_FOOTER_ID  = $footer_id;
			$this->footer_id = $footer_id;
			do_action(
				'wopb_enqueue_wowstore_block_css',
				array(
					'post_id' => $footer_id,
					'css'     => '',
				)
			);
			if ( $this->is_block_theme ) {
				add_action( 'wp_footer', array( $this, 'wopb_footer_builder_template' ) );
			} else {
				switch ( $this->theme_name ) {
					case 'astra':
						remove_all_actions( 'astra_footer' );
						add_action( 'astra_footer', array( $this, 'wopb_footer_builder_template' ) );
						break;
					case 'generatepress':
						remove_action( 'generate_footer', 'generate_construct_footer_widgets' );
						remove_action( 'generate_footer', 'generate_construct_footer' );
						add_action( 'generate_footer', array( $this, 'wopb_footer_builder_template' ) );
						break;
					default:
						add_action( 'get_footer', array( $this, 'wopb_footer_builder_template' ) );
				}
			}
		}
	}

	public function wopb_header_builder_template() {
		if ( $this->header_id ) {
			if ( $this->is_block_theme ) {
				remove_action( 'wp_head', array( $this, 'wopb_header_builder_template' ) );
			} else {
				if ( $this->theme_name != 'astra' ) {  // Astra theme issue
					require_once WOPB_PATH . 'addons/builder/templates/header.php';
				}
				$templates   = array();
				$templates[] = 'header.php';
				remove_all_actions( 'wp_head' );
				if ( $this->theme_name != 'bricks' ) {  // Conflict with Bricks Builder Backend
					$wopb_buffer_level_1 = ob_get_level();
					ob_start();
					try {
						locate_template( $templates, true );
						ob_get_clean();
					} finally {
						while ( ob_get_level() > $wopb_buffer_level_1 ) {
							if ( ! ob_end_clean() ) {
								break;
							}
						}
					}
				} else {
					locate_template( $templates, true );
					wp_enqueue_style( 'wp-block-library' );  // Gutenberg CSS issue Bricks Builder frontend
				}
			}
			?> 
				<header id="wopb-header-template">
					<?php
						echo wp_kses( wopb_function()->content( $this->header_id ), $this->allowed_template_html() );
					?>
				</header> 
			<?php
		}
	}
	public function wopb_footer_builder_template() {
		if ( $this->footer_id ) {
			if ( ! $this->is_block_theme ) {
				if ( $this->theme_name == 'astra' ) {  // Astra theme issue
					wp_footer();
				} else {
					require_once WOPB_PATH . 'addons/builder/templates/footer.php';
				}
				$templates   = array();
				$templates[] = 'footer.php';
				remove_all_actions( 'wp_footer' );
				if ( $this->theme_name != 'bricks' ) { // Conflict with Bricks Builder Backend
					$wopb_buffer_level_2 = ob_get_level();
					ob_start();
					try {
						locate_template( $templates, true );
						ob_get_clean();
					} finally {
						while ( ob_get_level() > $wopb_buffer_level_2 ) {
							if ( ! ob_end_clean() ) {
								break;
							}
						}
					}
				} else {
					locate_template( $templates, true );
				}
			}
			?>
							<footer id="wopb-footer-template" class="<?php echo 'wopb-builderid-' . esc_attr( $this->footer_id ); ?>" role="contentinfo">
					<?php
						echo wp_kses( wopb_function()->content( $this->footer_id ), $this->allowed_template_html() );
					?>
				</footer> 
			<?php
		}
	}

	/**
	 * Allowed HTML for rendered template content: the shared form list plus the SVG and microdata attributes the blocks print.
	 *
	 * @return array
	 */
	private function allowed_template_html() {
		return wopb_function()->allowed_form_html(
			array(
				'svg'    => array(
					'aria-hidden' => true,
					'focusable'   => true,
					'role'        => true,
				),
				'g'      => array( 'data-*' => true ),
				'path'   => array(
					'data-*'    => true,
					'fill-rule' => true,
				),
				'strong' => array( 'itemprop' => true ),
			)
		);
	}

	public function include_builder_files( $template ) {
		$includes = wopb_function()->conditions( 'includes', $this->published_conditions() );
		return $includes ? $includes : $template;
	}

	/**
	 * Builder conditions limited to published templates, built once per request.
	 *
	 * wopb_function()->conditions() only picks a template whose status is "publish", and reads the
	 * status of every template in the conditions option one post at a time (a query each, repeated for
	 * deleted ones). Here every template post is loaded with a single query and the templates that can
	 * never be picked (deleted, draft, trashed...) are left out, so the chosen template is the same.
	 *
	 * @return array
	 */
	private function published_conditions() {
		static $published = null;
		if ( null !== $published ) {
			return $published;
		}
		$conditions = get_option( 'wopb_builder_conditions', array() );
		if ( ! is_array( $conditions ) || empty( $conditions ) ) {
			$published = $conditions;
			return $published;
		}
		$ids = array();
		foreach ( $conditions as $templates ) {
			if ( is_array( $templates ) ) {
				foreach ( array_keys( $templates ) as $id ) {
					if ( absint( $id ) ) {
						$ids[ absint( $id ) ] = absint( $id );
					}
				}
			}
		}
		if ( $ids ) {
			_prime_post_caches( array_values( $ids ), false, false );
		}
		foreach ( $conditions as $type => $templates ) {
			if ( ! is_array( $templates ) ) {
				continue;
			}
			foreach ( array_keys( $templates ) as $id ) {
				// Primed above, so this reads from the cache (it still works when cache additions are suspended).
				if ( ! absint( $id ) || 'publish' !== get_post_status( absint( $id ) ) ) {
					unset( $conditions[ $type ][ $id ] );
				}
			}
		}
		$published = $conditions;
		return $published;
	}
}
