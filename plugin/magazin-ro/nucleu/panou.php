<?php
/** Bucatile comune ale paginilor din meniul Magazin: aspectul, mesajul de dupa salvare, formularele, fisierul urcat si cel de descarcat. */
defined( 'ABSPATH' ) || exit;

/** Aspectul paginilor cu casute, campuri si tabele. Pagina sta in <div class="wrap mro-p">; $x e ce are ea in plus. Un tabel cu clasa „stivuit” isi pune, pe telefon, celulele una sub alta, cu numele din data-e. */
function mro_panou_stil( string $x = '' ): void {
	echo '<style>.mro-p{max-width:1180px}.mro-p .cutie{background:#fff;border:1px solid #dcdcde;padding:18px 20px;margin:16px 0}.mro-p .cutie h2{margin:0 0 .5em;font-size:1.2em}.mro-p .cutie>p,.mro-p .cutie>form>p{max-width:78ch}.mro-p .camp{display:grid;grid-template-columns:minmax(200px,300px) minmax(0,440px);gap:4px 16px;align-items:center;margin:.8em 0}.mro-p .camp small{grid-column:2;color:#50575e}.mro-p .camp input[type=text],.mro-p .camp input[type=url],.mro-p .camp input[type=month],.mro-p .camp select,.mro-p .camp textarea{width:100%;max-width:none}.mro-p .derulat{overflow-x:auto;border:1px solid #dcdcde;margin:12px 0}.mro-p .derulat table{border:0;min-width:100%;width:auto}.mro-p .derulat th{vertical-align:bottom;white-space:nowrap}.mro-p .derulat td{white-space:nowrap}.mro-p td.nr{text-align:right;font-variant-numeric:tabular-nums}.mro-p th.nr{text-align:right}.mro-p tfoot td{font-weight:600}.mro-p del{color:#646970}.mro-p .rosu{color:#b32d2e}.mro-p .sters{color:#646970}.mro-p .jos{display:flex;flex-wrap:wrap;gap:10px 16px;align-items:center;margin-top:16px}.mro-p progress{width:100%;height:18px}'
		. '@media(max-width:782px){.mro-p .camp{grid-template-columns:minmax(0,1fr)}.mro-p .camp input[type=file]{max-width:100%}.mro-p .camp small{grid-column:1}.mro-p .stivuit,.mro-p .stivuit tbody,.mro-p .stivuit tfoot,.mro-p .stivuit tr,.mro-p .stivuit td{display:block;max-width:none;white-space:normal;text-align:left}.mro-p .stivuit thead,.mro-p .stivuit td:empty,.mro-p .stivuit .fara-telefon{display:none}.mro-p .stivuit tr{padding:9px 12px;border-top:1px solid #ececee}.mro-p .stivuit tr:first-child{border:0}.mro-p .stivuit tbody td,.mro-p .stivuit tfoot td{padding:2px 0;border:0}.mro-p .stivuit tfoot tr{border-top:1px solid #c3c4c7}.mro-p .stivuit td[data-e]::before{content:attr(data-e) " ";color:#50575e}}' . $x . '</style>'; // phpcs:ignore
}

/** Mesajul de dupa o actiune, pastrat pana la pagina urmatoare. */
function mro_panou_spune( string $t, bool $bine = false ): void { set_transient( 'mro_panou_' . get_current_user_id(), array( $bine, $t ), 5 * MINUTE_IN_SECONDS ); }
function mro_panou_mesaj(): void { $k = 'mro_panou_' . get_current_user_id(); $m = get_transient( $k ); delete_transient( $k ); if ( $m ) { echo '<div class="notice notice-' . ( $m[0] ? 'success' : 'error' ) . '"><p>' . nl2br( esc_html( $m[1] ) ) . '</p></div>'; } }

/** Inceputul unui formular pentru actiunea $actiune din admin-post.php, cu jetonul ei. */
function mro_panou_forma( string $id, string $actiune, array $ascunse = array(), bool $fisier = false ): void {
	echo '<form id="' . esc_attr( $id ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $fisier ? ' enctype="multipart/form-data"' : '' ) . '>'; wp_nonce_field( $actiune, '_wpnonce', false );
	foreach ( array( 'action' => $actiune ) + $ascunse as $k => $v ) { echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">'; }
}
/** Leaga o actiune din admin-post.php: jetonul, dreptul, apoi functia, care intoarce adresa la care se merge. */
function mro_panou_actiune( string $actiune, callable $f, string $drept = 'manage_woocommerce' ): void {
	add_action( "admin_post_$actiune", function () use ( $actiune, $f, $drept ) { check_admin_referer( $actiune ); if ( ! current_user_can( $drept ) ) { wp_die( 'Nu ai acces.', '', array( 'response' => 403 ) ); } wp_safe_redirect( $f() ); exit; } );
}

/** Fisierul urcat in campul $camp, mutat intr-un loc temporar: array( calea, eroarea ). Amandoua goale cand omul nu a ales niciunul. */
function mro_panou_fisier( string $camp ): array {
	$x = $_FILES[ $camp ] ?? array(); $e = (int) ( $x['error'] ?? UPLOAD_ERR_NO_FILE ); // phpcs:ignore
	if ( UPLOAD_ERR_OK === $e && is_uploaded_file( $x['tmp_name'] ) ) { $t = wp_tempnam( $camp ); move_uploaded_file( $x['tmp_name'], $t ); return array( $t, '' ); } // phpcs:ignore
	if ( UPLOAD_ERR_NO_FILE === $e ) { return array( '', '' ); } return array( '', in_array( $e, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'Fișierul e mai mare decât primește serverul: ' . size_format( wp_max_upload_size() ) . '.' : 'Fișierul nu s-a încărcat până la capăt. Mai încearcă o dată.' );
}
/** Trimite un fisier Excel spre descarcare si incheie pagina. $foi = numele foii => randuri. */
function mro_panou_excel( string $nume, array $foi ): void {
	$f = wp_tempnam( 'excel' ); try { mro_foaie_scrie( $f, $foi ); } catch ( MRO_Fisier_Gresit $e ) { wp_die( esc_html( $e->getMessage() ) ); }
	nocache_headers(); header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' ); header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $nume ) . '"' ); header( 'Content-Length: ' . filesize( $f ) ); readfile( $f ); unlink( $f ); exit; // phpcs:ignore
}
