<?php
/**
 * Plugin Name:       Mlýn Social Feed Curator
 * Description:       Adds optional manual selection and ordering to Social Feed Gallery feeds.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  insta-gallery
 * Author:            Velký mlýn
 * License:           GPL-2.0-or-later
 * Text Domain:       mlyn-social-feed-curator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MSFC_VERSION', '1.0.1' );
define( 'MSFC_FILE', __FILE__ );
define( 'MSFC_DIR', plugin_dir_path( __FILE__ ) );

require_once MSFC_DIR . 'src/class-plugin.php';

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=mlyn-social-feed-curator' ) ),
				esc_html__( 'Settings', 'mlyn-social-feed-curator' )
			)
		);
		return $links;
	}
);

register_activation_hook(
	__FILE__,
	static function () {
		if ( false === get_option( 'msfc_settings', false ) ) {
			add_option(
				'msfc_settings',
				array(
					'mode'         => 'latest',
					'account_id'   => '',
					'limit'        => 5,
					'selected_ids' => array(),
				),
				'',
				false
			);
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		MSFC\Plugin::instance();
	},
	20
);
