<?php
/**
 * Plugin Name: Ripara testi CMB2 dopo WordPress 7.2
 * Description: Trova i campi HTML di CMB2 rovinati dal salvataggio con WordPress 7.2 (CMB2#1591), mostra prima e dopo, ripara solo ciò che confermi e permette di annullare. Strumenti → Ripara testi CMB2.
 * Version:     1.0.0
 * Requires at least: 7.2
 * Requires PHP: 7.4
 * License:     GPL-2.0-or-later
 *
 * Prima va fermato il danno (toppa/cmb2-kses-wp72.php o un CMB2 corretto), altrimenti il
 * plugin non ripara. Fai comunque un backup del database.
 *
 * @package wp-cmb2-regression-tests
 */

defined( 'ABSPATH' ) || exit;

const BNB_RIP_BACKUP     = 'bnb_cmb2_riparazione_';
const BNB_RIP_PER_PAGINA = 50;

/* ---------------------------------------------------------------------------
 * Riparazione di un testo
 * ------------------------------------------------------------------------- */

/**
 * Ripara gli attributi di un HTML. Agisce solo se trova almeno un segno certo del difetto.
 *
 * Ogni salvataggio difettoso aggiunge una virgoletta in testa e una in coda al valore. Se il
 * valore conteneva spazi resta solo la prima parola (manca una virgoletta in coda); se era un
 * indirizzo si perde lo schema, con la virgoletta in testa (ne manca una in testa).
 *
 * @param string $html HTML salvato.
 * @return array{html:string, modifiche:array, sicura:bool, irrisolti:array}
 */
function bnb_rip_html( $html ) {
	$nulla = array( 'html' => $html, 'modifiche' => array(), 'sicura' => true, 'irrisolti' => array() );
	if ( ! is_string( $html ) || false === strpos( $html, '<' ) || ! preg_match( '/&(quot|apos|#0?39|#x27|#0?34);|=\s*"\'|\'"/i', $html ) ) {
		return $nulla;
	}

	$uri       = wp_kses_uri_attributes();
	$trovate   = array();
	$certo     = false;
	$irrisolti = array();
	$p         = new WP_HTML_Tag_Processor( $html );
	$n         = 0;
	while ( $p->next_tag() ) {
		++$n;
		foreach ( (array) $p->get_attribute_names_with_prefix( '' ) as $nome ) {
			$valore = $p->get_attribute( $nome );
			if ( ! is_string( $valore ) || '' === $valore ) {
				continue;
			}
			$e_uri = in_array( $nome, $uri, true );
			$r     = bnb_rip_valore( $valore, $e_uri );
			if ( ! $r ) {
				continue;
			}
			$r += array( 'tag' => strtolower( $p->get_tag() ), 'attributo' => $nome, 'prima' => $valore );
			// In title, alt, aria-* e data-* le virgolette possono essere volute: da sole non bastano.
			if ( ! preg_match( '/^(title|alt|summary|placeholder|label|content|value|aria-.*|data-.*)$/', $nome ) ) {
				$certo = true;
			}
			if ( null === $r['dopo'] ) {
				$irrisolti[] = $r;
			} else {
				$trovate[ $n ][ $nome ] = $r;
			}
		}
	}
	if ( ! $certo ) {
		return $nulla;
	}
	if ( ! $trovate ) {
		return array( 'irrisolti' => $irrisolti ) + $nulla;
	}

	$p         = new WP_HTML_Tag_Processor( $html );
	$n         = 0;
	$modifiche = array();
	$sicura    = true;
	while ( $p->next_tag() ) {
		++$n;
		foreach ( isset( $trovate[ $n ] ) ? $trovate[ $n ] : array() as $nome => $r ) {
			$p->set_attribute( $nome, $r['dopo'] );
			$modifiche[] = $r;
			$sicura      = $sicura && '' === $r['nota'];
		}
	}
	$nuovo = $p->get_updated_html();
	if ( false === strpos( $html, '&#038;' ) ) {
		$nuovo = str_replace( '&#038;', '&amp;', $nuovo ); // Così la scrive set_attribute() negli indirizzi.
	}
	// Il testo ripassa dal filtro di WordPress: una riparazione non può riattivare HTML vietato.
	return array(
		'html'      => wp_kses_post( $nuovo ),
		'modifiche' => $modifiche,
		'sicura'    => $sicura,
		'irrisolti' => $irrisolti,
	);
}

