<?php
/**
 * Leaga pluginul oficial Sameday (samedaycourier-shipping) de magazin: preturi finale cu TVA, nume, transport gratuit, AWB catre client.
 * Harta, alegerea easybox-ului si AWB-ul sunt ale pluginului oficial; aici nu se modifica nimic din el.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_sameday_e' ) ) {
	function mro_sameday_e(): bool { return class_exists( '\SamedayCourier\Shipping\Domain\CarrierConstants' ); }
	function mro_sameday_cont(): bool { return ! empty( get_option( 'woocommerce_samedaycourier_settings', array() )['user'] ); }
	/** Cod Sameday => [setare, ID Sameday]. ID-ul conteaza doar pana la conectarea contului: importul din plugin il pune pe cel real. */
	function mro_sameday_servicii(): array { return array( '24' => array( 'acasa', 7, '24H' ), 'LN' => array( 'easybox', 15, 'Locker NextDay' ) ); }
	/**
	 * Scrie preturile si numele in serviciile pluginului si le porneste. Importul din contul Sameday le aduce oprite si fara pret,
	 * deci se reface la fiecare intrare in admin. Fara cont, pune doua servicii de proba, ca harta sa mearga in demo.
	 */
	function mro_sameday_potriveste(): void {
		global $wpdb; $t = $wpdb->prefix . 'sameday_service';
		if ( ! mro_sameday_e() || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) ) !== $t ) { return; }
		if ( ! mro_sameday_cont() && ! $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) ) {
			foreach ( mro_sameday_servicii() as $cod => $s ) { $wpdb->insert( $t, array( 'sameday_id' => $s[1], 'sameday_name' => $s[2], 'sameday_code' => $cod, 'is_testing' => 0, 'status' => 0 ) ); }
		}
		foreach ( mro_sameday_servicii() as $cod => $s ) {
			$p = (float) mro_set( 'sameday', 'pret_' . $s[0] );
			$v = $p > 0 ? array( 'name' => mro_set( 'sameday', 'nume_' . $s[0] ), 'price' => number_format( mro_imparte_tva( $p, WC_Tax::get_base_tax_rates() )[0], 2, '.', '' ), 'status' => 1 ) : array( 'status' => 0 );
			foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE sameday_code=%s", (string) $cod ), ARRAY_A ) as $r ) {
				if ( array_filter( $v, fn( $x, $k ) => is_numeric( $x ) && is_numeric( $r[ $k ] ) ? abs( $x - $r[ $k ] ) > 0.001 : (string) $x !== (string) $r[ $k ], ARRAY_FILTER_USE_BOTH ) ) { $wpdb->update( $t, $v, array( 'id' => $r['id'] ) ); WC_Cache_Helper::get_transient_version( 'shipping', true ); }
			}
		}
	}
	function mro_sameday_ales(): string { $m = WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array(); return preg_match( '/^samedaycourier:\d+:(\w+)/', (string) reset( $m ), $x ) ? $x[1] : ''; }
}
return array(
	'titlu' => 'Sameday și easybox', 'grup' => 'comanda',
	'descriere' => 'Livrare la adresă sau la easybox ales pe hartă, prin pluginul oficial Sameday. Aici pui prețurile finale; transportul gratuit se aplică și la easybox. Easybox apare doar când coletul încape într-un sertar; altfel, clientul vede de ce. Fără pluginul Sameday nu face nimic.',
	'setari' => array(
		'pret_acasa'   => array( 'eticheta' => 'Livrare la adresă (lei, cu TVA; 0 = oprită)', 'tip' => 'numar', 'implicit' => 19.99, 'pas' => '0.01' ),
		'pret_easybox' => array( 'eticheta' => 'Livrare la easybox (lei, cu TVA; 0 = oprită)', 'tip' => 'numar', 'implicit' => 12.99, 'pas' => '0.01' ),
		'nume_acasa'   => array( 'eticheta' => 'Numele livrării la adresă', 'tip' => 'text', 'implicit' => 'Curier la adresă' ),
		'nume_easybox' => array( 'eticheta' => 'Numele livrării la easybox', 'tip' => 'text', 'implicit' => 'Easybox Sameday' ),
		'colet'        => array( 'eticheta' => 'Cel mai mare colet la easybox (cm; 0 = fără verificare)', 'tip' => 'text', 'implicit' => '45 x 42 x 37', 'ajutor' => 'Sertarul mare are 47 × 44,5 × 39 cm; aici am lăsat loc de ambalaj. Se compară cu dimensiunile produselor din coș. Fără dimensiuni completate, easybox apare la cel mult 5 produse diferite.' ),
		'greutate'     => array( 'eticheta' => 'Greutate maximă la easybox (kg; 0 = fără limită)', 'tip' => 'numar', 'implicit' => 19, 'pas' => '0.1', 'ajutor' => 'Limita Sameday e de 20 kg, cu tot cu ambalaj.' ),
	),
	'activare' => 'mro_sameday_potriveste',
	'porneste' => function () {
		if ( ! mro_sameday_e() ) { return; }
		require_once __DIR__ . '/colet.php';
		add_action( 'admin_init', fn() => wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) ? null : mro_sameday_potriveste() );
		add_action( 'admin_notices', function () {
			if ( ! mro_sameday_cont() && current_user_can( 'manage_woocommerce' ) && in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-settings', 'woocommerce_page_wc-orders', 'dashboard' ), true ) ) {
				echo '<div class="notice notice-info"><p><strong>Sameday merge fără cont, de probă.</strong> Clientul poate alege un easybox, dar AWB-ul cere contul Sameday: <a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping&section=samedaycourier' ) ) . '">conectează-l</a>, apoi importă serviciile, punctele de ridicare și lockerele.</p></div>';
			}
		} );
		$easybox = fn( $x ) => 'samedaycourier' === $x->get_method_id() && 'LN' === ( $x->get_meta_data()['service_code'] ?? '' );
		// Pluginul ascunde easybox dupa numarul de randuri din cos. Cat calculeaza el, limita se ridica; regula de aici se uita la dimensiuni si greutate.
		$fara_limita = fn( $s ) => is_array( $s ) ? array( 'locker_max_items' => PHP_INT_MAX ) + $s : $s;
		add_action( 'woocommerce_before_get_rates_for_package', fn() => add_filter( 'option_woocommerce_samedaycourier_settings', $fara_limita ) );
		add_action( 'woocommerce_after_get_rates_for_package', fn() => remove_filter( 'option_woocommerce_samedaycourier_settings', $fara_limita ) );
		foreach ( array( 'cart_totals', 'review_order' ) as $unde ) {
			add_action( "woocommerce_{$unde}_after_shipping", function () {
				$m = (float) mro_set( 'sameday', 'pret_easybox' ) > 0 ? mro_sameday_nu_incape( WC()->cart->get_cart() ) : '';
				echo $m ? '<tr class="mro-easybox-nu"><td colspan="2">' . esc_html( "Easybox nu e disponibil: $m" ) . '</td></tr>' : '';
			}, 5 );
		}
		add_action( 'update_option_mro_setari', fn( $v, $n ) => ( $v['sameday'] ?? '' ) !== ( $n['sameday'] ?? '' ) ? WC_Cache_Helper::get_transient_version( 'shipping', true ) : null, 10, 2 );
		// Pretul exact din setari (pluginul stie doar pretul fara TVA, la cota standard) si transport gratuit peste prag.
		add_filter( 'woocommerce_package_rates', function ( $r, $colet ) use ( $easybox ) {
			if ( array_filter( $r, $easybox ) && mro_sameday_nu_incape( $colet['contents'] ) ) { $r = array_filter( $r, fn( $x ) => ! $easybox( $x ) ); }
			$ale = array_filter( $r, fn( $x ) => 'samedaycourier' === $x->get_method_id() ); if ( ! $ale ) { return $r; }
			$gratis = array_filter( $r, fn( $x ) => 'free_shipping' === $x->get_method_id() );
			$fix = 'no' === ( get_option( 'woocommerce_samedaycourier_settings', array() )['estimated_cost'] ?? 'no' ); $cote = WC_Tax::get_shipping_tax_rates();
			foreach ( $ale as $x ) {
				$p = (float) mro_set( 'sameday', 'pret_' . ( mro_sameday_servicii()[ $x->get_meta_data()['service_code'] ?? '' ][0] ?? '' ), 0 );
				if ( $gratis ) { $x->set_cost( 0 ); $x->set_taxes( array() ); }
				elseif ( $fix && $p > 0 ) { list( $n, $tva ) = mro_imparte_tva( $p, $cote ); $x->set_cost( $n ); $x->set_taxes( $tva ); }
			}
			return array_diff_key( $r, $gratis );
		}, 40, 2 );
		// Se vede din prima ca exista o harta, chiar daca e bifat curierul la adresa.
		add_action( 'woocommerce_after_shipping_rate', function ( $m ) use ( $easybox ) {
			if ( $easybox( $m ) ) { echo '<span class="mro-easybox-nota">' . ( is_cart() ? 'Alegi lockerul de pe hartă, la comandă' : 'Alegi lockerul de pe hartă' ) . '</span>'; }
		} );
		// La easybox nu vine un curier la usa.
		add_filter( 'woocommerce_gateway_description', fn( $d, $id ) => 'cod' === $id && 'LN' === mro_sameday_ales() ? 'Plătești când ridici coletul.' : $d, 10, 2 );
		$texte = require __DIR__ . '/texte.php'; add_filter( 'gettext_samedaycourier-shipping', fn( $t, $o ) => $texte[ $o ] ?? $t, 10, 2 );
		// Cateva cuvinte din formularul de AWB sunt scrise direct in engleza, in afara traducerilor. Formularul vine prin AJAX.
		add_action( 'admin_print_footer_scripts', function () {
			if ( ! in_array( get_current_screen()->id ?? '', array( 'woocommerce_page_wc-orders', 'shop_order', 'edit-shop_order' ), true ) ) { return; }
			echo '<script>window.jQuery&&jQuery(document).ajaxComplete(function(){document.querySelectorAll(".sameday-calculated-weight-field").forEach(function(c){c.value=c.value.replace("Calculated Weight","Greutate calculată")});document.querySelectorAll(".sameday-tooltiptext td").forEach(function(c){c.textContent=c.textContent.replace("Small","Mic").replace("Medium","Mediu").replace("Large","Mare")})});</script>';
		} );
		// Codurile serviciului, trecute de plugin la livrare, nu ii spun nimic celui care pregateste comanda.
		add_filter( 'woocommerce_hidden_order_itemmeta', fn( $l ) => array_merge( $l, array( 'service_id', 'service_code' ) ) );
		// AWB-ul facut din pluginul Sameday apare la client, in cont si in emailuri.
		add_filter( 'mro_awb', function ( $a, $o ) {
			global $wpdb; if ( $a ) { return $a; }
			$n = $wpdb->get_var( $wpdb->prepare( "SELECT awb_number FROM {$wpdb->prefix}sameday_awb WHERE order_id=%d ORDER BY id DESC LIMIT 1", $o->get_id() ) );
			return $n ? array( $n, 'sameday' ) : $a;
		}, 10, 2 );
	},
);
