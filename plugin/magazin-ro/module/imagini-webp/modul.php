<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Imagini WebP', 'grup' => 'tehnic', 'descriere' => 'Pozele JPG și PNG încărcate se transformă în WebP la toate mărimile. Originalul rămâne pe server.',
	'setari' => array( 'calitate' => array( 'eticheta' => 'Calitate (60–95)', 'tip' => 'numar', 'implicit' => 82 ) ),
	'porneste' => function () {
		if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) { return; }
		add_filter( 'image_editor_output_format', fn( $f ) => array( 'image/jpeg' => 'image/webp', 'image/png' => 'image/webp' ) + $f );
		add_filter( 'wp_editor_set_quality', fn( $q, $m ) => 'image/webp' === $m ? min( 95, max( 60, (int) mro_set( 'imagini-webp', 'calitate' ) ) ) : $q, 10, 2 );
	},
);
