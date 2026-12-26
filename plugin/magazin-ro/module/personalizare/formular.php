<?php
/** Campurile de pe pagina produsului. $d: „p” (produsul) si „campuri”. */
defined( 'ABSPATH' ) || exit; $p = $d['p']; $pid = $p->get_id(); $scris = is_array( $_POST['mro_pers'][ $pid ] ?? null ) && wc_notice_count( 'error' ) ? wp_unslash( $_POST['mro_pers'][ $pid ] ) : array(); // phpcs:ignore
$are_poza = false; $unic = false; ?>
<fieldset class="mro-pers" data-mro-pers <?php echo mro_valuta_atribute(); // phpcs:ignore ?> data-pret="<?php echo esc_attr( $p->is_type( 'variable' ) ? '' : round( (float) wc_get_price_to_display( $p ), 2 ) ); ?>">
	<legend>Personalizează</legend>
	<?php foreach ( $d['campuri'] as $id => $c ) :
		$n = "mro_pers[$pid][$id]"; $i = "mro-pers-$pid-$id"; $v = is_scalar( $scris[ $id ] ?? '' ) ? (string) ( $scris[ $id ] ?? '' ) : ''; $cere = $c['cere'] ? ' required' : ''; $unic = $unic || mro_pers_unic( $c['tip'] ); $are_poza = $are_poza || 'poza' === $c['tip'];
		$ajutor = array_filter( array( $c['ajutor'], 'poza' === $c['tip'] ? 'JPG, PNG sau WebP, cel mult ' . wc_format_localized_decimal( mro_pers_mb() ) . ' MB' . ( $c['max'] ? ", cu latura mică de cel puțin {$c['max']} de pixeli" : '' ) . '.' : ( $c['max'] ? 'Cel mult ' . mro_cate( $c['max'], 'semn', 'semne' ) . '.' : '' ) ) ); $desc = $ajutor ? ' aria-describedby="' . esc_attr( "$i-a" ) . '"' : ''; ?>
	<div class="mro-pers__camp" data-plus="<?php echo esc_attr( $c['pret'] ); ?>">
		<div class="mro-pers__cap"><label for="<?php echo esc_attr( $i ); ?>"><?php echo esc_html( $c['nume'] ); ?></label><?php echo $c['pret'] ? '<p>+' . wc_price( $c['pret'] ) . '</p>' : '', $c['cere'] ? '' : '<p>opțional</p>'; // phpcs:ignore ?></div>
		<?php if ( 'text' === $c['tip'] ) : ?><input class="mro-camp" type="text" name="<?php echo esc_attr( $n ); ?>" maxlength="<?php echo (int) $c['max']; ?>" id="<?php echo esc_attr( $i ); ?>" value="<?php echo esc_attr( $v ); ?>" autocomplete="off"<?php echo $cere . $desc; // phpcs:ignore ?>>
		<?php elseif ( 'mesaj' === $c['tip'] ) : ?><textarea class="mro-camp" name="<?php echo esc_attr( $n ); ?>" maxlength="<?php echo (int) $c['max']; ?>" rows="3" id="<?php echo esc_attr( $i ); ?>"<?php echo $cere . $desc; // phpcs:ignore ?>><?php echo esc_textarea( $v ); ?></textarea>
		<?php elseif ( 'alege' === $c['tip'] ) : ?><select class="mro-camp" name="<?php echo esc_attr( $n ); ?>" id="<?php echo esc_attr( $i ); ?>"<?php echo $cere . $desc; // phpcs:ignore ?>><option value=""><?php echo $c['cere'] ? 'Alege' : 'Fără'; ?></option><?php foreach ( $c['optiuni'] as $o => $x ) { echo '<option value="' . esc_attr( $o ) . '" data-plus="' . esc_attr( $x ) . '"' . selected( $v, (string) $o, false ) . '>' . esc_html( $o . ( $x ? ' (+' . mro_lei( $x ) . ')' : '' ) ) . '</option>'; } ?></select>
		<?php else : ?><input class="mro-camp" type="file" name="<?php echo esc_attr( $n ); ?>" id="<?php echo esc_attr( $i ); ?>" accept="image/jpeg,image/png,image/webp" data-mb="<?php echo esc_attr( mro_pers_mb() ); ?>" data-latura="<?php echo (int) $c['max']; ?>"<?php echo $cere . $desc; // phpcs:ignore ?>><span class="mro-pers__poza" hidden></span><?php endif; ?>
		<?php if ( $ajutor ) : ?><div class="mro-pers__ajutor" id="<?php echo esc_attr( "$i-a" ); ?>"><?php echo implode( '', array_map( fn( $x ) => '<p>' . esc_html( $x ) . '</p>', $ajutor ) ); // phpcs:ignore ?></div><?php endif; ?>
	</div>
	<?php endforeach; ?>
	<?php if ( $unic ) : ?><p class="mro-pers__nota"><?php echo esc_html( mro_set( 'personalizare', 'nota' ) ); ?></p><?php endif; ?>
	<?php if ( $are_poza ) : ?><p class="mro-pers__nota"><?php echo esc_html( 'Trimite doar poze pe care ai voie să le folosești. ' . ( mro_pers_luni() ? 'Le ștergem la ' . mro_cate( mro_pers_luni(), 'lună', 'luni' ) . ' după comandă.' : 'Le păstrăm cu comanda ta.' ) ); ?></p><?php endif; ?>
	<p class="mro-pers__nota" data-mai-multe hidden>Toate bucățile vor fi la fel. Pentru alt text, adaugă produsul în coș încă o dată.</p>
	<p class="mro-pers__total" aria-live="polite" hidden>Cu personalizare: <strong></strong></p>
</fieldset>
