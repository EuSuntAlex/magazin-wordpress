<?php
/** Tema unui client peste cea comuna: ce scrie in ea se vede pe site, iar restul vine din tema comuna. Se cheama din ruleaza.sh. */
require __DIR__ . '/_ajutor.php'; $c = new Client(); $h = $c->cere( '/' ); $s = fn( string $t ) => (int) strpos( $h, "/themes/$t/style.css" );
t( 'e pornita, cu numele magazinului', 'olar-vesel' === get_stylesheet() && 'magazin-baza' === get_template() && wp_get_theme()->get( 'Name' ) === get_option( 'blogname' ), array( get_stylesheet(), wp_get_theme()->get( 'Name' ) ) );
t( 'stilul comun, apoi al lui', 200 === $c->cod && $s( 'magazin-baza' ) && $s( 'olar-vesel' ) > $s( 'magazin-baza' ) && str_contains( $c->cere( preg_match( '#https?://[^"\']+/themes/olar-vesel/style\.css#', $h, $m ) ? $m[0] : '/' ), '--al-clientului: 1' ), array( $s( 'magazin-baza' ), $s( 'olar-vesel' ) ) );
$css = ''; preg_match_all( '#https?://[^"\']+/uploads/magazin-ro/[^"\']+\.css#', $h, $m ); foreach ( $m[0] as $u ) { $css .= $c->cere( $u ); } t( 'stilul unei functii, schimbat din tema lui', (bool) preg_match( '/--al-clientului:\s*2/', $css ), $m[0] );
$p = array_column( wp_get_global_settings( array( 'color', 'palette', 'theme' ) ), 'color', 'slug' ); $b = array_column( json_decode( (string) file_get_contents( get_template_directory() . '/theme.json' ), true )['settings']['color']['palette'], 'color', 'slug' );
t( 'culorile: din fisierul clientului, din tema lui, restul din tema comuna', array( 'primar' => '#123456', 'accent' => '#abcdef' ) + $b == $p, $p ); // phpcs:ignore -- ordinea nu conteaza
t( 'un model schimbat de el', str_contains( $c->cere( '/nu-exista-pagina-asta/' ), 'Vezi oalele lui' ) && 404 === $c->cod, $c->cod );
$e = implode( ' ', array_column( get_block_editor_theme_styles(), 'css' ) ); t( 'editorul le vede pe amandoua', str_contains( $e, '--al-clientului: 1' ) && str_contains( $e, (string) file_get_contents( get_template_directory() . '/style.css' ) ), strlen( $e ) );
exit( $GLOBALS['rau'] ? 1 : 0 );
