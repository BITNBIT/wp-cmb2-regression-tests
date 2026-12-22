<?php
/**
 * Plugin Name: CMB2, HTML integro con WordPress 7.2
 * Description: Toppa temporanea per CMB2#1591. Evita che i campi HTML di CMB2 si corrompano al salvataggio con WordPress 7.2, senza modificare il tema né il resto del sito.
 * Version:     1.0.0
 * Requires PHP: 7.4
 * License:     GPL-2.0-or-later
 *
 * Uso: copiare questo file in wp-content/mu-plugins/. Per toglierla basta cancellarlo.
 * Va tolta quando il tema include una versione di CMB2 che corregge il difetto.
 *
 * CMB2 passa a wp_kses_post() valori con gli slash di $_POST, mentre la funzione li vuole
 * senza. Il parser di WordPress 7.2 legge \" come parte dell'attributo; con gli apici singoli
 * (class='a') succede già con la 7.1. Qui gli slash si tolgono
 * prima del filtro HTML e si rimettono dopo, perché le API di salvataggio li tolgono.
 * Non recupera i contenuti già corrotti.
 *
 * @package wp-cmb2-regression-tests
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sostituisce CMB2_Sanitize::textarea() per i soli campi HTML di CMB2.
 *
 * @param mixed $override Valore deciso da un altro filtro, oppure null.
 * @param mixed $value    Valore in arrivo, con gli slash.
 * @return mixed
 */
function bnb_cmb2_kses_wp72( $override, $value ) {
	if ( null !== $override || null === $value ) {
		return $override;
	}

	// Come CMB2: un campo ripetibile senza valori diventa una stringa vuota.
	if ( is_array( $value ) && ! array_filter( $value ) ) {
		return '';
	}

	$value = wp_unslash( $value );

	return wp_slash( is_array( $value ) ? array_map( 'wp_kses_post', $value ) : wp_kses_post( $value ) );
}

if ( version_compare( get_bloginfo( 'version' ), '7.0-alpha', '>=' ) ) {
	foreach ( array( 'wysiwyg', 'textarea', 'textarea_small', 'oembed' ) as $bnb_cmb2_tipo ) {
		add_filter( "cmb2_sanitize_{$bnb_cmb2_tipo}", 'bnb_cmb2_kses_wp72', 20, 2 );
	}
	unset( $bnb_cmb2_tipo );
}
