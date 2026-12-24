<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Pagini mai ușoare', 'grup' => 'tehnic', 'descriere' => 'Scoate din pagini scripturile de emoji, versiunea WordPress și linkurile care nu se folosesc.',
	'porneste' => function () {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 ); remove_action( 'wp_print_styles', 'print_emoji_styles' ); remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' ); add_filter( 'emoji_svg_url', '__return_false' );
		foreach ( array( 'wp_generator', 'rsd_link', 'wlwmanifest_link', 'wp_shortlink_wp_head', 'wp_oembed_add_discovery_links' ) as $f ) { remove_action( 'wp_head', $f ); } remove_action( 'wp_head', 'wc_generator_tag' ); add_filter( 'the_generator', '__return_empty_string' );
		add_filter( 'heartbeat_settings', fn( $s ) => array( 'interval' => 60 ) + $s ); add_filter( 'wp_revisions_to_keep', fn( $n ) => $n < 0 ? 15 : $n );
	},
);
