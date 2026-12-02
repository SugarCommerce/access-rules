<?php
/**
 * Who is blocked, who is always allowed, and adding a rule safely.
 *
 * @package SugarCommerce\AccessRules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules;

use SugarCommerce\AccessRules\Traits\Rules\Adding;
use WP_Error;

/**
 * One plugin's rules: its context, its store and its settings.
 *
 *     $rules = new Rules( 'myplugin', new MyStore(), [
 *         'types' => [ 'email', 'domain', 'ip', 'user_agent' => [ 'when' => [ 'login' ] ] ],
 *         'words' => [ 'self' => __( 'That would lock you out.', 'myplugin' ) ],
 *     ] );
 *
 *     $rules->add( [ 'action' => 'block', 'type' => 'ip', 'value' => '203.0.113.0/24', 'note' => 'Spam' ] );
 *     $rules->check( $rules->who( [ 'ip' => $ip, 'email' => $email ] ) );   // the Rule that blocks, or null
 *
 * A check is two questions of the store whatever the number of rules: one
 * lookup for every stored value that names the visitor exactly, then the
 * few rules that are tried (ranges, browser signatures). The most
 * particular rule that covers somebody is the one named -- the types in
 * their order, one person to a whole country, and within a type the keys
 * in the order it gives them. An allow beats a block, whatever either is.
 *
 * Settings, all optional:
 *
 *  - `types`: the types offered, in order -- a built-in's name, or a key
 *    and its overrides (`'address' => [ 'kind' => 'ip' ]` stores the
 *    built-in `ip` as `address`). See Types for what a type has.
 *  - `words`: sentences to say in place of Words' defaults.
 *  - `code_prefix`: what an error code starts with; `{context}_rule_`.
 *  - `codes`: a whole code for a reason, in place of the prefix's.
 *  - `hooks`: a name for a hook in place of the default (HOOKS).
 *  - `max_length`: the longest a stored value may be; 150.
 *  - `adder`: `(): ?array` -- whoever is adding a rule, as a visitor, or
 *    null for nobody (a script). The signed-in user by default.
 *
 * @since 1.0.0
 */
final class Rules {

	use Adding;

	/**
	 * Each hook, and its default name (`%s` is the context).
	 *
	 * @since 1.0.0
	 */
	public const array HOOKS = [
		'types'           => '%s_rule_types',
		'who'             => '%s_rule_who',
		'clean'           => '%s_clean_rule',
		'email_key'       => '%s_rule_email_key',
		'ordinary_agents' => '%s_ordinary_user_agents',
		'added'           => '%s_rule_added',
		'updated'         => '%s_rule_updated',
		'removed'         => '%s_rule_removed',
	];

	/**
	 * What every visitor has, '' when it is not known: what the built-in
	 * types read.
	 *
	 * @since 1.0.0
	 */
	public const array VISITOR = [ 'ip', 'email', 'login', 'country', 'user_agent', 'asn' ];

	/**
	 * The registry.
	 *
	 * @var Types
	 */
	private Types $types;

	/**
	 * A plugin's rules.
	 *
	 * @param string               $context The plugin's prefix: `myplugin`.
	 * @param Store                $store   Where its rules are kept.
	 * @param array<string, mixed> $config  Its settings; see the class.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		private readonly string $context,
		private readonly Store $store,
		private readonly array $config = [],
	) {
		$this->types = new Types( $this );
	}

	/**
	 * The plugin's prefix.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function context(): string {
		return $this->context;
	}

	/**
	 * Where the rules are kept.
	 *
	 * @return Store
	 * @since 1.0.0
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * The types.
	 *
	 * @return Types
	 * @since 1.0.0
	 */
	public function types(): Types {
		return $this->types;
	}

	/**
	 * One setting.
	 *
	 * @param string $key      The setting.
	 * @param mixed  $fallback What it is when the plugin set nothing.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function config( string $key, mixed $fallback = null ): mixed {
		return $this->config[ $key ] ?? $fallback;
	}

	/**
	 * The name a hook is fired under.
	 *
	 * @param string $name One of HOOKS' keys.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function hook( string $name ): string {
		$named = (array) $this->config( 'hooks', [] );

		return (string) ( $named[ $name ] ?? sprintf( self::HOOKS[ $name ] ?? '%s_rule_' . $name, $this->context ) );
	}

	/**
	 * The longest a stored value may be.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function max_length(): int {
		return max( 1, (int) $this->config( 'max_length', 150 ) );
	}

	/**
	 * A sentence: the plugin's for the first key it has, else the default
	 * for the first key there is one for.
	 *
	 * @param string|array<int, string> $keys Keys, most particular first.
	 * @param array<int, mixed>         $args Filled in, when it has `%`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function word( string|array $keys, array $args = [] ): string {
		$keys     = array_filter( (array) $keys, 'strlen' );
		$theirs   = (array) $this->config( 'words', [] );
		$defaults = Words::defaults();
		$sentence = '';

		foreach ( [ $theirs, $defaults ] as $words ) {
			foreach ( $keys as $key ) {
				if ( isset( $words[ $key ] ) && '' !== (string) $words[ $key ] ) {
					$sentence = (string) $words[ $key ];
					break 2;
				}
			}
		}

		return [] !== $args && str_contains( $sentence, '%' ) ? vsprintf( $sentence, $args ) : $sentence;
	}

	/**
	 * A refusal, coded as the plugin codes them.
	 *
	 * @param string               $reason  Why: `not_ip`, `self`, `exists`.
	 * @param string               $message What is said.
	 * @param array<string, mixed> $data    The error's data: `field`.
	 *
	 * @return WP_Error
	 * @since 1.0.0
	 */
	public function error( string $reason, string $message, array $data = [] ): WP_Error {
		$codes = (array) $this->config( 'codes', [] );
		$code  = (string) ( $codes[ $reason ] ?? $this->config( 'code_prefix', $this->context . '_rule_' ) . $reason );

		return new WP_Error( $code, $message, $data );
	}

