<?php
/** Emailurile returului, cate unul la fiecare pas. Banii dati inapoi sunt anuntati in emailul de rambursare al WooCommerce, ca sa nu plece doua. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_retur_email' ) ) { return; }

function mro_retur_ul( array $l ): string { return '<ul><li>' . implode( '</li><li>', array_map( 'esc_html', $l ) ) . '</li></ul>'; }

/** Cat si cum primeste inapoi. La un retur partial, pretul produselor; suma finala o hotaraste magazinul dupa ce le vede. */
function mro_retur_cat( WC_Order $o, array $r, array $q ): string {
	$s = mro_retur_socoteala( $o, $q ); $suma = mro_retur_suma( $s, $s['tot'] || mro_set( 'retururi', 'livrare' ) ); $suma = max( 0, $suma - (int) ( $r['scade'][0] ?? 0 ) ); $c = mro_retur_card_cadou( $o, $q ); $pana = mro_retur_zi( mro_retur_pana( $r ) );
	$x = array_filter( array( $suma ? '<strong>' . esc_html( mro_lei( $suma / 100, $o->get_currency() ) ) . '</strong> ' . esc_html( mro_retur_unde( $o, $r ) ) : '', $c ? '<strong>' . esc_html( mro_lei( $c / 100, $o->get_currency() ) ) . '</strong> înapoi pe cardul cadou' : '' ) ); return $x ? 'Primești ' . implode( ' și ', $x ) . ", cel târziu pe $pana." : '';
}

/** Ce are clientul de facut cu coletul, rand cu rand. Functia „AWB de retur” schimba felul in care il trimite. */
function mro_retur_de_facut( WC_Order $o, array $r ): string {
	return '<ul><li>' . implode( '</li><li>', array_filter( (array) apply_filters( 'mro_retur_de_facut', array(
		'pregatire' => esc_html( mro_set( 'retururi', 'pregatire' ) ), 'hartie' => 'Pune în colet o hârtie cu numărul comenzii: <strong>' . esc_html( $o->get_order_number() ) . '</strong>.',
		'trimite'   => 'Trimite coletul până pe <strong>' . esc_html( mro_retur_zi( mro_retur_pana( $r ) ) ) . '</strong> la: ' . esc_html( mro_retur_adresa() ) . '.', 'plata' => 'Trimiterea o plătești tu, dacă nu am greșit noi sau produsul nu are un defect.',
	), $o, $r ) ) ) . '</li></ul>';
}
function mro_retur_adresa(): string { return implode( ', ', array_filter( array( mro_firma( 'denumire' ), mro_firma( 'retur' ), mro_firma( 'telefon' ) ? mro_tradu( 'telefon' ) . ' ' . mro_firma( 'telefon' ) : '' ) ) ); }

