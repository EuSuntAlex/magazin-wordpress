<?php
/** Favorite: merg si fara cont (in browser), iar la autentificare se unesc cu lista din cont. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Favorite', 'grup' => 'produs',
	'descriere' => 'Inimă pe fiecare produs și pagină cu lista. Merge și fără cont; după autentificare, lista rămâne în cont.',
	'activare' => fn() => mro_pagina( 'favorite', 'Favorite', '<!-- wp:shortcode -->[favorite]<!-- /wp:shortcode -->' ),
	'porneste' => function () {
		add_filter( 'mro_date_js', fn( $d ) => $d + array( 'cont' => is_user_logged_in() ? get_current_user_id() : 0 ) );
		add_action( 'mro_card', function ( $p ) {
			echo '<div class="mro-card__unelte"><button type="button" class="mro-rotund" data-mro-favorit="' . (int) $p->get_id() . '" aria-pressed="false" aria-label="' . esc_attr( 'Favorite: ' . $p->get_name() ) . '">' . mro_icon( 'inima' ) . '</button></div>'; // phpcs:ignore
		}, 5 );
		add_action( 'mro_zona_produs-cos', function ( $p ) {
			echo $p ? '<div class="mro-actiuni"><button type="button" class="mro-link" data-mro-favorit="' . (int) $p->get_id() . '" aria-pressed="false">' . mro_icon( 'inima' ) . '<span>Adaugă la favorite</span></button></div>' : ''; // phpcs:ignore
		}, 10 );
		add_action( 'mro_zona_cont', fn() => print '<a class="mro-antet-link mro-antet-fav" href="' . esc_url( mro_pagina_url( 'favorite' ) ) . '">' . mro_icon( 'inima' ) . '<span class="mro-antet-fav__text">Favorite</span> <span class="mro-fav-nr" hidden></span></a>' );
		add_shortcode( 'favorite', fn() => '<div class="mro-favorite" data-gol="Apasă pe inima unui produs ca să îl găsești aici."></div>' );
		mro_ajax( 'favorite', function () {
			$ids = array_slice( array_unique( array_filter( array_map( 'absint', explode( ',', mro_cere( 'ids' ) ) ) ) ), 0, 100 );
			$u = get_current_user_id();
			if ( $u ) {
				if ( 'uneste' === mro_cere( 'ce' ) ) { $ids = array_values( array_unique( array_merge( $ids, (array) get_user_meta( $u, '_mro_favorite', true ) ?: array() ) ) ); $ids = array_filter( array_map( 'absint', $ids ) ); }
				update_user_meta( $u, '_mro_favorite', array_values( $ids ) );
			}
			$ids = array_values( array_filter( $ids, fn( $i ) => 'publish' === get_post_status( $i ) && 'product' === get_post_type( $i ) ) );
			return array( 'ids' => $ids, 'html' => mro_cere( 'html' ) ? mro_grila( $ids ) : '' );
		} );
	},
);
