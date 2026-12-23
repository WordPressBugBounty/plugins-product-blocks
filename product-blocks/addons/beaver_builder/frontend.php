<?php
defined( 'ABSPATH' ) || exit;

function wopb_productx_beaver_builder() {
	if ( wopb_function()->get_setting( 'wopb_beaver_builder' ) == 'true' ) {
		if ( class_exists( 'FLBuilder' ) ) {
			// The module file name is the Beaver Builder module slug, so it must be unique (PostX also ships a "beaverbuilder" module).
			require_once WOPB_PATH . '/addons/beaver_builder/wopb-beaver-builder.php';
			add_filter( 'fl_builder_get_layout_metadata', 'wopb_beaver_builder_migrate_legacy_slug' );
		}
	}
}
add_action( 'init', 'wopb_productx_beaver_builder' );

/**
 * Point WowStore modules saved under the old "beaverbuilder" slug to the "wopb-beaver-builder" module.
 *
 * Layouts saved before the module file was renamed store the type "beaverbuilder", which PostX's
 * module also uses. A node is treated as WowStore's when its template is a WowStore saved template,
 * or when it has no template and no other "beaverbuilder" module is registered.
 *
 * @param array $data Layout nodes.
 * @return array
 */
function wopb_beaver_builder_migrate_legacy_slug( $data ) {
	if ( ! is_array( $data ) ) {
		return $data;
	}
	foreach ( $data as $node ) {
		if ( ! is_object( $node ) || ! isset( $node->type, $node->settings ) || 'module' !== $node->type || ! is_object( $node->settings ) ) {
			continue;
		}
		if ( ! isset( $node->settings->type ) || 'beaverbuilder' !== $node->settings->type ) {
			continue;
		}
		$template = isset( $node->settings->template ) ? absint( $node->settings->template ) : 0;
		if ( $template ? 'wopb_templates' === get_post_type( $template ) : ! isset( FLBuilderModel::$modules['beaverbuilder'] ) ) {
			$node->settings->type = 'wopb-beaver-builder';
		}
	}
	return $data;
}
