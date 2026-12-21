<?php
defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- template partial included directly into a method scope; these are local render-time variables/functions, not plugin globals.

global $product;
$post_id        = $product->get_id();
$title          = wopb_function()->escape_shortcodes( $product->get_name() ); // Brackets in a product name must not run as a shortcode.
$titlelink      = get_permalink( $post_id );
$post_thumb_id  = get_post_thumbnail_id( $post_id );
$_sales         = $product ? $product->get_sale_price() : 0;
$_regular       = $product ? $product->get_regular_price() : 0;
$_discount      = ( $_sales && (float) $_regular > 0 ) ? round( ( $_regular - $_sales ) / $_regular * 100 ) . '%' : '';
$rating_count   = $product ? $product->get_rating_count() : 0;
$rating_average = $product ? $product->get_average_rating() : 0;
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
