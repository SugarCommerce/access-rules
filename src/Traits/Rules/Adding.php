<?php
/**
 * Adding and removing rules, checked.
 *
 * @package SugarCommerce\AccessRules\Traits\Rules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Traits\Rules;

use SugarCommerce\AccessRules\Rule;
use SugarCommerce\AccessRules\Types;
use SugarCommerce\AccessRules\Types\Addresses;
use SugarCommerce\Network\IP;
use SugarCommerce\Network\Request;
use WP_Error;

/**
 * Rules' writing half: every check between what somebody typed and a
 * rule being kept, and the hooks that announce it.
 *
 * @since 1.0.0
 */
trait Adding {

	/**
	 * Why a block would lock out whoever is adding it, or null.
	 *
	 * Their address, their provider, the connection or browser they are
	 * on. It is the mistake hardest to notice afterwards: the next thing
	 * that fails is their own, with a message that deliberately says
	 * nothing about why. Unless they are always allowed, which wins.
	 *
	 * @param string                    $type  The type.
	 * @param string                    $value The stored value.
	 * @param array<string, mixed>|null $who   Whoever is adding it; the
	 *                                         `adder` setting's by default.
	 *
	 * @return WP_Error|null Said for what of theirs it covers: `self_ip`,
	 *                       `self_email`, `self_login`, `self_user_agent`.
	 * @since 1.0.0
	 */
	public function locks_out( string $type, string $value, ?array $who = null ): ?WP_Error {
		$who ??= $this->adder();

		if ( null === $who ) {
			return null;
		}

		// Asked one thing of theirs at a time, to say which it was -- each
		// time a whole visitor, the rest blank, as a type's `matches` is
		// always handed one.
		$blank = array_fill_keys( array_merge( self::VISITOR, array_keys( $who ) ), '' );

		foreach ( $who as $what => $theirs ) {
			if ( ! is_scalar( $theirs ) || '' === (string) $theirs || ! $this->covers( $type, $value, array_merge( $blank, [ $what => (string) $theirs ] ) ) ) {
				continue;
			}

			return $this->allows( $who ) ? null : $this->error( 'self', $this->word( [ 'self_' . $what, 'self' ] ), [ 'field' => 'value' ] );
		}

		return null;
	}

	/**
	 * A rule as it would be kept, or why it cannot be.
	 *
	 * Every check add() makes short of writing: the action and type are
	 * known, the value reads as its type, fits, is not an allow of a type
	 * that only blocks, does not lock out whoever is adding it, is not
	 * there already, and the `{context}_clean_rule` filter takes it.
	 *
	 * @param array<string, mixed> $rule `action` (block by default),
	 *                                   `type`, `value` as typed, and
	 *                                   anything else the store keeps.
	 *
	 * @return array<string, mixed>|WP_Error The row: `action`, `type`,
	 *                                       `value` stored, and the rest.
	 * @since 1.0.0
	 */
	public function clean( array $rule ): array|WP_Error {
		$action = (string) ( $rule['action'] ?? Rule::BLOCK );
		$type   = (string) ( $rule['type'] ?? '' );
		$typed  = trim( (string) ( $rule['value'] ?? '' ) );

		if ( ! in_array( $action, Rule::ACTIONS, true ) ) {
			return $this->error( 'bad_action', $this->word( 'bad_action' ), [ 'field' => 'action' ] );
		}

		$definition = $this->types->get( $type );

		if ( null === $definition ) {
			return $this->error( 'bad_type', $this->word( 'bad_type' ), [ 'field' => 'type' ] );
		}

		if ( '' === $typed ) {
			return $this->error( 'empty', $this->word( 'empty' ), [ 'field' => 'value' ] );
		}

		$value = $this->types->normalize( $type, $typed );

		if ( $value instanceof WP_Error ) {
			$value->add_data( [ 'field' => 'value' ] );

			return $value;
		}

		// A column cut short without a word leaves a rule that matches nobody.
		if ( '' === $value || strlen( $value ) > $this->max_length() ) {
			return $this->error( 'too_long', $this->word( 'too_long' ), [ 'field' => 'value' ] );
		}

		if ( Rule::ALLOW === $action && Types::is_block_only( $definition ) ) {
			return $this->error( 'block_only', is_string( $definition['block_only'] ) ? $definition['block_only'] : $this->word( 'block_only' ), [ 'field' => 'action' ] );
		}

		$own = Rule::BLOCK === $action ? $this->locks_out( $type, $value ) : null;

		if ( null !== $own ) {
			return $own;
		}

		if ( $this->store->exists( $action, $type, $value ) ) {
			return $this->error( 'exists', $this->word( 'exists' ), [ 'field' => 'value' ] );
		}

		$row = array_merge(
			$rule,
			[
				'action' => $action,
				'type'   => $type,
				'value'  => $value,
			]
		);

		/**
		 * Filters a rule as it is about to be kept, or refuses it.
		 *
		 * Return a WP_Error to refuse it in words of your own -- an add-on
		 * that mirrors the rules to a firewall can refuse what the firewall
		 * would not take -- or the row, changed or not.
		 *
		 * @param array<string, mixed> $row        The row: `action`, `type`, `value` as stored, and the rest.
		 * @param array<string, mixed> $rule       As it was given.
		 * @param array<string, mixed> $definition Its type.
		 *
		 * @since 1.0.0
		 */
		$row = apply_filters( $this->hook( 'clean' ), $row, $rule, $definition );

		if ( $row instanceof WP_Error ) {
			return $row;
		}

		if ( ! is_array( $row ) || '' === (string) ( $row['type'] ?? '' ) || '' === (string) ( $row['value'] ?? '' ) ) {
			return $this->error( 'not_saved', $this->word( 'not_saved' ) );
		}

		$row['action'] = (string) ( $row['action'] ?? $action );

		return $row;
	}