	/**
	 * A visitor, with every key a built-in type reads.
	 *
	 * `ip`, `email`, `login`, `country`, `user_agent` and `asn`, '' for what
	 * is not known, through the `{context}_rule_who` filter, where a type of
	 * the plugin's own learns what it reads.
	 *
	 * @param array<string, mixed> $who  What is known.
	 * @param mixed                ...$args Handed on to the filter.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function who( array $who, mixed ...$args ): array {
		$who += array_fill_keys( self::VISITOR, '' );

		/**
		 * Filters who is asking, as every type's `keys` and `matches` read it.
		 *
		 * @param array<string, mixed> $who  The visitor.
		 * @param mixed                ...$args What the plugin handed on.
		 *
		 * @since 1.0.0
		 */
		return (array) apply_filters( $this->hook( 'who' ), $who, ...$args );
	}

	/**
	 * The rule that blocks a visitor, or null.
	 *
	 * A block that matches is set aside when an allow matches too: an
	 * allow is written for somebody, and beats a rule for a range or a
	 * provider they happen to be in.
	 *
	 * @param array<string, mixed> $who   The visitor.
	 * @param string               $stage Only the types enforced then; ''
	 *                                    for every type.
	 *
	 * @return Rule|null
	 * @since 1.0.0
	 */
	public function check( array $who, string $stage = '' ): ?Rule {
		$block = $this->match( Rule::BLOCK, $who, $stage );

		return null !== $block && ! $this->allows( $who ) ? $block : null;
	}

	/**
	 * Whether a visitor is always allowed.
	 *
	 * @param array<string, mixed> $who The visitor.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function allows( array $who ): bool {
		return null !== $this->match( Rule::ALLOW, $who );
	}

	/**
	 * The most particular rule of an action that covers a visitor.
	 *
	 * @param string               $action `block` or `allow`.
	 * @param array<string, mixed> $who    The visitor.
	 * @param string               $stage  Only the types enforced then.
	 *
	 * @return Rule|null
	 * @since 1.0.0
	 */
	public function match( string $action, array $who, string $stage = '' ): ?Rule {
		$types  = array_filter( $this->types->all(), static fn( array $type ): bool => Types::applies( $type, $stage ) );
		$wanted = [];
		$found  = [];

		foreach ( $types as $type => $definition ) {
			$keys = Types::keys( $definition, $who );

			if ( [] !== $keys ) {
				$wanted[ $type ] = $keys;
			}
		}

		if ( [] !== $wanted ) {
			foreach ( $this->store->find( $action, $wanted ) as $rule ) {
				$found[ $rule->type ][ $rule->value ] ??= $rule;
			}
		}

		foreach ( $types as $type => $definition ) {
			foreach ( $wanted[ $type ] ?? [] as $key ) {
				if ( isset( $found[ $type ][ $key ] ) ) {
					return $found[ $type ][ $key ];
				}
			}

			$markers = Types::markers( $definition );

			if ( [] === $markers || ! is_callable( $definition['matches'] ) ) {
				continue;
			}

			foreach ( $this->store->patterns( $action, (string) $type, $markers ) as $rule ) {
				if ( (bool) call_user_func( $definition['matches'], $rule->value, $who ) ) {
					return $rule;
				}
			}
		}

		return null;
	}

	/**
	 * Whether one rule covers a visitor, asked of the rule directly.
	 *
	 * @param string               $type  The type.
	 * @param string               $value The stored value.
	 * @param array<string, mixed> $who   The visitor.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function covers( string $type, string $value, array $who ): bool {
		return $this->types->covers( $type, $value, $who );
	}

	/**
	 * Whether a block would stop a visitor: it covers them, and nothing
	 * always allows them.
	 *
	 * @param string               $type  The type.
	 * @param string               $value The stored value.
	 * @param array<string, mixed> $who   The visitor.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function would_block( string $type, string $value, array $who ): bool {
		return $this->covers( $type, $value, $who ) && ! $this->allows( $who );
	}
}
