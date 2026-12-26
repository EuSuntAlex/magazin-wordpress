<?php
/**
 * Confirmarea contractului pe suport durabil: OUG 34/2014, art. 8 alin. 7. Emailul de comanda cuprinde toate informatiile de la art. 6 alin. 1,
 * cu textele intregi, nu doar linkuri. Instructiunile si formularul-tip de retragere sunt cele din anexa ordonantei.
 * Se trimite o singura data, cu primul email pe care il primeste clientul despre comanda.
 */
defined( 'ABSPATH' ) || exit;
if ( ! function_exists( 'mro_contract_html' ) ) {
	/** Textul intreg al unei pagini, curatat pentru email: ramane doar textul, cu titluri, liste si linkuri. */
	function mro_text_pagina( string $cheie ): string {
		$id = (int) ( get_option( 'mro_pagini', array() )[ $cheie ] ?? 0 ); $p = $id ? get_post( $id ) : null; if ( ! $p || 'publish' !== $p->post_status ) { return ''; }
		$h = do_shortcode( do_blocks( mro_tradu_html( str_replace( '[formular_retragere]', '', $p->post_content ) ) ) );
		$h = preg_replace( array( '#<(script|style|button|form|img)\b.*?(</\1>|/?>)#is', '#<summary[^>]*>(.*?)</summary>#is', '#<h[1-6][^>]*>(.*?)</h[1-6]>#is' ), array( '', '<p><strong>$1</strong></p>', '<h4>$1</h4>' ), $h );
		return trim( preg_replace( array( '/<(p|h4|ul|ol|li|strong|em)\s[^>]*>/i', '#<p>\s*</p>#', '/\n\s*\n+/' ), array( '<$1>', '', "\n" ), wp_kses( $h, array( 'p' => array(), 'h4' => array(), 'ul' => array(), 'ol' => array(), 'li' => array(), 'strong' => array(), 'em' => array(), 'br' => array(), 'a' => array( 'href' => array() ) ) ) ) );
	}
	/** Textul pentru emailurile fara HTML. */
	function mro_html_text( string $h ): string {
		$h = preg_replace( array( '#<a [^>]*href="(https?://[^"]+)"[^>]*>(.*?)</a>#is', '#<li>#i', '#<br\s*/?>|</(p|li|h[1-6]|div)>#i' ), array( '$2 ($1)', '- ', "\n" ), $h );
		return trim( preg_replace( '/\n{3,}/', "\n\n", html_entity_decode( wp_strip_all_tags( $h ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	/** Informatiile cerute de art. 6 alin. 1, pe sectiuni: titlu => HTML. */
	function mro_contract_sectiuni( WC_Order $o ): array {
		$f = fn( $c ) => esc_html( mro_firma( $c ) ); $l = fn( $a ) => '<ul><li>' . implode( '</li><li>', array_filter( $a ) ) . '</li></ul>'; $lnk = fn( $u, $t ) => $u ? '<a href="' . esc_url( $u ) . '">' . esc_html( $t ) . '</a>' : esc_html( $t );
		$cine = implode( ', ', array_filter( array( $f( 'denumire' ), $f( 'sediu' ), $f( 'telefon' ) ? 'telefon ' . $f( 'telefon' ) : '', $f( 'email' ) ? 'email ' . $f( 'email' ) : '' ) ) );
		$prod = array(); $garantii = array();
		foreach ( $o->get_items() as $x ) {
			$p = $x->get_product(); $pp = $p && $p->is_type( 'variation' ) ? wc_get_product( $p->get_parent_id() ) : $p; if ( ! $pp ) { continue; }
			$d = trim( wp_strip_all_tags( mro_tradu_html( $pp->get_short_description() ) ) ); $dim = $p->has_dimensions() ? 'dimensiuni ' . html_entity_decode( wp_strip_all_tags( wc_format_dimensions( $p->get_dimensions( false ) ) ), ENT_QUOTES, 'UTF-8' ) : '';
			$nu = function_exists( 'mro_fara_retur_rand' ) && mro_activ( 'retragere' ) ? mro_fara_retur_rand( $x ) : '';
			$r = '<strong>' . esc_html( $x->get_name() ) . '</strong>' . ( $d || $dim ? ': ' . esc_html( trim( mb_strimwidth( $d, 0, 260, '…' ) . ( $d && $dim ? ' ' : '' ) . ( $dim ? mro_tradu( ucfirst( $dim ) . '.' ) : '' ) ) ) : '' );
			$prod[] = $nu ? rtrim( $r, '. ' ) . '. ' . esc_html( $nu ) . '.' : $r;
			$g = function_exists( 'mro_garan' ) && mro_activ( 'garantie' ) ? mro_garan( $pp ) : null; if ( $g ) { $garantii[] = esc_html( $x->get_name() . ": producătorul ({$g[1]}) oferă, separat de garanția legală, o garanție comercială de durabilitate de {$g[0]} ani, fără costuri suplimentare." ); }
		}
		$ret = function_exists( 'mro_retragere_url' ) && mro_activ( 'retragere' ) ? mro_retragere_url() : ''; $zile = mro_activ( 'retragere' ) ? (int) mro_set( 'retragere', 'zile' ) : 14; $est = $o->get_meta( '_mro_livrare_estimata' );
		$s = array();
		$s['Vânzătorul'] = $l( array( '<strong>' . $f( 'denumire' ) . '</strong>' . ( $f( 'cui' ) ? ', CUI ' . $f( 'cui' ) : '' ) . ( $f( 'reg_com' ) ? ', Registrul Comerțului ' . $f( 'reg_com' ) : '' ), $f( 'sediu' ) ? 'Sediul: ' . $f( 'sediu' ) : '', $f( 'telefon' ) ? 'Telefon: ' . $f( 'telefon' ) . ( $f( 'program' ) ? ' (' . $f( 'program' ) . ')' : '' ) : '', 'Email: ' . $f( 'email' ) ) );
		$s['Produsele și prețul'] = $l( $prod ) . '<p>Total de plată, cu TVA și livrare: <strong>' . esc_html( html_entity_decode( wp_strip_all_tags( $o->get_formatted_order_total() ), ENT_QUOTES, 'UTF-8' ) ) . '</strong>. Prețul fiecărui produs, livrarea și taxele sunt în tabelul de mai sus.</p>';
		$s['Plata și livrarea'] = $l( array( 'Plata: ' . esc_html( $o->get_payment_method_title() ?: 'nu e nevoie' ), $o->get_shipping_method() ? 'Livrarea: ' . esc_html( $o->get_shipping_method() ) . ( function_exists( 'mro_ridicare_unde' ) && mro_activ( 'ridicare' ) && mro_e_ridicare( $o ) && mro_ridicare_unde() ? ' (' . esc_html( implode( ', ', mro_ridicare_unde() ) ) . ')' : '' ) . ( $est ? ( mro_e_ridicare( $o ) ? ', gata ' : ', estimată ' ) . esc_html( $est ) : '' ) : '' ) );
		$s['Dreptul de retragere'] = ( 'pj' === $o->get_meta( '_billing_tip' ) ? '<p><strong>Comanda e făcută pe firmă.</strong> Dreptul de retragere și formularul de mai jos sunt pentru consumatori, adică pentru persoanele fizice care cumpără pentru ele, nu pentru firme.</p>' : '' )
			. '<p>Aveți dreptul de a vă retrage din prezentul contract, fără a preciza motivele, în termen de ' . $zile . ' zile. Perioada de retragere expiră după ' . $zile . ' zile începând de la ziua la care intrați dumneavoastră sau o parte terță, alta decât transportatorul, indicată de dumneavoastră, în posesia fizică a produselor sau, dacă sunt livrate separat, a ultimului produs.</p>'
			. "<p>Pentru a vă exercita dreptul de retragere trebuie să ne informați ($cine) cu privire la decizia dumneavoastră de a vă retrage din prezentul contract, utilizând o declarație neechivocă, de exemplu, o scrisoare trimisă prin poștă sau e-mail. În acest scop, puteți folosi modelul de retragere de mai jos; folosirea lui nu este însă obligatorie." . ( $ret ? ' De asemenea, puteți completa și transmite electronic declarația de pe site-ul nostru: ' . $lnk( $ret, mro_set( 'retragere', 'text' ) ) . '. Dacă folosiți această opțiune, vă vom transmite fără întârziere, prin e-mail, confirmarea de primire a cererii de retragere.' : '' ) . ' Pentru a respecta termenul-limită de retragere este suficient să trimiteți comunicarea înainte de expirarea perioadei de retragere.</p>'
			. '<p>Dacă vă retrageți, vom rambursa orice sumă pe care am primit-o de la dumneavoastră, inclusiv costurile livrării, cu excepția costurilor suplimentare determinate de faptul că ați ales altă modalitate de livrare decât cel mai ieftin tip de livrare standard oferit de noi, fără întârzieri nejustificate și, în orice caz, nu mai târziu de 14 zile de la data la care suntem informați cu privire la decizia dumneavoastră. Vom efectua această rambursare folosind aceeași modalitate de plată ca și cea folosită pentru tranzacția inițială, cu excepția cazului în care v-ați exprimat acordul expres pentru o altă modalitate; în orice caz, nu vi se vor percepe comisioane. Putem amâna rambursarea până la data la care primim înapoi produsele sau până la momentul la care ne-ați furnizat dovada că ați trimis înapoi produsele, fiind valabilă data cea mai apropiată.</p>'
			. '<p>Expediați produsele la ' . ( $f( 'retur' ) ?: 'adresa vânzătorului' ) . ', fără întârzieri nejustificate și, în orice caz, în decurs de maximum 14 zile de la data la care ne-ați comunicat retragerea. Va trebui să suportați costul direct al returnării produselor. Sunteți responsabil doar pentru diminuarea valorii produselor care rezultă din manipulări, altele decât cele necesare pentru determinarea naturii, calităților și funcționării produselor.</p>'
			. '<p>Nu se pot returna produsele făcute la comandă sau personalizate și nici cele sigilate din motive de igienă, dacă au fost desfăcute.</p>';
		$s['Formularul-tip de retragere'] = mro_formular_tip( $o );
		$s['Garanția legală de conformitate'] = '<p>' . implode( '</p><p>', array_map( 'esc_html', function_exists( 'mro_garantie_text' ) ? mro_garantie_text() : array( 'Produsele au garanția legală de conformitate de 2 ani.' ) ) ) . '</p>' . ( $garantii ? '<p>' . implode( '</p><p>', $garantii ) . '</p>' : '' );
		$s['Reclamații'] = '<p>Scrie-ne întâi nouă, la ' . $f( 'email' ) . ( $f( 'telefon' ) ? ' sau la ' . $f( 'telefon' ) : '' ) . ', cu numărul comenzii. Dacă nu ajungem la o înțelegere, te poți adresa ANPC (anpc.ro) sau poți folosi gratuit procedura de soluționare alternativă a litigiilor (SAL): ' . $lnk( mro_activ( 'anpc' ) ? mro_set( 'anpc', 'sal' ) : 'https://reclamatiisal.anpc.ro/', 'reclamatiisal.anpc.ro' ) . '.</p>';
		foreach ( array( 'termeni-si-conditii' => 'Termeni și condiții, textul întreg', 'retur-si-rambursare' => 'Retur și rambursare, textul întreg', 'livrare' => 'Livrare, textul întreg' ) as $k => $t ) { $s[ $t ] = mro_text_pagina( $k ); }
		return array_filter( apply_filters( 'mro_contract', $s, $o ) );
	}
	function mro_contract_html( WC_Order $o ): string {
		$h = '<div class="mro-contract" style="margin:32px 0 0;padding:20px 0 0;border-top:1px solid #d9dadf;font-size:13px;line-height:1.5"><h2 style="font-size:18px;margin:0 0 8px">Contractul tău, de păstrat</h2><p>Comanda ' . esc_html( $o->get_order_number() ) . ' din ' . esc_html( wc_format_datetime( $o->get_date_created() ?: new WC_DateTime() ) ) . '. Păstrează acest email: cuprinde tot ce trebuie să știi despre retur, garanție și reclamații.</p>';
		foreach ( mro_contract_sectiuni( $o ) as $t => $x ) { $h .= '<h3 style="font-size:15px;margin:20px 0 6px">' . esc_html( $t ) . '</h3>' . $x; }
		return $h . '</div>';
	}
}
return array(
	'titlu' => 'Confirmarea comenzii, cu textele legale', 'grup' => 'legal',
	'descriere' => 'Primul email despre comandă cuprinde tot ce cere legea: vânzătorul, plata, livrarea, dreptul de retragere cu formularul-tip, garanția, reclamațiile și textul întreg din Termeni, Retur și Livrare. Textele se iau din paginile magazinului.',
	'porneste' => function () {
		// Primul email spre client pune semnul; acelasi email retrimis il cuprinde din nou, urmatoarele nu.
		add_action( 'woocommerce_email_customer_details', function ( $o, $admin, $text, $e = null ) {
			if ( $admin || ! $o instanceof WC_Order || ! $e || ! in_array( $e->id, array( 'customer_on_hold_order', 'customer_processing_order', 'customer_mro_expediata', 'customer_completed_order', 'customer_invoice' ), true ) ) { return; }
			$proba = apply_filters( 'woocommerce_is_email_preview', false ); $pus = $proba ? '' : (string) $o->get_meta( '_mro_contract' ); // phpcs:ignore
			if ( 'customer_invoice' !== $e->id ) { if ( $pus && $pus !== $e->id ) { return; } if ( ! $pus && ! $proba ) { $o->update_meta_data( '_mro_contract', $e->id ); $o->save_meta_data(); } }
			$h = mro_contract_html( $o ); echo $text ? "\n" . mro_html_text( $h ) . "\n" : $h; // phpcs:ignore
		}, 100, 4 ); // dupa adrese
	},
);
