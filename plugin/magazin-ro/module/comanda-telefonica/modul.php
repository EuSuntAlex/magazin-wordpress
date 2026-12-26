<?php
/** Comanda scrisa din panou, pentru clientul care suna: livrarea, easybox-ul si plata se aleg dintr-o caseta, cu preturile de pe site. */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'pret', 'caseta' ) as $f ) { require_once __DIR__ . "/$f.php"; }
return array(
	'titlu' => 'Comandă telefonică', 'grup' => 'comanda',
	'descriere' => 'Când scrii tu o comandă din panou, caseta „Livrare și plată” arată aceleași opțiuni ca pe site. Alegi curierul sau easybox-ul pe hartă și felul plății, iar transportul și taxa de ramburs intră singure în total. Merge și la o comandă de pe site, cât timp nu a plecat și nu e plătită.',
	'porneste' => function () {
		mro_ajax( 'telefon', function () {
			$o = current_user_can( 'edit_shop_orders' ) ? wc_get_order( absint( mro_cere( 'comanda' ) ) ) : null; if ( ! $o instanceof WC_Order || ! mro_tel_se_poate( $o ) ) { return new WP_Error( 'telefon', 'Livrarea acestei comenzi nu se mai poate schimba de aici.' ); }
			$ales = fn( $k ) => isset( $_POST[ $k ] ) ? mro_cere( $k ) : null; return array( 'html' => mro_tel_optiuni( $o, mro_tel_adresa( 'mro_cere' ), $ales( 'livrare' ), $ales( 'plata' ), $ales( 'punct' ) ) ); // phpcs:ignore
		} );
		add_action( 'add_meta_boxes', function ( $e, $x ) {
			$o = $x instanceof WC_Order ? $x : ( $x instanceof WP_Post && 'shop_order' === $x->post_type ? wc_get_order( $x->ID ) : null ); if ( ! $o || ! mro_tel_se_poate( $o ) ) { return; }
			add_meta_box( 'mro-telefon', 'Livrare și plată', fn() => mro_tel_caseta( $o ), $e, 'normal', 'high' );
			// Harta Sameday: pluginul o incarca doar la o comanda salvata deja.
			$h = '\SamedayCourier\Shipping\Domain\CarrierConstants::LOCKER_PLUGIN_SDK_URL'; if ( defined( $h ) && 'new' === mro_cere( 'action' ) ) { wp_enqueue_script( 'sameday-lockerpluginsdk', constant( $h ), array(), null, true ); } // phpcs:ignore
		}, 41, 2 );
		add_action( 'woocommerce_ajax_order_items_added', 'mro_tel_tva', 10, 2 ); add_action( 'woocommerce_process_shop_order_meta', 'mro_tel_salveaza', 25 );
	},
);
