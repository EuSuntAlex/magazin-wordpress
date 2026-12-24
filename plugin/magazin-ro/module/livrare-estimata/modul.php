<?php
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_livrare_interval' ) ) {
	/** Cand ajunge o comanda facuta acum: [text, pleaca azi]. $preg = zile lucratoare de pregatire. */
	function mro_livrare_interval( int $preg ): array {
		$acum = current_datetime(); $lucr = (int) $acum->format( 'N' ) < 6 && ! in_array( $acum->format( 'Y-m-d' ), mro_sarbatori( (int) $acum->format( 'Y' ) ), true );
		$azi  = $lucr && (int) $acum->format( 'G' ) < (int) mro_set( 'livrare-estimata', 'ora' );
		$plec = mro_adauga_zile_lucratoare( $azi ? $acum : mro_adauga_zile_lucratoare( $acum, 1 ), $preg );
		$a = mro_adauga_zile_lucratoare( $plec, max( 1, (int) mro_set( 'livrare-estimata', 'min' ) ) ); $b = mro_adauga_zile_lucratoare( $plec, max( 1, (int) mro_set( 'livrare-estimata', 'max' ) ) );
		$f = fn( $d ) => wp_date( 'l, j F', $d->getTimestamp() );
		return array( $a->format( 'Ymd' ) === $b->format( 'Ymd' ) ? $f( $a ) : $f( $a ) . ' – ' . $f( $b ), $azi );
	}
	/** Pregatirea cea mai lunga dintre produsele unui cos. */
	function mro_livrare_pregatire( array $cos ): int { $z = (int) mro_set( 'livrare-estimata', 'pregatire' ); foreach ( $cos as $x ) { $z = max( $z, (int) $x['data']->get_meta( '_mro_pregatire' ) ); } return $z; }
}
return array(
	'titlu' => 'Livrare estimată', 'grup' => 'comanda',
	'descriere' => 'Arată ziua în care ajunge comanda. Sare peste weekend și sărbătorile legale din România, inclusiv Paștele. Nu apare la produsele și variantele epuizate.',
	'setari' => array(
		'ora'  => array( 'eticheta' => 'Comenzile până la ora', 'tip' => 'numar', 'implicit' => 14 ),
		'pregatire' => array( 'eticheta' => 'Zile lucrătoare de pregătire', 'tip' => 'numar', 'implicit' => 0, 'ajutor' => 'Se poate schimba și pe produs, în fila Livrare.' ),
		'min' => array( 'eticheta' => 'Curier: minim zile', 'tip' => 'numar', 'implicit' => 1 ), 'max' => array( 'eticheta' => 'Curier: maxim zile', 'tip' => 'numar', 'implicit' => 2 ),
	),
	'porneste' => function () {
		$text = function ( int $preg ): string {
			list( $i, $azi ) = mro_livrare_interval( $preg );
			return ( $azi ? 'Comandă până la ' . (int) mro_set( 'livrare-estimata', 'ora' ) . ':00 și ajunge ' : 'Ajunge ' ) . '<strong>' . esc_html( $i ) . '</strong>';
		};
		add_action( 'mro_zona_produs-pret', function ( $p ) use ( $text ) {
			if ( $p && $p->is_in_stock() && ! $p->is_virtual() && ! $p->is_type( 'external' ) ) {
				$m = $p->get_meta( '_mro_pregatire' );
				echo '<p class="mro-livrare">' . mro_icon( 'camion' ) . '<span>' . $text( '' === $m ? (int) mro_set( 'livrare-estimata', 'pregatire' ) : (int) $m ) . '</span></p>'; // phpcs:ignore
			}
		}, 30 );
		add_action( 'woocommerce_review_order_after_shipping', function () use ( $text ) {
			echo '<tr class="mro-livrare-rand"><td colspan="2">' . $text( mro_livrare_pregatire( WC()->cart->get_cart() ) ) . '</td></tr>'; // phpcs:ignore
		} );
		// Termenul promis ramane scris in comanda.
		add_action( 'woocommerce_checkout_create_order', function ( $o ) { if ( WC()->cart && WC()->cart->needs_shipping() ) { $o->update_meta_data( '_mro_livrare_estimata', mro_livrare_interval( mro_livrare_pregatire( WC()->cart->get_cart() ) )[0] ); } } );
		add_action( 'woocommerce_product_options_shipping', fn() => woocommerce_wp_text_input( array( 'id' => '_mro_pregatire', 'label' => 'Zile de pregătire', 'type' => 'number', 'desc_tip' => true, 'description' => 'Zile lucrătoare până pleacă din depozit. Gol = setarea generală.' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_pregatire'] ) ? $p->update_meta_data( '_mro_pregatire', '' === $_POST['_mro_pregatire'] ? '' : absint( $_POST['_mro_pregatire'] ) ) : null ); // phpcs:ignore
	},
);