/**
 * Ricostruisce il valore di un attributo.
 *
 * @param string $valore Valore decodificato.
 * @param bool   $e_uri  Se è un indirizzo.
 * @return array|null Null se non è rovinato. 'dopo' è null se non si può ricostruire.
 */
function bnb_rip_valore( $valore, $e_uri ) {
	$testa = strspn( $valore, "\"'" );
	if ( strlen( $valore ) === $testa ) {
		return $testa > 1 ? array( 'dopo' => '', 'nota' => '' ) : null; // Era un attributo vuoto.
	}
	// Il difetto taglia al primo spazio: un valore con spazi non viene da lì.
	if ( preg_match( '/\s/', $valore ) ) {
		return null;
	}
	$coda = strspn( strrev( $valore ), "\"'" );

	if ( ! $e_uri ) {
		if ( ! $testa ) {
			return null;
		}
		if ( $coda >= $testa ) {
			return array( 'dopo' => substr( $valore, $testa, -$testa ), 'nota' => '' );
		}
		return array(
			'dopo' => $coda ? substr( $valore, $testa, -$coda ) : substr( $valore, $testa ),
			'nota' => 'le parole dopo la prima sono andate perse',
		);
	}

	if ( ! $coda && ! $testa ) {
		return null;
	}
	$nudo = trim( $valore, "\"'" );
	if ( 0 === strpos( $nudo, '//' ) ) {
		$casa = wp_parse_url( home_url() );
		$host = wp_parse_url( 'https:' . $nudo, PHP_URL_HOST );
		if ( $coda > $testa && $host && isset( $casa['host'], $casa['scheme'] ) && strtolower( $host ) === strtolower( $casa['host'] ) ) {
			return array( 'dopo' => $casa['scheme'] . ':' . $nudo, 'nota' => '' );
		}
		return array(
			'dopo' => 'https:' . $nudo,
			'nota' => $coda > $testa ? 'https: è un\'ipotesi, poteva essere http:' : 'https: è un\'ipotesi e la parte dopo uno spazio è andata persa',
		);
	}
	if ( $coda > $testa ) { // Lo schema è stato tolto e non era http.
		if ( is_email( strtok( $nudo, '?' ) ) ) {
			return array( 'dopo' => 'mailto:' . $nudo, 'nota' => '' );
		}
		if ( preg_match( '/^\+?[0-9().\-]{5,}$/', $nudo ) ) {
			return array( 'dopo' => 'tel:' . $nudo, 'nota' => 'tel: è un\'ipotesi' );
		}
		return array( 'dopo' => null, 'nota' => 'l\'indirizzo originale non si ricostruisce, va reinserito' );
	}
	return array( 'dopo' => $nudo, 'nota' => $coda < $testa ? 'la parte dopo uno spazio è andata persa' : '' );
}

/* ---------------------------------------------------------------------------
 * Ricerca nel database, solo nei campi HTML registrati con CMB2
 * ------------------------------------------------------------------------- */

/**
 * Elenca dove CMB2 salva HTML: [tipo][chiave] => true, oppure elenco dei sottocampi di un gruppo.
 *
 * @return array
 */
function bnb_rip_campi() {
	$campi = array( 'post' => array(), 'term' => array(), 'user' => array(), 'comment' => array(), 'option' => array() );
	if ( ! class_exists( 'CMB2_Boxes' ) ) {
		return $campi;
	}
	$html = array( 'wysiwyg', 'textarea', 'textarea_small', 'oembed' );
	foreach ( CMB2_Boxes::get_all() as $box ) {
		$chiavi = array();
		foreach ( (array) $box->prop( 'fields' ) as $id => $campo ) {
			$tipo = isset( $campo['type'] ) ? $campo['type'] : '';
			if ( in_array( $tipo, $html, true ) ) {
				$chiavi[ $id ] = true;
			} elseif ( 'group' === $tipo ) {
				$sotto = array();
				foreach ( isset( $campo['fields'] ) ? (array) $campo['fields'] : array() as $sid => $s ) {
					if ( isset( $s['type'] ) && in_array( $s['type'], $html, true ) ) {
						$sotto[] = $sid;
					}
				}
				if ( $sotto ) {
					$chiavi[ $id ] = $sotto;
				}
			}
		}
		if ( ! $chiavi ) {
			continue;
		}
		foreach ( (array) $box->prop( 'object_types' ) as $oggetto ) {
			if ( 'options-page' === $oggetto ) {
				$opzioni = array_filter( (array) $box->prop( 'option_key' ) );
				foreach ( $opzioni ? $opzioni : array( $box->cmb_id ) as $nome ) {
					$campi['option'][ $nome ] = ( isset( $campi['option'][ $nome ] ) ? $campi['option'][ $nome ] : array() ) + $chiavi;
				}
			} else {
				$tipo           = in_array( $oggetto, array( 'term', 'user', 'comment' ), true ) ? $oggetto : 'post';
				$campi[ $tipo ] = $campi[ $tipo ] + $chiavi;
			}
		}
	}
	return $campi;
}

