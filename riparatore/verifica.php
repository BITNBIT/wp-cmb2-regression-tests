<?php
/**
 * Rovina testi veri con WordPress e CMB2, li ripara e confronta con gli originali.
 * Uso: php verifica.php <cartella WordPress 7.2 installato> <cartella CMB2>
 */
list( , $lab_wp, $lab_cmb2 ) = $argv;
$_SERVER += array( 'HTTP_HOST' => 'localhost', 'REQUEST_METHOD' => 'POST', 'SERVER_NAME' => 'localhost' );
define( 'WP_ADMIN', true );
require $lab_wp . '/wp-load.php';
if ( ! class_exists( 'CMB2' ) ) {
	require $lab_cmb2 . '/init.php';
	do_action( 'init' );
}
require_once __DIR__ . '/ripara-cmb2-wp72.php';
$ko = 0; $tot = 0;
function ok( $cosa, $vero, $dettaglio = '' ) {
	global $ko, $tot;
	++$tot;
	if ( ! $vero ) { ++$ko; echo "KO $cosa $dettaglio\n"; }
}
function rovina( $h, $volte ) {
	while ( $volte-- ) { $h = wp_unslash( wp_kses_post( wp_slash( $h ) ) ); }
	return $h;
}
add_filter( 'home_url', fn( $u, $percorso ) => 'https://www.esempio.test' . $percorso, 10, 2 );
$casa = home_url( '/pagina' );
// Recuperabili per intero: [originale, ci si aspetta "sicura"].
$interi = array(
	array( '<p class="avviso">x</p>', true ),
	array( "<p class='avviso'>x</p>", true ),
	array( '<a href="' . $casa . '?a=1&amp;b=2">x</a>', true ),
	array( '<a href="/pagina">x</a>', true ),
	array( '<a href="#ancora">x</a>', true ),
	array( '<a href="mailto:info@example.org">x</a>', true ),
	array( '<a href="tel:+39081123456">x</a>', false ),
	array( '<a href="https://example.org/a?b=1&amp;c=2#d">x</a>', false ),
	array( '<a href="https://example.org/l%27a?x=1&amp;y=à">x</a>', false ),
	array( '<a href="https://example.org/" target="_blank" title="L\'ufficio">x</a>', false ),
	array( '<img alt="" src="/a.jpg" width="300" height="200">', true ),
	array( '<table><tr><td colspan="2" rowspan="3">x</td></tr></table>', true ),
	array( '<ol start="3"><li>perché "così" C:\Documenti</li></ol>', true ),
);
foreach ( $interi as list( $h, $sicura ) ) {
	$atteso = wp_kses_post( $h );
	for ( $n = 1; $n <= 5; $n++ ) {
		$r = bnb_rip_html( rovina( $h, $n ) );
		ok( "$n giri: $h", $r['html'] === $atteso, '=> ' . $r['html'] );
		ok( "sicura $n: $h", $r['sicura'] === $sicura );
		ok( "stabile $n: $h", bnb_rip_html( $r['html'] )['modifiche'] === array() );
	}
}
// Recupero parziale: mai dichiarato sicuro.
$parziali = array(
	'<p class="nota grande blu">x</p>'              => '<p class="nota">x</p>',
	'<img src="/a.jpg" alt="Foto di gruppo">'       => '<img src="/a.jpg" alt="Foto">',
	'<a href="/a.html" rel="noopener nofollow">x</a>' => '<a href="/a.html" rel="noopener">x</a>',
);
foreach ( $parziali as $h => $atteso ) {
	for ( $n = 1; $n <= 4; $n++ ) {
		$r = bnb_rip_html( rovina( $h, $n ) );
		ok( "parziale $n: $h", $r['html'] === wp_kses_post( $atteso ), '=> ' . $r['html'] );
		ok( "parziale non sicura $n", false === $r['sicura'] );
	}
}
$r = bnb_rip_html( rovina( '<a href="https://example.org/x:y">z</a>', 1 ) );
ok( 'indirizzo perso segnalato e non toccato', ! $r['modifiche'] && 1 === count( $r['irrisolti'] ) );
// Testi sani: non si toccano, nemmeno di un byte.
foreach ( array(
	'', 'testo con "virgolette" e l\'apostrofo', '<p>Ha detto &quot;ciao&quot; e l&apos;altro no</p>',
	'<a href="https://example.org/" title="&quot;Il Mattino&quot;">x</a>', '<abbr title="&quot;HTML&quot;">x</abbr>',
	'<p class="a b" style="text-align: center;">C:\Documenti &#8217;</p>', '<img alt="L&#039;ufficio" src="/a.jpg" />',
	'<div data-x="&quot;a&quot;">x</div>', '<a href="//cdn.example.org/a.js">x</a>', '<a href="/x?q=&quot;a b&quot;">x</a>',
) as $h ) {
	$r = bnb_rip_html( $h );
	ok( "sano: $h", $r['html'] === $h && ! $r['modifiche'] && ! $r['irrisolti'] );
}
foreach ( array( '<a href="&quot;javascript:alert(1)&quot;">x</a>', '<a href="&quot;&#106;avascript:alert(1)&quot;">x</a>' ) as $h ) {
	ok( 'niente javascript', false === stripos( bnb_rip_html( $h )['html'], 'javascript' ) );
}

