<?php
/**
 * The kinds of rule a plugin offers.
 *
 * @package SugarCommerce\AccessRules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules;

use SugarCommerce\AccessRules\Traits\Types\Detecting;
use SugarCommerce\AccessRules\Types\Builtin;
use SugarCommerce\AccessRules\Types\Emails;
use SugarCommerce\Text\Text;
use WP_Error;

/**
 * One registry of types, each saying everything about itself: how it is
 * read, how a visitor is looked up for it, and what a screen calls it.
 *
 * A type is keyed by the word stored with each rule, and has:
 *
 *  - `normalize`: `( string $typed ): string|WP_Error` -- the one spelling
 *    stored, so the same rule cannot be added twice and a lookup knows
 *    what to ask for. Or `sanitize`: `( string ): string`, '' when it will
 *    not do, refused in the type's `invalid` sentence.
 *  - `keys`: `( array $who ): string[]` -- the stored values that would
 *    cover this visitor, which is what makes a check one indexed lookup.
 *  - `matches`: `( string $value, array $who ): bool` -- whether one rule
 *    covers one visitor, for the values that cannot be looked up: those
 *    holding a `pattern` (a string, a list of them, or true for every
 *    value). A type with `matches` and no `keys` has every rule tried.
 *  - `when`: the stages it can be enforced at; empty for every stage.
 *  - `block_only`: false, or the sentence that says why it cannot allow.
 *  - for a screen: `label`, `plural`, `choice`, `help`, `placeholder`,
 *    `icon`, `field` (a fields-package box), `from_field` (the box's
 *    value to the rule's), `invalid`, `show` (the value as shown),
 *    `account` (whose account a rule is about) and `detect` (whether a
 *    pasted line can be taken for it).
 *
 * Every key but the readers has a default. A type with no way to read a
 * value or to say whom it covers is left out: it is a label and nothing
 * else. `match` is read as `matches`.
 *
 * Types are added or changed by the `{context}_rule_types` filter (or the
 * name the plugin gave it), after the plugin's own configuration.
 *
 * @since 1.0.0
 */
final class Types {

	use Detecting;

	/**
	 * Over the engine that owns it, for its hooks, words and settings.
	 *
	 * @param Rules $rules The engine.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private readonly Rules $rules ) {}

	/**
	 * Every type, keyed by the stored word, most particular first.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function all(): array {
		$types = [];

		foreach ( $this->configured() as $key => $overrides ) {
			$kind     = (string) ( $overrides['kind'] ?? $key );
			$built_in = Builtin::definition( $kind, $this, $overrides );

			$types[ $key ] = array_merge( $built_in ?? [], $overrides, [ 'kind' => $kind ] );
		}

		/**
		 * Filters the kinds of rule, to add one or change one.
		 *
		 * The name is the plugin's: `{context}_rule_types` unless it named
		 * another. See the class for what a type has.
		 *
		 * @param array<string, array<string, mixed>> $types Keyed by the stored type.
		 *
		 * @since 1.0.0
		 */
		$types = (array) apply_filters( $this->rules->hook( 'types' ), $types );
		$ready = [];

		foreach ( $types as $key => $type ) {
			$type = is_array( $type ) ? $this->complete( (string) $key, $type ) : null;

			if ( null !== $type ) {
				$ready[ (string) $key ] = $type;
			}
		}

