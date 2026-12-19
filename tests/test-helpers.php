<?php
/**
 * Standalone logic tests for the pure helpers (tokens, transitions, file types).
 * No WordPress needed:  php tests/test-helpers.php
 *
 * @package WooCommerce_Design_Approval
 */

define( 'ABSPATH', __DIR__ . '/' );

// Minimal stubs for functions referenced at class-definition time.
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) { // phpcs:ignore
		return $text;
	}
}

require dirname( __DIR__ ) . '/includes/class-wda-helpers.php';

$failures = 0;
function wda_check( $label, $condition ) {
	global $failures;
	if ( $condition ) {
		echo "PASS: $label\n";
	} else {
		echo "FAIL: $label\n";
		$failures++;
	}
}

// Token generation and validation.
$token = WDA_Helpers::make_token();
wda_check( 'token is 64 hex chars', 1 === preg_match( '/^[a-f0-9]{64}$/', $token ) );
wda_check( 'tokens are unique', WDA_Helpers::make_token() !== WDA_Helpers::make_token() );
$hash = WDA_Helpers::hash_token( $token );
wda_check( 'hash does not contain the token', false === strpos( $hash, $token ) );
wda_check( 'valid token accepted', WDA_Helpers::token_is_valid( $hash, $token, time() + 3600, time() ) );
wda_check( 'wrong token rejected', ! WDA_Helpers::token_is_valid( $hash, WDA_Helpers::make_token(), time() + 3600, time() ) );
wda_check( 'expired token rejected', ! WDA_Helpers::token_is_valid( $hash, $token, time() - 1, time() ) );
wda_check( 'empty hash rejected', ! WDA_Helpers::token_is_valid( '', $token, time() + 3600, time() ) );
wda_check( 'empty token rejected', ! WDA_Helpers::token_is_valid( $hash, '', time() + 3600, time() ) );

// Status transitions.
wda_check( 'awaiting -> approved allowed', WDA_Helpers::can_transition( 'awaiting-design', 'design-approved' ) );
wda_check( 'awaiting -> revision allowed', WDA_Helpers::can_transition( 'awaiting-design', 'design-revision' ) );
wda_check( 'revision -> awaiting allowed', WDA_Helpers::can_transition( 'design-revision', 'awaiting-design' ) );
wda_check( 'revision -> approved not allowed directly', ! WDA_Helpers::can_transition( 'design-revision', 'design-approved' ) );
wda_check( 'approved -> processing allowed', WDA_Helpers::can_transition( 'design-approved', 'processing' ) );
wda_check( 'approved -> awaiting not allowed', ! WDA_Helpers::can_transition( 'design-approved', 'awaiting-design' ) );
wda_check( 'statuses outside workflow unrestricted', WDA_Helpers::can_transition( 'pending', 'processing' ) );

// Allowed design file types.
foreach ( array( 'design.jpg', 'design.JPEG', 'art.png', 'art.gif', 'art.webp', 'print.pdf' ) as $name ) {
	wda_check( "extension allowed: $name", WDA_Helpers::is_allowed_extension( $name ) );
}
foreach ( array( 'shell.php', 'script.js', 'archive.zip', 'design.svg', 'noextension', 'design.jpg.php' ) as $name ) {
	wda_check( "extension rejected: $name", ! WDA_Helpers::is_allowed_extension( $name ) );
}

echo $failures ? "\n$failures failure(s)\n" : "\nAll tests passed\n";
exit( $failures ? 1 : 0 );
