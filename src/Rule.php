<?php
/**
 * One rule, as the engine reads it.
 *
 * @package SugarCommerce\AccessRules
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\AccessRules;

/**
 * A rule: what it does, what kind it is and what it says, and the row the
 * plugin keeps it as.
 *
 * The engine needs four things of a rule and nothing more. Whatever else a
 * plugin keeps -- a note, who added it, how often it has stopped somebody,
 * when it expires -- stays on `row`, the store's own object, which is what
 * comes back to the plugin from a match and what its hooks are handed.
 *
 * @since 1.0.0
 */
final class Rule {

	/**
	 * A rule that refuses whoever it covers.
	 *
	 * @since 1.0.0
	 */
	public const string BLOCK = 'block';

	/**
	 * A rule that lets whoever it covers past every block.
	 *
	 * @since 1.0.0
	 */
	public const string ALLOW = 'allow';

	/**
	 * Both, in the order a match is asked.
	 *
	 * @since 1.0.0
	 */
	public const array ACTIONS = [ self::BLOCK, self::ALLOW ];

	/**
	 * A rule.
	 *
	 * @param int    $id     The store's id for it.
	 * @param string $action `block` or `allow`.
	 * @param string $type   The type, as stored.
	 * @param string $value  The value, as stored.
	 * @param mixed  $row    The store's own row, when it has one.
	 *
	 * @since 1.0.0
	 */
	public function __construct(
		public readonly int $id,
		public readonly string $action,
		public readonly string $type,
		public readonly string $value,
		public readonly mixed $row = null,
	) {}

	/**
	 * The store's row, or the rule itself when the store kept none.
	 *
	 * What a plugin is handed back: the object it wrote, so a hook written
	 * for its rows keeps working whichever way the rule was found.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function row(): mixed {
		return $this->row ?? $this;
	}

	/**
	 * Whether it blocks.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function is_block(): bool {
		return self::BLOCK === $this->action;
	}
}
