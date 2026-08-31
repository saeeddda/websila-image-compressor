<?php
/**
 * Generate fa_IR PO from POT (msgid/msgstr identical for Persian source strings).
 *
 * Run: php languages/generate-fa-po.php
 *
 * @package WebsilaImageCompressor
 */

$root = dirname( __DIR__ );
$pot  = $root . '/languages/websila-image-compressor.pot';
$po   = $root . '/languages/websila-image-compressor-fa_IR.po';

if ( ! file_exists( $pot ) ) {
	fwrite( STDERR, "POT file not found. Run generate-pot.php first.\n" );
	exit( 1 );
}

$content = file_get_contents( $pot );
if ( false === $content ) {
	exit( 1 );
}

$content = preg_replace(
	'/^"Language-Team:.*\\n"/m',
	'"Language-Team: Persian\\n"',
	$content,
	1
);

$content = preg_replace(
	'/^"PO-Revision-Date:.*\\n"/m',
	'"PO-Revision-Date: ' . gmdate( 'Y-m-d H:iO' ) . '\\n"',
	$content,
	1
);

$content = str_replace(
	"\"X-Domain: websila-image-compressor\\n\"\n\n",
	"\"X-Domain: websila-image-compressor\\n\"\n" .
	"\"Language: fa_IR\\n\"\n" .
	"\"Plural-Forms: nplurals=2; plural=(n==0 || n==1);\\n\"\n\n",
	$content
);

$content = preg_replace_callback(
	'/^msgid (.+)\nmsgstr ""\n/m',
	function ( $m ) {
		return 'msgid ' . $m[1] . "\nmsgstr " . $m[1] . "\n";
	},
	$content
);

// Header msgstr stays empty.
$content = preg_replace(
	'/^(msgid ""\n)msgstr (.+)\n/m',
	"$1msgstr \"\"\n",
	$content,
	1
);

file_put_contents( $po, $content );
echo "Wrote languages/websila-image-compressor-fa_IR.po\n";
