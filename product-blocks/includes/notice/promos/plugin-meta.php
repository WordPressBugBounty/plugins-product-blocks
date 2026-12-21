<?php
/**
 * SURFACE: the plugins-list row link. Siblings: notice.php, hellobar.php.
 *
 * Smallest surface: a label plus a URL, no template and no dismissal, so one
 * entry per campaign covering the whole run is normal.
 *
 * Entries are OVERRIDES — with nothing live the row falls back to the evergreen
 * "Upgrade to Pro" link built by the plugin's plugin_action_links handler.
 * `key` exists only to satisfy Notice::promo_is_live(); nothing is stored.
 *
 * - Dates are 'Y-m-d H:i e', Asia/Dhaka, `end` at 23:59.
 * - $config, $prefix, $brand_name etc. come from Notice::get_promos().
 */

use WOPB\Includes\Xpo;

defined( 'ABSPATH' ) || exit;

return array(

	// Summer Sale 2026 — one flat window for the whole campaign.
	array(
		'key'        => $prefix . '_plugin_meta_summer_sale_2026',
		'start'      => '2026-07-06 00:00 Asia/Dhaka',
		'end'        => '2026-08-16 23:59 Asia/Dhaka',
		'text'       => __( 'Summer Sale - Up to 60% OFF', 'product-blocks' ),
		'url'        => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_plugin_meta'],
					'medium'   => 'summer-sale',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility' => wopb_function()->show_upsell(),
	),

	/*
	 * Pro price push 2026 — no discount, the offer is the standing Pro price,
	 * so `text` quotes config.php's `pro_price`. Mirrors the hello bar window.
	 */
	array(
		'key'        => $prefix . '_plugin_meta_pro_price_push_2026',
		'start'      => '2026-09-09 00:00 Asia/Dhaka',
		'end'        => '2026-10-05 23:59 Asia/Dhaka',
		'text'       => sprintf(
			/* translators: %s: pro price, e.g. $39. */
			__( 'Get Pro - %s', 'product-blocks' ),
			$config['pro_price']
		),
		'url'        => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_plugin_meta'],
					'medium'   => 'base-price',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility' => wopb_function()->show_upsell(),
	),

	// Flash Sale 2026 — takes over from the pro price push.
	array(
		'key'        => $prefix . '_plugin_meta_flash_sale_2026',
		'start'      => '2026-10-06 00:00 Asia/Dhaka',
		'end'        => '2026-10-16 23:59 Asia/Dhaka',
		'text'       => __( 'Up to 60% Off', 'product-blocks' ),
		'url'        => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_plugin_meta'],
					'medium'   => 'flash-sale',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility' => wopb_function()->show_upsell(),
	),

	// Black Friday 2026 — same window as the hello bar.
	array(
		'key'        => $prefix . '_plugin_meta_black_friday_2026',
		'start'      => '2026-11-12 00:00 Asia/Dhaka',
		'end'        => '2026-12-06 23:59 Asia/Dhaka',
		'text'       => __( 'Upgrade to Pro & Save Up to 70% This Black Friday!', 'product-blocks' ),
		'url'        => Xpo::generate_utm_link(
			array(
				'url'    => 'https://www.wpxpo.com/product/wowstore/pricing/',
				'hash'   => '', // The pricing page needs no #pricing anchor.
				'config' => array(
					'source'   => 'db-wowstore',
					'medium'   => 'bfcm-plugin-meta',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility' => wopb_function()->show_upsell(),
	),

	// Regular Sale 2026: Dec 14 - Dec 21.
	array(
		'key'        => $prefix . '_plugin_meta_regular_sale_2026_12',
		'start'      => '2026-12-14 00:00 Asia/Dhaka',
		'end'        => '2026-12-21 23:59 Asia/Dhaka',
		'text'       => __( 'Upgrade to Pro - Up to 40% Off', 'product-blocks' ),
		'url'        => 'https://www.wpxpo.com/product/wowstore/pricing/?utm_source=db-wowstore&utm_medium=plugin-meta&utm_campaign=wowstore-dashboard',
		'visibility' => wopb_function()->show_upsell(),
	),

	// Holiday Sale 2026: Dec 22 - Jan 17, same window as the hello bar.
	array(
		'key'        => $prefix . '_plugin_meta_holiday_sale_2026',
		'start'      => '2026-12-22 00:00 Asia/Dhaka',
		'end'        => '2027-01-17 23:59 Asia/Dhaka',
		'text'       => __( 'Upgrade to Pro - Up to 50% Off', 'product-blocks' ),
		'url'        => Xpo::generate_utm_link(
			array(
				'url'    => 'https://www.wpxpo.com/product/wowstore/pricing/',
				'hash'   => '', // The pricing page needs no #pricing anchor.
				'config' => array(
					'source'   => 'db-wowstore',
					'medium'   => 'holiday-plugin-meta',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility' => wopb_function()->show_upsell(),
	),

);

/*
 * ---------------------------------------------------------------------------
 * BLANK — copy into the array above and uncomment.
 *
 * `text` is the whole link label, so keep it short. With nothing live the row
 * falls back to the evergreen "Upgrade to Pro" link the plugin builds itself.
 * ---------------------------------------------------------------------------
 *
 * array(
 *     'key'        => $prefix . '_plugin_meta_autumn_sale_2026',
 *     'start'      => '2026-09-01 00:00 Asia/Dhaka',
 *     'end'        => '2026-09-10 23:59 Asia/Dhaka',
 *     'text'       => __( 'Autumn Sale - Up to 60% OFF', 'product-blocks' ),
 *     'url'        => Xpo::generate_utm_link(
 *         array(
 *             'config' => array(
 *                 'source'   => $config['utm_source_plugin_meta'],
 *                 'medium'   => 'autumn-sale',
 *                 'campaign' => $config['utm_campaign'],
 *             ),
 *         )
 *     ),
 *     'visibility' => wopb_function()->show_upsell(),
 * ),
 */
