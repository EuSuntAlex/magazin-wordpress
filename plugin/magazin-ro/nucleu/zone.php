<?php
/**
 * Zone: locurile din tema unde modulele isi pun continutul.
 * Tema le aseaza cu blocul <!-- wp:magazin-ro/zona {"nume":"produs-cos"} /-->.
 * Daca tema nu le are (Avada, Storefront etc.), se folosesc carligele clasice WooCommerce.
 */
defined( 'ABSPATH' ) || exit;

function mro_zone(): array {
	return array(
		'antet'       => 'Deasupra antetului',
		'cautare'     => 'Căutare în antet',
		'cont'        => 'Antet: favorite',
		'cos'         => 'Antet: coș',
		'produs-sus'  => 'Produs: deasupra titlului',
		'produs-pret' => 'Produs: sub preț',
		'produs-cos'  => 'Produs: sub butonul de coș',
		'produs-jos'  => 'Produs: sub descriere',
		'subsol'      => 'Subsol: linkuri legale',
	);
}

function mro_zona( string $nume, ?WC_Product $p = null ): string {
	ob_start();
	do_action( 'mro_zona_' . $nume, $p );
	return trim( ob_get_clean() );
}

/** Bara de deasupra antetului, folosita de „Bară de anunț” si de „Vacanță”. Cine o ascunde nu mai vede acelasi text. */
function mro_bara( string $text, string $link = '' ): string {
	$k = substr( md5( $text ), 0, 8 );
	return '<div class="mro-anunt" data-cheie="' . esc_attr( $k ) . '"><p>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $text ) . '</a>' : esc_html( $text ) ) . '</p><button type="button" aria-label="Ascunde anunțul">' . mro_icon( 'x' ) . '</button></div>'
		. '<script>try{if(localStorage.getItem("mro_anunt")===\'"' . esc_js( $k ) . '"\')document.currentScript.previousElementSibling.hidden=true}catch(e){}</script>';
}

add_action( 'init', function () {
	register_block_type( 'magazin-ro/zona', array(
		'api_version'     => 3,
		'title'           => 'Zonă Magazin RO',
		'description'     => 'Locul în care modulele Magazin RO își afișează conținutul.',
		'category'        => 'woocommerce',
		'icon'            => 'layout',
		'uses_context'    => array( 'postId', 'postType' ),
		'attributes'      => array( 'nume' => array( 'type' => 'string', 'enum' => array_keys( mro_zone() ), 'default' => 'produs-cos', 'label' => 'Zona' ) ),
		'supports'        => array( 'autoRegister' => true, 'html' => false ),
		'render_callback' => function ( $a, $c, $b ) {
			$n = $a['nume'] ?? '';
			if ( ! isset( mro_zone()[ $n ] ) ) {
				return '';
			}
			$p = null;
			if ( str_starts_with( $n, 'produs' ) ) {
				$p = wc_get_product( $b->context['postId'] ?? get_the_ID() );
				if ( ! $p ) {
					return '';
				}
				$inainte = $GLOBALS['product'] ?? null;
				$GLOBALS['product'] = $p;
			}
			$h = mro_zona( $n, $p );
			if ( $p ) {
				$GLOBALS['product'] = $inainte;
			}
			return '' === $h ? '' : '<div class="mro-zona mro-zona--' . esc_attr( $n ) . '">' . $h . '</div>';
		},
	) );
} );

/** Ce apare peste poza unui produs din grila: insigne, inima, vizualizare rapida. */
function mro_card( WC_Product $p ): string {
	ob_start();
	do_action( 'mro_card', $p );
	$h = trim( ob_get_clean() );
	return '' === $h ? '' : '<div class="mro-card">' . $h . '</div>';
}
add_filter( 'render_block_woocommerce/product-image', function ( $html, $bloc, $inst ) {
	$p = isset( $inst->context['postId'] ) && $html ? wc_get_product( $inst->context['postId'] ) : null;
	if ( ! $p ) {
		return $html;
	}
	$poz = strrpos( $html, '</div>' );
	return false === $poz ? $html : substr( $html, 0, $poz ) . mro_card( $p ) . substr( $html, $poz );
}, 10, 3 );
add_filter( 'render_block_woocommerce/product-price', function ( $html, $bloc, $inst ) {
	if ( ! $html || empty( $inst->context['postId'] ) || ! isset( $inst->context['queryId'] ) ) {
		return $html;
	}
	$p = wc_get_product( $inst->context['postId'] );
	ob_start();
	$p && do_action( 'mro_card_pret', $p );
	return $html . trim( ob_get_clean() );
}, 10, 3 );
// Grilele clasice: produse similare, shortcode-uri, cross-sell in cos.
add_action( 'woocommerce_after_shop_loop_item', function () {
	// In arhive, blocurile WooCommerce declanseaza si carligul clasic; cardul e deja pus de bloc.
	$p = doing_filter( 'render_block' ) ? null : mro_produs();
	if ( $p ) {
		echo mro_card( $p ); // phpcs:ignore
		do_action( 'mro_card_pret', $p );
	}
}, 4 );

