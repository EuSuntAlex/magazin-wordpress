<?php
/** Pagina „Magazin” din administrare: comutatoare si setari pentru fiecare modul, plus listele modulelor. */
defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	add_menu_page( 'Magazin', 'Magazin', 'manage_woocommerce', 'magazin-ro', 'mro_admin_module', 'dashicons-store', 54 );
	add_submenu_page( 'magazin-ro', 'Funcții', 'Funcții', 'manage_woocommerce', 'magazin-ro', 'mro_admin_module' );
	add_submenu_page( 'magazin-ro', 'Verificare înainte de lansare', 'Verificare', 'manage_options', 'mro-verificare', 'mro_admin_verificare' );
	foreach ( mro_module() as $slug => $d ) {
		if ( ! empty( $d['lista'] ) && mro_activ( $slug ) ) {
			add_submenu_page( 'magazin-ro', $d['lista']['titlu'], $d['lista']['titlu'], 'manage_woocommerce', 'mro-' . $d['lista']['tabel'], fn() => isset( $d['lista']['pagina'] ) ? $d['lista']['pagina']( $d['lista'] ) : mro_admin_lista( $d['lista'] ) );
		}
	}
} );
add_filter( 'plugin_action_links_' . plugin_basename( MRO_FISIER ), fn( $l ) => array( '<a href="' . esc_url( admin_url( 'admin.php?page=magazin-ro' ) ) . '">Funcții</a>' ) + $l );

/** Ce cere legea poate opri doar administratorul site-ului, nu si clientul. */
function mro_blocat( string $slug ): bool {
	return 'legal' === ( mro_module()[ $slug ]['grup'] ?? '' ) && mro_activ( $slug ) && ! current_user_can( 'manage_options' );
}

function mro_camp_curat( array $c, $v ) {
	$v = is_scalar( $v ) ? (string) wp_unslash( $v ) : '';
	return match ( $c['tip'] ?? 'text' ) {
		'da_nu'  => (int) (bool) $v,
		'numar'  => '' === $v ? '' : (float) str_replace( ',', '.', $v ),
		'zona'   => sanitize_textarea_field( $v ),
		'url'    => esc_url_raw( $v ),
		'email'  => sanitize_email( $v ),
		'pagina' => absint( $v ),
		'alege'  => isset( $c['optiuni'][ $v ] ) ? $v : $c['implicit'],
		'data'   => preg_match( '/^\d{4}-\d\d-\d\d$/', $v ) ? $v : '',
		'parola' => mro_ascunde( trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', $v ) ) ),
		default  => sanitize_text_field( $v ),
	};
}

add_action( 'admin_post_mro_salveaza', function () {
	check_admin_referer( 'mro_salveaza' );
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( 'Nu ai acces.' );
	}
	$activ = array(); $s = $vechi = get_option( 'mro_setari', array() );
	foreach ( mro_module() as $slug => $d ) {
		$activ[ $slug ] = empty( $_POST['activ'][ $slug ] ) && ! mro_blocat( $slug ) ? 0 : 1;
		foreach ( $d['setari'] as $k => $c ) {
			if ( ! isset( $_POST['set'][ $slug ][ $k ] ) ) { continue; }
			$v = mro_camp_curat( $c, $_POST['set'][ $slug ][ $k ] ); // phpcs:ignore
			// O parola nu se arata niciodata in panou, deci campul gol inseamna „neschimbata”. Cand se schimba serviciul de care tine, cea veche nu mai e buna la nimic.
			if ( 'parola' === ( $c['tip'] ?? '' ) && '' === $v ) { $de = $c['tine_de'] ?? ''; if ( $de && ( $vechi[ $slug ][ $de ] ?? '' ) !== ( $s[ $slug ][ $de ] ?? '' ) ) { unset( $s[ $slug ][ $k ] ); } continue; }
			$s[ $slug ][ $k ] = $v;
		}
	}
	update_option( 'mro_module', $activ ); delete_option( 'mro_module_noi' );
	update_option( 'mro_setari', $s );
	set_transient( 'mro_reactiveaza', 1, HOUR_IN_SECONDS );
	WC_Cache_Helper::get_transient_version( 'product', true );
	wp_safe_redirect( admin_url( 'admin.php?page=magazin-ro&salvat=1&grup=' . sanitize_key( mro_cere( 'grup' ) ) ) );
	exit;
} );

