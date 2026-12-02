<?php
/**
 * Where a plugin keeps its rules.
 *
 * @package SugarCommerce\AccessRules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules;

/**
 * The plugin's half: its table, or an option, or whatever it keeps rules
 * in. The engine never reads storage any other way.
 *
 * Two questions are asked on every check, and both are meant to be cheap.
 * `find()` is handed every stored value that would name this visitor
 * exactly -- their address, each provider their email is at, each ending
 * it has -- and answers in one indexed lookup (`type = %s AND value IN
 * (...)`, OR-ed across the types). `patterns()` is for the few rules that
 * cannot be looked up by value, a range of addresses or a piece of a
 * browser signature: they are few, so a store reads them once and caches
 * them, and forgets the cache whenever it writes.
 *
 * A rule that has expired, or is switched off, is the store's to leave
 * out: the engine asks only for rules in force.
 *
 * @since 1.0.0
 */
interface Store {

	/**
	 * The rules in force whose type and value are among the keys.
	 *
	 * @param string                            $action `block` or `allow`.
	 * @param array<string, array<int, string>> $keys   Stored values, by type.
	 *
	 * @return array<int, Rule> In any order.
	 * @since 1.0.0
	 */
	public function find( string $action, array $keys ): array;

	/**
	 * The rules in force of one type that are tried rather than looked up.
	 *
	 * @param string                  $action  `block` or `allow`.
	 * @param string                  $type    The type.
	 * @param array<int, string>|true $markers A value holding any of these
	 *                                         pieces of text is one, or true
	 *                                         for every value of the type.
	 *
	 * @return array<int, Rule> In the order they should be tried.
	 * @since 1.0.0
	 */
	public function patterns( string $action, string $type, array|bool $markers ): array;

	/**
	 * One rule.
	 *
	 * @param string $action `block` or `allow`.
	 * @param int    $id     The rule.
	 *
	 * @return Rule|null
	 * @since 1.0.0
	 */
	public function get( string $action, int $id ): ?Rule;

	/**
	 * Whether a rule with this type and value is kept already.
	 *
	 * @param string $action `block` or `allow`.
	 * @param string $type   The type.
	 * @param string $value  The stored value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function exists( string $action, string $type, string $value ): bool;

	/**
	 * Keep a rule.
	 *
	 * @param array<string, mixed> $row `action`, `type` and `value`, and
	 *                                  whatever else the plugin handed to
	 *                                  Rules::add() -- a note, who added it.
	 *
	 * @return int The new rule's id, or 0 when it was not written.
	 * @since 1.0.0
	 */
	public function add( array $row ): int;

	/**
	 * Change a rule.
	 *
	 * Its action, type and value may all be new -- a block made an allow,
	 * an address corrected -- and are handed over as Rules::clean() left
	 * them, with whatever else changed. A column not in the row keeps what
	 * it held.
	 *
	 * @param int                  $id  The rule.
	 * @param array<string, mixed> $row `action`, `type` and `value`, and
	 *                                  whatever else the plugin handed to
	 *                                  Rules::update().
	 *
	 * @return bool Whether it was written: false for no such rule, or one
	 *              a unique index refused.
	 * @since 1.0.0
	 */
	public function update( int $id, array $row ): bool;

	/**
	 * Forget a rule.
	 *
	 * @param string $action `block` or `allow`.
	 * @param int    $id     The rule.
	 *
	 * @return bool Whether there was one.
	 * @since 1.0.0
	 */
	public function remove( string $action, int $id ): bool;
}
