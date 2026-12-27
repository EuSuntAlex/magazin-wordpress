<?php
/**
 * eMAG Marketplace si Fashion Days: preturile si stocurile pleaca din magazin, comenzile de acolo intra in lista ta. Legatura e in api.php, preturile si stocurile in
 * oferte.php, produsele noi in produse.php, comenzile in comenzi.php si ce pleaca inapoi despre ele in raspuns.php, AWB-ul in awb.php, caseta din comanda in
 * caseta.php, pagina din meniu in pagina.php si legaturile cu restul magazinului in legaturi.php.
 */
defined( 'ABSPATH' ) || exit;
foreach ( array( 'api', 'oferte', 'produse', 'comenzi', 'raspuns', 'awb', 'caseta', 'pagina', 'legaturi' ) as $f ) { require_once __DIR__ . "/$f.php"; }
$cont = get_option( 'mro_emag_cont' ); $cont = is_array( $cont ) ? $cont : array(); // listele din setari sunt cele citite la conectare
return array(
	'titlu' => 'eMAG Marketplace', 'grup' => 'vanzare', 'implicit' => false,
	'descriere' => 'Vinzi și pe eMAG sau Fashion Days, fără să ții două evidențe: prețurile și stocurile pleacă singure din magazin, comenzile de acolo intră în lista ta, iar AWB-ul și factura se fac de aici. Ai nevoie de un cont de vânzător. Starea legăturii și produsele le vezi în Magazin > eMAG. Dacă oprești funcția, ofertele rămân pe eMAG așa cum sunt, cu ultimul stoc.',
	'setari' => array(
		'platforma'  => array( 'eticheta' => 'Unde vinzi', 'tip' => 'alege', 'implicit' => 'emag', 'optiuni' => array( 'emag' => 'eMAG România', 'fd' => 'Fashion Days România' ) ),
		'utilizator' => array( 'eticheta' => 'Utilizatorul din contul de vânzător', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'Adresa cu care intră în cont un utilizator cu dreptul de a folosi API-ul. În același cont, la Contul meu > Detalii tehnice, trebuie trecută și adresa IP a serverului.' ),
		'parola'     => array( 'eticheta' => 'Parola lui', 'tip' => 'parola', 'implicit' => '', 'tine_de' => 'utilizator', 'ajutor' => 'Se păstrează criptată și nu se mai afișează.' ),
		'ce'         => array( 'eticheta' => 'Ce produse se vând acolo', 'tip' => 'alege', 'implicit' => 'bifate', 'optiuni' => array( 'bifate' => 'Doar cele alese de mine', 'toate' => 'Toate, fără cele scoase de mine' ), 'ajutor' => 'Se alege pe produs, în fila eMAG, sau în lista de produse, pentru mai multe deodată. Ce nu mai e ales se oprește pe eMAG.' ),
		'adaos'      => array( 'eticheta' => 'Adaos la preț (%)', 'tip' => 'numar', 'implicit' => 0, 'pas' => '0.1', 'ajutor' => 'Pentru comisionul lor. Cu 15, un produs de 100 de lei se vinde pe eMAG cu 115. Pe produs poți scrie un preț anume.' ),
		'rotunjire'  => array( 'eticheta' => 'Rotunjirea prețului', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'Fără', '99' => 'La ,99', 'leu' => 'La leu, în sus' ) ),
		'reduceri'   => array( 'eticheta' => 'Reducerile din magazin se aplică și pe eMAG', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Oprit, acolo rămâne prețul întreg.' ),
		'rezerva'    => array( 'eticheta' => 'Bucăți ținute pentru magazin', 'tip' => 'numar', 'implicit' => 0, 'ajutor' => 'Cu 2, un produs din care mai ai 3 apare pe eMAG cu o bucată. Te ferește de vânzarea aceleiași bucăți în două locuri deodată.' ),
		'nenumarat'  => array( 'eticheta' => 'Stocul trimis la produsele cu stoc nenumărat', 'tip' => 'numar', 'implicit' => 5 ),
		'pregatire'  => array( 'eticheta' => 'În câte zile dai coletul curierului', 'tip' => 'numar', 'implicit' => '', 'ajutor' => 'eMAG o arată clientului și te ține la ea. Dacă nu scrii nimic, la ofertele care erau deja acolo rămâne ce ai pus în contul lor, iar la cele noi se trimite 1. Dacă un produs are zilele lui de pregătire, se trimit ale lui.' ),
		'garantie'   => array( 'eticheta' => 'Garanția trimisă la produse (luni)', 'tip' => 'numar', 'implicit' => 24 ),
		'brand'      => array( 'eticheta' => 'Marca produselor care nu au una', 'tip' => 'text', 'implicit' => '', 'ajutor' => 'eMAG nu primește un produs fără marcă. Dacă le faci tu, scrie numele tău.' ),
		'valori'     => array( 'eticheta' => 'Cuvinte care se numesc altfel pe eMAG', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'Câte unul pe rând: Cobalt = Albastru. Unele caracteristici de acolo primesc doar valori dintr-o listă.' ),
		'continut'   => array( 'eticheta' => 'Trimite și schimbările de nume, poze și descriere', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Doar la produsele puse pe eMAG de aici. Fiecare schimbare e verificată din nou de ei.' ),
		'comenzi'    => array( 'eticheta' => 'Aduce comenzile în magazin', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'Oprit doar dacă le lucrezi în alt program. Atunci stocul de aici nu scade când se vinde pe eMAG.' ),
		'factura'    => array( 'eticheta' => 'Pune factura în comanda de pe eMAG', 'tip' => 'da_nu', 'implicit' => 1, 'ajutor' => 'După ce o face funcția Facturi. Clientul o găsește în contul lui eMAG.' ),
		'cont_curier'     => array( 'eticheta' => 'Contul de curier folosit la AWB', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'Cel ales de eMAG' ) + array_map( fn( $c ) => $c[0] . ( $c[1] && ! str_contains( $c[0], $c[1] ) ? " ({$c[1]})" : '' ), (array) ( $cont['curieri'] ?? array() ) ), 'ajutor' => 'Lista vine din contul de vânzător, după conectare. La easybox alege mereu eMAG.' ),
		'adresa_ridicare' => array( 'eticheta' => 'De unde ridică curierul', 'tip' => 'alege', 'implicit' => '', 'optiuni' => array( '' => 'Adresa principală din cont' ) + array_map( fn( $a ) => $a['strada'] . ', ' . $a['oras'], (array) ( $cont['adrese'] ?? array() ) ) ),
		'deschidere' => array( 'eticheta' => 'Clientul poate deschide coletul înainte să plătească', 'tip' => 'da_nu', 'implicit' => 0, 'ajutor' => 'Doar dacă eMAG ți-a dat voie să alegi asta. Se poate schimba la fiecare AWB.' ),
		'hartie'     => array( 'eticheta' => 'Eticheta AWB-ului', 'tip' => 'alege', 'implicit' => 'A4', 'optiuni' => array( 'A4' => 'A4', 'A5' => 'A5', 'A6' => 'A6, pentru imprimanta de etichete' ) ),
		'texte'      => array( 'eticheta' => 'Texte de la eMAG', 'tip' => 'zona', 'implicit' => '', 'ajutor' => 'Când eMAG trimite despre un colet o stare pe care nu o cunoaștem, o găsești în Magazin > Verificare. Scrie aici ce înseamnă, câte una pe rând: Expediție redirecționată | pe drum. Se poate: pe drum, în livrare, la punct, negăsit, adresă greșită, livrat, refuzat, se întoarce, întors, problemă, nimic.' ),
	),
	'activare' => function () {
		mro_tabel( 'emag', "id int unsigned NOT NULL,\nprodus bigint unsigned NOT NULL DEFAULT 0,\npropus bigint unsigned NOT NULL DEFAULT 0,\nnume varchar(255) NOT NULL DEFAULT '',\npnk varchar(30) NOT NULL DEFAULT '',\ncod varchar(60) NOT NULL DEFAULT '',\nean varchar(20) NOT NULL DEFAULT '',\npe_emag tinyint NOT NULL DEFAULT 0,\nfacut tinyint NOT NULL DEFAULT 0,\nstare tinyint NOT NULL DEFAULT 0,\nvalid tinyint NOT NULL DEFAULT 0,\noferta_valid tinyint NOT NULL DEFAULT 0,\ntva int NOT NULL DEFAULT 0,\npret decimal(14,4) NOT NULL DEFAULT 0,\nprp decimal(14,4) NOT NULL DEFAULT 0,\nprp_pus tinyint NOT NULL DEFAULT 0,\nprp_lor decimal(14,4) NOT NULL DEFAULT 0,\nminim decimal(14,4) NOT NULL DEFAULT 0,\nmaxim decimal(14,4) NOT NULL DEFAULT 0,\nstoc int NOT NULL DEFAULT 0,\ntrimis varchar(32) NOT NULL DEFAULT '',\nfisa varchar(32) NOT NULL DEFAULT '',\nde_trimis int unsigned NOT NULL DEFAULT 0,\neroare varchar(600) NOT NULL DEFAULT '',\nmotiv varchar(900) NOT NULL DEFAULT '',\ncand int unsigned NOT NULL DEFAULT 0,\nPRIMARY KEY  (id),\nKEY produs (produs),\nKEY propus (propus),\nKEY pnk (pnk),\nKEY de_trimis (de_trimis)" );
	},
	'porneste' => 'mro_emag_carlige',
);
