<?php
/**
 * Usernames, as rules.
 *
 * @package SugarCommerce\AccessRules\Types
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Types;

use SugarCommerce\AccessRules\Refusal;
use WP_User;

/**
 * The `username` type: one account, by its login, whatever its case.
 *
 * Kept as the login and not the account's id, so a rule on a name nobody
 * has yet still stops it being registered, and a rule outlives the
 * account it was written about.
 *
 * @since 1.0.0
 */
final class Usernames {

	/**
	 * A username as it is stored: lower case, as core compares them.
	 *
	 * @param string $typed What was typed.
	 *
	 * @return string|Refusal
	 * @since 1.0.0
	 */
	public static function normalize( string $typed ): string|Refusal {
		$login = strtolower( sanitize_user( trim( $typed ), true ) );

		return '' === $login ? new Refusal( 'not_username' ) : $login;
	}

	/**
	 * The visitor's login as the one key a rule is looked up by.
	 *
	 * @param array<string, mixed> $who The visitor, with `login`.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public static function keys( array $who ): array {
		return array_values( array_filter( [ strtolower( trim( (string) ( $who['login'] ?? '' ) ) ) ] ) );
	}

	/**
	 * An account chosen from a list, as its username: what a box that
	 * picks an account by its id hands over.
	 *
	 * @param string $value The account's id, or a username.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function from_field( string $value ): string {
		if ( ! ctype_digit( $value ) ) {
			return $value;
		}

		$account = get_userdata( (int) $value );

		return $account instanceof WP_User ? (string) $account->user_login : '';
	}

	/**
	 * The account a rule is about, when there is one.
	 *
	 * @param string $value The stored username.
	 *
	 * @return WP_User|null
	 * @since 1.0.0
	 */
	public static function account( string $value ): ?WP_User {
		$account = get_user_by( 'login', $value );

		return $account instanceof WP_User ? $account : null;
	}
}
