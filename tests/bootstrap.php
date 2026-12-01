<?php
/**
 * PHPUnit bootstrap.
 *
 * The engine calls a handful of WordPress functions: hooks, the words'
 * translation, the signed-in user and core's readers of an email address
 * and a username. They are stubbed here over globals a test can set -- the
 * hooks, the users and the current one -- and the rules live in the
 * library's own Memory store, so nothing here needs a database.
 *
 * @package SugarCommerce\AccessRules
 */

declare( strict_types=1 );

// phpcs:disable

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$GLOBALS['ar_hooks'] = [];
$GLOBALS['ar_users'] = [];
$GLOBALS['ar_user']  = 0;

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['ar_hooks'][ $hook ][] = [ $callback, $args ];

		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		return add_filter( $hook, $callback, $priority, $args );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		foreach ( $GLOBALS['ar_hooks'][ $hook ] ?? [] as [ $callback, $accepted ] ) {
			$value = $callback( ...array_slice( array_merge( [ $value ], $args ), 0, max( 1, (int) $accepted ) ) );
		}

		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) {
		foreach ( $GLOBALS['ar_hooks'][ $hook ] ?? [] as [ $callback, $accepted ] ) {
			$callback( ...array_slice( $args, 0, max( 1, (int) $accepted ) ) );
		}
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $value ) {
		$value = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $value );

		return trim( (string) strip_tags( $value ) );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', wp_strip_all_tags( (string) $value ) ) );
	}
}

/*
 * Core's sanitize_user(), strict, near enough: tags and entities out, and
 * only what a strict username may hold.
 */
if ( ! function_exists( 'sanitize_user' ) ) {
	function sanitize_user( $username, $strict = false ) {
		$username = wp_strip_all_tags( (string) $username );
		$username = (string) preg_replace( '/&.+?;/', '', $username );

		if ( $strict ) {
			$username = (string) preg_replace( '|[^a-z0-9 _.\-@]|i', '', $username );
		}

		return trim( (string) preg_replace( '|\s+|', ' ', $username ) );
	}
}

/*
 * Core's is_email(), as the network package's suite has it.
 */
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		$email = (string) $email;

		if ( strlen( $email ) < 6 || ! str_contains( $email, '@' ) || 2 !== count( explode( '@', $email ) ) ) {
			return false;
		}

		[ $local, $domain ] = explode( '@', $email, 2 );

		if ( ! preg_match( '/^[a-zA-Z0-9!#$%&\'*+\/=?^_`{|}~\.-]+$/', $local ) ) {
			return false;
		}

		if ( '' === $domain || str_contains( $domain, '..' ) || str_starts_with( $domain, '.' ) || str_ends_with( $domain, '.' ) ) {
			return false;
		}

		$subs = explode( '.', $domain );

		if ( count( $subs ) < 2 ) {
			return false;
		}

		foreach ( $subs as $sub ) {
			if ( trim( $sub, " \t\n\r\0\x0B-" ) !== $sub || ! preg_match( '/^[a-z0-9-]+$/i', $sub ) ) {
				return false;
			}
		}

		return $email;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {

		public array $data = [];

		public function __construct( public string $code = '', public string $message = '', mixed $data = '' ) {
			$this->data = is_array( $data ) ? $data : [];
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}

		public function add_data( $data ) {
			$this->data = array_merge( $this->data, (array) $data );
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {

		public function __construct( public int $ID = 0, public string $user_login = '', public string $user_email = '' ) {}

		public function exists() {
			return $this->ID > 0;
		}
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	function wp_get_current_user() {
		return $GLOBALS['ar_users'][ $GLOBALS['ar_user'] ] ?? new WP_User();
	}
}

if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) {
		return $GLOBALS['ar_users'][ (int) $id ] ?? false;
	}
}

if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( $field, $value ) {
		foreach ( $GLOBALS['ar_users'] as $user ) {
			if ( 'login' === $field && $user->user_login === $value ) {
				return $user;
			}
		}

		return false;
	}
}

/**
 * Sign somebody in, as an account that exists.
 *
 * @param int    $id    The account.
 * @param string $login Its username.
 * @param string $email Its email address.
 *
 * @return void
 */
function access_rules_sign_in( int $id, string $login = 'owner', string $email = 'owner@example.com' ): void {
	$GLOBALS['ar_users'][ $id ] = new WP_User( $id, $login, $email );
	$GLOBALS['ar_user']         = $id;
}

/**
 * Forget the hooks, the accounts and the request a test set up.
 *
 * @return void
 */
function access_rules_reset(): void {
	$GLOBALS['ar_hooks'] = [];
	$GLOBALS['ar_users'] = [];
	$GLOBALS['ar_user']  = 0;

	unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT'] );
}
