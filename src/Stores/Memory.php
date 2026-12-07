<?php
/**
 * Rules kept in memory.
 *
 * @package SugarCommerce\AccessRules\Stores
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules\Stores;

use SugarCommerce\AccessRules\Rule;
use SugarCommerce\AccessRules\Store;

/**
 * A store with no storage: for tests, and for rules a plugin builds each
 * request from somewhere it has already read -- an option, a constant.
 *
 * A row is the array it was added as, with its `id`.
 *
 * @since 1.0.0
 */
final class Memory implements Store {

	/**
	 * The rows, by id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * The last id handed out.
	 *
	 * @var int
	 */
	private int $last = 0;

	/**
	 * Start with some rules.
	 *
	 * @param array<int, array<string, mixed>> $rows Each with `action`,
	 *                                               `type` and `value`.
	 *
	 * @since 1.0.0
	 */
	public function __construct( array $rows = [] ) {
		foreach ( $rows as $row ) {
			$this->add( $row );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string                            $action `block` or `allow`.
	 * @param array<string, array<int, string>> $keys   Stored values, by type.
	 *
	 * @return array<int, Rule>
	 */
	public function find( string $action, array $keys ): array {
		return $this->where(
			static fn( array $row ): bool => $action === $row['action']
				&& in_array( $row['value'], array_map( 'strval', (array) ( $keys[ $row['type'] ] ?? [] ) ), true )
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string                  $action  `block` or `allow`.
	 * @param string                  $type    The type.
	 * @param array<int, string>|true $markers What marks one.
	 *
	 * @return array<int, Rule>
	 */
	public function patterns( string $action, string $type, array|bool $markers ): array {
		return $this->where(
			static function ( array $row ) use ( $action, $type, $markers ): bool {
				if ( $action !== $row['action'] || $type !== $row['type'] ) {
					return false;
				}

				if ( true === $markers ) {
					return true;
				}

				foreach ( (array) $markers as $marker ) {
					if ( str_contains( $row['value'], (string) $marker ) ) {
						return true;
					}
				}

				return false;
			}
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $action `block` or `allow`.
	 * @param int    $id     The rule.
	 *
	 * @return Rule|null
	 */
	public function get( string $action, int $id ): ?Rule {
		$row = $this->rows[ $id ] ?? null;

		return null !== $row && $action === $row['action'] ? self::rule( $row ) : null;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $action `block` or `allow`.
	 * @param string $type   The type.
	 * @param string $value  The stored value.
	 *
	 * @return bool
	 */
	public function exists( string $action, string $type, string $value ): bool {
		return [] !== $this->find( $action, [ $type => [ $value ] ] );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Refuses a second rule with the same action, type and value, as a
	 * unique index would.
	 *
	 * @param array<string, mixed> $row The rule.
	 *
	 * @return int
	 */
	public function add( array $row ): int {
		$row['action'] = (string) ( $row['action'] ?? Rule::BLOCK );
		$row['type']   = (string) ( $row['type'] ?? '' );
		$row['value']  = (string) ( $row['value'] ?? '' );

		if ( '' === $row['type'] || '' === $row['value'] || $this->exists( $row['action'], $row['type'], $row['value'] ) ) {
			return 0;
		}

		$row['id']                = ++$this->last;
		$this->rows[ $this->last ] = $row;

		return $this->last;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Refuses a change that would make it a second rule with another's
	 * action, type and value, as a unique index would.
	 *
	 * @param int                  $id  The rule.
	 * @param array<string, mixed> $row What changes.
	 *
	 * @return bool
	 */
	public function update( int $id, array $row ): bool {
		if ( ! isset( $this->rows[ $id ] ) ) {
			return false;
		}

		$row = array_merge( $this->rows[ $id ], $row, [ 'id' => $id ] );

		$row['action'] = (string) $row['action'];
		$row['type']   = (string) $row['type'];
		$row['value']  = (string) $row['value'];

		foreach ( $this->find( $row['action'], [ $row['type'] => [ $row['value'] ] ] ) as $rule ) {
			if ( $rule->id !== $id ) {
				return false;
			}
		}

		$this->rows[ $id ] = $row;

		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $action `block` or `allow`.
	 * @param int    $id     The rule.
	 *
	 * @return bool
	 */
	public function remove( string $action, int $id ): bool {
		if ( null === $this->get( $action, $id ) ) {
			return false;
		}

		unset( $this->rows[ $id ] );

		return true;
	}

	/**
	 * Every row kept, by id.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function all(): array {
		return $this->rows;
	}

	/**
	 * The rules whose rows pass a test, in the order they were added.
	 *
	 * @param callable $test Given a row.
	 *
	 * @return array<int, Rule>
	 * @since 1.0.0
	 */
	private function where( callable $test ): array {
		return array_values( array_map( [ self::class, 'rule' ], array_filter( $this->rows, $test ) ) );
	}

	/**
	 * A row as a rule.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return Rule
	 * @since 1.0.0
	 */
	private static function rule( array $row ): Rule {
		return new Rule( (int) $row['id'], (string) $row['action'], (string) $row['type'], (string) $row['value'], $row );
	}
}