/**
 * Applica la riparazione a un valore salvato, scendendo in ripetibili e gruppi.
 *
 * @param mixed      $valore Valore.
 * @param true|array $regola True per un campo HTML, elenco dei sottocampi per un gruppo.
 * @param array      $esito  Riceve modifiche, irrisolti e sicura.
 * @return mixed
 */
function bnb_rip_visita( $valore, $regola, &$esito ) {
	if ( is_array( $regola ) ) {
		foreach ( is_array( $valore ) ? $valore : array() as $i => $voce ) {
			foreach ( $regola as $sotto ) {
				if ( is_array( $voce ) && isset( $voce[ $sotto ] ) ) {
					$valore[ $i ][ $sotto ] = bnb_rip_visita( $voce[ $sotto ], true, $esito );
				}
			}
		}
		return $valore;
	}
	if ( is_array( $valore ) ) {
		foreach ( $valore as $i => $v ) {
			$valore[ $i ] = bnb_rip_visita( $v, true, $esito );
		}
		return $valore;
	}
	if ( ! is_string( $valore ) ) {
		return $valore;
	}
	$r                  = bnb_rip_html( $valore );
	$esito['modifiche'] = array_merge( $esito['modifiche'], $r['modifiche'] );
	$esito['irrisolti'] = array_merge( $esito['irrisolti'], $r['irrisolti'] );
	$esito['sicura']    = $esito['sicura'] && $r['sicura'];
	return $r['html'];
}

/**
 * Tabella e colonne per tipo di oggetto.
 *
 * @param string $tipo Tipo.
 * @return array{0:string,1:string,2:string,3:string,4:string} Tabella, id riga, id oggetto, chiave, valore.
 */
function bnb_rip_tabella( $tipo ) {
	global $wpdb;
	if ( 'option' === $tipo ) {
		return array( $wpdb->options, 'option_id', 'option_id', 'option_name', 'option_value' );
	}
	$tabella = $tipo . 'meta';
	return array( $wpdb->$tabella, 'user' === $tipo ? 'umeta_id' : 'meta_id', $tipo . '_id', 'meta_key', 'meta_value' );
}

/**
 * Legge una riga.
 *
 * @param string $tipo Tipo.
 * @param int    $id   Id della riga.
 * @return array|null
 */
function bnb_rip_riga( $tipo, $id ) {
	global $wpdb;
	list( $t, $c_id, $c_ogg, $c_chiave, $c_valore ) = bnb_rip_tabella( $tipo );
	// phpcs:ignore WordPress.DB -- nomi di tabella e colonna fissi.
	return $wpdb->get_row( $wpdb->prepare( "SELECT $c_id AS id, $c_ogg AS oggetto, $c_chiave AS chiave, $c_valore AS valore FROM $t WHERE $c_id = %d", $id ), ARRAY_A );
}

/**
 * Calcola la riparazione di una riga.
 *
 * @param string $tipo  Tipo.
 * @param array  $riga  Riga letta.
 * @param array  $campi Risultato di bnb_rip_campi().
 * @return array|null Null se non c'è niente da segnalare.
 */
