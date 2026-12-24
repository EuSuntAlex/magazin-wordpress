<?php
defined( 'ABSPATH' ) || exit;
return array(
	'titlu' => 'Trimite unui prieten', 'grup' => 'produs', 'descriere' => 'Buton care deschide meniul de partajare al telefonului sau copiază linkul. Fără scripturi de la rețele sociale.',
	'porneste' => fn() => add_action( 'mro_zona_produs-cos', fn( $p ) => $p ? print '<div class="mro-actiuni"><button type="button" class="mro-link" data-mro-partajeaza="' . esc_url( $p->get_permalink() ) . '" data-titlu="' . esc_attr( $p->get_name() ) . '">Trimite unui prieten</button></div>' : null, 12 ),
);
