<?php
/** Din fisierul de exemplu face unul cu datele unei firme nascocite, dar scrise corect: CUI si IBAN cu cifra de control buna. Pentru ruleaza.sh. */
$j = json_decode( str_replace( '@huma.test', '@huma-magazin.ro', (string) file_get_contents( $argv[1] ) ), true ); $k = '753217532'; $b = '009999999'; $s = 0; for ( $i = 0; $i < 9; $i++ ) { $s += (int) $b[ $i ] * (int) $k[ $i ]; }
$j['firma'] = array( 'denumire' => 'Atelier de Probă SRL', 'cui' => 'RO9999999' . ( ( $s * 10 ) % 11 ) % 10, 'reg_com' => 'J12/1234/2021', 'sediu' => 'Str. Lungă nr. 5, Cluj-Napoca, jud. Cluj', 'telefon' => '0264 123 456', 'banca' => 'Banca Test', 'iban' => 'RO49AAAA1B31007593840000' ) + $j['firma'];
$j['setari']['whatsapp']['numar'] = '40722123456'; $j['setari']['siguranta-produs'] = array( 'producator' => 'Atelier de Probă SRL', 'producator_adresa' => 'Str. Lungă nr. 5, Cluj-Napoca', 'producator_contact' => 'comenzi@huma-magazin.ro' );
echo json_encode( $j, JSON_UNESCAPED_UNICODE );
