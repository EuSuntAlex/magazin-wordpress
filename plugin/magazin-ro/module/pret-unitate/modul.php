<?php
/** Pretul pe kilogram, litru sau metru, singur. Functiile „Alimente”, „Băuturi” si „Cosmetice” il pornesc si ele; tot codul e in nucleu/unitate.php. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Preț pe kg, litru sau metru', 'grup' => 'produs', 'implicit' => false,
	'descriere' => 'Lângă preț apare și cât costă un kilogram, un litru, un metru sau o bucată, cum cere HG 947/2000 la produsele ambalate. Pe produs scrii doar cantitatea, de exemplu 500 g. Pornește singură la „Alimente”, „Băuturi” și „Cosmetice”.',
	'porneste' => fn() => mro_pret_unitate_porneste(),
);
