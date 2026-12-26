<?php
/** Unde apare AWB-ul de retur: in emailul de acceptare, pe pagina clientului si in caseta din comanda. Merge si dupa ce opresti functia, pentru retururile care au deja unul. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_awb_retur_urmeaza' ) ) { return; }

function mro_awb_retur_al( array $r ): array { return empty( $r['awb']['nr'] ) ? array() : $r['awb'] + array( 'prin' => '', 'curier' => '', 'pin' => '', 'cost' => 0, 'stare' => '', 'text' => '', 'cand' => 0 ); }

/** Cum trimite clientul coletul: cu codul, din orice easybox, sau cu AWB-ul primit. */
function mro_awb_retur_cum( array $a, array $r ): string {
	$pana = '<strong>' . esc_html( mro_retur_zi( mro_retur_pana( $r ) ) ) . '</strong>'; $nr = '<strong>' . esc_html( $a['nr'] ) . '</strong>';
	if ( $a['pin'] ) { return "Mergi la orice easybox până pe $pana, introdu pe ecran codul <strong>" . esc_html( $a['pin'] ) . '</strong> și pune coletul în sertar. Nu ai nevoie de etichetă.'; }
	return $a['curier'] ? "Trimite coletul până pe $pana prin " . esc_html( $a['curier'] ) . ", cu AWB-ul $nr. Scrie numărul pe colet." : "Trimite coletul până pe $pana, cu AWB-ul $nr. Scrie numărul pe colet.";
}

/** Randurile din emailul de acceptare: cum trimite coletul si cine plateste drumul. */
function mro_awb_retur_de_facut( array $l, WC_Order $o, array $r ): array {
	$a = mro_awb_retur_al( $r ); if ( ! $a ) { return $l; } $scade = (int) ( $r['scade'][0] ?? 0 ); $l['trimite'] = mro_awb_retur_cum( $a, $r );
	$l['plata'] = $scade ? 'Drumul costă <strong>' . esc_html( mro_lei( $scade / 100, $o->get_currency() ) ) . '</strong>, pe care îi scădem din banii înapoi, dacă nu am greșit noi sau produsul nu are un defect. Dacă preferi, trimite coletul altfel, pe costul tău, la: ' . esc_html( mro_retur_adresa() ) . '.' : 'Drumul îl plătim noi.'; return $l;
}

/** Pe pagina clientului: cum trimite coletul, apoi unde a ajuns. */
function mro_awb_retur_stare_html( string $h, WC_Order $o, array $r ): string {
	$a = mro_awb_retur_al( $r ); if ( ! $a || 'acceptat' !== $r['pas'] ) { return $h; }
	if ( 'drum' === $a['stare'] ) { return "$h<p>Coletul e pe drum spre noi, cu AWB-ul <strong>" . esc_html( $a['nr'] ) . '</strong>.</p>'; }
	return "$h<p>" . ( 'sosit' === $a['stare'] ? 'Coletul a ajuns la noi. Îl verificăm și îți scriem.' : mro_awb_retur_cum( $a, $r ) ) . '</p>';
}

/** In comanda, cat timp astepti coletul. */
function mro_awb_retur_caseta( WC_Order $o, array $r ): void {
	$a = mro_awb_retur_al( $r ); if ( ! $a ) { return; } $sd = 'sameday' === $a['prin'];
	echo '<p>AWB de retur: <strong>' . ( $sd ? '<a href="' . esc_url( 'https://sameday.ro/#awb=' . rawurlencode( $a['nr'] ) ) . '" target="_blank" rel="noopener">' . esc_html( $a['nr'] ) . '</a>' : esc_html( $a['nr'] ) ) . '</strong>' . ( $a['curier'] ? ', ' . esc_html( $a['curier'] ) : '' ) . '. ' . ( $a['pin'] ? 'Codul clientului pentru easybox: <strong>' . esc_html( $a['pin'] ) . '</strong>. ' : '' ) . ( $a['cost'] ? 'Costă ' . esc_html( mro_lei( $a['cost'] / 100 ) ) . ' la Sameday. ' : '' )
		. ( $a['text'] ? '<br><span class="mro-r-nota">' . esc_html( rtrim( $a['text'], '. ' ) . ( $a['cand'] ? ', ' . wp_date( 'j M, H:i', $a['cand'] ) : '' ) ) . '</span>' : ( $sd ? '<br><span class="mro-r-nota">Clientul nu a lăsat încă coletul.</span>' : '' ) ) . '</p>'; // phpcs:ignore
}

/** Semnul de pe comanda (asteapta, drum, problema, sosit) tine pasul cu returul. Un retur inchis inainte sa plece coletul isi sterge AWB-ul. */
function mro_awb_retur_dupa_salvare( WC_Order $o, array $r ): void {
	$a = mro_awb_retur_al( $r ); $s = $a && 'sameday' === $a['prin'] && 'acceptat' === $r['pas'] ? ( $a['stare'] ?: 'asteapta' ) : ''; $era = (string) $o->get_meta( '_mro_awb_retur' );
	if ( $s !== $era ) { if ( $s ) { $o->update_meta_data( '_mro_awb_retur', $s ); } else { $o->delete_meta_data( '_mro_awb_retur' ); } $o->save(); }
	if ( $a && 'sameday' === $a['prin'] && ! $a['stare'] && in_array( $r['pas'], array( 'refuzat', 'renuntat' ), true ) && ! $r['pri'] ) { mro_awb_retur_sterge( $o, $a['nr'] ); }
}

function mro_awb_retur_urmeaza(): void {
	if ( ! function_exists( 'mro_retururi' ) ) { return; }
	add_filter( 'mro_retur_de_facut', 'mro_awb_retur_de_facut', 10, 3 ); add_filter( 'mro_retur_stare_jos', 'mro_awb_retur_stare_html', 10, 3 );
	add_action( 'mro_retur_in_asteptare', 'mro_awb_retur_caseta', 10, 2 ); add_action( 'mro_retur_salvat', 'mro_awb_retur_dupa_salvare', 20, 2 );
}