// Giro completo nel database, con danno fatto da CMB2.
$definisci = function ( $id, $tipi, $extra = array() ) {
	$b = new CMB2( array( 'id' => $id, 'object_types' => $tipi ) + $extra );
	$b->add_field( array( 'id' => 'rip_testo', 'type' => 'wysiwyg' ) );
	$b->add_field( array( 'id' => 'rip_ripetibile', 'type' => 'textarea', 'repeatable' => true ) );
	$b->add_field( array( 'id' => 'rip_semplice', 'type' => 'text' ) );
	$g = $b->add_field( array( 'id' => 'rip_gruppo', 'type' => 'group' ) );
	$b->add_group_field( $g, array( 'id' => 'corpo', 'type' => 'wysiwyg' ) );
	$b->add_group_field( $g, array( 'id' => 'nome', 'type' => 'text' ) );
	return $b;
};
$h      = wp_kses_post( '<p class="avviso">C:\Doc <a href="' . $casa . '">l\'ufficio</a></p>' );
$valori = array( 'rip_testo' => $h, 'rip_ripetibile' => array( $h, $h ), 'rip_semplice' => 'a', 'rip_gruppo' => array( array( 'corpo' => $h, 'nome' => 'n' ), array( 'corpo' => $h, 'nome' => 'm' ) ) );
$post   = wp_insert_post( array( 'post_title' => 'Prova', 'post_status' => 'publish' ) );
$termine = wp_insert_term( 'prova' . wp_rand(), 'category' )['term_id'];
$scatole = array(
	array( $definisci( 'rip_post', array( 'post' ) ), $post, 'post' ),
	array( $definisci( 'rip_term', array( 'term' ), array( 'taxonomies' => array( 'category' ) ) ), $termine, 'term' ),
	array( $definisci( 'rip_user', array( 'user' ) ), 1, 'user' ),
	array( $definisci( 'rip_opz', array( 'options-page' ), array( 'option_key' => 'rip_opzioni' ) ), 'rip_opzioni', 'options-page' ),
);
$leggi = function () use ( $post, $termine ) {
	$x = array( 'option' => array_intersect_key( (array) get_option( 'rip_opzioni' ), array_flip( array( 'rip_testo', 'rip_ripetibile', 'rip_semplice', 'rip_gruppo' ) ) ) );
	foreach ( array( 'post' => $post, 'term' => $termine, 'user' => 1 ) as $t => $id ) {
		foreach ( array( 'rip_testo', 'rip_ripetibile', 'rip_semplice', 'rip_gruppo' ) as $k ) { $x[ $t ][ $k ] = get_metadata( $t, $id, $k, true ); }
	}
	return $x;
};
foreach ( $scatole as list( $b, $id, $t ) ) {
	$b->save_fields( $id, $t, wp_slash( $valori ) );
}
$rovinato = $leggi();
foreach ( $rovinato as $t => $v ) { ok( "danno riprodotto $t", $v !== $valori ); }
ok( 'il danno in corso viene riconosciuto', false === bnb_rip_salvataggio_sano() );
$tutti = array(); $dopo = '';
do { list( $pagina, $dopo ) = bnb_rip_cerca( $dopo, 3 ); $tutti = array_merge( $tutti, $pagina ); } while ( $dopo );
$miei  = array_filter( $tutti, fn( $r ) => 0 === strpos( $r['riga']['chiave'], 'rip_' ) );
ok( 'righe trovate a pagine', 10 === count( $miei ), count( $miei ) );
$voci = array_map( fn( $r ) => $r['tipo'] . ':' . $r['riga']['id'] . ':' . md5( $r['riga']['valore'] ), $miei );
ok( 'impronta sbagliata rifiutata', array( 0, 1 ) === bnb_rip_applica( array( 'post:1:abc' ) ) );
list( $fatte, $saltate ) = bnb_rip_applica( $voci );
ok( 'tutte riparate', 10 === $fatte && 0 === $saltate, "$fatte/$saltate" );
foreach ( $leggi() as $t => $v ) { ok( "identico all'originale: $t", $v === $valori, wp_json_encode( $v ) ); }
$copie = $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE 'bnb\\_cmb2\\_riparazione\\_%' ORDER BY option_id DESC" );
update_post_meta( $post, 'rip_testo', 'modificato dopo' );
list( $fatte, $restano ) = bnb_rip_annulla( $copie[0] );
ok( 'annulla lascia i testi cambiati dopo', 9 === $fatte && 1 === $restano && 'modificato dopo' === get_post_meta( $post, 'rip_testo', true ), "$fatte/$restano" );
$ora = $leggi(); $rovinato['post']['rip_testo'] = 'modificato dopo';
ok( 'annulla riporta a prima', $ora === $rovinato );
ok( 'annulla solo le proprie copie', array( 0, 0 ) === bnb_rip_annulla( 'siteurl' ) );
delete_option( $copie[0] ); wp_delete_post( $post, true ); wp_delete_term( $termine, 'category' ); delete_option( 'rip_opzioni' );
foreach ( array( 'rip_testo', 'rip_ripetibile', 'rip_semplice', 'rip_gruppo' ) as $k ) { delete_user_meta( 1, $k ); }
printf( "WordPress %s, CMB2 %s: %d/%d\n", $wp_version, CMB2_VERSION, $tot - $ko, $tot );
exit( $ko ? 1 : 0 );
