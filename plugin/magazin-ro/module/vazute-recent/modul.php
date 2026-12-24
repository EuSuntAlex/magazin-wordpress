<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Văzute recent', 'grup' => 'produs', 'descriere' => 'Ultimele produse văzute, pe pagina de produs și oriunde pui [vazute_recent]. Lista stă doar în browserul clientului.',
	'setari' => array( 'cate' => array( 'eticheta' => 'Câte produse', 'tip' => 'numar', 'implicit' => 4 ) ),
	'porneste' => function () {
		$b = fn( $id = 0 ) => '<section class="mro-vazute" data-acum="' . (int) $id . '" data-cate="' . (int) mro_set( 'vazute-recent', 'cate' ) . '" hidden><h2>Văzute recent</h2><div></div></section>';
		add_action( 'mro_zona_produs-jos', fn( $p ) => print $b( $p ? $p->get_id() : 0 ), 90 );
		add_shortcode( 'vazute_recent', fn() => $b() );
		mro_ajax( 'grila', fn() => array( 'html' => mro_grila( array_slice( array_filter( array_map( 'absint', explode( ',', mro_cere( 'ids' ) ) ), fn( $i ) => 'publish' === get_post_status( $i ) && 'product' === get_post_type( $i ) ), 0, 12 ) ) ), false );
	},
);
