<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

/**
 * One field as the resolution reports it: what it is, what was given, how it fared, and what
 * to tell the user.
 *
 * `definition` is the field's v1 document *as the rules left it*, so a field a matched rule
 * made required reads as required here, and `ignored` says a matched rule took the field out:
 * it is not drawn, and nothing sent for it is kept. `parts` says the same of each part of a
 * record. Everything a renderer asks of a field goes through this class, so the renderer never
 * reads the document's arrays itself.
 */
final readonly class Field
{
	/**
	 * @param array<string, mixed> $definition the field's v1 document
	 * @param list<Constraint> $constraints
	 * @param list<Row> $rows a collection's rows; empty for anything else
	 * @param array<string, ?string> $parts how present each part of a record is, by its name
	 * @param list<string> $missingParts the parts an incomplete value arrived without, by name
	 */
	public function __construct(
		public string $type,
		public string $name,
		public array $definition,
		public mixed $given = null,
		public string $source = 'none',
		public string $status = 'pending',
		public string $shape = 'pending',
		public array $constraints = [],
		public Messages $messages = new Messages(),
		public bool $alteredByRule = false,
		public ?string $strength = null,
		public array $rows = [],
		public bool $ignored = false,
		public array $parts = [],
		public array $missingParts = [],
	) {
	}

	/** @param array<string, mixed> $entry one entry of a resolution's `fields` */
	public static function fromEntry(array $entry, string $at): self
	{
		$definition = $entry['field'] ?? null;

		if (!is_array($definition)) {
			throw UnreadableResolution::at("{$at}/field", 'the field\'s definition');
		}

		$blank = self::fromDefinition($definition, "{$at}/field");

		$constraints = [];

		foreach ((array) ($entry['constraints'] ?? []) as $index => $constraint) {
			$constraints[] = Constraint::fromEntry((array) $constraint, "{$at}/constraints/{$index}");
		}

		$rows = [];

		foreach ((array) ($entry['items'] ?? []) as $index => $row) {
			$rows[] = Row::fromEntry((array) $row, "{$at}/items/{$index}");
		}

		return new self(
			$blank->type,
			$blank->name,
			$definition,
			$entry['given'] ?? null,
			is_string($entry['source'] ?? null) ? $entry['source'] : 'none',
			is_string($entry['status'] ?? null) ? $entry['status'] : 'pending',
			is_string($entry['shape'] ?? null) ? $entry['shape'] : 'pending',
			$constraints,
			Messages::fromEntry($entry['messages'] ?? null, "{$at}/messages"),
			($entry['alteredByRule'] ?? false) === true,
			is_string($entry['strength'] ?? null) ? $entry['strength'] : null,
			$rows,
			// A document written before the core said so reads as nothing ignored.
			($entry['ignored'] ?? false) === true,
			self::presences($entry['parts'] ?? null),
			// Written only for an incomplete value; anything else arrived with every part.
			self::strings($entry['missingParts'] ?? []),
		);
	}

	/**
	 * A field nothing has been asked of yet, from its definition alone — a collection's
	 * template field, which a blank row is drawn from.
	 *
	 * @param array<string, mixed> $definition
	 */
	public static function fromDefinition(array $definition, string $at = '#'): self
	{
		if (!is_string($definition['type'] ?? null)) {
			throw UnreadableResolution::at("{$at}/type", 'the field\'s type');
		}

		if (!is_string($definition['name'] ?? null)) {
			throw UnreadableResolution::at("{$at}/name", 'the field\'s name');
		}

		return new self($definition['type'], $definition['name'], $definition);
	}

	public function isOptional(): bool
	{
		return ($this->definition['optional'] ?? false) === true;
	}

	public function isRequired(): bool
	{
		return !$this->isOptional();
	}

	/**
	 * Whether what is typed into it must never be written back into a page: a password, or a
	 * card's number and security code. The core leaves these out of what it says was given.
	 */
	public function holdsASecret(): bool
	{
		return $this->type === 'password' || $this->type === 'credit-card';
	}

	/** A key of the field's definition, such as an enum's `cases` or a slot's `slotType`. */
	public function setting(string $key, mixed $default = null): mixed
	{
		return $this->definition[$key] ?? $default;
	}

	/**
	 * The limit a constraint applied, or null where it applies none (or the field has no such
	 * constraint). A constraint on a part is read by naming the part.
	 */
	public function bound(string $constraint, ?string $part = null): mixed
	{
		foreach ($this->constraints as $applied) {
			if ($applied->name === $constraint && $applied->part === $part) {
				return $applied->bound;
			}
		}

		return null;
	}

	/**
	 * The value to draw: what was submitted or prefilled, or the default a field is standing
	 * on. A secret the field redacted reads as null, so it is never drawn back.
	 */
	public function value(): mixed
	{
		return $this->source === 'default' ? ($this->definition['defaultValue'] ?? null) : $this->given;
	}

	/** One part of a record's value. */
	public function part(string $part): mixed
	{
		$value = $this->value();

		return is_array($value) ? ($value[$part] ?? null) : null;
	}

	public function failed(): bool
	{
		return $this->status === 'failed';
	}

	/**
	 * Whether this part never arrived, leaving the value incomplete: money with no amount, a
	 * phone number with no country.
	 */
	public function isMissing(string $part): bool
	{
		return in_array($part, $this->missingParts, true);
	}

	/**
	 * Whether anything is wrong with this part: it never arrived, a constraint on it failed, or
	 * something was said about it.
	 */
	public function failedOn(string $part): bool
	{
		if ($this->isMissing($part)) {
			return true;
		}

		foreach ($this->constraints as $constraint) {
			if ($constraint->part === $part && $constraint->failed()) {
				return true;
			}
		}

		return $this->messages->forPart($part) !== [];
	}

	/**
	 * The values a part may take, where the field closes the set: an address or phone
	 * number's countries, a money field's currencies. Empty means any.
	 *
	 * @return list<string>
	 */
	public function choicesFor(string $part): array
	{
		return match ($part) {
			'country' => self::strings($this->bound('allowedCountries', 'country') ?: $this->setting('allowedCountries', [])),
			'currency' => self::strings($this->bound('allowedCurrencies', 'currency') ?: self::keysOrList($this->setting('allowedCurrencies', []))),
			default => [],
		};
	}

	/**
	 * How present a part of a record is: `required`, `optional` or `ignored`, as the resolution
	 * says it.
	 *
	 * Null where that is not known: an address part while the country is still one of several,
	 * a part the resolution does not name, or a document written before the core said. The
	 * renderer decides those for itself.
	 */
	public function presenceOf(string $part): ?string
	{
		return $this->parts[$part] ?? null;
	}

	/**
	 * The value a part is settled to, because the field allows only one. A renderer still
	 * submits it — the value is not whole without it — but has nothing to ask.
	 */
	public function settled(string $part): ?string
	{
		$choices = $this->choicesFor($part);

		return count($choices) === 1 ? $choices[0] : null;
	}

	public function row(string $key): ?Row
	{
		foreach ($this->rows as $row) {
			if ($row->key === $key) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * A collection's template, as blank fields for a new row.
	 *
	 * The template's documents carry what the author declared and nothing else. Where a row
	 * exists its fields applied the same constraints, so their limits are borrowed — with the
	 * results set back to pending, since nothing in the new row has been checked.
	 *
	 * @return list<self>
	 */
	public function template(): array
	{
		$fields = [];
		$first = $this->rows[0] ?? null;

		foreach ((array) $this->setting('template', []) as $index => $document) {
			$blank = self::fromDefinition((array) $document, "#/field/template/{$index}");
			$applied = $first?->field($blank->name)?->constraints ?? [];

			$fields[] = new self(
				$blank->type,
				$blank->name,
				$blank->definition,
				constraints: array_map(static fn(Constraint $c): Constraint => $c->unchecked(), $applied),
			);
		}

		return $fields;
	}

	/** The same field, as though this value had been prefilled. */
	public function prefilledWith(mixed $value): self
	{
		return new self(
			$this->type,
			$this->name,
			$this->definition,
			$value,
			$value === null ? 'none' : 'prefilled',
			$this->status,
			$this->shape,
			$this->constraints,
			$this->messages,
			$this->alteredByRule,
			$this->strength,
			$this->rows,
			$this->ignored,
			$this->parts,
			$this->missingParts,
		);
	}

	/** @return array<string, ?string> */
	private static function presences(mixed $parts): array
	{
		$presences = [];

		foreach (is_array($parts) ? $parts : [] as $part => $presence) {
			$presences[(string) $part] = in_array($presence, ['required', 'optional', 'ignored'], true) ? $presence : null;
		}

		return $presences;
	}

	/** @return list<string> */
	private static function strings(mixed $values): array
	{
		return is_array($values) ? array_values(array_map(strval(...), array_filter($values, is_scalar(...)))) : [];
	}

	/** A money field declares its currencies as code => scale; a bound lists the codes. */
	private static function keysOrList(mixed $values): array
	{
		if (!is_array($values)) {
			return [];
		}

		return array_is_list($values) ? $values : array_keys($values);
	}
}
