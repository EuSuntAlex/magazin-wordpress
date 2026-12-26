<?php
/**
 * Ce se scrie la un aliment vandut la distanta: Regulamentul (UE) 1169/2011, art. 9, 14, 21, 30 si 44. Alergenii (anexa II) se vad ingrosat in lista de ingrediente;
 * cuvantul „conține” se foloseste doar cand produsul nu are lista de ingrediente.
 */
defined( 'ABSPATH' ) || exit;
if ( function_exists( 'mro_alergeni' ) ) { return; }

/** Alergenii: cheie => [numele, cum pot aparea in lista de ingrediente]. „Lapte de cocos” sau „unt de cacao” nu sunt lapte si unt. */
function mro_alergeni(): array {
	return array(
		'gluten'    => array( 'gluten', 'gluten|gr[âa]u|secar[ăa]|orz|ov[ăa]z|spelt[ăa]?|kamut|alac|triticale' ),
		'crustacee' => array( 'crustacee', 'crustacee|crevet[ei]?|creve[țt]i|crab[i]?|homar[i]?|rac[i]?|langust[ăe]' ),
		'oua'       => array( 'ouă', 'ou[ăa]?|ouălor|g[ăa]lbenu[șs](?:uri)?|albu[șs](?:uri)?' ),
		'peste'     => array( 'pește', 'pe[șs]te|somon|ton|cod|hering|macrou|sardin[ăe]|an[șs]oa|hamsi[ei]|p[ăa]str[ăa]v|crap|icre' ),
		'arahide'   => array( 'arahide', 'arahid[ăe]|alune de p[ăa]m[âa]nt' ),
		'soia'      => array( 'soia', 'soia|soiei|tofu' ),
		'lapte'     => array( 'lapte', 'lapte(?! (?:praf )?de (?:cocos|soia|migdale|ov[ăa]z|orez|caju))|laptelui|lactoz[ăa]|lactat[ei]|unt(?! de (?:arahide|cacao|shea|alune|migdale|caju|susan))|untului|sm[âa]nt[âa]n[ăa]|zer|br[âa]nz[ăa]|br[âa]nzeturi|ca[șs]caval|iaurt|cazein[ăa]|cazeinat|fri[șs]c[ăa]|telemea|parmezan|mozzarella|mascarpone|urd[ăa]' ),
		'nuci'      => array( 'fructe cu coajă lemnoasă', 'fructe cu coaj[ăa] lemnoas[ăa]|migdal[ăe]|alune(?! de p[ăa]m[âa]nt)|nuc[ăi](?! de cocos)|caju|pecan|fistic|macadamia' ),
		'telina'    => array( 'țelină', '[țt]elin[ăa]' ),
		'mustar'    => array( 'muștar', 'mu[șs]tar' ),
		'susan'     => array( 'susan', 'susan|tahini' ),
		'sulfiti'   => array( 'dioxid de sulf și sulfiți', 'dioxid de sulf|sulfi[țt]i?|metabisulfit(?: de (?:sodiu|potasiu))?|E ?22[0-8]' ),
		'lupin'     => array( 'lupin', 'lupin' ),
		'moluste'   => array( 'moluște', 'molu[șs]te|midii|scoici|stridii|calamar[i]?|caracati[țt][ăe]|sepi[ei]|melci' ),
	);
}
function mro_alergeni_nume(): array { return array_map( fn( $x ) => $x[0], mro_alergeni() ); }

/** Lista de ingrediente cu alergenii ingrosati: cei pusi de magazin intre *stelute* si cuvintele alergenilor bifati. */
function mro_ingrediente_html( string $t, array $alergeni ): string {
	$h = preg_replace( '/\*([^*\n]+)\*/u', "\x01$1\x02", $t ); $rx = implode( '|', array_map( fn( $k ) => mro_alergeni()[ $k ][1], $alergeni ) );
	if ( $rx ) { $h = preg_replace_callback( "/\x01[^\x02]*\x02|(?<![\p{L}\d])(?:$rx)(?![\p{L}\d])/iu", fn( $m ) => "\x01" === $m[0][0] ? $m[0] : "\x01{$m[0]}\x02", $h ); }
	return nl2br( strtr( esc_html( $h ), array( "\x01" => '<strong>', "\x02" => '</strong>' ) ) );
}
/** Alergenii bifati care nu se vad ingrosat in lista de ingrediente: numele lor. */
function mro_alergeni_nevazuti( string $t, array $alergeni ): array {
	preg_match_all( '/\*([^*\n]+)\*/u', $t, $s ); $n = array(); $marcati = count( $s[1] );
	foreach ( $alergeni as $k ) { if ( ! preg_match( '/(?<![\p{L}\d])(?:' . mro_alergeni()[ $k ][1] . ')(?![\p{L}\d])/iu', $t ) ) { $n[] = mro_alergeni()[ $k ][0]; } } return array_slice( $n, 0, max( 0, count( $n ) - $marcati ) );
}