	/**
	 * Add a rule, checked.
	 *
	 * @param array<string, mixed> $rule As clean() takes it.
	 *
	 * @return int|WP_Error The rule's id, or why it was refused.
	 * @since 1.0.0
	 */
	public function add( array $rule ): int|WP_Error {
		$row = $this->clean( $rule );

		if ( $row instanceof WP_Error ) {
			return $row;
		}

		$id    = $this->store->add( $row );
		$added = $id > 0 ? $this->store->get( (string) $row['action'], $id ) : null;

		if ( null === $added ) {
			// A unique index refused it: somebody added the same rule in the
			// moment between the check and the write.
			return $this->store->exists( (string) $row['action'], (string) $row['type'], (string) $row['value'] )
				? $this->error( 'exists', $this->word( 'exists' ), [ 'field' => 'value' ] )
				: $this->error( 'not_saved', $this->word( 'not_saved' ) );
		}

		/**
		 * Fires once a rule is kept.
		 *
		 * @param mixed $row  The store's row for it, or the Rule when it kept none.
		 * @param Rule  $rule The rule.
		 *
		 * @since 1.0.0
		 */
		do_action( $this->hook( 'added' ), $added->row(), $added );

		return $id;
	}

	/**
	 * Remove a rule.
	 *
	 * @param string $action `block` or `allow`.
	 * @param int    $id     The rule.
	 *
	 * @return bool Whether there was one.
	 * @since 1.0.0
	 */
	public function remove( string $action, int $id ): bool {
		$rule = $id > 0 ? $this->store->get( $action, $id ) : null;

		if ( null === $rule || ! $this->store->remove( $action, $id ) ) {
			return false;
		}

		/**
		 * Fires once a rule has been removed.
		 *
		 * @param mixed $row  The store's row, read before it went.
		 * @param Rule  $rule The rule.
		 *
		 * @since 1.0.0
		 */
		do_action( $this->hook( 'removed' ), $rule->row(), $rule );

		return true;
	}

	/**
	 * Whoever is adding a rule, as a visitor: the `adder` setting's answer,
	 * or the signed-in user from this request.
	 *
	 * @return array<string, mixed>|null Null when nobody is: a script, a
	 *                                   queued job.
	 * @since 1.0.0
	 */
	public function adder(): ?array {
		$adder = $this->config( 'adder' );

		if ( is_callable( $adder ) ) {
			$who = $adder();

			return is_array( $who ) ? $who : null;
		}

		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;

		if ( ! is_object( $user ) || ! $user->exists() ) {
			return null;
		}

		return [
			'email'      => (string) $user->user_email,
			'login'      => (string) $user->user_login,
			'ip'         => Addresses::address( (string) IP::get( true ) ),
			'user_agent' => Request::agent(),
		];
	}
}
