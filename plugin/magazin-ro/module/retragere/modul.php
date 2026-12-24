<?php
/**
 * Dreptul de retragere, OUG 34/2014 modificata prin OUG 18/2026 (din 19 iunie 2026): functie de retragere vizibila,
 * confirmare in doi pasi si dovada pe email. Fluxul este cel nativ din WooCommerce; modulul il porneste si il face vizibil.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_formular_tip' ) ) {
	function mro_retragere_url(): string { return wc_get_endpoint_url( get_option( 'woocommerce_myaccount_order_withdrawal_endpoint', 'retragere' ), '', wc_get_page_permalink( 'myaccount' ) ); }
	/** Formularul-tip din anexa OUG 34/2014, partea B, cu datele vanzatorului si, in email, cu cele ale comenzii. */
	function mro_formular_tip( ?WC_Order $o = null ): string {
		$c = implode( ', ', array_filter( array_map( 'mro_firma', array( 'denumire', 'sediu', 'telefon', 'email' ) ) ) ); $gol = ' ______________________________';
		$r = array(
			'Către: ' . $c, 'Vă informez/Vă informăm (*) prin prezenta cu privire la retragerea mea/noastră (*) din contractul referitor la vânzarea următoarelor produse (*)/prestarea următoarelor servicii (*):' . $gol,
			'Comandate la data (*)/primite la data (*):' . ( $o && $o->get_date_created() ? ' ' . wc_format_datetime( $o->get_date_created() ) . ' (comanda ' . $o->get_order_number() . ')' : $gol ),
			'Numele consumatorului (consumatorilor):' . $gol, 'Adresa consumatorului (consumatorilor):' . $gol, 'Semnătura consumatorului (consumatorilor) (doar în cazul în care acest formular este notificat pe hârtie):' . $gol, 'Data:' . $gol,
		);
		return '<p><em>Prezentul formular se trimite înapoi completat doar dacă doriți să vă retrageți din contract.</em></p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $r ) ) . '</li></ul><p>(*) Se șterge mențiunea care nu se potrivește.</p>';
	}
}
return array(
	'titlu' => 'Buton de retragere din contract', 'grup' => 'legal',
	'descriere' => 'Obligatoriu din 19 iunie 2026. Pune „Retrageți-vă din contract aici” în subsol, în cont și în emailul de comandă; clientul primește confirmarea cu data și ora. Formularul-tip din lege apare pe pagina „Retur și rambursare”.',
	'setari' => array(
		'text' => array( 'eticheta' => 'Textul butonului', 'tip' => 'text', 'implicit' => 'Retrageți-vă din contract aici' ),
		'zile' => array( 'eticheta' => 'Zile de la livrare', 'tip' => 'numar', 'implicit' => 14 ),
	),
	'porneste' => function () {
		add_filter( 'pre_option_woocommerce_feature_order_withdrawal_enabled', fn() => 'yes' );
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
			if ( $o->has_status( array( 'processing', 'on-hold' ) ) || ( $o->has_status( 'completed' ) && ( ! $d || $d->getTimestamp() > time() - ( (int) mro_set( 'retragere', 'zile' ) + 5 ) * DAY_IN_SECONDS ) ) ) {
				$a['mro-retragere'] = array( 'url' => $url(), 'name' => 'Retragere', 'aria-label' => mro_set( 'retragere', 'text' ) . ', comanda ' . $o->get_order_number() );
			}
			return $a;
		}, 10, 2 );
		add_action( 'woocommerce_email_after_order_table', function ( $o, $admin, $text ) use ( $url ) {
			if ( ! $admin && ! $o->has_status( array( 'cancelled', 'refunded', 'failed' ) ) ) {
				echo $text ? "\n" . mro_set( 'retragere', 'text' ) . ': ' . esc_url( $url() ) . "\n" : '<p>Vă puteți răzgândi în ' . (int) mro_set( 'retragere', 'zile' ) . ' zile de la primire. <a href="' . esc_url( $url() ) . '">' . esc_html( mro_set( 'retragere', 'text' ) ) . '</a></p>'; // phpcs:ignore
			}
		}, 20, 3 );
	},
);
