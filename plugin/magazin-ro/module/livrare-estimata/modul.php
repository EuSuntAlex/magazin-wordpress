<?php
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_livrare_interval' ) ) {
	/** Cand pleaca din magazin o comanda facuta acum: [ziua, pleaca azi]. $preg = zile lucratoare de pregatire. Zilele de vacanta nu se pun la socoteala. */
	function mro_livrare_plecare( int $preg, ?DateTimeImmutable $acum = null ): array {
		$acum = $acum ?? current_datetime(); $azi = mro_lucram( $acum ) && (int) $acum->format( 'G' ) < (int) mro_set( 'livrare-estimata', 'ora' );
		return array( mro_adauga_zile_lucratoare( $azi ? $acum : mro_adauga_zile_lucratoare( $acum, 1, true ), $preg, true ), $azi );
	}
	/** Zilele curierului, de la plecare: [minim, maxim]. Daca numele livrarii le spune („Curier, în 3–5 zile”), sunt ale ei. */
	function mro_livrare_zile( string $nume = '' ): array {
		if ( preg_match( '/(\d+)(?:\s*[–-]\s*(\d+))?\s*(?:de\s+)?zi(?:le)?\b/u', $nume, $m ) ) { return array( max( 1, (int) $m[1] ), max( 1, (int) $m[1], (int) ( $m[2] ?? 0 ) ) ); }
		$a = max( 1, (int) mro_set( 'livrare-estimata', 'min' ) ); return array( $a, max( $a, (int) mro_set( 'livrare-estimata', 'max' ) ) );
	}
	/** Livrarea aleasa in cos: [numele ei, e ridicare personala]. */
	function mro_livrare_numele(): array { $a = mro_livrare_aleasa(); foreach ( WC()->shipping()->get_packages() as $p ) { if ( isset( $p['rates'][ $a ] ) ) { return array( $p['rates'][ $a ]->get_label(), str_starts_with( $a, 'local_pickup' ) ); } } return array( '', str_starts_with( $a, 'local_pickup' ) ); }
	/** Cand ajunge, cu livrarea numita $nume: [text, pleaca azi]. Cu $ridicare, cand e gata de luat din magazin. */
	function mro_livrare_interval( int $preg, ?DateTimeImmutable $acum = null, bool $ridicare = false, string $nume = '' ): array {
		list( $plec, $azi ) = mro_livrare_plecare( $preg, $acum ); $f = fn( $d ) => wp_date( 'l, j F', $d->getTimestamp() ); if ( $ridicare ) { return array( $f( $plec ), $azi ); }
		list( $a, $b ) = array_map( fn( $n ) => $f( mro_adauga_zile_lucratoare( $plec, $n ) ), mro_livrare_zile( $nume ) );
		return array( $a === $b ? $a : "$a – $b", $azi );
	}
	/** Pregatirea cea mai lunga dintre produsele unui cos. */
	function mro_livrare_pregatire( array $cos ): int { $z = (int) mro_set( 'livrare-estimata', 'pregatire' ); foreach ( $cos as $x ) { $z = max( $z, (int) $x['data']->get_meta( '_mro_pregatire' ) ); } return $z; }
}
return array(
	'titlu' => 'Livrare estimată', 'grup' => 'comanda',
	'descriere' => 'Arată ziua în care ajunge comanda sau, la ridicarea personală, ziua în care e gata. Dacă numele livrării spune câte zile durează („Curier, în 3–5 zile”), se socotește după el. Sare peste weekend, sărbătorile legale din România, inclusiv Paștele, și vacanța magazinului. Nu apare la produsele și variantele epuizate. Pe pagina Livrare: [durata_livrare].',
	'setari' => array(
		'ora'  => array( 'eticheta' => 'Comenzile până la ora', 'tip' => 'numar', 'implicit' => 14 ),
		'pregatire' => array( 'eticheta' => 'Zile lucrătoare de pregătire', 'tip' => 'numar', 'implicit' => 0, 'ajutor' => 'Se poate schimba și pe produs, în fila Livrare.' ),
		'min' => array( 'eticheta' => 'Curier: minim zile', 'tip' => 'numar', 'implicit' => 1 ), 'max' => array( 'eticheta' => 'Curier: maxim zile', 'tip' => 'numar', 'implicit' => 2 ),
	),
	'porneste' => function () {
		$ora = fn() => (int) mro_set( 'livrare-estimata', 'ora' );
		$text = function ( int $preg, string $nume = '', bool $ridicare = false ) use ( $ora ): string {
			list( $i, $azi ) = mro_livrare_interval( $preg, null, $ridicare, $nume ); $i = '<strong>' . esc_html( $i ) . '</strong>'; if ( $ridicare ) { return "Gata de ridicat $i"; }
			return ( $azi ? 'Comandă până la ' . $ora() . ':00 și ajunge ' : 'Ajunge ' ) . $i;
		};
		add_action( 'mro_zona_produs-pret', function ( $p ) use ( $text ) {
			if ( $p && $p->is_in_stock() && $p->is_purchasable() && ! $p->is_virtual() && ! $p->is_type( 'external' ) && ! mro_comenzi_oprite() ) {
				$m = $p->get_meta( '_mro_pregatire' );
				echo '<p class="mro-livrare">' . mro_icon( 'camion' ) . '<span>' . $text( '' === $m ? (int) mro_set( 'livrare-estimata', 'pregatire' ) : (int) $m ) . '</span></p>'; // phpcs:ignore
			}
		}, 30 );
		add_action( 'woocommerce_review_order_after_shipping', function () use ( $text ) {
			echo '<tr class="mro-livrare-rand"><td colspan="2">' . $text( mro_livrare_pregatire( WC()->cart->get_cart() ), ...mro_livrare_numele() ) . '</td></tr>'; // phpcs:ignore
		} );
		// Termenul promis ramane scris in comanda.
		add_action( 'woocommerce_checkout_create_order', function ( $o ) { if ( WC()->cart && WC()->cart->needs_shipping() ) { $o->update_meta_data( '_mro_livrare_estimata', mro_livrare_interval( mro_livrare_pregatire( WC()->cart->get_cart() ), null, mro_e_ridicare( $o ), (string) $o->get_shipping_method() )[0] ); } } );
		// Aceleasi setari, scrise pe pagina Livrare. Si titlul e aici: cu functia oprita nu ramane singur.
		add_shortcode( 'durata_livrare', function () use ( $ora ) {
			$p = (int) mro_set( 'livrare-estimata', 'pregatire' ); list( $a, $b ) = mro_livrare_zile(); ob_start(); do_action( 'mro_dupa_durata' );
			return '<h2 class="wp-block-heading">Cât durează</h2><p>' . esc_html( ( $p > 0 ? 'Pregătim comanda în ' . mro_cate( $p, 'zi lucrătoare', 'zile lucrătoare' ) . ', apoi o dăm curierului.' : 'Comenzile făcute în zilele lucrătoare până la ora ' . $ora() . ' pleacă în aceeași zi.' )
				. ' Coletul ajunge de obicei în ' . ( $a === $b ? mro_cate( $a, 'zi lucrătoare', 'zile lucrătoare' ) : $a . '–' . mro_cate( $b, 'zi lucrătoare', 'zile lucrătoare' ) ) . '. Pe pagina fiecărui produs vezi ziua estimată.' ) . '</p>' . ob_get_clean();
		} );
		add_action( 'woocommerce_product_options_shipping', fn() => woocommerce_wp_text_input( array( 'id' => '_mro_pregatire', 'label' => 'Zile de pregătire', 'type' => 'number', 'desc_tip' => true, 'description' => 'Zile lucrătoare până pleacă din depozit. Gol = setarea generală.' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_pregatire'] ) ? $p->update_meta_data( '_mro_pregatire', '' === $_POST['_mro_pregatire'] ? '' : absint( $_POST['_mro_pregatire'] ) ) : null ); // phpcs:ignore
	},
);