function bnb_rip_esamina( $tipo, $riga, $campi ) {
	if ( ! $riga || ! isset( $campi[ $tipo ][ $riga['chiave'] ] ) ) {
		return null;
	}
	$grezzo       = $riga['valore'];
	$serializzato = is_serialized( $grezzo );
	$valore       = $serializzato ? unserialize( trim( $grezzo ), array( 'allowed_classes' => false ) ) : $grezzo; // phpcs:ignore
	if ( $serializzato && ( ! is_array( $valore ) || serialize( $valore ) !== $grezzo || false !== strpos( $grezzo, '__PHP_Incomplete_Class' ) || preg_match( '/(^|[;{])[OC]:\d+:"/', $grezzo ) ) ) { // phpcs:ignore
		return null; // Dato con oggetti o non rileggibile in modo identico: non si tocca.
	}
	$esito  = array( 'modifiche' => array(), 'irrisolti' => array(), 'sicura' => true );
	$regola = $campi[ $tipo ][ $riga['chiave'] ];
	if ( 'option' === $tipo ) {
		if ( ! is_array( $valore ) ) {
			return null;
		}
		foreach ( $regola as $chiave => $r ) {
			if ( isset( $valore[ $chiave ] ) ) {
				$valore[ $chiave ] = bnb_rip_visita( $valore[ $chiave ], $r, $esito );
			}
		}
	} else {
		$valore = bnb_rip_visita( $valore, $regola, $esito );
	}
	if ( ! $esito['modifiche'] && ! $esito['irrisolti'] ) {
		return null;
	}
	return $esito + array(
		'tipo'  => $tipo,
		'riga'  => $riga,
		'nuovo' => $serializzato ? serialize( $valore ) : $valore, // phpcs:ignore
	);
}

/**
 * Cerca i testi rovinati, una pagina alla volta.
 *
 * @param string $dopo   Punto da cui riprendere, "tipo:id".
 * @param int    $limite Quanti al massimo.
 * @return array{0:array,1:string} Risultati e punto successivo, vuoto se finito.
 */
function bnb_rip_cerca( $dopo = '', $limite = BNB_RIP_PER_PAGINA ) {
	global $wpdb;
	$campi                 = bnb_rip_campi();
	list( $da_tipo, $da ) = array_pad( explode( ':', $dopo, 2 ), 2, 0 );
	$salta                 = isset( $campi[ $da_tipo ] );
	$trovati               = array();
	foreach ( $campi as $tipo => $chiavi ) {
		if ( $salta && $tipo !== $da_tipo ) {
			continue;
		}
		$ultimo = $salta ? (int) $da : 0;
		$salta  = false;
		if ( ! $chiavi ) {
			continue;
		}
		list( $t, $c_id, $c_ogg, $c_chiave, $c_valore ) = bnb_rip_tabella( $tipo );
		$segni = implode( ',', array_fill( 0, count( $chiavi ), '%s' ) );
		do {
			$parametri = array_merge( array_map( 'strval', array_keys( $chiavi ) ), array( $ultimo, '%&quot;%', '%&apos;%', '%&#%', '%="\'%', '%\'"%' ) );
			// phpcs:ignore WordPress.DB -- nomi fissi, valori preparati.
			$righe = $wpdb->get_results( $wpdb->prepare( "SELECT $c_id AS id, $c_ogg AS oggetto, $c_chiave AS chiave, $c_valore AS valore FROM $t WHERE $c_chiave IN ($segni) AND $c_id > %d AND ($c_valore LIKE %s OR $c_valore LIKE %s OR $c_valore LIKE %s OR $c_valore LIKE %s OR $c_valore LIKE %s) ORDER BY $c_id LIMIT 200", $parametri ), ARRAY_A );
			foreach ( $righe as $riga ) {
				$ultimo = (int) $riga['id'];
				if ( 'post' === $tipo && 'revision' === get_post_type( (int) $riga['oggetto'] ) ) {
					continue;
				}
				$r = bnb_rip_esamina( $tipo, $riga, $campi );
				if ( $r ) {
					$trovati[] = $r;
					if ( count( $trovati ) >= $limite ) {
						return array( $trovati, "$tipo:$ultimo" );
					}
				}
			}
		} while ( count( $righe ) === 200 );
	}
	return array( $trovati, '' );
}

/* ---------------------------------------------------------------------------
 * Scrittura e annullamento
 * ------------------------------------------------------------------------- */

/**
 * Scrive una riga solo se contiene ancora il valore atteso.
 *
 * @param string $tipo    Tipo.
 * @param int    $id      Id della riga.
 * @param int    $oggetto Id dell'oggetto.
 * @param string $chiave  Chiave.
 * @param string $atteso  Valore che deve esserci ora.
 * @param string $nuovo   Valore da scrivere.
 * @return bool
 */