function mro_admin_camp( string $slug, string $k, array $c ): void {
	$n = "set[$slug][$k]"; $id = "mro-$slug-$k"; $v = get_option( 'mro_setari', array() )[ $slug ][ $k ] ?? $c['implicit'];
	echo '<p class="mro-c"><label for="' . esc_attr( $id ) . '">' . esc_html( $c['eticheta'] ) . '</label>';
	switch ( $c['tip'] ?? 'text' ) {
		case 'da_nu':
			echo '<input type="hidden" name="' . esc_attr( $n ) . '" value="0"><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="1"' . checked( $v, 1, false ) . '>';
			break;
		case 'zona':
			echo '<textarea rows="4" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">' . esc_textarea( $v ) . '</textarea>';
			break;
		case 'alege':
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '">';
			foreach ( $c['optiuni'] as $o => $e ) { echo '<option value="' . esc_attr( $o ) . '"' . selected( $v, $o, false ) . '>' . esc_html( $e ) . '</option>'; }
			echo '</select>';
			break;
		case 'pagina':
			echo wp_dropdown_pages( array( 'name' => $n, 'id' => $id, 'echo' => 0, 'selected' => (int) $v, 'show_option_none' => 'Niciuna', 'option_none_value' => 0 ) ); // phpcs:ignore
			break;
		case 'parola':
			echo '<input type="password" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( '' === (string) $v ? '' : ( mro_dezvaluie( (string) $v ) ? 'Salvată. Scrie alta doar ca s-o schimbi.' : 'Cea salvată nu se mai poate citi. Scrie-o din nou.' ) ) . '">';
			break;
		default:
			$t = array( 'numar' => 'number', 'url' => 'url', 'email' => 'email', 'data' => 'date' )[ $c['tip'] ?? '' ] ?? 'text';
			echo '<input type="' . esc_attr( $t ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $n ) . '" value="' . esc_attr( $v ) . '"' . ( 'number' === $t ? ' step="' . esc_attr( $c['pas'] ?? 'any' ) . '" min="0"' : '' ) . '>';
	}
	echo empty( $c['ajutor'] ) ? '</p>' : '<small>' . esc_html( $c['ajutor'] ) . '</small></p>';
}