function mro_retur_email( WC_Order $o, array $r, string $fel, string $mesaj = '' ): void { mro_in_limba( mro_limba_comenzii( $o ), fn() => mro_retur_email_scrie( $o, $r, $fel, $mesaj ) ); }
function mro_retur_email_scrie( WC_Order $o, array $r, string $fel, string $mesaj ): void {
	$catre = $o->get_billing_email(); if ( ! $catre ) { return; } if ( mro_retur_doar_schimb( $r ) ) { mro_schimb_email( $o, $r, $fel, $mesaj ); return; } $schimb = ! empty( $r['schimb'] ) && function_exists( 'mro_schimb_in_email' ) ? mro_schimb_in_email( $r ) : '';
	$nr = esc_html( $o->get_order_number() ); $q = mro_retur_q( $r ); $lista = mro_retur_ul( $r['lista'] ?? mro_retur_lista( $o, $q, $r['schimb'] ?? array() ) ); $cat = 'refuzat' === $fel || 'inregistrat' === $fel ? '' : mro_retur_cat( $o, $r, mro_retur_pe_bani( $r, $q ) );
	$buton = mro_buton_email( mro_retur_url( $o ), 'Vezi unde e returul' ); $iban = ! $r['iban'] && mro_retur_cere_iban( $o ) && 'cod' === $o->get_payment_method();
	if ( $iban ) { $cat .= ' Ca să îți putem trimite banii, avem nevoie de IBAN-ul tău.'; $buton = mro_buton_email( mro_retur_url( $o ), 'Scrie IBAN-ul' ); }
	list( $sub, $titlu, $h ) = array(
		'inregistrat' => fn() => array( "Am înregistrat returul comenzii $nr", 'Am înregistrat returul', '<p>Am notat pe ' . esc_html( mro_retur_zi( $r['cerut'] ) ) . " că vrei să returnezi din comanda $nr:</p>$lista<p>Îți scriem din nou după ce o verificăm.</p>" ),
		'acceptat' => fn() => array( "Returul comenzii $nr e acceptat", 'Returul e acceptat', "<p>Am acceptat returul pentru:</p>$lista<p><strong>Ce ai de făcut</strong></p>" . mro_retur_de_facut( $o, $r ) . $schimb . ( $cat ? "<p>$cat Putem aștepta până primim produsele sau dovada că le-ai trimis.</p>" : '' ) ),
		'oprit' => fn() => array( "Returul comenzii $nr e acceptat", 'Am oprit comanda', "<p>Produsele nu au plecat de la noi, deci nu ai nimic de trimis înapoi:</p>$lista" . ( $cat ? "<p>$cat</p>" : '' ) ),
		'anulat' => fn() => array( "Comanda $nr e anulată", 'Comanda e anulată', "<p>Am anulat comanda $nr, așa cum ne-ai cerut. Nu ai plătit nimic, deci nu e nimic de dat înapoi.</p>" ),
		'scos' => fn() => array( "Am schimbat comanda $nr", 'Am schimbat comanda', "<p>Am scos din comandă:</p>$lista<p>Restul pleacă la tine. Totalul nou este <strong>" . esc_html( mro_lei( (float) $o->get_total(), $o->get_currency() ) ) . '</strong>.</p>' ),
		'primit' => fn() => array( "Am primit produsele din comanda $nr", 'Am primit produsele', "<p>Au ajuns la noi:</p>$lista$schimb" . ( $cat ? "<p>$cat</p>" : '' ) ),
		'refuzat' => fn() => array( "Returul comenzii $nr nu a fost acceptat", 'Returul nu a fost acceptat', '<p>' . nl2br( esc_html( $r['motiv'] ?? '' ) ) . '</p><p>Dacă nu ești de acord, răspunde la acest email.</p>' ),
	)[ $fel ]();
	if ( in_array( $fel, array( 'anulat', 'scos', 'refuzat' ), true ) ) { $buton = ''; }
	mro_email( $catre, $sub, $titlu, ( $o->get_billing_first_name() ? '<p>Bună, ' . esc_html( $o->get_billing_first_name() ) . '!</p>' : '' ) . $h . ( $mesaj ? '<p>' . nl2br( esc_html( $mesaj ) ) . '</p>' : '' ) . $buton, array( 'Reply-To: ' . ( mro_firma( 'email' ) ?: get_option( 'admin_email' ) ) ) );
}

/** Ce scrie in emailul de rambursare: pentru ce, cat, unde au ajuns banii si, daca e cazul, de ce sunt mai putini. */
function mro_retur_dat_text( WC_Order $o, bool $text = false ): string {
	$r = mro_retur_acum(); if ( ! $r ) { return ''; } $lei = fn( $b ) => mro_lei( $b / 100, $o->get_currency() );
	$l = array_filter( array( $r['suma'] ? 'Am trimis ' . $lei( $r['suma'] ) . ' ' . mro_retur_unde( $o, $r ) . '.' . ( array( 'cont' => ' Banii ajung în una, două zile lucrătoare.', 'credit' => ' Banca îți închide creditul sau îți micșorează ratele.' )[ $r['bani'] ] ?? ' Banca îi arată în câteva zile.' ) : '', $r['cadou'] ? 'Am pus ' . $lei( $r['cadou'] ) . ' înapoi pe cardul cadou.' : '', $r['minus'] ? 'Am reținut ' . $lei( $r['minus'] ) . ": {$r['motiv']}." : '' ) );
	$p = mro_retur_lista( $o, mro_retur_pe_bani( $r, $r['pri'] ) ); return $text ? 'Produsele returnate: ' . implode( ', ', $p ) . "\n" . implode( "\n", $l ) . "\n\n" : '<p>' . esc_html( implode( ' ', $l ) ) . '</p><p>Produsele returnate:</p>' . mro_retur_ul( $p );
}
