<?php
/**
 * Ce se poate personaliza la un produs. Campurile stau pe produs ca text, cate unul pe rand, ca sa se poata completa si din fisierul de import:
 * „fel | nume | pret in plus | obligatoriu | limita sau optiunile | ajutor”. In panou se scriu intr-un formular, nu asa.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_pers_campuri' ) ) { return; }

/** Felurile de campuri: [numele din panou, ce inseamna limita, limita obisnuita, cea mai mare]. */
function mro_pers_feluri(): array {
	return array(
		'text'  => array( 'Text scurt: un nume, o dată', 'Cel mult (semne)', 40, 200 ),
		'mesaj' => array( 'Text lung: un mesaj, instrucțiuni', 'Cel mult (semne)', 300, 2000 ),
		'alege' => array( 'Alegere dintr-o listă', '', 0, 0 ),
		'poza'  => array( 'Poză', 'Latura mică, cel puțin (pixeli)', 0, 10000 ),
	);
}
/** „Argintiu +10” => [Argintiu, 10]. Semnul plus are un spatiu inainte, ca „Set 2+1” sa ramana intreg. */
function mro_pers_optiune( string $t ): array { return preg_match( '/^(.*\S)\s+\+\s*(\d[\d.,]*)\s*(?:lei)?$/u', trim( $t ), $m ) ? array( $m[1], max( 0.0, (float) mro_numar( $m[2] ) ) ) : array( trim( $t ), 0.0 ); }

/** Campurile scrise intr-un text: [id => [id, tip, nume, pret, cere, max, optiuni, ajutor]]. Id-ul vine din nume, deci ramane acelasi cand le schimbi ordinea. */
function mro_pers_din_text( string $t ): array {
	$l = array(); $f = mro_pers_feluri();
	foreach ( preg_split( '/\R/u', $t ) ?: array() as $r ) {
		$x = array_map( 'trim', explode( '|', $r, 6 ) ) + array_fill( 0, 6, '' ); $tip = mb_strtolower( remove_accents( $x[0] ) ); $id = 'c' . substr( md5( "$tip|$x[1]" ), 0, 7 ); if ( ! isset( $f[ $tip ] ) || '' === $x[1] || isset( $l[ $id ] ) ) { continue; }
		$opt = array(); if ( 'alege' === $tip ) { foreach ( array_filter( array_map( 'trim', explode( ';', $x[4] ) ) ) as $o ) { $o = mro_pers_optiune( $o ); $opt[ $o[0] ] = $o[1]; } if ( ! $opt ) { continue; } }
		$cere = in_array( mb_strtolower( $x[3] ), array( 'da', '1', 'obligatoriu' ), true ); $max = 'alege' === $tip ? 0 : (int) preg_replace( '/\D/', '', $x[4] );
		// Un camp obligatoriu nu are pret in plus: pretul afisat al produsului nu s-ar putea obtine niciodata.
		$l[ $id ] = array( 'id' => $id, 'tip' => $tip, 'nume' => $x[1], 'pret' => $cere || 'alege' === $tip ? 0.0 : max( 0.0, (float) mro_numar( $x[2] ) ), 'cere' => $cere, 'max' => min( $max ?: $f[ $tip ][2], $f[ $tip ][3] ), 'optiuni' => $opt, 'ajutor' => $x[5] );
	}
	return $l;
}
/** Campurile unui produs; variantele le au pe ale produsului lor. */
function mro_pers_campuri( WC_Product $p ): array {
	static $tinute = array(); $t = (string) get_post_meta( $p->get_parent_id() ?: $p->get_id(), '_mro_pers', true ); return '' === $t ? array() : ( $tinute[ $t ] ??= mro_pers_din_text( $t ) );
}
/** Are macar un camp fara care nu se poate comanda? */
function mro_pers_cere( WC_Product $p ): bool { return (bool) array_filter( mro_pers_campuri( $p ), fn( $c ) => $c['cere'] ); }
/** Doar textul si poza clientului fac produsul unic. O alegere din lista magazinului nu scoate dreptul de retur. */
function mro_pers_unic( string $tip ): bool { return 'alege' !== $tip; }