function mro_admin_module(): void {
	$m = mro_module(); $n = count( array_filter( array_keys( $m ), 'mro_activ' ) ); $gr = array();
	foreach ( mro_grupuri() as $g => $e ) { $x = array_filter( $m, fn( $d ) => $g === $d['grup'] ); if ( $x ) { $gr[ $g ] = array( $e, $x ); } }
	$ales = isset( $gr[ mro_cere( 'grup' ) ] ) ? mro_cere( 'grup' ) : array_key_first( $gr ); $noi = array_intersect_key( $m, array_flip( (array) get_option( 'mro_module_noi', array() ) ) );
	?>
<style>.mro-a{max-width:1080px}.mro-a h2.mro-g{margin:1.6em 0 .6em;font-size:1.35em}.mro-l{background:#fff;border:1px solid #dcdcde}.mro-m{display:grid;grid-template-columns:54px 1fr;padding:14px 16px;border-top:1px solid #ececee}.mro-m:first-child{border:0}.mro-m[hidden]{display:none}.mro-m h3{margin:0;font-size:14.5px}.mro-m>div>p{margin:.25em 0 0;color:#50575e;max-width:78ch}.mro-lege{max-width:78ch}.mro-m details{margin-top:8px}.mro-m summary{cursor:pointer;color:#2271b1;width:max-content}.mro-c{display:grid;grid-template-columns:minmax(180px,260px) minmax(0,420px);gap:4px 16px;align-items:center;margin:.7em 0!important}.mro-c small{grid-column:2;color:#646970}.mro-c input:not([type=checkbox]),.mro-c textarea,.mro-c select{width:100%;max-width:none}.mro-s{appearance:none;width:38px!important;height:22px!important;border-radius:22px!important;background:#a7aaad!important;border:0!important;position:relative;margin:0!important;cursor:pointer}.mro-s::before{content:""!important;position:absolute;left:3px;top:3px;width:16px!important;height:16px!important;border-radius:50%;background:#fff;margin:0!important;float:none!important}.mro-s:checked{background:#1a7f37!important}.mro-s:checked::before{left:19px}.mro-s:disabled{opacity:.55;cursor:not-allowed}.mro-j{position:sticky;bottom:0;background:#f0f0f1;padding:12px 0;display:flex;gap:16px;align-items:center;z-index:2}.mro-a .nav-tab-wrapper{margin:14px 0 0;display:flex;flex-wrap:wrap;padding:0}.mro-a .nav-tab{margin:0 6px -1px 0;font-weight:600}.mro-a.js section{display:none}.mro-a.js section.ales,.mro-a.cauta section{display:block}.mro-a.cauta section.gol{display:none}.mro-nimic{display:none}.mro-nou{margin-left:6px;padding:1px 7px;border-radius:3px;background:#1a7f37;color:#fff;font-size:12px;font-weight:600}@media(max-width:782px){.mro-c{grid-template-columns:1fr}.mro-c small{grid-column:1}.mro-a .nav-tab{margin:0 6px 6px 0}}</style>
<div class="wrap mro-a"><h1>Funcțiile magazinului</h1>
	<?php if ( isset( $_GET['salvat'] ) ) : // phpcs:ignore ?><div class="notice notice-success is-dismissible"><p>Am salvat.</p></div><?php endif; ?>
	<?php if ( $noi ) : $lista = fn( array $l ) => implode( ', ', array_map( fn( $s, $d ) => '<a href="#modul-' . esc_attr( $s ) . '">' . esc_html( $d['titlu'] ) . '</a>', array_keys( $l ), $l ) ); $lege = array_filter( $noi, fn( $d ) => 'legal' === $d['grup'] ); $alte = array_diff_key( $noi, $lege ); ?>
	<div class="notice notice-info"><p>Versiunea <?php echo esc_html( MRO_VERSIUNE ) . ( 1 === count( $alte ) + count( $lege ) ? ' a adus o funcție nouă.' : ' a adus funcții noi.' ); echo ( $alte ? ( 1 === count( $alte ) ? ' Pornește-o, dacă îți folosește: ' : ' Pornește-le pe cele care îți folosesc: ' ) . $lista( $alte ) . '.' : '' ) . ( $lege ? ' Cerute de lege, deci deja pornite: ' . $lista( $lege ) . '.' : '' ); // phpcs:ignore ?></p></div><?php endif; ?>
	<p>Sunt pornite <?php echo (int) $n; ?> din <?php echo count( $m ); ?>. Când oprești o funcție, dispare din magazin, dar setările și datele ei rămân.</p>
	<p><label for="mro-f" class="screen-reader-text">Caută în toate funcțiile</label><input type="search" id="mro-f" class="regular-text" placeholder="Caută în toate funcțiile"></p>
	<nav class="nav-tab-wrapper" aria-label="Grupuri de funcții"><?php foreach ( $gr as $g => $x ) { echo '<a class="nav-tab' . ( $g === $ales ? ' nav-tab-active' : '' ) . '" href="#grup-' . esc_attr( $g ) . '">' . esc_html( $x[0] ) . '</a>'; } ?></nav>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mro_salveaza"><input type="hidden" name="grup" value="<?php echo esc_attr( $ales ); ?>"><?php wp_nonce_field( 'mro_salveaza' ); ?>
	<?php foreach ( $gr as $g => list( $e, $x ) ) : ?>
		<section id="grup-<?php echo esc_attr( $g ); ?>"<?php echo $g === $ales ? ' class="ales"' : ''; ?>><h2 class="mro-g"><?php echo esc_html( $e ); ?></h2><?php if ( array_filter( array_keys( $x ), 'mro_blocat' ) ) : ?><p class="mro-lege">Funcțiile de aici sunt cerute de lege, deci rămân pornite. Le poate opri doar cine administrează site-ul. Setările le schimbi tu.</p><?php endif; ?><div class="mro-l">
		<?php foreach ( $x as $slug => $d ) : $lege = mro_blocat( $slug ); ?>
			<div class="mro-m" id="modul-<?php echo esc_attr( $slug ); ?>"><input type="checkbox" class="mro-s" name="activ[<?php echo esc_attr( $slug ); ?>]" value="1" <?php checked( mro_activ( $slug ) ); disabled( $lege ); ?> aria-labelledby="mro-t-<?php echo esc_attr( $slug ); ?>">
				<div><h3 id="mro-t-<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $d['titlu'] ) . ( isset( $noi[ $slug ] ) ? ' <span class="mro-nou">Nouă</span>' : '' ); ?></h3><p><?php echo esc_html( $d['descriere'] ); ?></p>
				<?php if ( $d['setari'] ) : ?><details><summary>Setări</summary><?php foreach ( $d['setari'] as $k => $c ) { mro_admin_camp( $slug, $k, $c ); } ?></details><?php endif; ?></div></div>
		<?php endforeach; ?></div></section>
	<?php endforeach; ?>
	<p class="mro-nimic" role="status">Nicio funcție nu se potrivește.</p>
	<div class="mro-j"><?php submit_button( 'Salvează', 'primary', '', false ); ?></div></form></div>
<script>(function(){
const a=document.querySelector('.mro-a'),f=document.getElementById('mro-f'),g=a.querySelector('[name=grup]'),s=[...a.querySelectorAll('section')],t=[...a.querySelectorAll('.nav-tab')],gol=a.querySelector('.mro-nimic');
const curat=x=>x.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');
function grup(id){g.value=id.slice(5);s.forEach(x=>x.classList.toggle('ales',x.id===id));t.forEach(x=>{const e=x.hash==='#'+id;x.classList.toggle('nav-tab-active',e);e?x.setAttribute('aria-current','true'):x.removeAttribute('aria-current')})}
function cauta(){const v=curat(f.value.trim());let n=0;a.classList.toggle('cauta',!!v);s.forEach(x=>{let k=0;x.querySelectorAll('.mro-m').forEach(m=>{const d=!v||curat(m.textContent).includes(v);m.hidden=!d;k+=d});x.classList.toggle('gol',!k);n+=k});gol.style.display=n?'none':'block';t.forEach(x=>x.classList.toggle('nav-tab-active',!v&&x.hash==='#grup-'+g.value))}
/* linkurile de forma #modul-retragere deschid grupul si setarile functiei */
function adresa(){const x=/^#(modul|grup)-[\w-]+$/.test(location.hash)&&document.getElementById(location.hash.slice(1));if(!x)return;f.value='';cauta();grup(x.closest('section').id);const d=x.matches('.mro-m')&&x.querySelector('details');if(d)d.open=true;if(x.matches('.mro-m'))x.scrollIntoView({block:'center'})}
a.classList.add('js');t.forEach(x=>x.addEventListener('click',e=>{e.preventDefault();f.value='';cauta();grup(x.hash.slice(1));history.replaceState(null,'',x.hash)}));
f.addEventListener('input',cauta);addEventListener('hashchange',adresa);grup('grup-'+g.value);adresa();
})()</script>
	<?php
}

/** Aceeasi verificare ca „wp magazin verifica”, plus emailul de proba. */
function mro_admin_verificare(): void {
	$l = mro_verificare(); $nr = array_count_values( array_column( $l, 'stare' ) ) + array( 'opreste' => 0, 'lansare' => 0, 'bine' => 0 ); $trimis = get_transient( 'mro_email_rezultat' ); delete_transient( 'mro_email_rezultat' );
	$gr = array( 'opreste' => array( 'De reparat acum', '✕' ), 'lansare' => array( mro_local() ? 'De făcut pe găzduire, înainte să deschizi magazinul' : 'De făcut înainte să deschizi magazinul', '!' ), 'bine' => array( 'În regulă', '✓' ) );
	?>
<style>.mro-v{max-width:900px}.mro-v h2{margin:1.8em 0 .6em;font-size:1.25em}.mro-v ul{margin:0;background:#fff;border:1px solid #dcdcde}.mro-v li{display:grid;grid-template-columns:24px minmax(0,1fr) auto;gap:4px 12px;padding:13px 16px;margin:0;border-top:1px solid #ececee}.mro-v li:first-child{border:0}.mro-v li p{margin:.2em 0 0;color:#50575e;max-width:70ch}.mro-v code{display:block;margin-top:.5em;padding:8px 10px;overflow-wrap:anywhere;width:fit-content;max-width:100%;box-sizing:border-box}.mro-v .semn{width:22px;height:22px;border-radius:50%;color:#fff;text-align:center;line-height:22px;font-weight:700;font-size:12px}.semn.opreste{background:#b32d2e}.semn.lansare{background:#996800}.semn.bine{background:#1a7f37}.mro-v form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:1em}.mro-v li>a{align-self:start;justify-self:start}@media(max-width:600px){.mro-v li{grid-template-columns:24px minmax(0,1fr)}.mro-v li>a{grid-column:2}}</style>
<div class="wrap mro-v"><h1>Verificare înainte de lansare</h1>
	<?php if ( $trimis ) : ?><div class="notice notice-<?php echo $trimis[0] ? 'success' : 'error'; ?>"><p><?php echo esc_html( $trimis[1] ); ?></p></div><?php endif; ?>
	<p style="font-size:15px"><?php echo $nr['opreste'] + $nr['lansare'] ? esc_html( mro_cate( $nr['opreste'] + $nr['lansare'], 'lucru de rezolvat.', 'lucruri de rezolvat.' ) ) : 'Magazinul e gata de lansare.'; ?></p>
	<?php foreach ( $gr as $s => list( $t, $semn ) ) : if ( ! $nr[ $s ] ) { continue; } ?>
		<h2><?php echo esc_html( $t ); ?></h2><ul>
		<?php foreach ( $l as $v ) : if ( $s !== $v['stare'] ) { continue; } ?>
			<li><span class="semn <?php echo esc_attr( $s ); ?>" aria-hidden="true"><?php echo esc_html( $semn ); ?></span><div><strong><?php echo esc_html( $v['titlu'] ); ?></strong><p><?php echo esc_html( $v['text'] ); ?></p><?php foreach ( $v['randuri'] as $r ) { echo str_starts_with( $r, 'curl ' ) ? '<code>' . esc_html( $r ) . '</code>' : '<p>' . esc_html( $r ) . '</p>'; } ?></div><?php if ( $v['link'] && 'bine' !== $s ) : ?><a class="button" href="<?php echo esc_url( admin_url( $v['link'] ) ); ?>" aria-label="Deschide: <?php echo esc_attr( $v['titlu'] ); ?>">Deschide</a><?php endif; ?></li>
		<?php endforeach; ?></ul>
	<?php endforeach; ?>
	<h2>Email de probă</h2><p>Trimite-ți unul și apasă butonul din el. Așa aflăm că emailurile ajung, iar autentificarea în doi pași se poate porni fără să rămâi pe dinafară.</p>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="mro_email_proba"><?php wp_nonce_field( 'mro_email_proba' ); ?><label for="mro-ep" class="screen-reader-text">Adresa ta de email</label><input type="email" id="mro-ep" name="catre" class="regular-text" required value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>"><button class="button button-primary">Trimite emailul de probă</button></form>
	<?php do_action( 'mro_verificare_jos' ); // alte probe, de la functii ?>
</div>
	<?php
}
add_action( 'admin_post_mro_email_proba', function () {
	check_admin_referer( 'mro_email_proba' ); if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Nu ai acces.' ); }
	$c = sanitize_email( mro_cere( 'catre' ) ); $r = mro_email_proba( $c ); set_transient( 'mro_email_rezultat', is_wp_error( $r ) ? array( 0, 'Emailul nu a plecat: ' . $r->get_error_message() ) : array( 1, "L-am trimis la $c. Deschide-l și apasă „Am primit emailul”." ), 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=mro-verificare' ) ); exit;
} );

/** Tabel simplu cu cautare, export CSV, stergere si, unde e cazul, raspuns. */
function mro_admin_lista( array $l ): void {
	global $wpdb;
	$t = $wpdb->prefix . 'mro_' . $l['tabel']; $pag = max( 1, absint( $_GET['paged'] ?? 1 ) ); $c = array_keys( $l['coloane'] ); // phpcs:ignore
	$tot = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ); $r = $wpdb->get_results( "SELECT * FROM $t ORDER BY " . ( $l['ordine'] ?? 'id DESC' ) . ' LIMIT 50 OFFSET ' . ( 50 * ( $pag - 1 ) ) ); // phpcs:ignore
	$adr = fn( $a ) => wp_nonce_url( admin_url( 'admin-post.php?action=' . $a . '&tabel=' . $l['tabel'] ), 'mro_lista' );
	echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html( $l['titlu'] ) . '</h1> <a class="page-title-action" href="' . esc_url( $adr( 'mro_csv' ) ) . '">Descarcă CSV</a><hr class="wp-header-end">';
	if ( ! $r ) { echo '<p>Încă nu e nimic aici.</p></div>'; return; }
	echo '<table class="widefat striped"><thead><tr>'; foreach ( $l['coloane'] as $e ) { echo '<th>' . esc_html( $e ) . '</th>'; } echo '<th></th></tr></thead><tbody>';
	foreach ( $r as $x ) {
		echo '<tr>';
		foreach ( $c as $k ) {
			if ( ( $l['editeaza'] ?? '' ) === $k ) { echo '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'mro_lista', '_wpnonce', false, false ) . '<input type="hidden" name="action" value="mro_raspunde"><input type="hidden" name="tabel" value="' . esc_attr( $l['tabel'] ) . '"><input type="hidden" name="id" value="' . (int) $x->id . '"><textarea name="text" rows="3" style="width:100%;min-width:240px" aria-label="Răspuns">' . esc_textarea( $x->$k ) . '</textarea><br><button class="button">' . ( $x->$k ? 'Actualizează' : 'Răspunde' ) . '</button></form></td>'; continue; } // phpcs:ignore
			$v = (string) $x->$k; $h = nl2br( esc_html( $v ) );
			if ( 'produs' === $k ) { $h = '<a href="' . esc_url( (string) get_edit_post_link( (int) $v ) ) . '">' . esc_html( get_the_title( (int) $v ) ) . '</a>'; } elseif ( 'email' === $k ) { $h = '<a href="mailto:' . esc_attr( $v ) . '">' . esc_html( $v ) . '</a>'; } elseif ( in_array( $k, array( 'creat', 'actualizat' ), true ) ) { $h = esc_html( mro_data_gmt( $v, 'j M Y, H:i' ) ); } elseif ( in_array( $k, array( 'recuperat', 'comanda' ), true ) ) { $h = (int) $v > 0 ? '#' . (int) $v : '–'; }
			echo '<td>' . $h . '</td>'; // phpcs:ignore
		}
		echo '<td><a class="submitdelete" style="color:#b32d2e" href="' . esc_url( $adr( 'mro_sterge' ) . '&id=' . (int) $x->id ) . '" onclick="return confirm(\'Ștergi rândul? Nu se poate reface.\')">Șterge</a></td></tr>';
	}
	echo '</tbody></table>' . ( $tot > 50 ? '<div class="tablenav"><div class="tablenav-pages">' . paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $pag, 'total' => (int) ceil( $tot / 50 ) ) ) . '</div></div>' : '' ) . '</div>'; // phpcs:ignore
}
function mro_lista_ceruta(): array {
	check_admin_referer( 'mro_lista' ); if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Nu ai acces.' ); }
	foreach ( mro_module() as $d ) { if ( ! empty( $d['lista'] ) && $d['lista']['tabel'] === mro_cere( 'tabel' ) ) { return $d['lista']; } } wp_die( 'Lista nu există.' );
}
add_action( 'admin_post_mro_csv', function () {
	global $wpdb; $l = mro_lista_ceruta(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="' . $l['tabel'] . '-' . wp_date( 'Y-m-d' ) . '.csv"' );
	$o = fopen( 'php://output', 'w' ); fwrite( $o, "\xEF\xBB\xBF" ); fputcsv( $o, array_values( $l['coloane'] ), ',', '"', '' ); // phpcs:ignore
	// Un text care incepe cu = + - @ ar fi rulat ca formula in Excel.
	foreach ( $wpdb->get_results( "SELECT * FROM {$wpdb->prefix}mro_{$l['tabel']} ORDER BY id" ) as $r ) { fputcsv( $o, array_map( fn( $k ) => is_numeric( $r->$k ) || ! preg_match( '/^[=+\-@\t\r]/', (string) $r->$k ) ? $r->$k : "'" . $r->$k, array_keys( $l['coloane'] ) ), ',', '"', '' ); } exit; // phpcs:ignore
} );
add_action( 'admin_post_mro_sterge', function () { global $wpdb; $l = mro_lista_ceruta(); $wpdb->delete( $wpdb->prefix . 'mro_' . $l['tabel'], array( 'id' => absint( mro_cere( 'id' ) ) ) ); wp_safe_redirect( admin_url( 'admin.php?page=mro-' . $l['tabel'] ) ); exit; } );
add_action( 'admin_post_mro_raspunde', function () {
	global $wpdb; $l = mro_lista_ceruta(); $t = $wpdb->prefix . 'mro_' . $l['tabel']; $id = absint( mro_cere( 'id' ) );
	if ( ! empty( $l['editeaza'] ) ) { $wpdb->update( $t, array( $l['editeaza'] => sanitize_textarea_field( wp_unslash( $_POST['text'] ?? '' ) ) ), array( 'id' => $id ) ); do_action( 'mro_lista_salvat_' . $l['tabel'], $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id=%d", $id ) ) ); } // phpcs:ignore
	wp_safe_redirect( admin_url( 'admin.php?page=mro-' . $l['tabel'] ) ); exit;
} );