function bnb_rip_scrivi( $tipo, $id, $oggetto, $chiave, $atteso, $nuovo ) {
	global $wpdb;
	$ora = bnb_rip_riga( $tipo, $id );
	if ( ! $ora || $ora['valore'] !== $atteso || $ora['chiave'] !== $chiave ) {
		return false;
	}
	list( $t, $c_id, , , $c_valore ) = bnb_rip_tabella( $tipo );
	// Scrittura diretta: update_metadata() farebbe ripartire i filtri di salvataggio.
	$fatto = $wpdb->update( $t, array( $c_valore => $nuovo ), array( $c_id => $id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore
	if ( 'option' === $tipo ) {
		wp_cache_delete( $chiave, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
	} else {
		wp_cache_delete( $oggetto, $tipo . '_meta' );
		if ( 'post' === $tipo ) {
			clean_post_cache( $oggetto );
		}
	}
	return 1 === $fatto;
}

/**
 * Ripara le righe scelte e salva la copia per annullare.
 *
 * @param string[] $scelte Voci "tipo:id:impronta".
 * @return array{0:int,1:int} Riparate e saltate.
 */
function bnb_rip_applica( $scelte ) {
	$campi   = bnb_rip_campi();
	$copia   = array();
	$saltate = 0;
	foreach ( $scelte as $voce ) {
		list( $tipo, $id, $impronta ) = array_pad( explode( ':', (string) $voce, 3 ), 3, '' );
		$riga = isset( $campi[ $tipo ] ) ? bnb_rip_riga( $tipo, (int) $id ) : null;
		// L'impronta garantisce che si ripari proprio il testo mostrato.
		$r = $riga && hash_equals( md5( $riga['valore'] ), $impronta ) ? bnb_rip_esamina( $tipo, $riga, $campi ) : null;
		if ( ! $r || ! $r['modifiche'] ) {
			++$saltate;
			continue;
		}
		$copia[] = array( $tipo, (int) $riga['id'], (int) $riga['oggetto'], $riga['chiave'], $riga['valore'], $r['nuovo'] );
	}
	if ( ! $copia ) {
		return array( 0, $saltate );
	}
	// Prima la copia, poi le modifiche: se la copia non si salva non si tocca niente.
	$nome = BNB_RIP_BACKUP . gmdate( 'Ymd_His' ) . '_' . strtolower( wp_generate_password( 4, false ) );
	if ( ! add_option( $nome, $copia, '', false ) ) {
		return array( 0, count( $scelte ) );
	}
	$fatte = 0;
	foreach ( $copia as $c ) {
		if ( bnb_rip_scrivi( $c[0], $c[1], $c[2], $c[3], $c[4], $c[5] ) ) {
			++$fatte;
		} else {
			++$saltate;
		}
	}
	return array( $fatte, $saltate );
}

/**
 * Annulla una riparazione. Lascia stare i testi modificati nel frattempo.
 *
 * @param string $nome Nome della copia.
 * @return array{0:int,1:int} Ripristinate e saltate.
 */
function bnb_rip_annulla( $nome ) {
	$copia = 0 === strpos( $nome, BNB_RIP_BACKUP ) ? get_option( $nome ) : false;
	if ( ! is_array( $copia ) ) {
		return array( 0, 0 );
	}
	$fatte   = 0;
	$restano = array();
	foreach ( $copia as $c ) {
		if ( bnb_rip_scrivi( $c[0], $c[1], $c[2], $c[3], $c[5], $c[4] ) ) {
			++$fatte;
		} else {
			$restano[] = $c;
		}
	}
	if ( $restano ) {
		update_option( $nome, $restano, false );
	} else {
		delete_option( $nome );
	}
	return array( $fatte, count( $restano ) );
}

/**
 * Prova se un salvataggio CMB2 rovina ancora l'HTML. Non scrive niente.
 *
 * @return bool True se il salvataggio è sano.
 */
function bnb_rip_salvataggio_sano() {
	if ( ! class_exists( 'CMB2_Field' ) ) {
		return false;
	}
	$html = '<p class="a"><a href="https://example.org/">x</a></p>';
	foreach ( array( 'wysiwyg', 'textarea', 'textarea_small' ) as $tipo ) {
		$campo = new CMB2_Field( array( 'field_args' => array( 'id' => 'bnb_rip_prova', 'type' => $tipo ), 'object_type' => 'post', 'object_id' => 0 ) );
		if ( wp_unslash( $campo->sanitization_cb( wp_slash( $html ) ) ) !== $html ) {
			return false;
		}
	}
	return true;
}

/* ---------------------------------------------------------------------------
 * Pagina in Strumenti
 * ------------------------------------------------------------------------- */

add_action(
	'admin_menu',
	function () {
		add_management_page( 'Ripara testi CMB2', 'Ripara testi CMB2', 'manage_options', 'bnb-ripara-cmb2', 'bnb_rip_pagina' );
	}
);

add_action(
	'admin_post_bnb_ripara_cmb2',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permesso negato.', 403 );
		}
		check_admin_referer( 'bnb_ripara_cmb2' );
		$dati = wp_unslash( $_POST );
		if ( ! empty( $dati['annulla'] ) && is_string( $dati['annulla'] ) ) {
			$esito = array_merge( array( 'annullate' ), bnb_rip_annulla( $dati['annulla'] ) );
		} elseif ( ! bnb_rip_salvataggio_sano() ) {
			$esito = array( 'bloccato', 0, 0 );
		} else {
			$scelte = isset( $dati['scelte'] ) && is_array( $dati['scelte'] ) ? array_filter( $dati['scelte'], 'is_string' ) : array();
			$esito  = array_merge( array( 'riparate' ), bnb_rip_applica( $scelte ) );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'bnb-ripara-cmb2', 'esito' => $esito[0], 'fatte' => $esito[1], 'saltate' => $esito[2] ), admin_url( 'tools.php' ) ) );
		exit;
	}
);

