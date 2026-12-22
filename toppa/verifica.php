<?php
/**
 * Salva due volte campi CMB2 reali in un WordPress usa e getta e controlla il database.
 * Uso: php verifica.php <cartella WordPress> <cartella CMB2> <nessuna|filtro|toppa|pr>
 * L'esito è una riga JSON. Non apre un browser: TinyMCE è coperto da run.py.
 */
list( , $lab_wp, $lab_cmb2, $variante ) = $argv;
$_SERVER += array( 'HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => 'POST', 'SERVER_NAME' => 'localhost' );
define( 'WP_ADMIN', true );
require $lab_wp . '/wp-load.php';
if ( 'filtro' === $variante ) {
	add_filter( 'wp_kses_force_legacy_parser', '__return_true', 99 );
}
if ( ( 'toppa' === $variante ) !== function_exists( 'bnb_cmb2_kses_wp72' ) ) {
	exit( "La toppa deve essere in mu-plugins solo per la sua variante.\n" );
}
require $lab_cmb2 . '/init.php';
do_action( 'init' );

$p     = 'lab_';
$campi = function ( $box ) use ( $p ) {
	$box->add_field( array( 'id' => $p . 'wysiwyg', 'type' => 'wysiwyg' ) );
	$box->add_field( array( 'id' => $p . 'textarea', 'type' => 'textarea' ) );
	$box->add_field( array( 'id' => $p . 'small', 'type' => 'textarea_small' ) );
	$box->add_field( array( 'id' => $p . 'oembed', 'type' => 'oembed' ) );
	$box->add_field( array( 'id' => $p . 'apici', 'type' => 'textarea' ) );
	$box->add_field( array( 'id' => $p . 'ripetibile', 'type' => 'textarea', 'repeatable' => true ) );
	$g = $box->add_field( array( 'id' => $p . 'gruppo', 'type' => 'group' ) );
	$box->add_group_field( $g, array( 'id' => 'testo', 'type' => 'wysiwyg' ) );
};

$html  = '<p class="avviso">Vai al <a href="https://example.org/?a=1&amp;b=2" title="Sede">sito</a>, perché l\'ufficio "A" è C:\Documenti\Scuola</p>';
$apici = "<p class='avviso'>Vai al <a href='https://example.org/'>sito</a></p>";
$atteso = array(
	'wysiwyg'    => $html,
	'textarea'   => $html,
	'small'      => $html,
	'oembed'     => $html,
	'apici'      => str_replace( "'", '"', $apici ), // kses normalizza gli apici degli attributi.
	'ripetibile' => array( $html, $html ),
	'gruppo'     => array( array( 'testo' => $html ) ),
);
$invio = $atteso;
$invio['apici'] = $apici;
$esito = array( 'wordpress' => $GLOBALS['wp_version'], 'cmb2' => CMB2_VERSION, 'variante' => $variante );

foreach ( array( 'post', 'options-page' ) as $tipo ) {
	$id  = 'post' === $tipo ? wp_insert_post( array( 'post_title' => 'Prova', 'post_status' => 'publish' ) ) : 'lab_opzioni';
	$box = new CMB2( array( 'id' => 'lab_' . sanitize_key( $tipo ), 'object_types' => array( $tipo ) ), $id );
	$campi( $box );
	$valori = $invio;
	for ( $giro = 1; $giro <= 2; $giro++ ) {
		$post = array();
		foreach ( $valori as $k => $v ) {
			$post[ $p . $k ] = $v;
		}
		$box->save_fields( $id, $tipo, wp_slash( $post ) );
		foreach ( $atteso as $k => $v ) {
			$letto = 'post' === $tipo ? get_post_meta( $id, $p . $k, true ) : ( get_option( $id )[ $p . $k ] ?? null );
			$esito['controlli'][ "$tipo.$giro.$k" ] = ( $letto === $v );
			if ( $letto !== $v && getenv( 'DETTAGLI' ) ) {
				fwrite( STDERR, "$tipo.$giro.$k: " . wp_json_encode( $letto ) . "\n" );
			}
			$valori[ $k ] = $letto;
		}
	}
}
// Il resto del sito deve comportarsi come WordPress da solo.
$esito['kses_globale'] = apply_filters( 'wp_kses_force_legacy_parser', true ) ? 'legacy' : 'predefinito';
$cattivo = '<p onclick="alert(1)">x<script>alert(1)</script></p>';
$box->save_fields( $id, 'options-page', wp_slash( array( 'lab_textarea' => $cattivo, 'lab_ripetibile' => array( '' ) ) ) );
$salvato = get_option( $id );
$esito['controlli']['html_pericoloso_rimosso'] = false === stripos( $salvato['lab_textarea'], 'script' ) && false === stripos( $salvato['lab_textarea'], 'onclick' );
$esito['controlli']['ripetibile_vuoto']        = empty( $salvato['lab_ripetibile'] );
echo wp_json_encode( $esito ), "\n";
