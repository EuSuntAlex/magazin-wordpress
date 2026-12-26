<?php
/** Emailurile unui schimb, cate unul la fiecare pas: cerere, acceptare sau refuz, plecarea produselor noi. Cand in aceeasi cerere sunt si bani de dat, pleaca emailurile returului, cu un rand despre produsele noi. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_schimb_email' ) ) { return; }

function mro_schimb_produse( WC_Order $n ): string { return function_exists( 'mro_retur_ul' ) ? mro_retur_ul( array_map( fn( $i ) => html_entity_decode( wp_strip_all_tags( $i->get_name() ), ENT_QUOTES, 'UTF-8' ) . ' × ' . $i->get_quantity(), array_values( $n->get_items() ) ) ) : ''; }
/** Ce se intampla cu produsele noi, in emailurile de acceptare si de primire. */
function mro_schimb_in_email( array $r ): string {
	$n = mro_schimb_noua( $r ); if ( ! $n || $n->has_status( 'cancelled' ) ) { return ''; } $nr = esc_html( $n->get_order_number() ); $ridica = mro_e_ridicare( $n );
	if ( mro_schimb_asteapta( $n ) ) { return $ridica ? "<p>Ți-am pus deoparte produsele noi, în comanda <strong>$nr</strong>. Le ridici de la noi după ce le primim pe cele vechi.</p>" : "<p>Ți-am pus deoparte produsele noi, în comanda <strong>$nr</strong>. Pleacă după ce le primim pe cele vechi, iar drumul lor îl plătim noi.</p>"; }
	if ( $ridica ) { return "<p>Pregătim produsele noi, în comanda <strong>$nr</strong>. Îți scriem când le poți ridica.</p>"; }
	return mro_schimb_neincheiat( $n ) ? "<p>Produsele noi pleacă acum, în comanda <strong>$nr</strong>. Drumul lor îl plătim noi.</p>" : '<p>Produsele noi pleacă spre tine, în comanda <strong>' . $nr . '</strong>:</p>' . mro_schimb_produse( $n );
}

function mro_schimb_email( WC_Order $o, array $r, string $fel, string $mesaj = '' ): void {
	$nr = esc_html( $o->get_order_number() ); $n = mro_schimb_noua( $r ); $lista = mro_retur_ul( $r['lista'] ?? mro_retur_lista( $o, mro_retur_q( $r ), $r['schimb'] ) ); $buton = mro_buton_email( mro_retur_url( $o ), 'Vezi unde e schimbul' );
	$ridica = $n && mro_e_ridicare( $n ); $nou = $n ? esc_html( $n->get_order_number() ) : '';
	$f = array(
		'inregistrat' => fn() => array( "Am primit cererea de schimb pentru comanda $nr", 'Am primit cererea', "<p>Vrei să schimbi din comanda $nr:</p>$lista<p>Nu trimite încă produsele. Verificăm cererea și îți scriem ce ai de făcut.</p>", $buton ),
		'acceptat'    => fn() => array( "Schimbul din comanda $nr e acceptat", 'Schimbul e acceptat', "<p>Am acceptat schimbul:</p>$lista<p><strong>Ce ai de făcut</strong></p>" . mro_retur_de_facut( $o, $r ) . mro_schimb_in_email( $r ), $buton ),
		'schimbat'    => fn() => $n && ! mro_schimb_plecata( $n ) ? array( $ridica ? "Pregătim comanda $nou" : "Comanda $nou pleacă spre tine", $ridica ? 'Pregătim produsele noi' : 'Produsele noi pleacă spre tine', "<p>Au ajuns la noi produsele vechi. În locul lor primești, în comanda <strong>$nou</strong>:</p>" . mro_schimb_produse( $n ) . ( $ridica ? '<p>Nu ai nimic de plătit. Îți scriem când le poți ridica.</p>' : '<p>Nu ai nimic de plătit. Îți scriem din nou când pleacă coletul.</p>' ), ( $l = mro_schimb_link( $n ) ) ? mro_buton_email( $l, 'Vezi comanda nouă' ) : '' )
			: array( "Schimbul e încheiat, comanda $nr", 'Schimbul e încheiat', "<p>Au ajuns la noi:</p>$lista<p>Schimbul e încheiat, nu mai ai nimic de făcut.</p>", '' ),
		'refuzat'     => fn() => array( "Schimbul din comanda $nr nu a fost acceptat", 'Schimbul nu a fost acceptat', '<p>' . nl2br( esc_html( $r['motiv'] ?? '' ) ) . '</p><p>Dacă ești încă în termenul de retragere, poți cere banii înapoi. Dacă nu ești de acord, răspunde la acest email.</p>', mro_buton_email( mro_retur_url( $o ), 'Cere banii înapoi' ) ),
	)[ $fel ] ?? null; if ( ! $f || ! $o->get_billing_email() ) { return; } list( $sub, $titlu, $h, $jos ) = $f();
	mro_email( $o->get_billing_email(), $sub, $titlu, ( $o->get_billing_first_name() ? '<p>Bună, ' . esc_html( $o->get_billing_first_name() ) . '!</p>' : '' ) . $h . ( $mesaj ? '<p>' . nl2br( esc_html( $mesaj ) ) . '</p>' : '' ) . $jos, array( 'Reply-To: ' . ( mro_firma( 'email' ) ?: get_option( 'admin_email' ) ) ) );
}

/** Magazinul afla de o cerere venita de pe site. La cele cu bani, il anunta WooCommerce. */
function mro_schimb_anunta( WC_Order $o, array $r ): void {
	$nr = esc_html( $o->get_order_number() );
	mro_email( mro_firma( 'email' ) ?: get_option( 'admin_email' ), "Cerere de schimb, comanda $nr", 'Cerere de schimb', "<p>Din comanda $nr, " . esc_html( $o->get_formatted_billing_full_name() ) . ' vrea să schimbe:</p>' . mro_retur_ul( mro_retur_lista( $o, $r['q'], $r['schimb'] ) ) . ( $r['detalii'] ? '<p>„' . nl2br( esc_html( $r['detalii'] ) ) . '”</p>' : '' ) . mro_buton_email( $o->get_edit_order_url(), 'Deschide comanda' ) );
}
