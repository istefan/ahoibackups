<?php
/**
 * Brings every languages/ahoibackups-*.po up to date with languages/ahoibackups.pot.
 *
 * Existing translations are kept, new strings are added untranslated, strings no longer in
 * the code are dropped. Run php bin/make-pot.php first.
 *
 * Usage: php bin/update-po.php
 */

$root = dirname( __DIR__ );
$wp   = ahoi_i18n_find_wp( $root );

require_once $wp . '/wp-includes/compat.php';
require $wp . '/wp-includes/pomo/po.php';

$pot = new PO();
$pot->import_from_file( $root . '/languages/ahoibackups.pot' );

foreach ( glob( $root . '/languages/ahoibackups-*.po' ) as $file ) {
	$po = new PO();
	$po->import_from_file( $file );

	$merged = new PO();
	$merged->set_headers( $po->headers );

	$total = 0;
	$done  = 0;
	foreach ( $pot->entries as $key => $entry ) {
		$new = clone $entry;
		if ( isset( $po->entries[ $key ] ) && array_filter( $po->entries[ $key ]->translations, 'strlen' ) ) {
			$new->translations = $po->entries[ $key ]->translations;
			$done++;
		} else {
			$new->translations = array();
		}
		$merged->add_entry( $new );
		$total++;
	}

	$merged->set_header( 'POT-Creation-Date', $pot->headers['POT-Creation-Date'] ?? '' );
	$merged->set_header( 'PO-Revision-Date', gmdate( 'Y-m-d H:i' ) . '+0000' );
	$merged->export_to_file( $file );

	printf( "%s: %d of %d strings translated\n", basename( $file ), $done, $total );
}

/**
 * The WordPress install around the plugin (its classes read and write PO files).
 */
function ahoi_i18n_find_wp( $dir ) {
	for ( $i = 0; $i < 6; $i++ ) {
		$dir = dirname( $dir );
		if ( file_exists( $dir . '/wp-includes/pomo/po.php' ) ) {
			return $dir;
		}
	}
	fwrite( STDERR, "WordPress not found above the plugin folder.\n" );
	exit( 1 );
}
