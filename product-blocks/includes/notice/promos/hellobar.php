<?php
/**
 * SURFACE: the hello bar in the React admin. Siblings: notice.php, plugin-meta.php.
 *
 * No `type` here — the design is fixed and lives in
 * src/pages/Hellobar/index.js. This file is only data; PHP picks the live
 * entry and localizes it (Notice::get_hellobar_config()).
 *
 * - Dates are 'Y-m-d H:i e', Asia/Dhaka, `end` at 23:59.
 * - Entries are the same copy in consecutive windows, so the bar returns for
 *   anyone who dismissed it earlier. That only works if each `key` differs.
 * - `key` is also the dismissal transient (15 days) and the countdown's
 *   localStorage suffix. Renaming one un-dismisses the bar for those users.
 * - $config, $prefix, $brand_name etc. come from Notice::get_promos().
 */

use WOPB\Includes\Xpo;

defined( 'ABSPATH' ) || exit;

return array(

	/*
	 * Summer Sale 2026 — one campaign, two windows so the bar returns for
	 * anyone who dismissed it during the first half.
	 */
	array(
		'key'                => $prefix . '_helloBar_summer_sale_2026_123',
		'start'              => '2026-07-06 00:00 Asia/Dhaka',
		'end'                => '2026-08-01 23:59 Asia/Dhaka',
		'text'               => __( 'Summer Sale: Enjoy Up to 60% Off on', 'product-blocks' ),
		'highlight'          => $brand_name . ' ' . __( 'Pro', 'product-blocks' ),
		'countdown_duration' => 0, // Seconds; 0 hides the countdown.
		'url'                => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_hellobar'],
					'medium'   => 'summer-sale',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility'         => wopb_function()->show_upsell(),
	),

	array(
		'key'                => $prefix . '_helloBar_summer_sale_2026_1234',
		'start'              => '2026-08-02 00:00 Asia/Dhaka',
		'end'                => '2026-08-16 23:59 Asia/Dhaka',
		'text'               => __( 'Summer Sale: Enjoy Up to 60% Off on', 'product-blocks' ),
		'highlight'          => $brand_name . ' ' . __( 'Pro', 'product-blocks' ),
		'countdown_duration' => 0, // Seconds; 0 hides the countdown.
		'url'                => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_hellobar'],
					'medium'   => 'summer-sale',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility'         => wopb_function()->show_upsell(),
	),

	/*
	 * Pro price push 2026 — one flat window, no campaign artwork: the offer is
	 * the standing Pro price, so `text` quotes config.php's `pro_price`.
	 * `{{…}}` renders bold; the bar's own "Grab Now" is the CTA.
	 */
	array(
		'key'                => $prefix . '_helloBar_pro_price_push_2026_1',
		'start'              => '2026-09-09 00:00 Asia/Dhaka',
		'end'                => '2026-10-05 23:59 Asia/Dhaka',
		'text'               => sprintf(
			/* translators: 1: plugin brand name, 2: pro price, e.g. $39. {{…}} renders bold. */
			__( '{{%1$s Pro:}} Unlock All Premium Features for {{Only %2$s!}}', 'product-blocks' ),
			$brand_name,
			$config['pro_price']
		),
		'highlight'          => '', // Emphasis is inline via {{…}}.
		'countdown_duration' => 0, // Seconds; 0 hides the countdown.
		'url'                => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_hellobar'],
					'medium'   => 'base-price',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility'         => wopb_function()->show_upsell(),
	),

	// Flash Sale 2026 — takes over from the pro price push.
	array(
		'key'                => $prefix . '_helloBar_flash_sale_2026_1',
		'start'              => '2026-10-06 00:00 Asia/Dhaka',
		'end'                => '2026-10-16 23:59 Asia/Dhaka',
		'text'               => __( 'Flash Sale: Enjoy up to 60% OFF on', 'product-blocks' ),
		'highlight'          => $brand_name . ' ' . __( 'Pro', 'product-blocks' ),
		'button_text'        => __( 'Upgrade Now', 'product-blocks' ),
		'countdown_duration' => 0, // Seconds; 0 hides the countdown.
		'url'                => Xpo::generate_utm_link(
			array(
				'config' => array(
					'source'   => $config['utm_source_hellobar'],
					'medium'   => 'flash-sale',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility'         => wopb_function()->show_upsell(),
	),

	// Black Friday 2026.
	array(
		'key'                => $prefix . '_helloBar_black_friday_2026_1',
		'start'              => '2026-11-12 00:00 Asia/Dhaka',
		'end'                => '2026-12-06 23:59 Asia/Dhaka',
		'text'               => __( 'Black Friday Offer: Enjoy up to 70% Off on', 'product-blocks' ),
		'highlight'          => $brand_name . ' ' . __( 'Pro', 'product-blocks' ),
		'button_text'        => __( 'Upgrade Now', 'product-blocks' ),
		'countdown_duration' => 0, // Seconds; 0 hides the countdown.
		'url'                => Xpo::generate_utm_link(
			array(
				'url'    => 'https://www.wpxpo.com/product/wowstore/pricing/',
				'hash'   => '', // The pricing page needs no #pricing anchor.
				'config' => array(
					'source'   => 'db-wowstore',
					'medium'   => 'bfcm-plugin-topbar',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility'         => wopb_function()->show_upsell(),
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

	// Holiday Sale 2026: Dec 22 - Jan 17.
	array(
		'key'                => $prefix . '_helloBar_holiday_sale_2026_1',
		'start'              => '2026-12-22 00:00 Asia/Dhaka',
		'end'                => '2027-01-17 23:59 Asia/Dhaka',
		'text'               => sprintf(
			/* translators: %s: plugin brand name. {{…}} renders bold. */
			__( '{{%s}} – Unlock All Premium Features & Save Up to 50%% Off –', 'product-blocks' ),
			$brand_name
		),
		'highlight'          => '', // Emphasis is inline via {{…}}.
		'button_text'        => __( 'Upgrade Now', 'product-blocks' ),
		'countdown_duration' => 0, // Seconds; 0 hides the countdown.
		'url'                => Xpo::generate_utm_link(
			array(
				'url'    => 'https://www.wpxpo.com/product/wowstore/pricing/',
				'hash'   => '', // The pricing page needs no #pricing anchor.
				'config' => array(
					'source'   => 'db-wowstore',
					'medium'   => 'holiday-hellobar',
					'campaign' => $config['utm_campaign'],
				),
			)
		),
		'visibility'         => wopb_function()->show_upsell(),
	),

);

/*
 * ---------------------------------------------------------------------------
 * BLANK — copy into the array above and uncomment.
 *
 * Add a SECOND entry with the same copy and a different `key` if the bar
 * should come back for people who dismissed the first window.
 * `countdown_duration` in seconds; 0 hides the timer.
 * `button_text` is optional; the bar falls back to "Grab Now".
 * ---------------------------------------------------------------------------
 *
 * array(
 *     'key'                => $prefix . '_helloBar_autumn_sale_2026_1',
 *     'start'              => '2026-09-01 00:00 Asia/Dhaka',
 *     'end'                => '2026-09-10 23:59 Asia/Dhaka',
 *     'text'               => __( 'Autumn Sale: Enjoy Up to 60% Off on', 'product-blocks' ),
 *     'highlight'          => $brand_name . ' ' . __( 'Pro', 'product-blocks' ),
 *     'countdown_duration' => 0,
 *     'url'                => Xpo::generate_utm_link(
 *         array(
 *             'config' => array(
 *                 'source'   => $config['utm_source_hellobar'],
 *                 'medium'   => 'autumn-sale',
 *                 'campaign' => $config['utm_campaign'],
 *             ),
 *         )
 *     ),
 *     'visibility'         => wopb_function()->show_upsell(),
 * ),
 */
