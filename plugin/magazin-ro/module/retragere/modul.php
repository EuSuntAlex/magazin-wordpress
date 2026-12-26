<?php
/**
 * Dreptul de retragere, OUG 34/2014 modificata prin OUG 18/2026 (din 19 iunie 2026): functie de retragere vizibila,
 * confirmare in doi pasi si dovada pe email. Fluxul este cel nativ din WooCommerce; modulul il porneste si il face vizibil.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_retragere_url' ) ) {
	/** Cu o comanda, functia „Retururi” pune in loc linkul care deschide cererea completata din ea. */
	function mro_retragere_url( ?WC_Order $o = null ): string { $u = wc_get_endpoint_url( get_option( 'woocommerce_myaccount_order_withdrawal_endpoint', 'retragere' ), '', wc_get_page_permalink( 'myaccount' ) ); return $o ? (string) apply_filters( 'mro_retragere_comanda', $u, $o ) : $u; }
	/** Produsele care nu se pot returna, art. 16 din ordonanta: [ce scrie in panou, ce vede clientul]. Restul se pot returna. */
	function mro_fara_retur_feluri(): array {
		return array(
			'comanda'   => array( 'Nu: e făcut la comandă sau personalizat', 'Nu se poate returna: îl facem la comandă, pentru tine' ),
			'igiena'    => array( 'Doar sigilat, din motive de igienă', 'Se poate returna doar cu sigiliul întreg, din motive de igienă' ),
			'perisabil' => array( 'Nu: se strică repede', 'Nu se poate returna: se strică repede' ),
		);
	}
	function mro_fara_retur( ?WC_Product $p ): string { $p = $p && $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; return $p ? ( mro_fara_retur_feluri()[ (string) $p->get_meta( '_mro_fara_retur' ) ][1] ?? '' ) : ''; }
	/** Acelasi lucru pentru un rand dintr-o comanda: aici se stie si daca clientul a cerut un text sau o poza. $deloc: fara cele care se pot returna sigilate. */
	function mro_fara_retur_rand( $i, bool $deloc = false ): string {
		$p = $i instanceof WC_Order_Item_Product ? $i->get_product() : null; $t = (string) apply_filters( 'mro_fara_retur_rand', mro_fara_retur( $p ?: null ), $i ); return $deloc && mro_fara_retur_feluri()['igiena'][1] === $t ? '' : $t;
	}
	/** Randul de pe pagina produsului. */
	function mro_retur_produs( WC_Product $p ): string {
		$x = (string) apply_filters( 'mro_fara_retur_pe_pagina', mro_fara_retur( $p ), $p ); $u = mro_pagina_url( 'retur-si-rambursare' ); $z = '<strong>Retur</strong> în ' . mro_cate( (int) mro_set( 'retragere', 'zile' ), 'zi', 'zile' ) . ' de la primire';
		return ( $x ? esc_html( $x ) : $z ) . ( $u ? '. <a href="' . esc_url( $u ) . '">' . ( $x ? 'Detalii' : 'Cum returnezi' ) . '</a>' : '' );
	}
}
return array(
	'titlu' => 'Buton de retragere din contract', 'grup' => 'legal',
	'descriere' => 'Obligatoriu din 19 iunie 2026. Pune „Retrageți-vă din contract aici” în subsol, în cont și în emailul de comandă; clientul primește confirmarea cu data și ora. Formularul-tip din lege apare pe pagina „Retur și rambursare”.',
	'setari' => array(
		'text' => array( 'public' => 1, 'eticheta' => 'Textul butonului', 'tip' => 'text', 'implicit' => 'Retrageți-vă din contract aici' ),
		'zile' => array( 'eticheta' => 'Zile de la livrare', 'tip' => 'numar', 'implicit' => 14 ),
	),
	'porneste' => function () {
		add_filter( 'pre_option_woocommerce_feature_order_withdrawal_enabled', fn() => 'yes' );
		add_action( 'woocommerce_product_options_general_product_data', fn() => woocommerce_wp_select( array( 'id' => '_mro_fara_retur', 'label' => 'Se poate returna?', 'options' => array( '' => 'Da, în ' . mro_cate( (int) mro_set( 'retragere', 'zile' ), 'zi', 'zile' ) ) + array_map( fn( $x ) => $x[0], mro_fara_retur_feluri() ), 'desc_tip' => true, 'description' => 'Legea nu dă drept de retur la produsele făcute la comandă, la cele perisabile și la cele sigilate din motive de igienă, după desfacere. Clientul o vede pe pagina produsului și în emailul comenzii.' ) ) );
		add_action( 'woocommerce_admin_process_product_object', fn( $p ) => isset( $_POST['_mro_fara_retur'] ) ? $p->update_meta_data( '_mro_fara_retur', isset( mro_fara_retur_feluri()[ mro_cere( '_mro_fara_retur' ) ] ) ? mro_cere( '_mro_fara_retur' ) : '' ) : null ); // phpcs:ignore
		add_filter( 'default_option_woocommerce_myaccount_order_withdrawal_endpoint', fn() => 'retragere' );
		// Traducerea oficiala vorbeste despre „elemente”; legea cere si textul exact de pe butonul final.
		$texte = array(
			'Confirm withdrawal' => 'Confirmați retragerea', 'Continue to review' => 'Continuă', 'Review and confirm' => 'Verifică și confirmă', 'Your details' => 'Datele tale',
			'Nothing has been sent yet. Your withdrawal is submitted when you select "Confirm withdrawal".' => 'Încă nu am trimis nimic. Cererea pleacă atunci când apeși „Confirmați retragerea”.',
			'Tell us if you want to withdraw from an order placed on this store. You do not need to give a reason.' => 'Spune-ne din ce comandă vrei să te retragi. Nu trebuie să ne dai un motiv.',
			'Some items, like personalized products, may not be eligible. We review every request and reply by email.' => 'Unele produse, de exemplu cele personalizate, nu se pot returna. Verificăm fiecare cerere și îți răspundem pe email.',
			'No reason needed. If you selected specific items, list them here.' => 'Dacă returnezi doar o parte din produse, scrie aici care.',
			'What do you want to withdraw?' => 'Ce returnezi?', 'The full order' => 'Toată comanda', 'Specific items only' => 'Doar unele produse', 'None provided' => 'Fără detalii', 'Withdrawing' => 'Returnezi',
			'Choose what you want to withdraw.' => 'Alege ce returnezi.', 'List the specific items you want to withdraw.' => 'Scrie produsele pe care le returnezi.', 'Edit details' => 'Modifică datele',
		);
		add_filter( 'gettext_woocommerce', fn( $t, $o ) => $texte[ $o ] ?? $t, 10, 2 );
		$url = 'mro_retragere_url';
		// Formularul-tip, pe site. Intr-o pagina de retur mai veche, fara codul scurt, se adauga singur la sfarsit.
		$tip = fn() => '<section class="mro-formular-tip" id="formular-retragere"><h2>Formularul-tip de retragere</h2><p>Dacă preferi pe hârtie sau pe email, copiază textul, completează-l și trimite-ni-l.</p>' . mro_formular_tip() . '</section>';
		add_shortcode( 'formular_retragere', $tip );
		add_filter( 'the_content', fn( $h ) => is_page() && in_the_loop() && is_main_query() && get_the_ID() === (int) ( get_option( 'mro_pagini', array() )['retur-si-rambursare'] ?? 0 ) && ! str_contains( $h, 'id="formular-retragere"' ) ? $h . $tip() : $h, 20 );
		add_action( 'mro_zona_subsol', function () use ( $url ) {
			echo '<a class="mro-buton mro-buton--contur mro-retragere" href="' . esc_url( $url() ) . '">' . esc_html( mro_set( 'retragere', 'text' ) ) . '</a>';
		}, 5 );
		add_shortcode( 'buton_retragere', fn() => '<a class="mro-buton" href="' . esc_url( $url() ) . '">' . esc_html( mro_set( 'retragere', 'text' ) ) . '</a>' );
		add_filter( 'woocommerce_my_account_my_orders_actions', function ( $a, $o ) use ( $url ) {
			$d = $o->get_date_completed();
			if ( $o->has_status( array( 'processing', 'on-hold', 'expediata' ) ) || ( $o->has_status( 'completed' ) && ( ! $d || $d->getTimestamp() > time() - ( (int) mro_set( 'retragere', 'zile' ) + 5 ) * DAY_IN_SECONDS ) ) ) {
				$a['mro-retragere'] = array( 'url' => $url( $o ), 'name' => 'Retragere', 'aria-label' => mro_set( 'retragere', 'text' ) . ', comanda ' . $o->get_order_number() );
			}
			return $a;
		}, 10, 2 );
		add_action( 'woocommerce_email_after_order_table', function ( $o, $admin, $text ) use ( $url ) {
			if ( ! $admin && ! $o->has_status( array( 'cancelled', 'refunded', 'failed', 'refuzata', 'returnata' ) ) ) {
				echo $text ? "\n" . mro_set( 'retragere', 'text' ) . ': ' . esc_url( $url( $o ) ) . "\n" : '<p>Vă puteți răzgândi în ' . (int) mro_set( 'retragere', 'zile' ) . ' zile de la primire. <a href="' . esc_url( $url( $o ) ) . '">' . esc_html( mro_set( 'retragere', 'text' ) ) . '</a></p>'; // phpcs:ignore
			}
		}, 20, 3 );
	},
);
