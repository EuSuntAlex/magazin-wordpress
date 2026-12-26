<?php
/** Incape cosul intr-un sertar de easybox? Asezarea cutiilor se cauta in nucleu/curier.php; aici sunt doar limitele easybox-ului. */
defined( 'ABSPATH' ) || exit;

/** De ce nu poate merge cosul la easybox; '' daca poate. Produsele fara dimensiuni tin de limita de randuri din pluginul Sameday. */
function mro_sameday_nu_incape( array $randuri ): string {
	return mro_colet_nu_incape( $randuri, (string) mro_set( 'sameday', 'colet' ), (float) mro_set( 'sameday', 'greutate' ), (int) ( get_option( 'woocommerce_samedaycourier_settings', array() )['locker_max_items'] ?? 5 ) );
}
