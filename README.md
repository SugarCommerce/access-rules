# Access Rules

Block a visitor, or always let one in, by IP address or range, email
address, provider or ending, username, network (ASN), country or browser
signature -- with the storage left to your plugin.

## What it does

A plugin that refuses somebody -- a checkout, a sign-in, a registration --
ends up with a list of rules and the same three problems. What somebody
typed has to become one spelling, so a rule cannot be added twice and a
check knows what to ask for. A check has to be cheap, because it runs on
every request, and a list of rules cannot be walked. And a rule has to be
refused when it would do something nobody meant: a range that is half the
internet, the server's own address, a browser signature every browser has,
or a block on the person adding it.

This is that engine. A plugin says which kinds of rule it offers, in its
own words, and gives it a store over its own table; the engine reads what
was typed, refuses what it should, and answers whether a visitor is blocked
in two questions of the store whatever the size of the list. Matching an
address against a range, or an email against a provider, is
sugarcommerce/network's; what a rule means is here.

## Features

* One registry of rule types, filterable, with defaults for everything but the readers
* IP addresses, ranges (`/24`, `203.0.113.*`, `a-b`) and, optionally, fingerprints made by your own hash
* Email addresses, providers with their subdomains, endings, or all four in one box
* Usernames, countries (your list, sugarcommerce/geo's by default) and browser signatures
* Networks by their autonomous system number (`AS15169`), for a plugin that knows a visitor's network
* An allow beats a block; the most particular rule is the one named
* A type that can only block -- a network, a country, a browser signature -- cannot be allowed
* Refuses a range too wide to be meant, the server's own address, a signature too short or too ordinary, a private or reserved network
* Refuses a block that would lock out whoever is adding it, unless they are always allowed
* A check is one indexed lookup and a cached handful of patterns, never a walk of the list
* Words in the `sugarcommerce` text domain, every one replaceable; error codes and hook names your own

## Installation

```bash
composer require sugarcommerce/access-rules
```

## Quick start

```php
use SugarCommerce\AccessRules\Rules;

$rules = new Rules( 'myplugin', new MyStore(), [
	'types' => [ 'email', 'domain', 'ip', 'country', 'user_agent' ],
	'words' => [ 'self' => __( 'That would lock you out of your own site.', 'myplugin' ) ],
] );

$id = $rules->add( [
	'action' => 'block',            // or 'allow'
	'type'   => 'ip',
	'value'  => '203.0.113.*',      // stored as 203.0.113.0/24
	'note'   => 'Card testing',     // anything else is handed to the store
] );

if ( is_wp_error( $id ) ) {
	// $id->get_error_code() is myplugin_rule_range_too_wide, myplugin_rule_self...
	// $id->get_error_data()['field'] names the box it is about.
}

$who  = $rules->who( [ 'ip' => $ip, 'email' => $email, 'user_agent' => $agent ] );
$rule = $rules->check( $who );      // the Rule that blocks them, or null
```

A `Rule` has `id`, `action`, `type`, `value` and `row` -- the store's own
object, so what comes back is what your plugin wrote.

## The store

The engine never touches storage. A store implements `Store`:

| Method | |
|---|---|
| `find( $action, $keys )` | the rules whose type and value are among `$keys` (values by type), in one indexed query |
| `patterns( $action, $type, $markers )` | the rules of a type that are tried rather than looked up: values holding a marker, or every one for `true`. Cache these; they are asked on every check |
| `get( $action, $id )` | one rule |
| `exists( $action, $type, $value )` | whether that rule is kept already |
| `add( $row )` | keep `action`, `type`, `value` and the rest; the id, or 0 |
| `update( $id, $row )` | change one: a new `action`, `type`, `value` and whatever else changed; false for none, or a unique index's refusal |
| `remove( $action, $id )` | forget one |

A store leaves out a rule that has expired or is switched off. `Memory`
keeps rules in an array, for tests and for rules read from an option.

## Changing a rule

```php
$done = $rules->update( 'block', $id, [ 'note' => 'Card testing, 14 November' ] );
$done = $rules->update( 'block', $id, [ 'action' => 'allow' ] );          // the same address, always allowed
$done = $rules->update( 'block', $id, [ 'value' => '203.0.113.*' ] );     // read and refused as add() would
```

What is not given keeps what it was. A new action, type or value goes
through `clean( $rule, $id )` -- every check `add()` makes, against every
rule but this one, so a rule is never "there already" because it is
itself. A change that leaves what the rule matches alone (a note, an end)
is not refused for locking out whoever makes it; one that makes it cover
them anew is. The clean filter is handed the rule's `id` in what was given.
`true` once written, or a WP_Error: `not_found` for a rule not there under
that action, and the rest as adding. `{context}_rule_updated` hears the
row, the Rule now and the Rule as it was.

## Types

A type is keyed by the word stored with each rule. What makes it work:

| Key | |
|---|---|
| `normalize` | `( string $typed ): string\|WP_Error` -- the one spelling stored |
| `sanitize` | in place of `normalize`: `( string ): string`, '' when it will not do (said in `invalid`) |
| `keys` | `( array $who ): string[]` -- the stored values that would cover this visitor |
| `matches` | `( string $value, array $who ): bool` -- for values that cannot be looked up |
| `pattern` | what marks such a value: a string, a list, or `true` for all. A type with `matches` and no `keys` has every rule tried |
| `when` | the stages it is enforced at (`checkout`, `login`); empty for every stage |
| `block_only` | false, or the sentence that says why it cannot allow |

And what a screen needs, each with a default: `label`, `plural`, `choice`,
`help`, `placeholder`, `icon`, `field` (a sugarcommerce/fields box),
`from_field`, `invalid`, `show`, `account` and `detect`. A type with no
reader, or no way to say whom it covers, is left out.

The built-in kinds, most particular first:

| Kind | Stored as | Covers | Refuses |
|---|---|---|---|
| `email` | `pat@example.com` | that address, whatever its case | a provider, a word |
| `username` | `sam` | that login, whatever its case | nothing a login can hold |
| `domain` | `mailinator.com` | everyone there and under it | one person's address, an ending, an IP |
| `tld` | `xyz` | every address ending `.xyz` | an IP, `python-requests` |
| `email_pattern` | any of the four | as `Email::matches_pattern()` | not a pattern; not offered unless named |
| `ip` | `203.0.113.9`, `203.0.113.0/24`, `203.*.113.9`, `a-b` | that address or what is inside | wider than a /8 (IPv4) or /16 (IPv6), a span over 16,777,216, the server itself |
| `asn` | `AS15169` | that `asn` (`AS15169`, `15169`, `AS15169 Google LLC`); not offered unless named | not a number up to 4294967295; a private or reserved one (below) |
| `country` | `GB`, typed as `GB`, `United Kingdom`, `UK` or `U.K.` (geo's aliases) | that `country` | a code or name not in the list; `Korea` (two countries) |
| `user_agent` | `python-requests` | any signature containing it | under 4 characters, anything an ordinary browser says |

`email_pattern` and `asn` are not among the defaults. A visitor's network
has to come from somewhere -- sugarcommerce/ip-lookup, a header Cloudflare
adds -- so only a plugin that has a source offers it, and hands it over as
`$who['asn']`. Unknown is `''`, and matches no rule: a failed lookup never
blocks anybody.

A network is typed `AS15169`, `as15169`, `AS 15169` or `15169` and kept as
`AS15169`, the way sugarcommerce/ip-lookup's `Result::get_asn()` writes it.
A number no public network has is refused (`asn_reserved`): 0 (RFC 7607),
23456 (AS_TRANS, RFC 6793), 64496-64511 and 65536-65551 (documentation, RFC
5398), 64512-65534 and 4200000000-4294967294 (private use, RFC 6996), 65535
and 4294967295 (RFC 7300), and 65552-131071, which IANA holds reserved. AS112
is real and allowed. A network can only be blocked: an allow beats every
block, and a plugin's lockouts and country rules too, and a network is a
hosting company anybody can rent a server from or a carrier with millions on
it. A pasted `AS15169`, or a bare number where the plugin offers networks, is
detected as one.

A plugin chooses its types and their order with `types`, renames one by
its kind, and overrides any key:

```php
'types' => [
	'email',
	'address'    => [ 'kind' => 'ip', 'label' => __( 'Address', 'myplugin' ),
	                  'fingerprint' => fn( string $ip ): string => hash_hmac( 'sha256', $ip, wp_salt() ) ],
	'username'   => [ 'field' => [ 'type' => 'user' ] ],
	'country'    => [ 'countries' => 'myplugin_get_countries' ],
	'user_agent' => [ 'min_length' => 3, 'when' => [ 'login' ] ],
],
```

An add-on adds one through `{context}_rule_types`:

```php
add_filter( 'myplugin_rule_types', fn( array $types ): array => $types + [
	'referrer' => [
		'label'    => __( 'Referrer', 'myplugin-referrers' ),
		'sanitize' => fn( string $typed ): string => strtolower( trim( $typed ) ),
		'matches'  => fn( string $value, array $who ): bool => str_contains( $who['referrer'] ?? '', $value ),
	],
] );
```

`$rules->types()->detect( $line )` reads a pasted line as the type it looks like,
for a box that takes a list.

## Matching

`$who` is the visitor: `ip`, `email`, `login`, `country`, `user_agent` and
`asn`, and whatever a type of your own reads. `who()` fills in the missing keys
and runs `{context}_rule_who`.

* `check( $who, $stage )` -- the block that covers them, unless an allow does
* `match( $action, $who, $stage )` -- the most particular rule of one action
* `allows( $who )` -- whether an allow covers them
* `covers( $type, $value, $who )` -- one rule, asked directly, no store
* `would_block( $type, $value, $who )` -- covers, and nothing allows them
* `locks_out( $type, $value, $who = null )` -- the error a block on whoever is adding it is refused with; asked one thing of theirs at a time, each a whole visitor with the rest blank, so a type's `matches` always has every key

The most particular rule wins: the types in their order, and within a type
the keys in the order it gives them -- an address before the range it is
in, `mail.shady.example` before `shady.example`.

## Words, codes and hooks

| Setting | Default | |
|---|---|---|
| `words` | Words::defaults() | sentences by key; `self_ip`, `self_email`, `self_login`, `self_user_agent`, `self_asn` fall back to `self` |
| `code_prefix` | `{context}_rule_` | an error is coded with this and the reason: `not_ip`, `range_too_wide`, `not_asn`, `asn_reserved`, `self`, `exists` |
| `codes` | none | a whole code for a reason |
| `hooks` | `{context}_rule_types` and the rest | a name of your own for any of them |
| `max_length` | 150 | the longest stored value |
| `adder` | the signed-in user | `(): ?array` -- whoever is adding a rule, as a visitor |

| Hook | |
|---|---|
| `{context}_rule_types` | filter the types |
| `{context}_rule_who` | filter the visitor, with whatever `who()` was handed |
| `{context}_clean_rule` | filter a row before it is kept, or refuse it with a WP_Error |
| `{context}_rule_email_key` | filter an email as it is stored and compared -- strip a `+tag` here, and both sides are stripped |
| `{context}_ordinary_user_agents` | filter what an ordinary browser says |
| `{context}_rule_added`, `{context}_rule_removed` | the store's row and the Rule |
| `{context}_rule_updated` | the store's row, the Rule, and the Rule as it was |

## Layout

* `src/Rules.php`: the engine -- settings, words, matching; adding,
  changing and removing are in `src/Traits/Rules/Adding.php`.
* `src/Types.php`: the registry; reading a pasted line is in
  `src/Traits/Types/Detecting.php`.
* `src/Types/`: each built-in kind's reading and guards (`Addresses`,
  `Emails`, `Countries`, `Usernames`, `Networks`, `Agents`), and `Builtin`,
  their definitions.
* `src/Store.php`, `src/Stores/Memory.php`, `src/Rule.php`,
  `src/Refusal.php` and `src/Words.php`.

## Security

* A range is refused before it can shut everybody out: no IPv4 prefix under /8, no IPv6 under /16, no dash range over a /8's size, no star in the first place
* The server's own address, loopback or unspecified in either family, is refused however it is written
* A browser signature under four characters, or found in an ordinary browser's, is refused
* A block on the person adding it -- their email, provider, address, browser, account -- is refused, unless they are always allowed
* A country or a browser signature can only block: anybody can send one
* A network can only block, and one no public network has is refused; an unknown network matches nothing
* A lookup is lenient where a rule is strict, so an address too odd to store still has its provider checked
* A value longer than the store keeps is refused, never cut short into a rule that matches nobody

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later

## License

GPL-2.0-or-later
