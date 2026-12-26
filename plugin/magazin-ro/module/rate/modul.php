<?php
/**
 * Rate: cat ar plati clientul pe luna, scris pe produs, in cos si la comanda. Sunt doua feluri, separate: cardurile cu rate fara dobanda, activate de
 * procesatorul de plati (carduri.php), si creditul prin tbi bank, cu pluginul lor oficial (tbi.php). Langa orice rata stau dobanda, DAE, totalul si avertismentul:
 * le cere legea pentru reclama la credite (Directiva (UE) 2023/2225, art. 8), cu litere la fel de mari ca rata.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/carduri.php'; require_once __DIR__ . '/tbi.php';
// In afara lui „porneste”: fisierul clientului cere pluginul inainte ca functia sa mearga, iar o comanda platita in rate se returneaza la fel si dupa ce o opresti.
if ( ! has_filter( 'mro_integrari', 'mro_tbi_integrari' ) ) { add_filter( 'mro_integrari', 'mro_tbi_integrari', 10, 2 ); add_filter( 'mro_fel_plata', 'mro_tbi_fel', 10, 2 ); }
return array(
	'titlu' => 'Rate', 'grup' => 'vanzare', 'implicit' => false,
	'descriere' => 'Rata lunară apare pe produs, în coș și la comandă, împreună cu dobânda, DAE și totalul, cum cere legea. Merge cu cardurile care au rate fără dobândă (prin PayU sau Netopia) și cu tbi bank. Pentru amândouă îți trebuie contract cu ei.',
	'setari' => array(
		'carduri' => array( 'eticheta' => 'Carduri cu rate fără dobândă', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'Câte unul pe rând: numele cardului | câte rate | de la ce sumă. Exemplu: CardAvantaj | 12 | 300. Suma poate lipsi. Scrie doar cardurile și numărul de rate pe care ți le-a activat procesatorul de plăți.' ),
		'minim'   => array( 'eticheta' => 'Arată ratele cu cardul de la (lei)', 'tip' => 'numar', 'implicit' => 200, 'ajutor' => 'Pentru cardurile la care nu ai scris altă sumă.' ),
		'nota'    => array( 'public' => 1, 'eticheta' => 'Ce scrie lângă ratele cu cardul', 'tip' => 'text', 'implicit' => 'Dobândă 0% și DAE 0%, dacă plătești ratele la timp.', 'ajutor' => 'Totalul de plată și avertismentul despre împrumuturi se adaugă singure. Dacă procesatorul îți dă alt text, pune-l pe al lui.' ),
		'tbi'     => array( 'eticheta' => 'Rate prin tbi bank', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Cere pluginul lor, Fusion Pay by tbi bank. Datele contului de comerciant se scriu în pagina lui.' ),
		'exemplu' => array( 'public' => 1, 'eticheta' => 'Exemplul de calcul de la tbi bank', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'Textul pe care ți-l dă tbi pentru reclamă: suma, durata, dobânda, DAE, rata și totalul de plată. Apare sub butonul lor.' ),
		'zile'    => array( 'eticheta' => 'Cât așteptăm răspunsul tbi (zile)', 'tip' => 'numar', 'implicit' => 3, 'pas' => '1', 'ajutor' => 'După atât, produsele revin în stoc, iar clientul primește un link ca să plătească altfel. Dacă tbi aprobă mai târziu, comanda pornește oricum.' ),
	),
	'porneste' => function () {
		mro_rate_porneste(); if ( mro_set( 'rate', 'tbi' ) ) { mro_tbi_porneste(); }
		add_shortcode( 'rate', 'mro_rate_termeni' ); add_shortcode( 'rate_date', fn() => mro_set( 'rate', 'tbi' ) ? '<p>Dacă alegi plata în rate prin tbi bank, îi trimitem numele, telefonul, emailul, adresa și produsele comandate, ca să îți poată analiza cererea. De acolo, banca răspunde de ele, după regulile ei.</p>' : '' );
		add_filter( 'mro_verificare', 'mro_rate_verifica' );
	},
);
