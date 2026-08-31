<?php
/**
 * Generate POT file for Websila Image Compressor.
 *
 * Run: php languages/generate-pot.php
 *
 * @package WebsilaImageCompressor
 */

$root = dirname( __DIR__ );
$files = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $root, RecursiveDirectoryIterator::SKIP_DOTS )
);

$strings = array();

foreach ( $files as $file ) {
	if ( 'php' !== $file->getExtension() ) {
		continue;
	}

	$path = $file->getPathname();
	if ( false !== strpos( $path, DIRECTORY_SEPARATOR . 'languages' . DIRECTORY_SEPARATOR ) ) {
		continue;
	}

	$content = file_get_contents( $path );
	if ( false === $content ) {
		continue;
	}

	$patterns = array(
		"/(?:__|_e|esc_html__|esc_attr__|esc_html_e|esc_attr_e)\(\s*'((?:\\\\'|[^'])*)'/",
		'/(?:__|_e|esc_html__|esc_attr__|esc_html_e|esc_attr_e)\(\s*"((?:\\\\"|[^"])*)"/',
	);

	foreach ( $patterns as $pattern ) {
		if ( preg_match_all( $pattern, $content, $matches ) ) {
			foreach ( $matches[1] as $string ) {
				$string = stripcslashes( $string );
				if ( '' !== $string ) {
					$strings[ $string ] = true;
				}
			}
		}
	}
}

ksort( $strings, SORT_STRING );

$pot  = "# Copyright (C) 2026 Websila\n";
$pot .= "# This file is distributed under the GPL-2.0-or-later.\n";
$pot .= "msgid \"\"\n";
$pot .= "msgstr \"\"\n";
$pot .= "\"Project-Id-Version: Websila Image Compressor 1.0.0\\n\"\n";
$pot .= "\"Report-Msgid-Bugs-To: https://websila.ir\\n\"\n";
$pot .= "\"POT-Creation-Date: " . gmdate( 'Y-m-d H:iO' ) . "\\n\"\n";
$pot .= "\"PO-Revision-Date: YEAR-MO-DA HO:MI+ZONE\\n\"\n";
$pot .= "\"Last-Translator: FULL NAME <EMAIL@ADDRESS>\\n\"\n";
$pot .= "\"Language-Team: LANGUAGE <LL@li.org>\\n\"\n";
$pot .= "\"MIME-Version: 1.0\\n\"\n";
$pot .= "\"Content-Type: text/plain; charset=UTF-8\\n\"\n";
$pot .= "\"Content-Transfer-Encoding: 8bit\\n\"\n";
$pot .= "\"X-Domain: websila-image-compressor\\n\"\n\n";

foreach ( array_keys( $strings ) as $string ) {
	$pot .= "msgid " . po_quote( $string ) . "\n";
	$pot .= "msgstr \"\"\n\n";
}

file_put_contents( $root . '/languages/websila-image-compressor.pot', $pot );
echo 'Wrote ' . count( $strings ) . " strings to languages/websila-image-compressor.pot\n";

/**
 * Quote a string for PO format.
 *
 * @param string $string Input.
 * @return string
 */
function po_quote( $string ) {
	$string = str_replace( array( '\\', "\n", "\r", '"' ), array( '\\\\', '\\n', '', '\\"' ), $string );
	return '"' . $string . '"';
}
