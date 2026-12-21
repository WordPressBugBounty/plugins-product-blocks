<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- template partial included directly into a method scope; these are local render-time variables/functions, not plugin globals.
global $wpdb;
global $wp_query;
$query_vars     = $wp_query->query_vars;
$queried_object = get_queried_object();
// This file runs inside the product loop, where get_the_ID() is the last product: on a singular page use the queried page instead.
$host_post_id   = is_singular() && ! wopb_function()->is_builder() ? get_queried_object_id() : wopb_function()->get_ID();
$page_post_id   = ! empty( $attr['currentPostId'] )
	? absint( $attr['currentPostId'] )
	: absint( wopb_function()->get_page_post_id( $host_post_id, $attr['blockId'] ) );
$page_post_id   = $page_post_id ? $page_post_id : ( ! empty( $attr['page_post_id'] ) ? absint( $attr['page_post_id'] ) : '' );
/**
 * Filters the attributes the next page of a block is built from, besides its own settings.
 *
 * Add-ons return the state they keep outside the block, such as a visitor's current filter choices.
 * When it returns something, the block's taxonomy attributes aren't added.
 *
 * @since 4.6.0
 * @param array $filter_attributes Attributes to pass on; empty by default.
 * @param array $attr              Block attributes.
 */
$filter_attributes = (array) apply_filters( 'wopb_pagination_filter_attributes', array(), $attr );
$has_extra_filters = ! empty( $filter_attributes );
// Filters supplied by an add-on replace the block's own query filters.
if ( ! $has_extra_filters && isset( $attr['queryTax'] ) ) {
	$filter_attributes['queryTax'] = $attr['queryTax'];
	if ( isset( $attr['queryCatAction'] ) ) {
		$filter_attributes['queryCatAction'] = $attr['queryCatAction'];
	} elseif ( isset( $attr['queryTagAction'] ) ) {
		$filter_attributes['queryTagAction'] = $attr['queryTagAction'];
	}
}
if ( is_product_taxonomy() && ! $has_extra_filters ) {
	$filter_attributes['productTaxonomy'] = array(
		'taxonomy' => $queried_object->taxonomy,
		'term_ids' => array( $queried_object->term_id ),
	);
}
if ( isset( $query_vars['post__not_in'] ) ) {
	$filter_attributes['post__not_in'] = $query_vars['post__not_in']; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- passes the main query's own exclusions on to the pagination request; not a query here.
}

$data_filter_attributes = ' data-filter-attributes="' . esc_attr( wp_json_encode( $filter_attributes ) ) . '"';
$wrapper_main_content  .= '<div data-archive-builder="'
							. esc_attr( ( is_archive() || is_search() || is_product_taxonomy() || is_product_tag() ) && ! is_shop() ) . '"
							 data-search-block="' . esc_attr( is_search() ) . '"
							 class="wopb-pagination-wrap' . ( $attr['paginationAjax'] ? ' wopb-pagination-ajax-action' : '' ) . '"
							 data-paged="1"
							 data-blockid="' . esc_attr( $attr['blockId'] ) . '"
							 data-postid="' . esc_attr( $page_post_id ) . '"
							 data-pages="' . esc_attr( $pageNum ) . '"
							 data-blockname="product-blocks_' . esc_attr( $block_name ) . '"
							 ' . wopb_function()->get_builder_attr() . $data_filter_attributes . '>';
$wrapper_main_content  .= wopb_function()->pagination( $pageNum, $attr['paginationNav'], $attr['paginationText'], $attr );
$wrapper_main_content  .= '</div>';
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
