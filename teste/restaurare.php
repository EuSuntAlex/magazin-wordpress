<?php
/** Pe magazinul refacut din copie: se vede, se poate comanda si nu scrie in locul unde stau copiile clientului. */
require __DIR__ . '/_ajutor.php';
$c = new Client(); $rau = array(); foreach ( array( '/', '/magazin/', '/produs/vaza-sfera/', '/contul-meu/', '/termeni-si-conditii/' ) as $u ) { $c->cere( $u ); if ( 200 !== $c->cod ) { $rau[] = "$u {$c->cod}"; } } t( 'paginile merg', ! $rau, $rau );
$c->pune( $sku( 'BMA-ALB' ), 1 ); $n = count( emailuri( 'catre: refacut@client.test' ) ); $r = $c->comanda( array( 'billing_email' => 'refacut@client.test' ) ); t( 'magazinul refacut primeste o comanda', $gata( $r ), $r ); t( 'emailurile lui raman pe calculator', count( emailuri( 'catre: refacut@client.test' ) ) > $n );
t( 'copia locala nu mai scrie in Google Drive sau Dropbox', ! mro_copii_loc() ); t( 'fara avertismente sau erori la pornire', is_plugin_active( 'magazin-ro/magazin-ro.php' ) && 'magazin-baza' === get_stylesheet() && ! is_link( WP_PLUGIN_DIR . '/magazin-ro' ) );
t( 'cheia de facturare din copie nu se poate citi aici si nu pleaca nicio factura', 'smartbill' === mro_set( 'facturi', 'serviciu' ) && str_starts_with( (string) mro_set( 'facturi', 'cheie' ), 'c1:' ) && '' === mro_facturi_cheie() && ! mro_facturi_merg() );
exit( $GLOBALS['rau'] ? 1 : 0 );
