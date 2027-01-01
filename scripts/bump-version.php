<?php
/**
 * Single-place version manager for SNY Auto Featured Image (Free).
 *
 * Usage:
 *   php scripts/bump-version.php <version>   Updates all static version declarations cleanly.
 *   php scripts/bump-version.php --check     Verifies all static version declarations match plugin header.
 */

$root       = dirname( __DIR__ );
$main_file  = $root . '/wp-auto-featured-image.php';
$readme     = $root . '/readme.txt';
$pkg_json   = $root . '/package.json';
$arg        = $argv[1] ?? '';

if ( '' === $arg ) {
	fwrite( STDERR, "Usage: php scripts/bump-version.php <X.Y.Z|--check>\n" );
	exit( 1 );
}

$main_src = file_get_contents( $main_file );
if ( false === $main_src || ! preg_match( '/^(\s*\*\s*Version:\s*)([^\r\n]+)/m', $main_src, $header_match ) ) {
	fwrite( STDERR, "Could not locate plugin header Version in wp-auto-featured-image.php\n" );
	exit( 1 );
}
$current_version = trim( $header_match[2] );

$readme_src = file_get_contents( $readme );
$pkg_src    = file_get_contents( $pkg_json );

if ( '--check' === $arg ) {
	$errors = array();
	if ( false === $readme_src || ! preg_match( '/^Stable tag:\s*([^\r\n]+)/m', $readme_src, $m ) || trim( $m[1] ) !== $current_version ) {
		$errors[] = "readme.txt Stable tag does not match {$current_version}";
	}
	if ( false === $pkg_src || ! preg_match( '/"version":\s*"([^"]+)"/', $pkg_src, $m ) || trim( $m[1] ) !== $current_version ) {
		$errors[] = "package.json version does not match {$current_version}";
	}
	if ( ! empty( $errors ) ) {
		fwrite( STDERR, "Version mismatch (header = {$current_version}):\n- " . implode( "\n- ", $errors ) . "\n" );
		exit( 1 );
	}
	echo "OK: All version references match {$current_version}\n";
	exit( 0 );
}

if ( ! preg_match( '/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $arg ) ) {
	fwrite( STDERR, "Invalid semantic version: {$arg}\n" );
	exit( 1 );
}

$next_main = preg_replace( '/^(\s*\*\s*Version:\s*)([^\r\n]+)/m', '${1}' . $arg, $main_src, 1 );
file_put_contents( $main_file, $next_main );

$next_readme = preg_replace( '/^(Stable tag:\s*)([^\r\n]+)/m', '${1}' . $arg, $readme_src, 1 );
if ( ! preg_match( '/^=\s*' . preg_quote( $arg, '/' ) . '\s*=/m', $next_readme ) ) {
	$next_readme = preg_replace(
		'/(== Changelog ==\s*\r?\n)/',
		"$1\n= {$arg} =\n* Release notes placeholder.\n",
		$next_readme,
		1
	);
}
file_put_contents( $readme, $next_readme );

$next_pkg = preg_replace( '/("version":\s*")([^"]+)(")/', '${1}' . $arg . '${3}', $pkg_src, 1 );
file_put_contents( $pkg_json, $next_pkg );

echo "Updated version to {$arg} in wp-auto-featured-image.php, readme.txt, and package.json\n";