/**
 * Nome leggibile e collegamento di modifica.
 *
 * @param array $r Risultato.
 * @return string HTML già sicuro.
 */
function bnb_rip_dove( $r ) {
	$id = (int) $r['riga']['oggetto'];
	switch ( $r['tipo'] ) {
		case 'post':
			$nome = get_the_title( $id );
			$link = get_edit_post_link( $id );
			break;
		case 'term':
			$termine = get_term( $id );
			$nome    = $termine instanceof WP_Term ? $termine->name : '';
			$link    = $termine instanceof WP_Term ? get_edit_term_link( $termine ) : '';
			break;
		case 'user':
			$utente = get_userdata( $id );
			$nome   = $utente ? $utente->display_name : '';
			$link   = get_edit_user_link( $id );
			break;
		case 'comment':
			$nome = 'Commento';
			$link = get_edit_comment_link( $id );
			break;
		default:
			$nome = 'Impostazioni';
			$link = '';
	}
	$nome = esc_html( wp_strip_all_tags( $nome ? $nome : '(senza titolo)' ) . ( 'option' === $r['tipo'] ? '' : " #$id" ) );
	return ( $link ? '<a href="' . esc_url( $link ) . '">' . $nome . '</a>' : $nome ) . '<br><code>' . esc_html( $r['riga']['chiave'] ) . '</code>';
}