/** Randurile declaratiei nutritionale, in ordinea din anexa XV: camp => [numele, in tabel e un „din care”, obligatoriu]. */
function mro_nutritie(): array { return array( '_mro_n_grasimi' => array( 'Grăsimi', 0, 1 ), '_mro_n_saturate' => array( 'din care acizi grași saturați', 1, 1 ), '_mro_n_glucide' => array( 'Glucide', 0, 1 ), '_mro_n_zaharuri' => array( 'din care zaharuri', 1, 1 ), '_mro_n_fibre' => array( 'Fibre', 0, 0 ), '_mro_n_proteine' => array( 'Proteine', 0, 1 ), '_mro_n_sare' => array( 'Sare', 0, 1 ) ); }

function mro_alimente_campuri(): array {
	$r = array(
		'_mro_fel_alimente' => array( 'Ce fel de aliment e', 'alege', 'De aici știe magazinul ce informații cere legea pentru el.', 'coloana' => 'Fel de aliment', 'optiuni' => array( '' => 'Preambalat', 'simplu' => 'Preambalat, fără valori nutriționale: ceai, cafea, condimente, sare, apă sau făcut de tine în cantități mici', 'vrac' => 'Nepreambalat: vrac, patiserie, mâncare gătită', 'nu' => 'Nu e aliment' ) ),
		'_mro_denumire'     => array( 'Denumirea alimentului', 'text', 'Doar dacă numele produsului nu spune limpede ce este. Exemplu: cremă tartinabilă cu alune și cacao.' ),
		'_mro_ingrediente'  => array( 'Ingrediente', 'zona', 'În ordinea de pe etichetă. Alergenii bifați mai jos se îngroașă singuri. Dacă vreunul scapă, pune-l între steluțe: *grâu*.' ),
		'_mro_alergeni'     => array( 'Alergeni', 'bife', '', 'optiuni' => mro_alergeni_nume() ),
		'_mro_urme'         => array( 'Poate conține urme de', 'text', 'Doar dacă scrie pe etichetă. Exemplu: arahide, soia.' ),
		'_mro_scurs'        => array( 'Masa scursă', 'text', 'La produsele în lichid, ca murăturile sau tonul în ulei. Prețul pe kilogram se socotește la ea.', 'exemplu' => '300 g' ),
		'_mro_pastrare'     => array( 'Cum se păstrează', 'zona', '' ),
		'_mro_folosire'     => array( 'Cum se folosește', 'zona', 'Doar dacă fără explicație nu e clar.' ),
		'_mro_origine'      => array( 'Țara de origine', 'text', 'Obligatorie la carne, miere, ulei de măsline, fructe și legume proaspete, pește. În rest, doar dacă lipsa ei ar induce în eroare.' ),
		'_mro_operator'     => array( 'Firma responsabilă', 'text', 'Numele și adresa firmei scrise pe etichetă: producătorul sau importatorul. Gol = cea din setări sau de la „Producător și siguranță”.' ),
		'_mro_n_kj'         => array( 'Energie (kJ)', 'numar', '', 'grup' => 'Valori nutriționale pentru 100 g sau 100 ml' ),
		'_mro_n_kcal'       => array( 'Energie (kcal)', 'numar', '' ),
	); foreach ( mro_nutritie() as $k => $x ) { $r[ $k ] = array( ucfirst( $x[0] ) . ' (g)', 'numar', '' ); } $r['_mro_n_fibre'][2] = 'Opțional.'; return $r;
}

/** Firma responsabila: de pe produs, din setari sau de la „Producător și siguranță”. Acolo se vede deja, deci sectiunea alimentului nu o mai repeta. */
function mro_aliment_operator( WC_Product $p ): string { return mro_camp( $p, '_mro_operator' ) ?: trim( (string) mro_set( 'alimente', 'operator' ) ); }
function mro_aliment_lipsa( WC_Product $p ): array {
	$f = mro_camp( $p, '_mro_fel_alimente' ); $al = mro_bife( mro_camp( $p, '_mro_alergeni' ), mro_alergeni_nume() ); $ing = mro_camp( $p, '_mro_ingrediente' ); $n = array();
	if ( 'vrac' === $f ) { return $al || $ing ? array() : array( 'alergenii' ); }
	if ( ! $ing && null === mro_camp_numar( $p, '_mro_alcool' ) ) { $n[] = 'ingredientele'; } if ( ! mro_cantitate( $p, '_mro_cantitate' ) && ! ( $p->is_type( 'variable' ) && array_filter( $p->get_children(), fn( $i ) => mro_cantitate_citeste( (string) get_post_meta( $i, '_mro_cantitate', true ) ) ) ) ) { $n[] = 'cantitatea'; }
	if ( ! $f && (float) mro_camp_numar( $p, '_mro_alcool' ) <= 1.2 && array_filter( array_merge( array( '_mro_n_kj', '_mro_n_kcal' ), array_keys( array_filter( mro_nutritie(), fn( $x ) => $x[2] ) ) ), fn( $k ) => null === mro_camp_numar( $p, $k ) ) ) { $n[] = 'valorile nutriționale'; }
	if ( ! mro_aliment_operator( $p ) && ! ( function_exists( 'mro_siguranta' ) && mro_activ( 'siguranta-produs' ) && mro_siguranta( $p )['producator'] ) ) { $n[] = 'firma responsabilă'; }
	if ( $ing ) { foreach ( mro_alergeni_nevazuti( $ing, $al ) as $x ) { $n[] = "„{$x}” îngroșat în ingrediente"; } } return $n;
}