/** Randurile din panou, inapoi in text. */
function mro_pers_in_text( array $randuri ): string {
	$c = fn( $x ) => trim( preg_replace( '/\s+/u', ' ', str_replace( '|', '/', sanitize_text_field( is_scalar( $x ) ? (string) $x : '' ) ) ) ); $l = array();
	foreach ( $randuri as $x ) {
		if ( ! is_array( $x ) || '' === $c( $x['nume'] ?? '' ) ) { continue; } $tip = $c( $x['tip'] ?? '' );
		$lim = 'alege' === $tip ? implode( '; ', array_filter( array_map( fn( $o ) => str_replace( ';', ',', $c( $o ) ), preg_split( '/\R/u', is_scalar( $x['optiuni'] ?? '' ) ? (string) $x['optiuni'] : '' ) ) ) ) : $c( $x['max'] ?? '' );
		$l[] = implode( ' | ', array( $tip, $c( $x['nume'] ), 'alege' === $tip ? '' : $c( $x['pret'] ?? '' ), empty( $x['cere'] ) ? 'nu' : 'da', $lim, $c( $x['ajutor'] ?? '' ) ) );
	}
	return implode( "\n", $l );
}

/** Fila din panou: cate o caseta pentru fiecare camp, cu butoane de adaugat, mutat si sters. */
function mro_pers_fila(): void {
	global $product_object; $l = $product_object ? array_values( mro_pers_campuri( $product_object ) ) : array(); $gol = array( 'tip' => 'text', 'nume' => '', 'pret' => 0.0, 'cere' => false, 'max' => 0, 'optiuni' => array(), 'ajutor' => '' );
	echo '<div id="mro_pers" class="panel woocommerce_options_panel hidden"><div class="options_group"><p class="form-field" style="padding-left:12px!important">Ce completează clientul pe pagina produsului. Dacă scrie un text sau trimite o poză, produsul nu se mai poate returna, iar clientul vede asta înainte să comande. O alegere din lista ta nu scoate dreptul de retur.</p><input type="hidden" name="mro_pers_da" value="1"><div data-mro-pc>';
	foreach ( $l as $i => $c ) { mro_pers_caseta( $i, $c ); }
	echo '</div><template data-mro-pc-nou>'; mro_pers_caseta( 'NR', $gol ); echo '</template><p class="form-field" style="padding-left:12px!important"><button type="button" class="button" data-mro-pc-pune>Adaugă un câmp</button></p></div></div>';
	echo '<style>.mro-pc{margin:12px;padding:12px;border:1px solid #c3c4c7;display:grid;gap:10px;grid-template-columns:repeat(auto-fit,minmax(210px,1fr))}.mro-pc label{float:none!important;width:auto!important;margin:0!important;display:block}.mro-pc label>span{display:block;margin-bottom:3px}.mro-pc input:not([type=checkbox]),.mro-pc select,.mro-pc textarea{width:100%!important;float:none!important}.mro-pc .lat{grid-column:1/-1}.mro-pc input[type=checkbox]{margin:0 6px 0 0!important;float:none!important}.mro-pc [data-sterge]{line-height:2.4;margin-left:8px;float:none!important}.mro-pc:not(.mro-pc~.mro-pc) [data-sus]{display:none}.mro-pc:not(.mro-pc~.mro-pc) [data-sterge]{margin-left:0}.mro-pc [hidden]{display:none!important}</style>';
	echo '<script>(function(){const p=document.getElementById("mro_pers");if(!p)return;const l=p.querySelector("[data-mro-pc]"),sablon=p.querySelector("[data-mro-pc-nou]");let n=l.children.length;
const arata=c=>{const t=c.querySelector("[data-tip]").value,cere=c.querySelector("[data-cere]").checked,m=c.querySelector("[data-max]"),pr=c.querySelector("[data-pret]");c.querySelector("[data-optiuni]").hidden=t!=="alege";m.hidden=t==="alege";m.firstElementChild.textContent=t==="poza"?m.dataset.poza:m.dataset.text;pr.hidden=t==="alege"||cere;c.querySelector("[data-fara-pret]").hidden=t==="alege"||!cere};
[...l.children].forEach(arata);p.addEventListener("change",e=>{const c=e.target.closest(".mro-pc");if(c)arata(c)});
p.addEventListener("click",e=>{const b=e.target.closest("button");if(!b)return;if(b.dataset.mroPcPune!==undefined){l.insertAdjacentHTML("beforeend",sablon.innerHTML.replaceAll("NR",n++));const c=l.lastElementChild;arata(c);c.querySelector("[data-nume]").focus();return}const c=b.closest(".mro-pc");if(!c)return;if(b.dataset.sterge!==undefined)c.remove();if(b.dataset.sus!==undefined&&c.previousElementSibling){c.previousElementSibling.before(c);b.focus()}})})()</script>';
}
/** @param int|string $i */
function mro_pers_caseta( $i, array $c ): void {
	$n = "mro_pers_c[$i]"; $o = array(); foreach ( $c['optiuni'] as $k => $v ) { $o[] = $k . ( $v ? ' +' . wc_format_localized_decimal( $v ) : '' ); } $f = mro_pers_feluri();
	echo '<div class="mro-pc"><label><span>Ce cere</span><select name="' . esc_attr( "{$n}[tip]" ) . '" data-tip>'; foreach ( $f as $k => $x ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $k, $c['tip'], false ) . '>' . esc_html( $x[0] ) . '</option>'; } echo '</select></label>'
		. '<label><span>Numele câmpului, pentru client</span><input type="text" name="' . esc_attr( "{$n}[nume]" ) . '" value="' . esc_attr( $c['nume'] ) . '" maxlength="80" placeholder="Textul gravat" data-nume></label>'
		. '<label data-max data-text="' . esc_attr( $f['text'][1] ) . '" data-poza="' . esc_attr( $f['poza'][1] ) . '"><span>' . esc_html( $f[ $c['tip'] ][1] ) . '</span><input type="text" inputmode="numeric" name="' . esc_attr( "{$n}[max]" ) . '" value="' . esc_attr( $c['max'] ?: '' ) . '"></label>'
		. '<label data-pret><span>Preț în plus (lei, cu TVA)</span><input type="text" inputmode="decimal" name="' . esc_attr( "{$n}[pret]" ) . '" value="' . esc_attr( $c['pret'] ? wc_format_localized_decimal( $c['pret'] ) : '' ) . '"></label>'
		. '<label class="lat" data-optiuni><span>Opțiunile, câte una pe rând. Dacă una costă în plus, scrie la sfârșit prețul: Argintiu +10</span><textarea rows="4" style="height:auto" name="' . esc_attr( "{$n}[optiuni]" ) . '">' . esc_textarea( implode( "\n", $o ) ) . '</textarea></label>'
		. '<label class="lat"><span>Lămurire sub câmp (opțional)</span><input type="text" name="' . esc_attr( "{$n}[ajutor]" ) . '" value="' . esc_attr( $c['ajutor'] ) . '" maxlength="200"></label>'
		. '<label><input type="checkbox" name="' . esc_attr( "{$n}[cere]" ) . '" value="1"' . checked( $c['cere'], true, false ) . ' data-cere>Obligatoriu</label><span data-fara-pret>Cât costă munca se pune în prețul produsului.</span>'
		. '<span class="lat"><button type="button" class="button" data-sus>Mută mai sus</button> <button type="button" class="button-link button-link-delete" data-sterge>Șterge câmpul</button></span></div>';
}