		return $ready;
	}

	/**
	 * One type.
	 *
	 * @param string $type The stored word.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	public function get( string $type ): ?array {
		return $this->all()[ $type ] ?? null;
	}

	/**
	 * Each type's label, for a select.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public function options(): array {
		return array_map( static fn( array $type ): string => (string) $type['label'], $this->all() );
	}

	/**
	 * The types that can only block.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public function block_only(): array {
		return array_keys( array_filter( $this->all(), static fn( array $type ): bool => self::is_block_only( $type ) ) );
	}

	/**
	 * What was typed, as the type stores it.
	 *
	 * @param string $type  The stored word.
	 * @param string $typed What was typed.
	 *
	 * @return string|WP_Error
	 * @since 1.0.0
	 */
	public function normalize( string $type, string $typed ): string|WP_Error {
		$definition = $this->get( $type );

		if ( null === $definition ) {
			return $this->rules->error( 'bad_type', $this->rules->word( 'bad_type' ), [ 'field' => 'type' ] );
		}

		$value = call_user_func( $definition['normalize'], $typed );

		return $value instanceof WP_Error ? $value : (string) $value;
	}

	/**
	 * A rule's value as it is shown: an ending with its dot, a country by
	 * name.
	 *
	 * @param string $type  The stored word.
	 * @param string $value The stored value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function show( string $type, string $value ): string {
		$show = $this->get( $type )['show'] ?? null;

		return is_callable( $show ) ? (string) $show( $value ) : $value;
	}

	/**
	 * Whether one rule covers one visitor, asked of the rule directly.
	 *
	 * The slow way round, for the places that have a rule in hand and no
	 * need of the store: whether a rule would lock out whoever is adding
	 * it, and trying a range.
	 *
	 * @param string               $type  The rule's type.
	 * @param string               $value The rule's stored value.
	 * @param array<string, mixed> $who   The visitor.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function covers( string $type, string $value, array $who ): bool {
		$definition = $this->get( $type );

		if ( null === $definition || '' === $value ) {
			return false;
		}

		if ( self::is_pattern( $definition, $value ) ) {
			return (bool) call_user_func( $definition['matches'], $value, $who );
		}

		return in_array( $value, self::keys( $definition, $who ), true );
	}

	/**
	 * The stored values of a type that would cover a visitor, each once,
	 * most particular first.
	 *
	 * @param array<string, mixed> $definition The type.
	 * @param array<string, mixed> $who        The visitor.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public static function keys( array $definition, array $who ): array {
		if ( ! is_callable( $definition['keys'] ?? null ) ) {
			return [];
		}

		$keys = array_map( 'strval', (array) call_user_func( $definition['keys'], $who ) );

		return array_values( array_unique( array_filter( $keys, 'strlen' ) ) );
	}

	/**
	 * Whether a stored value is one that is tried and not looked up.
	 *
	 * @param array<string, mixed> $definition The type.
	 * @param string               $value      The stored value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_pattern( array $definition, string $value ): bool {
		if ( ! is_callable( $definition['matches'] ?? null ) ) {
			return false;
		}

		$markers = self::markers( $definition );

		if ( true === $markers ) {
			return true;
		}

		foreach ( $markers as $marker ) {
			if ( str_contains( $value, $marker ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * What marks a type's values as ones to try and not look up.
	 *
	 * @param array<string, mixed> $definition The type.
	 *
	 * @return array<int, string>|true The pieces of text; true when every
	 *                                 value is tried (a type with no keys
	 *                                 to look up); none.
	 * @since 1.0.0
	 */
	public static function markers( array $definition ): array|bool {
		$pattern = $definition['pattern'] ?? null;

		if ( true === $pattern || ( null === $pattern && ! is_callable( $definition['keys'] ?? null ) ) ) {
			return true;
		}

		return array_values( array_filter( array_map( 'strval', (array) $pattern ), 'strlen' ) );
	}

	/**
	 * Whether a type can be enforced at a stage.
	 *
	 * @param array<string, mixed> $definition The type.
	 * @param string               $stage      The plugin's word for the
	 *                                         moment (`checkout`, `order`,
	 *                                         `login`), or '' for any.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function applies( array $definition, string $stage ): bool {
		$when = (array) ( $definition['when'] ?? [] );

		return '' === $stage || [] === $when || in_array( $stage, $when, true );
	}

	/**
	 * Whether a type can only block.
	 *
	 * @param array<string, mixed> $definition The type.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_block_only( array $definition ): bool {
		$only = $definition['block_only'] ?? false;

		return false !== $only && '' !== $only && null !== $only;
	}

	/**
	 * An email address as rules store and compare it, or ''.
	 *
	 * @param string $email An email address.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function email_key( string $email ): string {
		$key = Emails::key( $email );

		if ( '' === $key ) {
			return '';
		}

		/**
		 * Filters an email address as rules store and compare it.
		 *
		 * Runs on a rule as it is added and on a visitor as they are
		 * checked, so whatever it does is done to both sides. A plugin that
		 * wants `pat+anything@` treated as `pat@` strips the tag here.
		 *
		 * @param string $key The address, lower case.
		 *
		 * @since 1.0.0
		 */
		return (string) apply_filters( $this->rules->hook( 'email_key' ), $key );
	}

	/**
	 * A visitor's address as it is looked up: leniently.
	 *
	 * @param string $email What the visitor gave.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function lookup( string $email ): string {
		return Emails::lookup( $email, [ $this, 'email_key' ] );
	}

	/**
	 * The user agents a browser-signature rule must not be in.
	 *
	 * @param array<int, string> $agents Ordinary browsers' user agents.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public function ordinary_agents( array $agents ): array {
		/**
		 * Filters the user agents a browser-signature rule must not match.
		 *
		 * @param array<int, string> $agents Ordinary browsers' user agents.
		 *
		 * @since 1.0.0
		 */
		return array_map( 'strval', (array) apply_filters( $this->rules->hook( 'ordinary_agents' ), $agents ) );
	}

	/**
	 * The longest a stored value may be.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function max_length(): int {
		return $this->rules->max_length();
	}

	/**
	 * The plugin's types and its settings for each, in its order.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	private function configured(): array {
		$configured = [];

		foreach ( $this->rules->config( 'types', Builtin::DEFAULTS ) as $key => $overrides ) {
			if ( is_int( $key ) ) {
				$key       = (string) $overrides;
				$overrides = [];
			}

			$configured[ (string) $key ] = (array) $overrides;
		}

		return $configured;
	}

	/**
	 * A type with every key it can have, its readers turned into ones that
	 * answer in the plugin's words -- or null when it cannot be used.
	 *
	 * @param string               $key  The stored word.
	 * @param array<string, mixed> $type What was registered.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	private function complete( string $key, array $type ): ?array {
		$type['matches'] ??= $type['match'] ?? null;

		$reads = is_callable( $type['normalize'] ?? null ) || is_callable( $type['sanitize'] ?? null );
		$finds = is_callable( $type['keys'] ?? null ) || is_callable( $type['matches'] );

		if ( ! $reads || ! $finds ) {
			return null;
		}

		$label = (string) ( $type['label'] ?? Text::humanize( $key ) );

		$type += [
			'kind'        => $key,
			'label'       => $label,
			'plural'      => $label,
			'choice'      => $label,
			'help'        => '',
			'placeholder' => '',
			'icon'        => '',
			'from_field'  => null,
			'invalid'     => $this->rules->word( 'invalid', [ strtolower( $label ) ] ),
			'block_only'  => false,
			'show'        => null,
			'account'     => null,
			'when'        => [],
			'detect'      => true,
		];

		$type['field'] ??= array_filter(
			[
				'type'        => 'text',
				'label'       => $label,
				'placeholder' => (string) $type['placeholder'],
				'description' => (string) $type['help'],
			],
			'strlen'
		);

		$type['normalize'] = $this->reader( $type );

		return $type;
	}

	/**
	 * A type's reader, answering in the plugin's words and codes.
	 *
	 * @param array<string, mixed> $type The type.
	 *
	 * @return callable `( string $typed ): string|WP_Error`
	 * @since 1.0.0
	 */
	private function reader( array $type ): callable {
		$rules = $this->rules;

		if ( ! is_callable( $type['normalize'] ?? null ) ) {
			$sanitize = $type['sanitize'];
			$invalid  = (string) $type['invalid'];

			return static function ( string $typed ) use ( $sanitize, $invalid, $rules ) {
				$value = '' !== trim( $typed ) ? trim( (string) call_user_func( $sanitize, $typed ) ) : '';

				return '' !== $value ? $value : $rules->error( 'invalid', $invalid );
			};
		}

		$normalize = $type['normalize'];
		$min       = (int) ( $type['min_length'] ?? Types\Agents::MIN_LENGTH );

		return static function ( string $typed ) use ( $normalize, $min, $rules ) {
			$value = call_user_func( $normalize, $typed );

			return $value instanceof Refusal ? $rules->error( $value->reason, $rules->word( [ $value->word(), $value->reason ], [ $min ] ) ) : $value;
		};
	}
}