/** Mostra la pagina. */
function bnb_rip_pagina() {
	global $wpdb;
	// phpcs:disable WordPress.Security.NonceVerification -- solo lettura.
	$dopo  = isset( $_GET['dopo'] ) && is_string( $_GET['dopo'] ) ? sanitize_text_field( wp_unslash( $_GET['dopo'] ) ) : '';
	$esito = isset( $_GET['esito'] ) && is_string( $_GET['esito'] ) ? sanitize_key( $_GET['esito'] ) : '';
	$fatte = isset( $_GET['fatte'] ) ? absint( $_GET['fatte'] ) : 0;
	$salt  = isset( $_GET['saltate'] ) ? absint( $_GET['saltate'] ) : 0;
	// phpcs:enable
	echo '<div class="wrap"><h1>Ripara testi CMB2</h1>';
	if ( 'riparate' === $esito || 'annullate' === $esito ) {
		printf(
			'<div class="notice notice-%s"><p><strong>%s: %d.</strong>%s</p></div>',
			$fatte ? 'success' : 'warning',
			'riparate' === $esito ? 'Testi riparati' : 'Testi riportati a prima',
			(int) $fatte,
			$salt ? ' ' . sprintf( 'Lasciati com\'erano: %d, perché sono cambiati nel frattempo.', (int) $salt ) : ''
		);
	}
	if ( ! class_exists( 'CMB2_Boxes' ) ) {
		echo '<p>CMB2 non è attivo su questo sito: non c\'è niente da riparare.</p></div>';
		return;
	}
	$sano = bnb_rip_salvataggio_sano();
	if ( ! $sano ) {
		echo '<div class="notice notice-error"><p><strong>Il sito sta ancora rovinando i testi a ogni salvataggio.</strong> Prima installa la toppa <code>cmb2-kses-wp72.php</code> in <code>wp-content/mu-plugins/</code>, poi ricarica questa pagina. Fino ad allora puoi solo guardare.</p></div>';
	}
	list( $trovati, $prossimo ) = bnb_rip_cerca( $dopo );

	if ( ! $trovati ) {
		echo '<p><strong>' . ( $dopo ? 'Non ci sono altri testi da controllare.' : 'Nessun testo rovinato trovato.' ) . '</strong></p>';
	} else {
		echo '<p>Fai un backup del database. Le righe <strong>sicure</strong> sono già selezionate. Nelle altre leggi la nota e spuntale solo se il risultato è giusto. Puoi annullare in fondo alla pagina.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bnb_ripara_cmb2">';
		wp_nonce_field( 'bnb_ripara_cmb2' );
		echo '<table class="widefat striped"><thead><tr><td class="check-column"><input type="checkbox" aria-label="Seleziona tutte"></td><th>Dove</th><th>Cosa cambia</th><th>Esito</th></tr></thead><tbody>';
		foreach ( $trovati as $r ) {
			$ok   = $r['modifiche'] && $r['sicura'] && ! $r['irrisolti'];
			$voce = $r['tipo'] . ':' . $r['riga']['id'] . ':' . md5( $r['riga']['valore'] );
			echo '<tr><th class="check-column">';
			if ( $r['modifiche'] ) {
				printf( '<input type="checkbox" name="scelte[]" value="%s" aria-label="Ripara" %s>', esc_attr( $voce ), checked( $ok, true, false ) );
			}
			echo '</th><td>' . bnb_rip_dove( $r ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput -- già sicuro.
			foreach ( array_merge( $r['modifiche'], $r['irrisolti'] ) as $m ) {
				printf( '<div style="margin-bottom:6px;word-break:break-all"><code>%s %s</code> <del>%s</del> ', esc_html( $m['tag'] ), esc_html( $m['attributo'] ), esc_html( $m['prima'] ) );
				echo null === $m['dopo'] ? '→ <strong>non riparato</strong>' : '→ <strong>' . esc_html( '' === $m['dopo'] ? '(vuoto)' : $m['dopo'] ) . '</strong>';
				echo $m['nota'] ? '<br><em>' . esc_html( $m['nota'] ) . '</em>' : '';
				echo '</div>';
			}
			echo '</td><td>' . ( $ok ? 'Sicura' : ( $r['modifiche'] ? 'Da confermare' : 'Da rifare a mano' ) ) . '</td></tr>';
		}
		echo '</tbody></table><p>';
		submit_button( 'Ripara i selezionati', 'primary', 'ripara', false, $sano ? array() : array( 'disabled' => 'disabled' ) );
		if ( $prossimo ) {
			echo ' <a class="button" href="' . esc_url( add_query_arg( array( 'page' => 'bnb-ripara-cmb2', 'dopo' => $prossimo ), admin_url( 'tools.php' ) ) ) . '">Vedi i successivi</a>';
		}
		echo '</p></form>';
	}

	echo '<h2>Cosa non si può recuperare</h2><p>Gli stili (<code>style</code>, per esempio il testo centrato), gli indirizzi con uno spazio e le parole dopo la prima in classi, titoli e testi alternativi sono stati cancellati dal salvataggio. Vanno rimessi a mano o presi da un backup. Alcuni di questi casi non lasciano traccia, quindi qui non compaiono.</p>';

	// phpcs:ignore WordPress.DB
	$copie = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 20", $wpdb->esc_like( BNB_RIP_BACKUP ) . '%' ) );
	if ( $copie ) {
		echo '<h2>Annulla una riparazione</h2>';
		foreach ( $copie as $nome ) {
			$quando = DateTime::createFromFormat( 'Ymd_His', substr( $nome, strlen( BNB_RIP_BACKUP ), 15 ), new DateTimeZone( 'UTC' ) );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-bottom:8px"><input type="hidden" name="action" value="bnb_ripara_cmb2"><input type="hidden" name="annulla" value="' . esc_attr( $nome ) . '">';
			wp_nonce_field( 'bnb_ripara_cmb2' );
			printf( '%s, testi: %d ', esc_html( $quando ? wp_date( 'j F Y, H:i', $quando->getTimestamp() ) : $nome ), count( (array) get_option( $nome ) ) );
			submit_button( 'Annulla', 'secondary small', 'invia', false );
			echo '</form>';
		}
	}
	echo '</div>';
}
