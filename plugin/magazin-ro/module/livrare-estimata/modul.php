<?php
defined( 'ABSPATH' ) || exit;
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
			$acum = current_datetime(); $lucr = (int) $acum->format( 'N' ) < 6 && ! in_array( $acum->format( 'Y-m-d' ), mro_sarbatori( (int) $acum->format( 'Y' ) ), true );
			$ora  = (int) mro_set( 'livrare-estimata', 'ora' ); $azi = $lucr && (int) $acum->format( 'G' ) < $ora;
			$plec = $azi ? $acum : mro_adauga_zile_lucratoare( $acum, 1 );
			$plec = mro_adauga_zile_lucratoare( $plec, $preg );
			$a = mro_adauga_zile_lucratoare( $plec, max( 1, (int) mro_set( 'livrare-estimata', 'min' ) ) ); $b = mro_adauga_zile_lucratoare( $plec, max( 1, (int) mro_set( 'livrare-estimata', 'max' ) ) );
			$f = fn( $d ) => wp_date( 'l, j F', $d->getTimestamp() );
			$i = $a->format( 'Ymd' ) === $b->format( 'Ymd' ) ? $f( $a ) : $f( $a ) . ' – ' . $f( $b );
			return ( $azi ? "Comandă până la $ora:00 și ajunge " : 'Ajunge ' ) . '<strong>' . esc_html( $i ) . '</strong>';
		};
		add_action( 'mro_zona_produs-pret', function ( $p ) use ( $text ) {
			if ( $p && $p->is_in_stock() && ! $p->is_virtual() && ! $p->is_type( 'external' ) ) {
				$m = $p->get_meta( '_mro_pregatire' );
				echo '<p class="mro-livrare">' . mro_icon( 'camion' ) . '<span>' . $text( '' === $m ? (int) mro_set( 'livrare-estimata', 'pregatire' ) : (int) $m ) . '</span></p>'; // phpcs:ignore
			}
		}, 30 );
		add_action( 'woocommerce_review_order_after_shipping', function () use ( $text ) {
			$z = (int) mro_set( 'livrare-estimata', 'pregatire' );
			foreach ( WC()->cart->get_cart() as $x ) {
				$z = max( $z, (int) $x['data']->get_meta( '_mro_pregatire' ) );
			}
			echo '<tr class="mro-livrare-rand"><td colspan="2">' . $text( $z ) . '</td></tr>'; // phpcs:ignore
		} );
		add_action( 'woocommerce_product_options_shipping', fn() => woocommerce_wp_text_input( array( 'id' => '_mro_pregatire', 'label' => 'Zile de pregătire', 'type' => 'number', 'desc_tip' => true, 'description' => 'Zile lucrătoare până pleacă din depozit. Gol = setarea generală.' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_pregatire'] ) ? $p->update_meta_data( '_mro_pregatire', '' === $_POST['_mro_pregatire'] ? '' : absint( $_POST['_mro_pregatire'] ) ) : null ); // phpcs:ignore
	},
);
