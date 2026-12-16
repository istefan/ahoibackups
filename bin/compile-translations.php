<?php
/**
 * Builds the files WordPress loads from every languages/ahoibackups-*.po:
 *
 * - ahoibackups-<locale>.mo        (all WordPress versions)
 * - ahoibackups-<locale>.l10n.php  (WordPress 6.5+, faster)
 *
 * Usage: php bin/compile-translations.php
 */

$root = dirname( __DIR__ );
$wp   = null;
for ( $dir = $root, $i = 0; $i < 6; $i++ ) {
	$dir = dirname( $dir );
	if ( file_exists( $dir . '/wp-includes/pomo/po.php' ) ) {
		$wp = $dir;
		break;
	}
}
if ( ! $wp ) {
	fwrite( STDERR, "WordPress not found above the plugin folder.\n" );
	exit( 1 );
}

require_once $wp . '/wp-includes/compat.php';
require $wp . '/wp-includes/pomo/po.php';
require $wp . '/wp-includes/pomo/mo.php';
require $wp . '/wp-includes/l10n/class-wp-translation-file.php';
require $wp . '/wp-includes/l10n/class-wp-translation-file-mo.php';
require $wp . '/wp-includes/l10n/class-wp-translation-file-php.php';

foreach ( glob( $root . '/languages/ahoibackups-*.po' ) as $file ) {
	$base = substr( $file, 0, -3 );

	$po = new PO();
	$po->import_from_file( $file );

	// Only translated strings go into the compiled files.
	$mo = new MO();
	$mo->set_headers( $po->headers );
	foreach ( $po->entries as $entry ) {
		if ( ! array_filter( $entry->translations, 'strlen' ) ) {
			continue;
		}
		$mo->add_entry( $entry );
	}

	$mo->export_to_file( $base . '.mo' );

	// PHP translation file (WordPress 6.5+), made by the WordPress converter itself.
	$php = WP_Translation_File::transform( $base . '.mo', 'php' );
	if ( false !== $php ) {
		file_put_contents( $base . '.l10n.php', $php );
	}

	printf( "%s: %d strings compiled\n", basename( $file ), count( $mo->entries ) );
}
