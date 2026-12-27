<?php
/** Temele ghidului si pagina lui. */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_ghid_teme' ) ) { return; }

/** Temele potrivite omului care citeste: slug => [titlu, pasi, de stiut, [adresa butonului, textul lui]]. */
function mro_ghid_teme(): array {
	$a = fn( string $u, string $t ) => '<a href="' . esc_url( str_starts_with( $u, '#' ) ? $u : admin_url( $u ) ) . '">' . $t . '</a>'; $l = array();
	$sameday = function_exists( 'mro_sameday_cont' ) && mro_activ( 'sameday' ) && mro_sameday_e() && mro_sameday_cont(); $stari = mro_activ( 'stari-comanda' ); $awb = mro_activ( 'awb' ); $liste = mro_activ( 'lista-pregatire' ); $facturi = function_exists( 'mro_facturi_merg' ) && mro_activ( 'facturi' ) && mro_facturi_merg(); $ridicare = function_exists( 'mro_ridicare_exista' ) && mro_activ( 'ridicare' ) && mro_ridicare_exista();
	$bani = ! ( function_exists( 'mro_angajat_fara_bani' ) && mro_activ( 'angajati' ) ) || ! mro_angajat_fara_bani(); $produse = current_user_can( 'edit_products' ); $sef = current_user_can( 'manage_woocommerce' ); $comenzi = 'admin.php?page=wc-orders'; $legati = array_filter( mro_curieri_legati(), fn( $c ) => $c->e() && $c->cont() ); $singur = ( $sameday || $legati ) && $stari && mro_set( 'stari-comanda', 'sameday' ); $tbi = function_exists( 'mro_tbi_e' ) && mro_activ( 'rate' ) && mro_set( 'rate', 'tbi' );
	$emag = function_exists( 'mro_emag_pornit' ) && mro_activ( 'emag' ) && mro_emag_pornit();

	$l['comanda'] = array( 'Pregătești o comandă', array(
		'De pregătit sunt comenzile <b>În procesare</b>. Cele <b>În așteptare</b> își așteaptă banii prin transfer: când îi vezi în cont, treci comanda în <b>În procesare</b>.' . ( $tbi ? ' Pe cele în rate nu le muta: ' . $a( '#ghid-rate', 'trec singure' ) . ' când răspunde banca.' : '' ),
		$liste ? 'Bifează comenzile. În <b>Acțiuni în masă</b> alege <b>Listă de cules (total pe produse)</b> și apasă <b>Aplică</b>: vezi câte bucăți iei din fiecare produs.' : 'Deschide comanda: vezi produsele, adresa și ce a scris clientul.',
		$liste ? 'La fel, <b>Listă de pregătire (pe comenzi)</b> îți dă o foaie pentru fiecare colet, cu adresa, produsele, mesajul de cadou și ce a scris clientul.' : '',
		'Pune produsele în cutie și ' . $a( '#ghid-awb', 'fă AWB-ul' ) . '.' . ( $facturi ? ( mro_set( 'facturi', 'trimite' ) ? ' Factura nu o pui în colet: clientul o primește pe email.' : ' Factura e în comandă, în caseta <b>Factura</b>.' ) : '' ),
		$singur ? 'După ce curierul ia coletul, comanda trece singură în <b>Expediată</b>, iar la livrare în <b>Finalizată</b>.' : ( $stari ? ( $awb ? 'Când scrii AWB-ul, comanda trece în <b>Expediată</b>.' : 'După ce curierul ia coletul, treci comanda în <b>Expediată</b>.' ) . ' După ce ajunge la client, treci-o tu în <b>Finalizată</b>.' : 'După ce curierul ia coletul, treci comanda în <b>Finalizată</b>.' ),
	), array( 'Lipsește ceva din comandă? La <b>Note comandă</b> scrii o <b>Notă privată</b>, pentru colegi, sau o <b>Notă publică pentru client</b>, care îi ajunge pe email.' ), array( "$comenzi&status=wc-processing", 'Deschide comenzile de pregătit' ) );

	$alt = 'Trimiți cu alt curier? Fă AWB-ul în contul tău de la el, apoi scrie-l în comandă, la <b>Trimiți cu alt curier? Scrie AWB-ul aici</b>.';
	$l['awb'] = $sameday ? array( 'Faci un AWB', array(
		'Deschide comanda și apasă <b>Generează AWB</b>.', 'Verifică greutatea, numărul de colete și suma de la <b>Ramburs</b>: pe asta o cere curierul la ușă. La o comandă plătită deja, e 0. Apoi apasă iar <b>Generează AWB</b>.', 'Apasă <b>Descarcă eticheta</b>, tipărește-o și lipește-o pe colet.',
	), array( 'Ai mai multe colete? Bifează comenzile în listă și apasă <b>Generează AWB pentru comenzile alese</b>.', 'Ai greșit ceva? Înainte să vină curierul, apasă <b>Șterge AWB-ul</b> și fă altul.', $awb ? $alt : '' ), array( "$comenzi&status=wc-processing", 'Deschide comenzile de pregătit' ) )
	: array( 'Faci un AWB', array(
		'Fă AWB-ul în contul tău de la curier. La plata ramburs, suma de încasat e totalul comenzii; la o comandă plătită deja, e 0.', 'Tipărește eticheta și lipește-o pe colet.',
		$awb ? 'Deschide comanda. La <b>Expediere</b> alege curierul și scrie numărul la <b>AWB (se trimite clientului la salvare)</b>.' : 'Deschide comanda. La <b>Note comandă</b> alege <b>Notă publică pentru client</b>, scrie curierul și numărul AWB, apoi apasă <b>Adaugă</b>.',
		$awb ? 'Apasă <b>Actualizează</b>. ' . ( $stari ? 'Comanda trece în <b>Expediată</b>, iar clientul' : 'Clientul' ) . ' primește pe email linkul de urmărire.' : '',
	), array( $awb ? 'Scrie AWB-ul abia când coletul e gata: clientul e anunțat imediat.' : '' ), array( "$comenzi&status=wc-processing", 'Deschide comenzile de pregătit' ) );
	// Ceilalti curieri legati la magazin. Cand Sameday lipseste, pasii primului dintre ei tin locul celor de mai sus.
	foreach ( $legati as $c ) { if ( ! $sameday && $c === reset( $legati ) ) { $l['awb'][1] = array_merge( array( ( count( $legati ) > 1 ? "La comenzile cu $c->nume: " . lcfirst( $c->ghid()[0] ) : $c->ghid()[0] ) ), array_slice( $c->ghid(), 1 ) ); $l['awb'][2] = $awb ? array( $alt ) : array(); } else { $l['awb'][2][] = "La comenzile cu $c->nume: " . lcfirst( implode( ' ', $c->ghid() ) ); } }
	if ( $ridicare ) { $l['awb'][2][] = 'Comenzile cu ' . $a( '#ghid-ridicare', 'ridicare personală' ) . ' nu au nevoie de AWB.'; }

	$storno = $facturi ? 'Factura de stornare se face singură.' : ''; $parte = 'Vrei să dai înapoi doar o parte din bani, fără retur? În comandă, sub produse, apasă <b>Rambursează</b>.';
	if ( mro_activ( 'retururi' ) ) {
		$l['bani'] = array( 'Dai banii înapoi', array(
			'Cererea apare în <b>De făcut azi</b>, pe prima pagină, și în comandă, în caseta <b>Retur</b>. Dacă ți-a cerut-o la telefon, deschizi tu comanda și alegi <b>Înregistrează un retur cerut la telefon, pe email sau pe hârtie</b>.', 'Verifică ce vrea să întoarcă și apasă <b>Acceptă returul</b>. Clientul primește pe email adresa la care trimite.', 'Când ajunge coletul, scrie câte bucăți au venit. Debifează <b>înapoi în stoc</b> la un produs care nu se mai poate vinde, apoi apasă <b>Am primit produsele</b>.',
			$bani ? 'Verifică suma. La plata cu cardul, butonul <b>Dă banii înapoi</b> o trimite pe card. Altfel, trimite banii din aplicația băncii, în IBAN-ul arătat, apoi apasă <b>Am trimis banii</b>.' : 'Tu ai terminat. Banii îi dă înapoi cine administrează magazinul: returul e deja în lista lui.',
		), array( 'Caseta îți arată și până când trebuie dați banii.',
			function_exists( 'mro_schimb_merge' ) && mro_schimb_merge() ? 'Vrea altă mărime sau altă culoare în loc de bani? Butonul e <b>Acceptă schimbul</b>. Magazinul face singur comanda cu produsele noi, iar tu o pregătești ' . ( 'acum' === mro_set( 'schimb-produs', 'cand' ) ? 'imediat.' : 'după ce le primești pe cele vechi.' ) : '',
			function_exists( 'mro_awb_retur_serviciu' ) && mro_activ( 'awb-retur' ) ? 'Vrei să îi dai tu AWB-ul de retur? Înainte să accepți, ' . ( mro_awb_retur_serviciu() ? 'bifează <b>Fă AWB-ul prin Sameday</b>: clientul primește un cod și lasă coletul în orice easybox.' : 'deschide <b>AWB de retur făcut de tine</b> și scrie numărul lui.' ) : '',
			$bani ? $storno : '', $bani ? $parte : '' ), array( $comenzi, 'Deschide comenzile' ) );
	} else {
		$l['bani'] = array( 'Dai banii înapoi', $bani ? array(
			'Deschide comanda și, sub produse, apasă <b>Rambursează</b>.', 'Scrie câte bucăți se întorc. Lasă bifat <b>Reaprovizionează articolele rambursate</b> dacă le mai poți vinde.', 'La plata cu cardul, alege butonul care are numele procesatorului: trimite el banii pe card. Altfel, trimite întâi banii din aplicația băncii, apoi apasă butonul „manual”.',
		) : array( 'La <b>Note comandă</b> scrie o <b>Notă privată</b>: ce produse s-au întors și în ce stare sunt.', 'Banii îi dă înapoi cine administrează magazinul. Spune-i că returul a ajuns.' ), array( $bani ? $storno : '' ), array( $comenzi, 'Deschide comenzile' ) );
	}

	if ( $tbi ) {
		$l['rate'] = array( 'Clientul plătește în rate, prin tbi bank', array(
			'Cât timp banca nu a răspuns, comanda stă în <b>În așteptare</b>, cu produsele puse deoparte. Nu trimite nimic încă.', 'Când aprobă creditul, comanda trece singură în <b>În procesare</b>. De aici o pregătești ca pe oricare.', 'Dacă nu îl aprobă, comanda devine <b>Eșuată</b>, produsele revin în stoc, iar clientul primește un link ca să plătească altfel.',
			$bani && mro_activ( 'retururi' ) ? 'La un retur, clientului nu îi trimiți tu bani. Spune-le celor de la tbi bank cu cât scade creditul, apoi apasă <b>Am anunțat tbi bank</b> în caseta <b>Retur</b>.' : '',
		), array( 'Banca s-a răzgândit după ce comanda a pornit? O găsești în <b>De făcut azi</b>, iar pe ea scrie ce ai de făcut.' ), array( "$comenzi&status=wc-on-hold", 'Deschide comenzile care așteaptă' ) );
	}

	if ( $emag && mro_set( 'emag', 'comenzi' ) ) {
		$l['emag'] = array( 'Vine o comandă de pe eMAG', array(
			'Intră singură în lista de comenzi, cu numele clientului și „eMAG” lângă el. O pregătești ca pe oricare.',
			$awb ? 'Deschide comanda. La <b>Expediere</b> verifică greutatea și numărul de colete, apoi apasă <b>Generează AWB</b>. Curierul și suma de încasat le știe eMAG.' : 'AWB-ul îl faci din contul de vânzător.', $awb ? 'Apasă <b>Printează eticheta</b> și lipește-o pe colet. La mai multe comenzi, bifează-le în listă și alege <b>eMAG: generează AWB-urile</b>, apoi <b>eMAG: printează etichetele</b>.' : '',
			$facturi && mro_set( 'emag', 'factura' ) ? 'Factura ajunge singură în comanda de pe eMAG.' : 'Factura o încarci în comandă, din contul de vânzător.',
		), array( 'Nu o poți trimite? Deschide comanda și, în caseta <b>eMAG</b>, alege motivul și apasă <b>Anulează comanda</b>. Se anulează și acolo.', 'Clientul vrea alt produs, altă adresă sau banii înapoi? Toate se fac din contul de vânzător, iar schimbările ajung singure aici.', 'Ce ai de verificat apare în <b>De făcut azi</b>.' ), array( "$comenzi&mro_lista=emag-toate", 'Deschide comenzile de pe eMAG' ) );
	}

	if ( $ridicare ) {
		$l['ridicare'] = array( 'Clientul vine după comandă', array( 'Pregătește produsele ca la orice comandă, dar fără AWB.', 'Deschide comanda și apasă <b>E gata, anunță clientul</b>. Primește pe email adresa, programul și ziua până la care îi păstrezi produsele.', 'După ce le ia, treci comanda în <b>Finalizată</b>.' ), array( 'Comenzile neluate la timp apar în <b>De făcut azi</b>.' ), array() );
	}
	if ( mro_activ( 'comanda-telefonica' ) ) {
		$l['telefon'] = array( 'Scrii o comandă primită la telefon', array(
			'În lista de comenzi, apasă <b>Adaugă comandă</b>.', 'La <b>Facturare</b>, apasă <b>Editează</b> și scrie numele, telefonul, emailul și adresa.', 'Apasă <b>Adaugă un element (elemente)</b>, apoi <b>Adaugă produs(e)</b> și caută produsul.', 'La <b>Livrare și plată</b> alege curierul și plata. Transportul și taxa de ramburs intră singure în total.', 'Pune starea <b>În procesare</b> și apasă <b>Creează</b>. Clientul primește comanda pe email.',
		), array(), array( "$comenzi&action=new", 'Scrie o comandă nouă' ) );
	}
	if ( mro_activ( 'comenzi-duble' ) && (float) mro_set( 'comenzi-duble', 'ore' ) > 0 ) {
		$l['duble'] = array( 'Același client a comandat de două ori', array(
			'Deschide una dintre comenzi. În caseta <b>Altă comandă a clientului</b> vezi ce are în cealaltă și cât fac împreună.', 'Apasă <b>Unește</b>: toate produsele trec în comanda deschisă, iar clientul primește un email cu totalul nou.', 'Dacă una e plătită deja, butonul e <b>Pune-le în același colet</b>. Rămân două comenzi, cu un singur AWB.',
		), array( 'După ce le unești, nu le mai poți despărți. Dacă trebuie să plece separat, apasă <b>Sunt comenzi diferite, nu mă mai întreba</b>.' ), array( "$comenzi&mro_lista=duble", 'Deschide comenzile duble' ) );
	}
	if ( $stari ) {
		$refuz = function_exists( 'mro_refuz_prag' ) && mro_activ( 'colete-refuzate' ) ? mro_refuz_prag() : 0; $dupa = 1 === $refuz ? 'După un colet refuzat' : "După $refuz colete refuzate";
		$l['refuzat'] = array( 'Clientul nu a primit coletul', array(
			$singur ? 'Comanda trece singură în <b>Refuzată</b>, iar când coletul e înapoi la tine, în <b>Returnată</b>.' : 'Treci comanda în <b>Refuzată</b>. Când coletul e înapoi la tine, treci-o în <b>Returnată</b>.', 'Produsele revin în stoc abia la <b>Returnată</b>. Verifică-le: dacă unul s-a stricat pe drum, scade-l tu din stoc.',
			$refuz && $sef ? "$dupa, plata la livrare dispare pentru acel telefon. Dacă a greșit curierul, deschide pagina de mai jos și apasă <b>Nu-l pune la socoteală</b>." : '',
		), array( $refuz && ! $sef ? "$dupa, plata la livrare dispare pentru acel telefon. Dacă a greșit curierul, spune-i celui care administrează magazinul." : '' ), $refuz && $sef ? array( 'admin.php?page=mro-colete-refuzate', 'Deschide coletele refuzate' ) : array( "$comenzi&status=wc-refuzata", 'Deschide comenzile refuzate' ) );
	}

	if ( $produse ) {
		$tva = wc_tax_enabled() && wc_prices_include_tax() ? ', cu TVA' : ''; $prod = mro_activ( 'siguranta-produs' ); $fise = array_map( fn( $f ) => '<b>' . $f['fila'] . '</b>', array_values( array_filter( mro_fise(), fn( $f ) => $f['lipsa'] ) ) );
		$l['produs'] = array( 'Adaugi un produs', array(
			'Scrie numele, apoi descrierea: din ce e făcut, cât e de mare, cum se îngrijește.', 'La <b>Imagine produs</b> pui poza principală, iar la <b>Galerie cu produse</b> pe celelalte.', "La <b>Date produs</b>, în <b>Generale</b>, scrie <b>Preț obișnuit</b>, în lei$tva.",
			'În <b>Inventar</b> bifează <b>Urmărește cantitatea din stoc pentru acest produs</b> și scrie câte ai. În <b>Livrare</b> scrie greutatea și dimensiunile' . ( array_filter( mro_curieri_legati(), fn( $c ) => $c->e() ) ? ': după ele magazinul știe dacă încape la un punct de ridicare.' : ( mro_activ( 'sameday' ) ? ': după ele magazinul știe dacă încape la easybox.' : '.' ) ),
			$prod ? 'În <b>Producător și siguranță</b> scrie producătorul' . ( mro_set( 'siguranta-produs', 'producator' ) ? ', dacă e altul decât cel obișnuit.' : ': legea îl cere la orice produs vândut online.' ) : '', $fise ? 'În ' . implode( ', ', $fise ) . ' scrie ce e pe ambalaj. Ce lipsește vezi la „Verificare”, în meniul Magazin.' : '', 'Alege categoria și apasă <b>Publică</b>.',
		), array( 'Are mărimi sau culori? La <b>Date produs</b> alege <b>Produse variabile</b>. În <b>Atribute</b> adaugă, de exemplu, Culoare, cu valorile ei, bifează <b>Folosite pentru variații</b> și apasă <b>Salvează atributele</b>. Apoi, în <b>Variații</b>, apasă <b>Generează variații</b> și pune prețul și stocul la fiecare.' ), array( 'post-new.php?post_type=product', 'Adaugă un produs' ) );
		$l['pret'] = array( 'Schimbi un preț sau un stoc', array(
			'Deschide produsul. Prețul e în <b>Generale</b>, la <b>Preț obișnuit</b>, iar stocul în <b>Inventar</b>, la <b>Cantitate</b>. La un produs cu mărimi sau culori, deschide <b>Variații</b>: fiecare are prețul și stocul ei.', 'Pentru o reducere, scrie <b>Preț promoțional</b>. Cu <b>Programează</b> alegi din ce zi până în ce zi ține.', 'Apasă <b>Actualizează</b>.',
		), array( mro_activ( 'pret-30-zile' ) ? 'Procentul reducerii se socotește de la cel mai mic preț din ultimele 30 de zile, cum cere legea. Dacă prețul nou nu e mai mic decât acela, produsul nu apare ca redus.' : '' ), array( 'edit.php?post_type=product', 'Deschide produsele' ) );
		if ( $emag ) {
			$l['emag-produs'] = array( 'Pui un produs pe eMAG', array(
				$sef ? 'O singură dată pentru fiecare categorie din magazin: în Magazin > eMAG > ' . $a( 'admin.php?page=mro-emag&ce=categorii', 'Categorii' ) . ' alege în ce categorie eMAG merge și ce caracteristici are.' : '', 'Deschide produsul. În fila <b>eMAG</b> alege „Da” la <b>Se vinde pe eMAG</b>. Dacă vrei acolo alt preț decât în magazin, scrie-l la <b>Preț pe eMAG</b>.', 'Apasă <b>Actualizează</b>. În câteva minute, tot acolo scrie cum stă: dacă e la verificare, dacă se vinde sau ce îi lipsește.',
			), array( 'Pentru mai multe deodată, bifează-le în lista de produse și alege <b>Pune pe eMAG</b>.', 'Prețul și stocul le schimbi doar în magazin. Pe eMAG ajung singure, în câteva minute.' ), $sef ? array( 'admin.php?page=mro-emag', 'Vezi produsele de pe eMAG' ) : array( 'edit.php?post_type=product', 'Deschide produsele' ) );
		}
		if ( mro_activ( 'personalizare' ) ) {
			$l['personalizat'] = array( 'Vinzi un produs cu text sau poză de la client', array(
				'Deschide produsul. La <b>Date produs</b>, în <b>Personalizare</b>, apasă <b>Adaugă un câmp</b>.', 'Alege ce ceri: un text, o alegere din lista ta sau o poză. Scrie numele câmpului, cum îl vede clientul, și prețul în plus, dacă are.', 'Apasă <b>Actualizează</b>. Pe pagina produsului apare caseta de completat.', 'Când vine o comandă, textul și poza sunt în ea, sub numele produsului. Lângă poză e linkul din care o descarci întreagă.',
			), array( 'Cu text sau poză, produsul nu se mai poate returna, iar clientul vede asta înainte să comande. O alegere din listă, ca o culoare, nu îi ia dreptul de retur.' ), array( 'edit.php?post_type=product', 'Deschide produsele' ) );
		}
		if ( mro_activ( 'import-excel' ) && current_user_can( 'import' ) ) {
			$l['import'] = array( 'Aduci produse din Excel', array(
				'Fă tabelul cu câte un produs pe rând și cu numele coloanelor sus: Cod, Denumire, Preț, Stoc, Categorie. Pe pagina de import e un model de descărcat.', 'Alege fișierul și apasă <b>Continuă</b>. Vezi ce e în fiecare coloană; cele cu nume obișnuite sunt deja alese.', 'Pornește importul și așteaptă până spune că e gata.',
			), array( 'Vrei să schimbi produse pe care le ai deja? Bifează <b>Actualizează produsele existente</b> înainte de <b>Continuă</b>. Fără bifă, ele rămân cum sunt.' ), array( 'edit.php?post_type=product&page=product_importer', 'Importă produse' ) );
		}
	}
	if ( $sef && mro_activ( 'cerere-oferta' ) ) {
		$l['oferta'] = array( 'Răspunzi la o cerere de ofertă', array(
			'Cererea apare în <b>De făcut azi</b>, pe prima pagină. O deschizi de acolo sau din pagina de mai jos.', 'Scrie prețul pe bucată la fiecare produs. Dacă dai aceeași reducere la tot, scrie-o la <b>Reducere la toate, din prețul din magazin (%)</b> și apasă <b>Pune</b>.',
			'Alege transportul și ziua până la care ții prețurile. La <b>Mesaj pentru client</b> scrii ce mai trebuie să știe. Apoi apasă <b>Trimite oferta pe email</b>.', 'Clientul acceptă din linkul primit și comandă ca de obicei, cu prețurile tale. Comanda intră în listă, cu numărul ofertei pe ea.',
		), array( 'A acceptat la telefon? Apasă <b>Fă comanda acum</b>: comanda se face cu prețurile din ofertă și așteaptă plata.', 'Vrei să schimbi un preț după ce ai trimis-o? Deschide cererea, schimbă-l și trimite din nou. Linkul clientului rămâne același.' ), array( 'admin.php?page=mro-oferte', 'Deschide cererile de ofertă' ) );
	}
	if ( $sef && mro_activ( 'preturi-firme' ) ) {
		$cer = (bool) mro_set( 'preturi-firme', 'cerere' );
		$l['firme'] = array( 'Dai prețuri de firmă unui client', $cer ? array(
			'Cererea firmei apare în <b>De făcut azi</b>. În pagina de mai jos vezi CUI-ul ei și ce a găsit magazinul la ANAF.', 'La <b>Îi dau prețurile pentru</b> alege tipul de client și apasă <b>Acceptă</b>. Clientul primește un email și își vede prețurile de cum intră în cont.', 'Nu vrei? Scrie de ce, dacă e cazul, și apasă <b>Refuză</b>.',
		) : array( 'Clientul trebuie să aibă cont în magazin.', 'Deschide pagina de mai jos. La <b>Adaugă un client</b> scrie emailul contului, alege tipul și apasă <b>Adaugă</b>. Își vede prețurile de cum intră în cont.' ),
		array( $cer ? 'Nu a cerut nimic, dar are cont? La <b>Adaugă un client</b> scrie emailul contului și alege tipul.' : '', 'Reducerile se scriu o singură dată, pe tip de client: apasă <b>Schimbă regulile</b>. Un produs poate avea și un preț al lui, scris pe produs, în <b>Generale</b>.', mro_activ( 'comanda-telefonica' ) ? 'La o comandă scrisă de tine, alege întâi clientul, apoi produsele: intră direct cu prețurile lui.' : '' ), array( 'admin.php?page=mro-firme', 'Deschide clienții firme' ) );
	}
	if ( $sef && mro_activ( 'furnizori' ) ) {
		$l['furnizor'] = array( 'Iei prețurile și stocul de la furnizor', array(
			'Scrie numele furnizorului, încarcă lista lui, în Excel sau CSV, și apasă <b>Mai departe</b>.', 'Alege ce e în fiecare coloană. La <b>Adaosul meu, în %</b> scrii cât pui peste prețul de cumpărare; lăsat gol, prețurile tale nu se schimbă.', 'Apasă <b>Vezi ce se schimbă</b>. Dacă lista e bună, apasă <b>Aplică în magazin</b>.',
		), array( 'Data viitoare încarci doar fișierul nou: coloanele se țin minte. Dacă furnizorul are un link fix, magazinul îl poate aduce singur, în fiecare noapte.' ), array( 'admin.php?page=mro-furnizori', 'Deschide furnizorii' ) );
	}
	if ( $sef && mro_activ( 'redirectionari' ) ) {
		$l['adrese'] = array( 'Repari un link care nu mai merge', array(
			'Deschide redirecționările. Sus sunt adresele pe care le caută lumea și nu mai există.', 'Scrie la fiecare unde să ducă: adresa nouă, codul produsului sau numele lui. Dacă propunerea de sub câmp e bună, apasă pe ea.', 'Apasă <b>Salvează</b>. Cine intră pe adresa veche ajunge direct acolo.',
		), array(), array( 'admin.php?page=mro-redirectionari', 'Deschide redirecționările' ) );
	}
	if ( $sef && mro_activ( 'borderou-ramburs' ) ) {
		$l['ramburs'] = array( 'Verifici banii de la curier', array(
			'Ia borderoul de ramburs din contul tău de la curier, în Excel sau CSV.', 'Deschide pagina de mai jos, alege fișierul și apasă <b>Verifică fișierul</b>. Vezi ce comenzi sunt în el, înainte să se scrie ceva.', 'Apasă butonul cu numărul de comenzi găsite. Fiecare comandă ține minte în ce zi i-au venit banii.',
			'La <b>Livrate, fără bani de la curier</b> rămân cele pentru care nu ai primit nimic. Apasă <b>Descarcă lista pentru curier</b> și trimite-i-o: are AWB-urile și sumele, fără numele clienților.',
		), array( 'Ai văzut banii direct în extrasul de cont? Bifează comenzile, alege ziua și apasă <b>Au venit banii pentru cele bifate</b>.' ), array( 'admin.php?page=mro-borderou', 'Deschide banii de la curier' ) );
	}
	if ( $sef && mro_activ( 'raport-contabil' ) ) {
		$l['contabil'] = array( 'Trimiți cifrele lunii la contabil', array(
			'Alege luna și apasă <b>Arată</b>.', 'Dacă apare și caseta „De verificat”, repară întâi comenzile din ea: nu au factură sau TVA-ul nu se potrivește cu suma.', 'Apasă <b>Descarcă pentru contabil</b> și trimite-i fișierul. Are fiecare comandă și fiecare retur, cu CUI-ul, TVA-ul pe cote și felul plății.',
		), array( $facturi ? 'Luna se poate socoti după data facturii sau după data încasării. Întreabă contabilul de care are nevoie.' : '' ), array( 'admin.php?page=mro-raport-contabil', 'Deschide raportul' ) );
	}
	if ( $sef && mro_activ( 'profit' ) ) {
		$l['profit'] = array( 'Vezi cât ai câștigat', array(
			'Scrie prețul de achiziție în pagina produsului, lângă cel de vânzare. Clienții nu îl văd.', mro_activ( 'import-excel' ) && current_user_can( 'import' ) ? 'Ai multe produse? Fă un Excel cu coloanele „Cod” și „Preț de achiziție” și ' . $a( 'edit.php?post_type=product&page=product_importer', 'importă-l' ) . ', cu <b>Actualizează produsele existente</b> bifat.' : '', 'Deschide profitul, alege luna și apasă <b>Arată</b>. Vezi ce ți-a rămas după ce scazi marfa, în total și la fiecare produs.',
		), array( 'Un produs fără preț de achiziție nu intră în profit. Dacă nu te-a costat nimic, scrie 0,01.', 'La o comandă rambursată toată, marfa se socotește întoarsă la tine.' ), array( 'admin.php?page=mro-profit', 'Deschide profitul' ) );
	}

	if ( $sef && function_exists( 'mro_camp_nume' ) && mro_activ( 'campanii' ) && mro_camp_nume() ) {
		$n = mro_camp_nume(); $sms = mro_camp_sms(); $l['campanie'] = array( $sms ? 'Trimiți o campanie pe email sau SMS' : 'Trimiți o campanie pe email', array(
			"Abonații care au confirmat ajung singuri în $n. Ca să fii sigur că sunt toți, deschide pagina de mai jos și apasă <b>Verifică și trimite acum</b>.", 'Scrie mesajul în ' . ( 'Brevo' === $n ? 'contul tău Brevo' : 'MailPoet' ) . ' și alege lista scrisă în aceeași pagină.', $sms ? 'La un SMS, pune la sfârșit textul <b>Stop:</b> din pagina aceea, cu linkul lui: legea cere ca oamenii să se poată retrage simplu.' : '', 'Trimite-ți întâi ție o probă și citește-o pe telefon.',
		), array( 'Te roagă cineva la telefon să nu îi mai scrii? În aceeași pagină, la <b>Cineva nu mai vrea mesaje</b>, scrie-i emailul sau numărul și apasă <b>Scoate din liste</b>.' ), array( 'admin.php?page=mro-campanii', 'Deschide campaniile' ) );
	}

	if ( $sef && mro_activ( 'vacanta' ) ) {
		$l['vacanta'] = array( 'Închizi câteva zile', array( 'În setările funcției „Vacanță”, scrie <b>Prima zi în care nu lucrezi</b> și <b>Ultima zi în care nu lucrezi</b>.', 'Dacă nu vrei comenzi cât lipsești, bifează <b>Oprește comenzile cât ține</b>.', 'Apasă <b>Salvează</b>. Clienții văd anunțul, iar ziua de livrare se mută singură.' ), array(), array( 'admin.php?page=magazin-ro#modul-vacanta', 'Deschide setările de vacanță' ) );
	}
	if ( $sef && current_user_can( 'create_users' ) && mro_activ( 'angajati' ) ) {
		$l['angajat'] = array( 'Îi faci cont unui angajat', array(
			'Scrie-i emailul, prenumele și numele. Fiecare om are contul lui: așa știi cine a lucrat la o comandă.', 'La <b>Rol</b> alege <b>Angajat</b>, apoi apasă <b>Adaugă utilizator</b>. Primește un email din care își pune singur parola.', 'Vede comenzile și lista <b>De făcut azi</b>, nu și rapoartele sau setările. Dacă lucrează și la produse sau dă bani înapoi, ' . $a( 'admin.php?page=magazin-ro#modul-angajati', 'pornește-i dreptul' ) . '.',
			mro_activ( 'jurnal' ) ? 'Spune-i că ce schimbă la comenzi, prețuri și stoc se vede în ' . $a( 'admin.php?page=mro-jurnal', 'Jurnal' ) . ', cu numele lui.' : '',
		), array( 'Când cineva pleacă, deschide-i contul din ' . $a( 'users.php', 'Utilizatori' ) . ' și alege rolul <b>Client</b>. Nu mai intră în administrare, iar ce a lucrat rămâne pe numele lui.' ), array( 'user-new.php', 'Adaugă un cont' ) );
	}
	foreach ( $l as $k => $x ) { $l[ $k ][1] = array_values( array_filter( $x[1] ) ); $l[ $k ][2] = array_values( array_filter( $x[2] ) ); } return $l;
}

