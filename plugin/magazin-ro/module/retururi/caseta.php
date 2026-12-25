<?php
/** Caseta „Retur” din comanda: ce a cerut clientul, pana cand, si butonul pasului urmator. Restul comenzii se salveaza odata cu el. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_retur_caseta' ) ) { return; }

/** Comenzile in care un retur are sens: au plecat, au fost livrate sau asteapta la noi. */
function mro_retur_se_poate( WC_Order $o ): bool { return $o->has_status( array( 'on-hold', 'processing', 'expediata', 'completed', 'refuzata', 'returnata' ) ) && mro_retur_ramase( $o ); }

/** Cererea a venit la timp? Termenul curge de la livrare; la o comanda inca nelivrata, clientul se poate retrage oricand. */
function mro_retur_la_timp( WC_Order $o, array $r ): array {
	$d = $o->get_date_completed(); $z = (int) mro_set( 'retragere', 'zile', 14 ); if ( ! $d ) { return array( true, 'Comanda nu e încă livrată, deci cererea e la timp.' ); }
	$n = max( 0, (int) floor( ( $r['cerut'] - $d->getTimestamp() ) / DAY_IN_SECONDS ) ); $t = 'Livrată pe ' . mro_retur_zi( $d->getTimestamp() ) . ', cerut ' . ( $n ? 'după ' . mro_cate( $n, 'zi', 'zile' ) : 'în aceeași zi' );
	return $n <= $z ? array( true, "$t: în termenul de $z zile." ) : array( false, "$t: a trecut termenul de $z zile. Poți refuza sau poți accepta oricum." );
}

