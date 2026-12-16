<?php
/**
 * Builds languages/ahoibackups.pot from the plugin's PHP files and built JavaScript.
 *
 * WP-CLI is not needed: PHP calls are read with the PHP tokenizer. The scripts get their
 * strings from PHP (the ahoilion object), so there is nothing to read in JavaScript.
 *
 * Usage: php bin/make-pot.php
 */

$root   = dirname( __DIR__ );
$domain = 'ahoibackups';

// Function name => argument roles, in order.
$functions = array(
	'__'                   => array( 'msgid', 'domain' ),
	'_e'                   => array( 'msgid', 'domain' ),
	'esc_html__'           => array( 'msgid', 'domain' ),
	'esc_html_e'           => array( 'msgid', 'domain' ),
	'esc_attr__'           => array( 'msgid', 'domain' ),
	'esc_attr_e'           => array( 'msgid', 'domain' ),
	'_x'                   => array( 'msgid', 'context', 'domain' ),
	'_ex'                  => array( 'msgid', 'context', 'domain' ),
	'esc_html_x'           => array( 'msgid', 'context', 'domain' ),
	'esc_attr_x'           => array( 'msgid', 'context', 'domain' ),
	'_n'                   => array( 'msgid', 'plural', null, 'domain' ),
	'_nx'                  => array( 'msgid', 'plural', null, 'context', 'domain' ),
	'_n_noop'              => array( 'msgid', 'plural', 'domain' ),
	'_nx_noop'             => array( 'msgid', 'plural', 'context', 'domain' ),
);

$entries = array();

/**
 * Adds one string to the catalogue.
 */
function ahoi_pot_add( &$entries, $msgid, $plural, $context, $reference, $comment ) {
	if ( '' === $msgid ) {
		return;
	}
	$key = ( null === $context ? '' : $context . "\4" ) . $msgid;
	if ( ! isset( $entries[ $key ] ) ) {
		$entries[ $key ] = array(
			'msgid'    => $msgid,
			'plural'   => $plural,
			'context'  => $context,
			'refs'     => array(),
			'comments' => array(),
		);
	}
	$entries[ $key ]['refs'][] = $reference;
	if ( $comment && ! in_array( $comment, $entries[ $key ]['comments'], true ) ) {
		$entries[ $key ]['comments'][] = $comment;
	}
	if ( $plural && ! $entries[ $key ]['plural'] ) {
		$entries[ $key ]['plural'] = $plural;
	}
}

/**
 * Value of a PHP string literal token, or null when the token is not a plain literal.
 */
function ahoi_pot_literal( $token ) {
	if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
		return null;
	}
	return eval( 'return ' . $token[1] . ';' ); // phpcs:ignore -- a literal from our own source.
}

$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );

foreach ( $iterator as $file ) {
	$path = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	if ( preg_match( '#^(bin|includes/Google|\.git|\.github)/#', $path ) ) {
		continue;
	}

	if ( substr( $path, -4 ) === '.php' ) {
		$tokens  = token_get_all( file_get_contents( $file->getPathname() ) );
		$count   = count( $tokens );
		$comment = null;
		$comment_line = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( is_array( $token ) && in_array( $token[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				if ( preg_match( '#translators:\s*(.+?)\s*(\*/)?$#is', $token[1], $m ) ) {
					$comment      = 'translators: ' . trim( preg_replace( '#\s*\n\s*\*?\s*#', ' ', $m[1] ) );
					$comment_line = $token[2] + substr_count( $token[1], "\n" );
				}
				continue;
			}
			if ( ! is_array( $token ) || T_STRING !== $token[0] || ! isset( $functions[ $token[1] ] ) ) {
				continue;
			}
			// Skip method and function definitions with the same name.
			$prev = $i - 1;
			while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_WHITESPACE === $tokens[ $prev ][0] ) {
				$prev--;
			}
			if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_FUNCTION, T_OBJECT_OPERATOR, T_DOUBLE_COLON ), true ) ) {
				continue;
			}
			$j = $i + 1;
			while ( $j < $count && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				$j++;
			}
			if ( '(' !== $tokens[ $j ] ) {
				continue;
			}

			// Collect the arguments at depth 1.
			$args  = array();
			$arg   = array();
			$depth = 0;
			for ( $k = $j; $k < $count; $k++ ) {
				$t = $tokens[ $k ];
				if ( in_array( $t, array( '(', '[', '{' ), true ) || ( is_array( $t ) && in_array( $t[0], array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ), true ) ) ) {
					$depth++;
					if ( 1 === $depth ) {
						continue;
					}
				} elseif ( in_array( $t, array( ')', ']', '}' ), true ) ) {
					$depth--;
					if ( 0 === $depth ) {
						$args[] = $arg;
						break;
					}
				} elseif ( ',' === $t && 1 === $depth ) {
					$args[] = $arg;
					$arg    = array();
					continue;
				}
				if ( is_array( $t ) && in_array( $t[0], array( T_WHITESPACE, T_COMMENT ), true ) ) {
					continue;
				}
				$arg[] = $t;
			}

			$values = array();
			foreach ( $functions[ $token[1] ] as $n => $role ) {
				if ( null === $role ) {
					continue;
				}
				$a = isset( $args[ $n ] ) ? $args[ $n ] : array();
				$values[ $role ] = ( 1 === count( $a ) ) ? ahoi_pot_literal( $a[0] ) : null;
			}

			if ( ! isset( $values['domain'] ) || $domain !== $values['domain'] || ! is_string( $values['msgid'] ) ) {
				continue;
			}

			$line = $token[2];
			$note = ( $comment && $line - $comment_line <= 2 ) ? $comment : null;
			ahoi_pot_add(
				$entries,
				$values['msgid'],
				isset( $values['plural'] ) ? $values['plural'] : null,
				isset( $values['context'] ) ? $values['context'] : null,
				$path . ':' . $line,
				$note
			);
		}
	}
}