function mro_ghid_pagina(): void {
	$t = mro_ghid_teme(); $h = fn( string $x ) => wp_kses( $x, array( 'b' => array(), 'a' => array( 'href' => array() ) ) );
	?>
<style>.mro-ghid{max-width:1040px}.mro-g-cadru{display:grid;grid-template-columns:230px minmax(0,1fr);gap:0 40px;align-items:start;margin-top:18px}.mro-g-cadru nav{position:sticky;top:46px}.mro-g-cadru nav ul{margin:0}.mro-g-cadru nav li{margin:0}.mro-g-cadru nav a{display:block;padding:7px 0;font-size:14px;text-decoration:none}.mro-g-cadru nav a:hover,.mro-g-cadru nav a:focus{text-decoration:underline}.mro-g-tema{background:#fff;border:1px solid #dcdcde;padding:22px 26px;margin:0 0 18px;scroll-margin-top:46px}.mro-g-tema h2{margin:0 0 14px;font-size:1.35em}.mro-g-tema ol{margin:0 0 0 1.35em;font-size:14.5px;line-height:1.55;max-width:68ch}.mro-g-tema li{margin:0 0 10px;padding-left:6px}.mro-g-tema li::marker{font-weight:600}.mro-g-tema p{margin:0 0 10px;max-width:72ch;color:#50575e;font-size:13.5px}.mro-g-tema ol+p{margin-top:16px}.mro-g-tema .button{margin-top:8px}@media(max-width:782px){.mro-g-cadru{display:block}.mro-g-cadru nav{position:static;margin-bottom:18px}.mro-g-cadru nav a{padding:10px 0;font-size:16px;border-top:1px solid #dcdcde}.mro-g-tema{padding:18px 16px}.mro-g-tema ol{font-size:16px}.mro-g-tema p{font-size:15px}}@media(prefers-reduced-motion:no-preference){html{scroll-behavior:smooth}}</style>
<div class="wrap mro-ghid"><h1>Ghid</h1><div class="mro-g-cadru"><nav aria-label="Ce vrei să faci"><ul><?php foreach ( $t as $k => $x ) { echo '<li><a href="#ghid-' . esc_attr( $k ) . '">' . esc_html( $x[0] ) . '</a></li>'; } ?></ul></nav><div>
	<?php foreach ( $t as $k => list( $titlu, $pasi, $note, $buton ) ) : ?>
	<section class="mro-g-tema" id="ghid-<?php echo esc_attr( $k ); ?>"><h2><?php echo esc_html( $titlu ); ?></h2><ol><?php foreach ( $pasi as $p ) { echo '<li>' . $h( $p ) . '</li>'; } // phpcs:ignore ?></ol><?php foreach ( $note as $n ) { echo '<p>' . $h( $n ) . '</p>'; } if ( $buton ) { echo '<a class="button" href="' . esc_url( admin_url( $buton[0] ) ) . '">' . esc_html( $buton[1] ) . '</a>'; } // phpcs:ignore ?></section>
	<?php endforeach; ?>
</div></div></div>
	<?php
}