add_action( 'wp', function () {
	if ( current_theme_supports( 'magazin-ro-zone' ) ) {
		return;
	}
	$z = fn( $n ) => function () use ( $n ) {
		$h = mro_zona( $n, str_starts_with( $n, 'produs' ) ? mro_produs() : null );
		echo $h ? '<div class="mro-zona mro-zona--' . esc_attr( $n ) . '">' . $h . '</div>' : ''; // phpcs:ignore
	};
	add_action( 'wp_body_open', $z( 'antet' ), 5 );
	add_action( 'woocommerce_single_product_summary', $z( 'produs-sus' ), 4 );
	add_action( 'woocommerce_single_product_summary', $z( 'produs-pret' ), 11 );
	add_action( 'woocommerce_single_product_summary', $z( 'produs-cos' ), 35 );
	add_action( 'woocommerce_after_single_product_summary', $z( 'produs-jos' ), 12 );
	add_action( 'wp_footer', $z( 'subsol' ), 5 );
} );

/** Butonul de cos din antet. Merge si fara modulul „Cos lateral”: atunci e un link simplu. */
add_action( 'mro_zona_cos', function () {
	$n = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	echo '<a class="mro-antet-link" href="' . esc_url( wc_get_cart_url() ) . '" data-mro-cos><span>Coș</span> <span class="mro-cos-nr" data-nr="' . (int) $n . '">' . (int) $n . '</span></a>';
} );

// In cos, − si + langa cantitate. Le face sa mearga nucleu/script.js; fara JavaScript nu se vad.
foreach ( array( 'before' => array( -1, 'Scade cantitatea', '−' ), 'after' => array( 1, 'Crește cantitatea', '+' ) ) as $k => $b ) {
	add_action( "woocommerce_{$k}_quantity_input_field", function () use ( $b ) { if ( is_cart() ) { vprintf( '<button type="button" data-pas="%d" aria-label="%s">%s</button>', $b ); } } );
}
// Cosul actualizat din script nu mai arata „Am actualizat coșul”: mesajul muta pagina la fiecare apasare. Scriptul il citeste doar cititoarelor de ecran.
add_filter( 'woocommerce_add_success', fn( $m ) => 'XMLHttpRequest' === ( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) && __( 'Cart updated.', 'woocommerce' ) === $m ? '' : $m );
mro_ajax( 'cos_nr', fn() => WC()->cart->get_cart_contents_count(), false );
// Cosul se salveaza imediat, nu dupa ce pagina a plecat spre client: altfel o cerere facuta repede dupa aceea il gaseste gol.
add_action( 'woocommerce_add_to_cart', fn() => WC()->session instanceof WC_Session_Handler ? WC()->session->save_data() : null, 999 );
// Cine apasa „Adauga in cos” inainte sa se incarce scriptul variantelor trimite culoarea, dar nu si varianta. O gaseste serverul.
add_action( 'wp_loaded', function () {
	$p = ! empty( $_REQUEST['add-to-cart'] ) && empty( $_REQUEST['variation_id'] ) && is_numeric( $_REQUEST['add-to-cart'] ) ? wc_get_product( absint( $_REQUEST['add-to-cart'] ) ) : null; // phpcs:ignore
	if ( ! $p || ! $p->is_type( 'variable' ) ) { return; }
	$a = array(); foreach ( array_keys( $p->get_variation_attributes() ) as $n ) { $k = 'attribute_' . sanitize_title( $n ); $a[ $k ] = mro_cere( $k ); }
	if ( ! in_array( '', $a, true ) && ( $v = WC_Data_Store::load( 'product' )->find_matching_product_variation( $p, $a ) ) ) { $_REQUEST['variation_id'] = $_POST['variation_id'] = $v; }
}, 19 );