function mro_retur_caseta( WC_Order $o ): void {
	$r = mro_retur_deschis( $o ); $e = 'esc_html'; $gata = array_filter( mro_retururi( $o ), fn( $x ) => ! $r || $x['nr'] !== $r['nr'] );
	echo '<style>#mro-retur .mro-r-rand{display:flex;flex-wrap:wrap;align-items:center;gap:6px 16px;padding:9px 0;border-top:1px solid #ececee}#mro-retur .mro-r-rand>span:first-child{flex:1 1 220px;font-weight:500}#mro-retur .mro-r-rand input[type=number]{width:64px}#mro-retur .mro-r-total{font-size:15px}#mro-retur .mro-r-nota{color:#50575e}#mro-retur .mro-r-rau{color:#b32d2e}#mro-retur .mro-r-camp{display:block;margin:12px 0}#mro-retur .mro-r-camp>span{display:block;margin-bottom:4px;font-weight:500}#mro-retur .mro-r-camp input[type=text],#mro-retur .mro-r-camp textarea{width:100%;max-width:520px}#mro-retur .mro-r-pasi{display:flex;flex-wrap:wrap;gap:4px 18px;margin:0 0 12px;padding:0;list-style:none;color:#787c82}#mro-retur .mro-r-pasi li{margin:0}#mro-retur .mro-r-pasi .acum{color:#1d2327;font-weight:600}#mro-retur summary{cursor:pointer;color:#2271b1;margin:12px 0 4px}#mro-retur .mro-r-iban{font:15px/1.5 Consolas,Monaco,monospace;background:#f6f7f7;padding:4px 8px;display:inline-block;overflow-wrap:anywhere}#mro-retur .mro-r-butoane{display:flex;flex-wrap:wrap;gap:8px;margin:14px 0 4px}@media(max-width:782px){#mro-retur .button{min-height:40px}#mro-retur .mro-r-rand input[type=number]{width:76px}}</style>';
	$camp = fn( $n, $t, $h ) => '<label class="mro-r-camp"><span>' . $t . '</span>' . $h . '</label>'; $but = fn( $v, $t, $c = 'button-primary', $intreaba = '' ) => '<button type="submit" class="button ' . $c . '" name="mro_retur[fa]" value="' . $v . '"' . ( $intreaba ? ' data-intreaba="' . esc_attr( $intreaba ) . '"' : '' ) . '>' . $t . '</button>';
	$refuza = fn( $t ) => '<details><summary>' . $t . '</summary>' . $camp( 'motiv', 'Motivul (clientul îl primește pe email)', '<textarea name="mro_retur[motiv]" rows="2"></textarea>' ) . '<p>' . $but( 'refuza', $t, '', 'Închizi returul fără să dai banii înapoi și îi scrii clientului motivul?' ) . '</p></details>';
	$numar = fn( $id, $v, $max, $et ) => '<label><span class="screen-reader-text">' . $et . '</span><input type="number" name="mro_retur[n][' . (int) $id . ']" value="' . (int) $v . '" min="0" max="' . (int) $max . '" step="1"> buc.</label>'; $nume = fn( $id ) => $e( ( $i = $o->get_item( $id ) ) ? wp_strip_all_tags( $i->get_name() ) : 'Produs scos din comandă' );
	if ( $r ) {
		$pana = mro_retur_pana( $r ); $zile = (int) ceil( ( $pana - time() ) / DAY_IN_SECONDS ) - 1; list( $bun, $timp ) = mro_retur_la_timp( $o, $r ); $ram = mro_retur_ramase( $o ); $plata = (bool) $o->get_date_paid();
		echo '<input type="hidden" name="mro_retur[nr]" value="' . (int) $r['nr'] . '"><input type="hidden" name="mro_retur[pas]" value="' . esc_attr( $r['pas'] ) . '"><ol class="mro-r-pasi">'; foreach ( array( 'cerut' => '1. Verifici cererea', 'acceptat' => '2. Primești produsele', 'primit' => '3. Dai banii înapoi' ) as $k => $t ) { echo '<li' . ( $k === $r['pas'] ? ' class="acum" aria-current="step"' : '' ) . '>' . $t . '</li>'; } echo '</ol>'; // phpcs:ignore
		echo '<p><strong>Cerut pe ' . $e( mro_retur_zi( $r['cerut'] ) ) . '</strong>, ' . ( 'site' === $r['prin'] ? 'de pe site' : 'înregistrat de tine' ) . '. ' . ( $plata ? 'Banii înapoi până pe <strong' . ( $zile < 3 ? ' class="mro-r-rau"' : '' ) . '>' . $e( mro_retur_zi( $pana ) ) . '</strong> ' . ( $zile < 0 ? '<span class="mro-r-rau">(termenul a trecut)</span>' : '(' . ( $zile ? 'mai ' . ( 1 === $zile ? 'e o zi' : 'sunt ' . mro_cate( $zile, 'zi', 'zile' ) ) : 'azi e ultima zi' ) . ')' ) . '.' : 'Nu s-a încasat nimic pentru comanda asta.' ) . '</p>'; // phpcs:ignore
		if ( 'primit' !== $r['pas'] ) { echo '<p class="' . ( $bun ? 'mro-r-nota' : 'mro-r-rau' ) . '">' . $e( $timp ) . '</p>'; } // phpcs:ignore
		if ( $r['detalii'] ) { echo '<p>Clientul a scris: „' . nl2br( $e( $r['detalii'] ) ) . '”</p>'; } // phpcs:ignore
		if ( ! $o->get_billing_email() ) { echo '<p class="mro-r-nota">Comanda nu are email, deci clientul nu primește nimic. Anunță-l la telefon.</p>'; }
		if ( 'cerut' === $r['pas'] ) {
			foreach ( $r['q'] as $id => $n ) { echo '<div class="mro-r-rand"><span>' . $nume( $id ) . '</span><span class="mro-r-nota">cerut: ' . (int) $n . '</span>' . $numar( $id, min( $n, $ram[ $id ] ?? 0 ), $ram[ $id ] ?? 0, 'Câte accepți' ) . '</div>'; } // phpcs:ignore
			if ( $o->has_status( array( 'on-hold', 'processing' ) ) ) { $nu = mro_retur_neplecata( $o ); echo '<p><label><input type="radio" name="mro_retur[plecat]" value="0"' . checked( $nu, true, false ) . '> Coletul e încă la mine, îl opresc</label><br><label><input type="radio" name="mro_retur[plecat]" value="1"' . checked( $nu, false, false ) . '> Coletul a plecat deja</label></p>'; }
			echo $camp( 'mesaj', 'Mesaj pentru client (opțional)', '<textarea name="mro_retur[mesaj]" rows="2"></textarea>' ), '<p class="mro-r-butoane">', $but( 'accepta', 'Acceptă returul' ), '</p><p class="mro-r-nota">Clientul primește pe email adresa de retur, termenul și ce pune în colet.</p>', $refuza( 'Refuză returul' ); // phpcs:ignore
		} elseif ( 'acceptat' === $r['pas'] ) {
			foreach ( $r['acc'] as $id => $n ) { echo '<div class="mro-r-rand"><span>' . $nume( $id ) . '</span><span class="mro-r-nota">acceptat: ' . (int) $n . '</span>' . $numar( $id, $n, $ram[ $id ] ?? 0, 'Câte au ajuns' ) . '<label><input type="checkbox" name="mro_retur[stoc][' . (int) $id . ']" value="1" checked> înapoi în stoc</label></div>'; } // phpcs:ignore
			echo '<p class="mro-r-nota">Scrie câte bucăți au ajuns. Debifează stocul la un produs care nu se mai poate vinde.</p><p class="mro-r-butoane">', $but( 'primeste', 'Am primit produsele' ), '</p>', $refuza( 'Închide fără bani înapoi' ); // phpcs:ignore
		} else { mro_retur_caseta_bani( $o, $r, $camp, $but, $refuza, $nume ); }
	}
	if ( $gata ) {
		echo '<ul>'; foreach ( $gata as $x ) { $q = implode( ', ', $x['lista'] ?? mro_retur_lista( $o, $x['pri'] ?: ( $x['acc'] ?: $x['q'] ) ) ); echo '<li><strong>' . $e( mro_retur_zi( $x['cerut'] ) ) . '</strong>: ' . $e( $q ) . '. ' . $e( 'platit' === $x['pas'] ? 'Ai dat înapoi ' . mro_lei( ( $x['suma'] ?? 0 ) / 100 ) . ' ' . str_replace( 'cu care ai plătit', 'clientului', mro_retur_unde( $o, $x ) ) . '.' : ( 'refuzat' === $x['pas'] ? 'Închis fără bani înapoi: ' . ( $x['motiv'] ?? '' ) : 'Închis, nu era nimic de dat înapoi.' ) ) . '</li>'; } echo '</ul>'; // phpcs:ignore
	}
	if ( ! $r && mro_retur_se_poate( $o ) ) {
		echo '<details' . ( $gata ? '' : ' class="mro-r-nou"' ) . '><summary>Înregistrează un retur cerut la telefon, pe email sau pe hârtie</summary>'; foreach ( mro_retur_ramase( $o ) as $id => $n ) { echo '<div class="mro-r-rand"><span>' . $nume( $id ) . '</span><span class="mro-r-nota">cumpărat: ' . (int) $n . '</span>' . $numar( $id, 0, $n, 'Câte se întorc' ) . '</div>'; } // phpcs:ignore
		echo $camp( 'data', 'Când ți-a cerut', '<input type="date" name="mro_retur[data]" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '" max="' . esc_attr( wp_date( 'Y-m-d' ) ) . '">' ); // phpcs:ignore
		if ( mro_retur_cere_iban( $o ) ) { echo mro_retur_camp_iban( $o, $camp ); } // phpcs:ignore
		echo $o->get_billing_email() ? '<p><label><input type="checkbox" name="mro_retur[email]" value="1" checked> Trimite-i clientului o confirmare pe email</label></p>' : '', '<p class="mro-r-butoane">', $but( 'inregistreaza', 'Înregistrează returul', '' ), '</p></details>'; // phpcs:ignore
	}
	if ( $r || mro_retur_se_poate( $o ) ) { mro_retur_script(); } elseif ( ! $gata ) { echo '<p>Comanda nu are produse de returnat.</p>'; }
}
function mro_retur_camp_iban( WC_Order $o, callable $camp ): string { return $camp( 'iban', 'IBAN-ul clientului', '<input type="text" name="mro_retur[iban]" placeholder="RO00 AAAA 0000 0000 0000 0000" autocomplete="off" spellcheck="false">' ) . $camp( 'titular', 'Titularul contului', '<input type="text" name="mro_retur[titular]" value="' . esc_attr( $o->get_billing_company() ?: $o->get_formatted_billing_full_name() ) . '" autocomplete="off">' ); }

/** Pasul banilor: cat, de ce mai putin, unde. */
function mro_retur_caseta_bani( WC_Order $o, array $r, callable $camp, callable $but, callable $refuza, callable $nume ): void {
	$e = 'esc_html'; $s = mro_retur_socoteala( $o, $r['pri'] ); $cu = $s['tot'] || mro_set( 'retururi', 'livrare' ); $cadou = mro_retur_card_cadou( $o, $r['pri'] ); $auto = mro_retur_automat( $o ); $cale = mro_retur_cale( $o ); $fara = mro_retur_suma( $s, false ); $tot = mro_retur_suma( $s, true );
	foreach ( $r['pri'] as $id => $n ) { echo '<div class="mro-r-rand"><span>' . $nume( $id ) . ' × ' . (int) $n . '</span><span>' . $e( mro_lei( ( $s['produse'][ $id ] ?? 0 ) / 100 ) ) . '</span></div>'; } // phpcs:ignore
	if ( ! mro_retur_ai_voie() ) { echo '<p class="mro-r-nota">Banii îi dă înapoi cine are dreptul ăsta. Tu ai terminat aici: returul e deja în lista lui „De făcut azi”.</p>'; return; }
	if ( $tot > $fara ) { echo '<div class="mro-r-rand"><span><label><input type="checkbox" name="mro_retur[livrare]" value="1"' . checked( $cu, true, false ) . '> Dă înapoi și livrarea, cu taxele ei</label></span><span>' . $e( mro_lei( ( $tot - $fara ) / 100 ) ) . '</span></div>'; } // phpcs:ignore
	echo '<div class="mro-r-rand"><span><label for="mro-r-minus">Scade din sumă, dacă produsul arată folosit</label></span><input type="text" inputmode="decimal" id="mro-r-minus" name="mro_retur[minus]" size="7" placeholder="0"> lei</div><div data-daca-minus hidden>', $camp( 'motiv_minus', 'De ce scazi (clientul vede motivul)', '<input type="text" name="mro_retur[motiv_minus]">' ), '</div>'; // phpcs:ignore
	echo '<p class="mro-r-total"><strong>De dat înapoi: <span data-suma data-fara="' . (int) $fara . '" data-tot="' . (int) $tot . '">' . $e( mro_lei( ( $cu ? $tot : $fara ) / 100 ) ) . '</span></strong>' . ( $cadou ? ' și ' . $e( mro_lei( $cadou / 100 ) ) . ', care se întorc singuri pe cardul cadou' : '' ) . '</p>'; // phpcs:ignore
	if ( $o->get_meta( '_mro_carduri' ) ) { echo '<p class="mro-r-rau">Comanda are carduri cadou trimise: ' . $e( implode( ', ', (array) $o->get_meta( '_mro_carduri' ) ) ) . '. Dacă se returnează cardul, șterge întâi codul din Cupoane.</p>'; } // phpcs:ignore
	if ( $auto ) {
		echo '<p><label><input type="radio" name="mro_retur[prin]" value="card" checked> Magazinul dă banii înapoi pe card, prin ' . $e( wc_get_payment_gateway_by_order( $o )->get_method_title() ?: $o->get_payment_method_title() ) . '</label><br><label><input type="radio" name="mro_retur[prin]" value="mana"> I-am dat eu, altfel</label></p><p class="mro-r-butoane">', $but( 'plateste', 'Dă banii înapoi', 'button-primary', 'Dai înapoi {suma}. Continui?' ), '</p>'; // phpcs:ignore
	} else {
		if ( 'card' === $cale ) { echo '<p>Plata a venit prin ' . $e( $o->get_payment_method_title() ) . ', care nu primește rambursări de aici. Dă banii înapoi din contul tău de la procesator, apoi apasă butonul.</p>'; } // phpcs:ignore
		elseif ( $r['iban'] ) { echo '<p>Trimite banii din aplicația băncii, apoi apasă butonul.</p><p><span class="mro-r-iban">' . $e( mro_retur_iban_scris( $r['iban'] ) ) . '</span> <button type="button" class="button" data-copiaza="' . esc_attr( $r['iban'] ) . '">Copiază</button><br>' . $e( $r['titular'] ) . '<br><span class="mro-r-nota">Detaliile plății: retur comanda ' . $e( $o->get_order_number() ) . '</span></p>'; } // phpcs:ignore
		else { echo mro_retur_camp_iban( $o, $camp ); if ( 'bacs' === $o->get_payment_method() ) { echo '<p class="mro-r-nota">Clientul nu a scris un IBAN, deci banii se întorc în contul din care a plătit. Îl vezi în extrasul tău de cont.</p>'; } elseif ( $o->get_billing_email() ) { echo '<p class="mro-r-nota">Clientul nu a scris încă IBAN-ul. I l-am cerut pe email. ', $but( 'cere_iban', 'Cere-l din nou', 'button-link' ), '</p>'; } } // phpcs:ignore
		echo '<p class="mro-r-butoane">', $but( 'plateste', 'Am trimis banii', 'button-primary', 'Ai trimis deja {suma} clientului? Returul se închide, iar clientul primește email.' ), '</p>'; // phpcs:ignore
	}
	echo $refuza( 'Închide fără bani înapoi' ); // phpcs:ignore
}

function mro_retur_script(): void {
	echo '<script>(function(c){if(!c)return;const s=c.querySelector("[data-suma]"),l=c.querySelector("[name=\'mro_retur[livrare]\']"),m=c.querySelector("#mro-r-minus"),d=c.querySelector("[data-daca-minus]"),f=b=>new Intl.NumberFormat("ro-RO",{minimumFractionDigits:b%100?2:0,maximumFractionDigits:2}).format(b/100)+" lei";
function suma(){if(!s)return;const x=Math.round((parseFloat((m.value||"0").replace(",","."))||0)*100);s.textContent=f(Math.max(0,(l&&l.checked||!l?+s.dataset.tot:+s.dataset.fara)-x));d.hidden=x<=0}
c.addEventListener("input",suma);c.addEventListener("change",suma);suma();
c.addEventListener("click",e=>{const b=e.target.closest("[data-intreaba]"),k=e.target.closest("[data-copiaza]");if(b&&!confirm(b.dataset.intreaba.replace("{suma}",s?s.textContent:"")))e.preventDefault();if(k){navigator.clipboard&&navigator.clipboard.writeText(k.dataset.copiaza).then(()=>{k.textContent="Copiat"})}});
})(document.getElementById("mro-retur"))</script>';
}