function mro_nutritie_html( WC_Product $p ): string {
	$g = fn( float $v ) => rtrim( rtrim( number_format( $v, 2, ',', '.' ), '0' ), ',' ); $kj = mro_camp_numar( $p, '_mro_n_kj' ); $kcal = mro_camp_numar( $p, '_mro_n_kcal' ); $h = '';
	if ( null !== $kj || null !== $kcal ) { $h .= '<tr><th scope="row">Valoare energetică</th><td>' . esc_html( implode( ' / ', array_filter( array( null === $kj ? '' : $g( $kj ) . ' kJ', null === $kcal ? '' : $g( $kcal ) . ' kcal' ) ) ) ) . '</td></tr>'; }
	foreach ( mro_nutritie() as $k => $x ) { $v = mro_camp_numar( $p, $k ); if ( null !== $v ) { $h .= '<tr' . ( $x[1] ? ' class="mro-din-care"' : '' ) . '><th scope="row">' . esc_html( $x[0] ) . '</th><td>' . esc_html( $g( $v ) ) . ' g</td></tr>'; } }
	if ( ! $h ) { return ''; } $u = mro_cantitate( $p, '_mro_cantitate' )[1] ?? 'g'; return '<table class="mro-tabel mro-nutritie"><caption>' . ( in_array( $u, array( 'ml', 'cl', 'l' ), true ) ? 'Valori nutriționale medii pentru 100 ml' : 'Valori nutriționale medii pentru 100 g' ) . "</caption><tbody>$h</tbody></table>";
}
/** Sectiunea de pe pagina produsului. Un produs fara niciun camp completat nu o are. */
function mro_aliment_html( ?WC_Product $p ): string {
	if ( ! $p || $p->is_virtual() || 'nu' === mro_camp( $p, '_mro_fel_alimente' ) ) { return ''; } $z = fn( $k ) => nl2br( esc_html( mro_camp( $p, $k ) ) ); $al = mro_bife( mro_camp( $p, '_mro_alergeni' ), mro_alergeni_nume() ); $ing = mro_camp( $p, '_mro_ingrediente' ); $n = mro_nutritie_html( $p );
	$scurs = mro_camp( $p, '_mro_scurs' ); $r = array(
		'Denumire' => $z( '_mro_denumire' ), 'Ingrediente' => $ing ? mro_ingrediente_html( $ing, $al ) : '',
		'Alergeni' => ! $ing && $al ? 'Conține <strong>' . implode( '</strong>, <strong>', array_map( fn( $k ) => esc_html( mro_alergeni()[ $k ][0] ), $al ) ) . '</strong>.' : '',
		'Poate conține urme de' => $z( '_mro_urme' ), 'Masa scursă' => esc_html( $scurs ), 'Cum se păstrează' => $z( '_mro_pastrare' ), 'Cum se folosește' => $z( '_mro_folosire' ), 'Țara de origine' => $z( '_mro_origine' ), 'Firma responsabilă' => '',
	);
	if ( ! array_filter( $r ) && ! $n ) { return ''; } $c = mro_camp( $p, '_mro_cantitate' ); $r = array_slice( $r, 0, 4, true ) + ( $c ? array( 'Cantitate netă' => esc_html( $c ) ) : array() ) + $r; $r['Firma responsabilă'] = esc_html( mro_aliment_operator( $p ) ); $nota = trim( (string) mro_set( 'alimente', 'nota' ) );
	return mro_fisa_sectiune( 'ingrediente', $n ? 'Ingrediente și valori nutriționale' : ( $ing ? 'Ingrediente' : 'Despre produs' ), $r, $n . ( $nota ? '<p class="mro-fisa__nota">' . nl2br( esc_html( $nota ) ) . '</p>' : '' ) );
}
