<?php
defined( 'ABSPATH' ) || exit;

/**
 * Tell Divi about the WowStore module shortcode.
 *
 * Divi 4.10+ loads third-party modules lazily and only knows the shortcodes it listed when a
 * plugin or theme was activated, so a module turned on later in the WowStore settings would
 * print as plain text.
 *
 * @param array $slugs Known third-party module shortcodes.
 * @return array
 */
function wopb_divi_module_slugs( $slugs ) {
	$slugs   = is_array( $slugs ) ? $slugs : array();
	$slugs[] = 'wopb_productx_template';
	return array_values( array_unique( $slugs ) );
}
if ( wopb_function()->get_setting( 'wopb_divi' ) === 'true' ) {
	add_filter( 'et_builder_3rd_party_module_slugs', 'wopb_divi_module_slugs' );
}

function wopb_divi_builder() {
	if ( wopb_function()->get_setting( 'wopb_divi' ) === 'true' ) {
		// The module class is defined on `et_builder_ready`, which lazy loading fires only when the module is used.
		if ( class_exists( 'ET_Builder_Module' ) || defined( 'ET_BUILDER_DIR' ) ) {
			require_once WOPB_PATH . '/addons/divi/divi.php';
			$action  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: only decides whether Divi's classic editor is switched off for a WowStore template; nothing is saved.
			$post_id = isset( $_GET['post'] ) ? absint( wp_unslash( $_GET['post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: cast to an integer and only used to look up the post type.
			if ( $action && $post_id ) {
				if ( get_post_type( $post_id ) === 'wopb_templates' ) {
					add_filter( 'et_builder_enable_classic_editor', '__return_false' );
				}
			}
		}
	}
}
add_action( 'init', 'wopb_divi_builder' );