// The plugin header, which WordPress translates on the Plugins screen.
if ( preg_match( '/^Description:\s*(.+)$/m', file_get_contents( $root . '/ahoibackups.php' ), $m ) ) {
	ahoi_pot_add( $entries, trim( $m[1] ), null, null, 'ahoibackups.php', 'Description of the plugin' );
}

/**
 * Escapes a string for a PO file.
 */
function ahoi_pot_escape( $s ) {
	$s = addcslashes( $s, "\\\"" );
	$s = str_replace( array( "\r", "\t" ), array( '\r', '\t' ), $s );
	if ( false === strpos( $s, "\n" ) ) {
		return '"' . $s . '"';
	}
	$lines = explode( "\n", $s );
	$out   = '""';
	foreach ( $lines as $n => $l ) {
		$out .= "\n\"" . $l . ( $n < count( $lines ) - 1 ? '\n' : '' ) . '"';
	}
	return $out;
}

ksort( $entries, SORT_STRING );

$header = '# Copyright (C) ' . gmdate( 'Y' ) . " Stefan Iftimie\n"
	. "# This file is distributed under the GPL-3.0+.\n"
	. "msgid \"\"\nmsgstr \"\"\n"
	. "\"Project-Id-Version: Ahoi Backups\\n\"\n"
	. "\"Report-Msgid-Bugs-To: https://github.com/istefan/ahoibackups/issues\\n\"\n"
	. "\"POT-Creation-Date: " . gmdate( 'Y-m-d H:i' ) . "+0000\\n\"\n"
	. "\"MIME-Version: 1.0\\n\"\n"
	. "\"Content-Type: text/plain; charset=UTF-8\\n\"\n"
	. "\"Content-Transfer-Encoding: 8bit\\n\"\n"
	. "\"X-Domain: ahoibackups\\n\"\n";

$out = $header;
foreach ( $entries as $e ) {
	$out .= "\n";
	foreach ( $e['comments'] as $c ) {
		$out .= '#. ' . $c . "\n";
	}
	$out .= '#: ' . implode( ' ', array_slice( array_unique( $e['refs'] ), 0, 6 ) ) . "\n";
	if ( preg_match( '/%(\d+\$)?[sdfu]/', $e['msgid'] . $e['plural'] ) ) {
		$out .= "#, php-format\n";
	}
	if ( null !== $e['context'] ) {
		$out .= 'msgctxt ' . ahoi_pot_escape( $e['context'] ) . "\n";
	}
	$out .= 'msgid ' . ahoi_pot_escape( $e['msgid'] ) . "\n";
	if ( $e['plural'] ) {
		$out .= 'msgid_plural ' . ahoi_pot_escape( $e['plural'] ) . "\n";
		$out .= "msgstr[0] \"\"\nmsgstr[1] \"\"\n";
	} else {
		$out .= "msgstr \"\"\n";
	}
}

file_put_contents( $root . '/languages/ahoibackups.pot', $out );
echo count( $entries ) . " strings written to languages/ahoibackups.pot\n";
