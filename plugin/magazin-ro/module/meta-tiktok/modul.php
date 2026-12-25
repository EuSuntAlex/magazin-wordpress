<?php
/**
 * Meta si TikTok, din browser si de pe server, prin pluginurile lor oficiale. Evenimentele le fac ele; aici se hotaraste cand au voie: doar cu acordul
 * vizitatorului, vanzarea o singura data, dupa ce e confirmata, iar fiecare retea dintr-un singur loc.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/retele.php';
$sursa = fn( string $n ) => array( 'eticheta' => "$n se măsoară prin", 'tip' => 'alege', 'implicit' => 'plugin', 'optiuni' => array( 'plugin' => "Pluginul oficial $n", 'gtm' => 'Tag Manager' ) );
return array(
	'titlu' => 'Meta și TikTok', 'grup' => 'marketing', 'descriere' => 'Pentru pluginurile oficiale Meta și TikTok, legate de contul tău. Pornesc doar cu acordul din bannerul de cookies. O vânzare se numără o singură dată, după ce e confirmată. Verificarea dinaintea lansării prinde o rețea numărată de două ori sau pornită fără acord.',
	'setari' => array( 'meta' => $sursa( 'Meta' ) + array( 'ajutor' => 'Pluginul trimite din browser și de pe server, Tag Manager doar din browser. Cu Tag Manager, pluginul poate rămâne pentru catalogul de produse.' ), 'tiktok' => $sursa( 'TikTok' ) ),
	'porneste' => function () {
		// Pluginurile inca nu au facut nimic. Oprirea nu asteapta sa fie recunoscute: fara acord, nu porneste nimic.
		$acord = mro_vitrina() && mro_acord( 'marketing' ); $merg = array();
		foreach ( mro_retele() as $k => $x ) { if ( $acord && mro_retea_prin_plugin( $k ) ) { $merg[ $k ] = $x; } else { $x['opreste'](); } }
		if ( $merg ) {
			add_action( 'init', function () use ( $merg ) { foreach ( $merg as $x ) { foreach ( $x['vanzare'] as $h ) { mro_retea_scoate( $h, $x['clasa'], 'inject_purchase_event' ); } } }, 20 );
			add_action( 'woocommerce_thankyou', function ( $id ) use ( $merg ) {
				$o = wc_get_order( $id ); $da = mro_vanzare_confirmata( $o ); $noi = false;
				foreach ( $merg as $k => $x ) { if ( $da && ! $o->get_meta( "_mro_numarata_$k" ) ) { $o->update_meta_data( "_mro_numarata_$k", time() ); $noi = true; } else { mro_retea_scoate( 'woocommerce_thankyou', $x['clasa'], 'inject_purchase_event' ); } } if ( $noi ) { $o->save(); }
			}, 1 );
			// Pagina are acum pixelul in ea: un cache comun ar da-o si celor care nu si-au dat acordul.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
			add_action( 'template_redirect', fn() => headers_sent() || preg_grep( '/^cache-control:/i', headers_list() ) ? null : header( 'Cache-Control: private' ), 99 );
		}
		// Pixelul vine de pe server, deci dupa ce isi da acordul, pagina se ia din nou: altfel s-ar pierde tocmai reclama din care a venit vizitatorul.
		add_filter( 'mro_date_js', fn( $d ) => array_filter( array_keys( mro_retele() ), 'mro_retea_prin_plugin' ) ? $d + array( 'reincarca' => 1 ) : $d );
		add_filter( 'mro_verificare', function ( $r ) {
			list( $gasit, $in_gtm ) = mro_gtm_container(); $fara = mro_retele_fara_acord(); $id = (string) mro_set( 'cookies', 'gtm' ); $pag = get_post( (int) ( get_option( 'mro_pagini', array() )['cookies'] ?? 0 ) );
			if ( false === $gasit ) { $r[] = mro_rand( 'Tag Manager', array( "Containerul $id nu se încarcă: codul e greșit sau nu l-ai publicat încă în Tag Manager." ), '', 'lansare', 'admin.php?page=magazin-ro#modul-cookies' ); }
			foreach ( mro_retele() as $k => $x ) {
				$pornit = $x['pornit'](); $gtm = in_array( $k, $in_gtm, true ); $liber = in_array( $k, $fara, true ); $strain = ! $pornit && preg_grep( "#^{$x['plugin']}/#", (array) get_option( 'active_plugins', array() ) ); if ( ! $pornit && ! $gtm && ! $liber && ! $strain ) { continue; } $ales = 'gtm' === mro_set( 'meta-tiktok', $k ); $prin = mro_retea_prin_plugin( $k ); $e = array(); $link = 'admin.php?page=magazin-ro#modul-meta-tiktok';
				if ( $liber ) { $e[] = "Pixelul {$x['nume']} pornește și fără acordul vizitatorului: e pus în temă ori în alt plugin sau pluginul oficial s-a schimbat la o actualizare."; $link = 'plugins.php'; }
				if ( $strain ) { $e[] = "Pluginul {$x['nume']} nu mai e recunoscut după o actualizare, deci rămâne oprit. Cere o versiune nouă a magazinului."; }
				if ( $pornit && ! $ales && ! $x['legat']() ) { $e[] = "Pluginul {$x['nume']} e pornit, dar nu e legat de contul tău, deci nu măsoară nimic."; $link = $x['panou']; }
				if ( $prin && $gtm ) { $e[] = "Vânzările {$x['nume']} se numără de două ori: o dată de plugin, o dată de Tag Manager. Scoate etichetele {$x['nume']} din Tag Manager sau, în setările funcției, alege Tag Manager în locul pluginului."; }
				if ( $prin && ! mro_activ( 'cookies' ) ) { $e[] = 'Bannerul de cookies e oprit, deci nimeni nu își poate da acordul și nu pleacă nimic.'; }
				if ( $pornit && $ales && $gasit && ! $gtm ) { $e[] = "Ai ales Tag Manager, dar acolo nu e nicio etichetă {$x['nume']}, deci nu se măsoară nimic."; }
				if ( ( $prin || $gtm ) && $pag && ! preg_match( $x['pomenita'], $pag->post_content ) ) { $e[] = "Pagina „{$pag->post_title}” nu spune că folosești {$x['nume']}."; $link = 1 === count( $e ) ? "post.php?post={$pag->ID}&action=edit" : $link; }
				$r[] = mro_rand( "Măsurarea {$x['nume']}", $e, $prin ? 'Prin pluginul oficial, cu acordul clientului.' : 'Prin Tag Manager.', 'lansare', $link );
			} return $r;
		} );
	},
);