/** Butonul apasat in caseta. Comanda s-a salvat deja; eroarea apare sus, in pagina. */
function mro_retur_din_caseta( int $id ): void {
	$x = isset( $_POST['mro_retur'] ) && is_array( $_POST['mro_retur'] ) ? wp_unslash( $_POST['mro_retur'] ) : array(); $fa = sanitize_key( $x['fa'] ?? '' ); $o = $fa ? wc_get_order( $id ) : null; if ( ! $o ) { return; } // phpcs:ignore
	$r = mro_retur_deschis( $o );
	if ( 'primit' === ( $r['pas'] ?? '' ) && 'inregistreaza' !== $fa && ! mro_retur_ai_voie() ) { $e = new WP_Error( 'retur', 'Nu ai dreptul să dai bani înapoi. Îi dă cine administrează magazinul.' ); }
	elseif ( 'inregistreaza' === $fa ) { $e = mro_retur_inregistreaza( $o, $x ); }
	elseif ( ! $r || (int) ( $x['nr'] ?? 0 ) !== $r['nr'] || ( $x['pas'] ?? '' ) !== $r['pas'] ) { $e = new WP_Error( 'retur', 'Returul s-a schimbat între timp. Uită-te la starea lui și încearcă din nou.' ); }
	else {
		$e = match ( "$fa|{$r['pas']}" ) {
			'accepta|cerut' => mro_retur_accepta( $o, $r, $x ), 'primeste|acceptat' => mro_retur_primeste( $o, $r, $x ), 'plateste|primit' => mro_retur_plateste( $o, $r, $x ), 'refuza|cerut', 'refuza|acceptat', 'refuza|primit' => mro_retur_refuza( $o, $r, $x ),
			'cere_iban|primit', 'cere_iban|acceptat' => mro_retur_cere_din_nou( $o, $r ), default => new WP_Error( 'retur', 'Butonul nu se potrivește cu pasul returului. Reîncarcă pagina.' ),
		};
	}
	if ( is_wp_error( $e ) && class_exists( 'WC_Admin_Meta_Boxes' ) ) { WC_Admin_Meta_Boxes::add_error( $e->get_error_message() ); }
}
function mro_retur_cere_din_nou( WC_Order $o, array $r ): bool { mro_retur_email( $o, $r, 'primit' === $r['pas'] ? 'primit' : 'acceptat' ); $o->add_order_note( 'Retur: i-am cerut din nou clientului IBAN-ul.', 0, true ); return true; }
