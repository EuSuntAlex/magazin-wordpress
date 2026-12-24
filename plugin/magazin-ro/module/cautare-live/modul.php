<?php
/** Cautare cu rezultate pe loc. Cauta in nume, descriere si SKU, cu sau fara diacritice. */
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Căutare cu rezultate pe loc', 'grup' => 'produs', 'descriere' => 'Produse și categorii pe măsură ce scrii. Găsește după SKU și fără diacritice. Ține minte ce au căutat clienții și nu au găsit.',
	'setari' => array( 'cate' => array( 'eticheta' => 'Câte rezultate', 'tip' => 'numar', 'implicit' => 6 ) ),
	'lista' => array( 'titlu' => 'Căutări', 'tabel' => 'cautari', 'coloane' => array( 'termen' => 'Căutare', 'nr' => 'De câte ori', 'rezultate' => 'Produse găsite', 'actualizat' => 'Ultima dată' ), 'ordine' => 'rezultate ASC, nr DESC' ),
	'activare' => fn() => mro_tabel( 'cautari', "id bigint unsigned NOT NULL AUTO_INCREMENT,\ntermen varchar(100) NOT NULL,\nnr int unsigned NOT NULL DEFAULT 1,\nrezultate int unsigned NOT NULL DEFAULT 0,\nactualizat datetime NOT NULL,\nPRIMARY KEY  (id),\nUNIQUE KEY termen (termen)" ),
	'porneste' => function () {
		$cauta = fn( string $t, int $n ) => array_slice( array_filter( array_map( 'absint', WC_Data_Store::load( 'product' )->search_products( wc_clean( $t ), '', false, false, $n ) ), fn( $i ) => $i && 'product' === get_post_type( $i ) ), 0, $n );
		add_action( 'mro_zona_cautare', function () {
			echo '<button type="button" class="mro-cauta__buton" aria-expanded="false" aria-controls="mro-cauta" aria-label="Caută">' . mro_icon( 'lupa' ) . '</button><form role="search" method="get" class="mro-cauta" action="' . esc_url( home_url( '/' ) ) . '"><label class="mro-ascuns" for="mro-cauta">Caută produse</label><input class="mro-camp" id="mro-cauta" type="search" name="s" value="' . esc_attr( get_search_query() ) . '" placeholder="Caută produse" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="mro-cauta-lista"><input type="hidden" name="post_type" value="product"><button type="submit" aria-label="Caută">' . mro_icon( 'lupa' ) . '</button><div class="mro-cauta__lista" id="mro-cauta-lista" role="listbox" hidden></div></form>'; // phpcs:ignore
		} );
		add_action( 'pre_get_posts', function ( $q ) use ( $cauta ) {
			if ( ! is_admin() && $q->is_main_query() && $q->is_search() && 'product' === $q->get( 'post_type' ) && $q->get( 's' ) ) {
				$q->set( 'post__in', $cauta( $q->get( 's' ), 500 ) ?: array( 0 ) );
				if ( ! $q->get( 'orderby' ) || 'relevance' === $q->get( 'orderby' ) ) { $q->set( 'orderby', 'post__in' ); }
				add_filter( 'posts_search', fn( $w, $qq ) => $qq->is_main_query() ? '' : $w, 99, 2 );
			}
		}, 20 );
		mro_ajax( 'cauta', function () use ( $cauta ) {
			global $wpdb;
			$t = mb_substr( trim( mro_cere( 't' ) ), 0, 60 ); if ( mb_strlen( $t ) < 2 ) { return array( 'html' => '' ); }
			$n = max( 1, (int) mro_set( 'cautare-live', 'cate' ) ); $ids = $cauta( $t, 40 ); $h = '';
			foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'name__like' => $t, 'number' => 3, 'hide_empty' => true ) ) ?: array() as $c ) { $h .= '<a role="option" class="mro-cauta__cat" href="' . esc_url( get_term_link( $c ) ) . '">' . esc_html( $c->name ) . ' <small>' . (int) $c->count . ' produse</small></a>'; }
			foreach ( array_slice( $ids, 0, $n ) as $i ) { $p = wc_get_product( $i ); if ( $p && $p->is_visible() ) { $h .= '<a role="option" href="' . esc_url( $p->get_permalink() ) . '">' . $p->get_image( 'woocommerce_gallery_thumbnail', array( 'alt' => '' ) ) . '<span>' . esc_html( $p->get_name() ) . '</span><span>' . $p->get_price_html() . '</span></a>'; } }
			if ( mro_cere( 'final' ) && ! mro_prea_des( 'cautari', 40, HOUR_IN_SECONDS ) ) {
				$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}mro_cautari (termen,nr,rezultate,actualizat) VALUES (%s,1,%d,%s) ON DUPLICATE KEY UPDATE nr=nr+1, rezultate=VALUES(rezultate), actualizat=VALUES(actualizat)", mb_strtolower( $t ), count( $ids ), current_time( 'mysql', true ) ) );
			}
			return array( 'html' => $h ? $h . ( count( $ids ) > $n ? '<a role="option" class="mro-cauta__tot" href="' . esc_url( add_query_arg( array( 's' => rawurlencode( $t ), 'post_type' => 'product' ), home_url( '/' ) ) ) . '">Vezi toate rezultatele</a>' : '' ) : '<p>Nu am găsit nimic pentru „' . esc_html( $t ) . '”.</p>' );
		}, false );
	},
);
