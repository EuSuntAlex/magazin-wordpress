<?php
/** Cautare cu rezultate pe loc. Ce si cum cauta e in cautare.php; aici sunt campul din antet, pagina de rezultate si lista de cautari. */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/cautare.php';
return array(
	'titlu' => 'Căutare cu rezultate pe loc', 'grup' => 'produs', 'descriere' => 'Produse și categorii pe măsură ce scrii. Înțelege pluralul, mai multe cuvinte, greșelile mici de scriere, lipsa diacriticelor și codul unei variante. Ține minte ce au căutat clienții și nu au găsit.',
	'setari' => array( 'cate' => array( 'eticheta' => 'Câte rezultate', 'tip' => 'numar', 'implicit' => 6 ) ),
	'lista' => array( 'titlu' => 'Căutări', 'tabel' => 'cautari', 'coloane' => array( 'termen' => 'Căutare', 'nr' => 'De câte ori', 'rezultate' => 'Produse găsite', 'actualizat' => 'Ultima dată' ), 'ordine' => 'rezultate ASC, nr DESC' ),
	'activare' => function () {
		mro_tabel( 'cautari', "id bigint unsigned NOT NULL AUTO_INCREMENT,\ntermen varchar(100) NOT NULL,\nnr int unsigned NOT NULL DEFAULT 1,\nrezultate int unsigned NOT NULL DEFAULT 0,\nactualizat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY termen (termen)" );
		$l = 'CHARACTER SET ascii COLLATE ascii_bin NOT NULL'; // indexul are doar litere simple; compararea lor bruta e de cateva ori mai rapida
		mro_tabel( 'index', "produs bigint unsigned NOT NULL,\nnume text $l,\ngrup text $l,\ncoduri text $l,\nrest mediumtext $l,\nmodificat datetime NOT NULL,\nPRIMARY KEY  (produs)" );
		delete_transient( 'mro_index_ok' ); mro_index_tot( defined( 'WP_CLI' ) && WP_CLI ? 60 : 3 );
	},
	'porneste' => function () {
		add_action( 'mro_index_tot', fn() => mro_index_tot() );
		// Ce se schimba la un produs, la o varianta sau la o categorie iese din index si se scrie din nou la prima cautare.
		$uita = fn( $id ) => in_array( get_post_type( $id ), array( 'product', 'product_variation' ), true ) ? mro_index_uita( array( wp_get_post_parent_id( $id ) ?: $id ) ) : null;
		foreach ( array( 'woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation', 'trashed_post', 'untrashed_post', 'before_delete_post' ) as $k ) { add_action( $k, $uita ); }
		$termen = fn( $id, $tx ) => is_object_in_taxonomy( 'product', $tx ) ? mro_index_uita( get_objects_in_term( array_merge( array( $id ), is_taxonomy_hierarchical( $tx ) ? get_term_children( $id, $tx ) : array() ), $tx ) ) : null;
		add_action( 'edited_term', fn( $id, $tt, $tx ) => $termen( $id, $tx ), 10, 3 ); add_action( 'pre_delete_term', $termen, 10, 2 );
		$ultima = null; $cauta = function ( string $t, int $n ) use ( &$ultima ): array { return $ultima && $ultima['t'] === $t && $ultima['n'] >= $n ? $ultima : $ultima = mro_cauta( $t, $n ) + array( 't' => $t, 'n' => $n ); };
		add_action( 'mro_zona_cautare', function () {
			echo '<button type="button" class="mro-cauta__buton" aria-expanded="false" aria-controls="mro-cauta" aria-label="Caută">' . mro_icon( 'lupa' ) . '</button><form role="search" method="get" class="mro-cauta" action="' . esc_url( home_url( '/' ) ) . '"><label class="mro-ascuns" for="mro-cauta">Caută produse</label><input class="mro-camp" id="mro-cauta" type="search" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="Caută produse" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="mro-cauta-lista"><input type="hidden" name="post_type" value="product"><button type="submit" aria-label="Caută">' . mro_icon( 'lupa' ) . '</button><div class="mro-cauta__lista" id="mro-cauta-lista" role="listbox" hidden></div></form>'; // phpcs:ignore
		} );
		add_action( 'pre_get_posts', function ( $q ) use ( $cauta ) {
			$s = (string) $q->get( 's' ); $pr = $q->is_main_query();
			// Filtrele din stanga isi numara produsele cu interogarea lor; pornesc de la aceleasi rezultate, altfel dispar la „vaze” sau „vazza”.
			if ( '' === $s || is_admin() || 'product' !== $q->get( 'post_type' ) || ( ! $pr && ( ! is_search() || $s !== get_query_var( 's' ) ) ) ) { return; }
			$ids = $cauta( wp_unslash( $s ), 500 )['ids']; $deja = array_filter( (array) $q->get( 'post__in' ) );
			$q->set( 'post__in', ( $deja ? array_values( array_intersect( $ids, array_map( 'absint', $deja ) ) ) : $ids ) ?: array( 0 ) );
			if ( ! $pr ) { $q->set( 's', '' ); return; }
			if ( ! $q->get( 'orderby' ) || 'relevance' === $q->get( 'orderby' ) ) { $q->set( 'orderby', 'post__in' ); }
			add_filter( 'posts_search', fn( $w, $qq ) => $qq->is_main_query() ? '' : $w, 99, 2 );
		}, 20 );
		// Codul unei variante deschide produsul cu varianta aleasa. Cand am cautat altceva decat a scris clientul, ii spunem si nu il trimitem direct la produs.
		add_action( 'template_redirect', function () use ( &$ultima ) { if ( $ultima && $ultima['varianta'] && is_search() ) { wp_safe_redirect( get_permalink( $ultima['varianta'] ) ); exit; } }, 9 );
		add_filter( 'woocommerce_redirect_single_search_result', function ( $da ) use ( &$ultima ) { return $da && empty( $ultima['nota'] ); } );
		add_filter( 'render_block_core/query-title', function ( $h ) use ( &$ultima ) { return is_search() && ! empty( $ultima['nota'] ) ? $h . '<p class="mro-cauta__nota">' . esc_html( $ultima['nota'] ) . '</p>' : $h; } );
		mro_ajax( 'cauta', function () use ( $cauta ) {
			global $wpdb;
			$t = mb_substr( trim( mro_cere( 't' ) ), 0, 60 ); if ( mb_strlen( $t ) < 2 ) { return array( 'html' => '' ); }
			$n = max( 1, (int) mro_set( 'cautare-live', 'cate' ) ); $r = $cauta( $t, 40 ); $ids = $r['ids']; $h = '';
			foreach ( array_slice( array_filter( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) ) ?: array(), fn( $c ) => mro_se_potriveste( $r['cuvinte'] ?: mro_cuvinte( $t ), $c->name ) ), 0, 3 ) as $c ) { $h .= '<a role="option" class="mro-cauta__cat" href="' . esc_url( get_term_link( $c ) ) . '">' . esc_html( $c->name ) . ' <small>' . esc_html( mro_cate( (int) $c->count, 'produs', 'produse' ) ) . '</small></a>'; }
			foreach ( $r['varianta'] ? array( $r['varianta'] ) : array_slice( $ids, 0, $n ) as $i ) { $p = wc_get_product( $i ); if ( $p ) { $h .= '<a role="option" href="' . esc_url( $p->get_permalink() ) . '">' . $p->get_image( 'woocommerce_gallery_thumbnail', array( 'alt' => '' ) ) . '<span>' . esc_html( $p->get_name() ) . '</span><span>' . $p->get_price_html() . '</span></a>'; } }
			$h = $h && $r['nota'] ? '<p class="mro-cauta__nota">' . esc_html( $r['nota'] ) . '</p>' . $h : $h;
			if ( mro_cere( 'final' ) && ! mro_prea_des( 'cautari', 40, HOUR_IN_SECONDS ) ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mro_cautari (termen,nr,rezultate,actualizat) VALUES (%s,1,%d,%s) ON DUPLICATE KEY UPDATE nr=nr+1, rezultate=VALUES(rezultate), actualizat=VALUES(actualizat)", mb_strtolower( $t ), $r['gasite'], current_time( 'mysql', true ) ) );
			}
			return array( 'html' => $h ? $h . ( count( $ids ) > $n ? '<a role="option" class="mro-cauta__tot" href="' . esc_url( add_query_arg( array( 's' => rawurlencode( $t ), 'post_type' => 'product' ), home_url( '/' ) ) ) . '">Vezi toate rezultatele</a>' : '' ) : '<p>Nu am găsit nimic pentru „' . esc_html( $t ) . '”.</p>' );
		}, false );
	},
);
