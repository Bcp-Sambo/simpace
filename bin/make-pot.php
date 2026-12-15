<?php
/**
 * Builds languages/simpace.pot from the PHP sources (no WP-CLI needed).
 * Usage: php bin/make-pot.php
 *
 * @package SIMPace
 */

$root  = dirname( __DIR__ );
$funcs = array(
	'__' => 0, '_e' => 0, 'esc_html__' => 0, 'esc_attr__' => 0, 'esc_html_e' => 0, 'esc_attr_e' => 0,
);
$found = array();

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/includes', FilesystemIterator::SKIP_DOTS ) );
$files = array( $root . '/simpace.php', $root . '/uninstall.php' );
foreach ( $it as $f ) {
	if ( 'php' === $f->getExtension() ) {
		$files[] = $f->getPathname();
	}
}
sort( $files );

foreach ( $files as $file ) {
	$rel    = str_replace( '\\', '/', substr( $file, strlen( $root ) + 1 ) );
	$tokens = token_get_all( file_get_contents( $file ) );
	$n      = count( $tokens );
	for ( $i = 0; $i < $n; $i++ ) {
		if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! isset( $funcs[ $tokens[ $i ][1] ] ) ) {
			continue;
		}
		$line = $tokens[ $i ][2];
		$j    = $i + 1;
		while ( $j < $n && is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
			++$j;
		}
		if ( '(' !== ( $tokens[ $j ] ?? '' ) ) {
			continue;
		}
		++$j;
		$args = array();
		$cur  = null;
		$depth = 0;
		for ( ; $j < $n; $j++ ) {
			$tk = $tokens[ $j ];
			if ( is_array( $tk ) && T_WHITESPACE === $tk[0] ) {
				continue;
			}
			if ( is_array( $tk ) && T_CONSTANT_ENCAPSED_STRING === $tk[0] && 0 === $depth ) {
				$cur = ( null === $cur ) ? substr( $tk[1], 1, -1 ) : false;
				$q = $tk[1][0];
				if ( "'" === $q ) {
					$cur = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $cur );
				}
				continue;
			}
			if ( '(' === $tk ) { ++$depth; $cur = false; continue; }
			if ( ')' === $tk ) {
				if ( 0 === $depth ) { $args[] = $cur; break; }
				--$depth; continue;
			}
			if ( ',' === $tk && 0 === $depth ) { $args[] = $cur; $cur = null; continue; }
			if ( 0 === $depth ) { $cur = false; }
		}
		if ( isset( $args[0], $args[1] ) && is_string( $args[0] ) && 'simpace' === $args[1] && '' !== $args[0] ) {
			$found[ $args[0] ][] = $rel . ':' . $line;
		}
	}
}
ksort( $found );

$esc = function ( $s ) {
	return str_replace( array( '\\', '"', "\n" ), array( '\\\\', '\\"', '\\n' ), $s );
};
$out  = "# Copyright (C) SIMPace contributors\n# This file is distributed under the GPL-2.0-or-later.\n";
$out .= "msgid \"\"\nmsgstr \"\"\n\"Project-Id-Version: SIMPace 0.9.1\\n\"\n\"Report-Msgid-Bugs-To: \\n\"\n\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n\"X-Domain: simpace\\n\"\n\n";
foreach ( $found as $msg => $refs ) {
	$out .= '#: ' . implode( ' ', array_slice( array_unique( $refs ), 0, 3 ) ) . "\n";
	if ( preg_match( '/%\d?\$?[sd]/', $msg ) ) {
		$out .= "#, php-format\n";
	}
	$out .= 'msgid "' . $esc( $msg ) . "\"\nmsgstr \"\"\n\n";
}
file_put_contents( $root . '/languages/simpace.pot', $out );
echo count( $found ) . " strings written to languages/simpace.pot\n";
