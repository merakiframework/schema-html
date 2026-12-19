<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

/**
 * Resolves the effective UI options for a field by layering: global defaults, the defaults
 * for the field's type, and the caller-supplied options. Also derives the id, label, input
 * name and autocomplete token.
 *
 * Keyed by the type a resolution names a field with (`email-address`, `phone-number`), so a
 * field from a document resolves the same as one from a result.
 */
final class FormOptionResolver
{
	private const DEFAULTS = [
		'address' => ['renderer' => 'composite'],
		'boolean' => ['renderer' => 'checkbox'],
		'collection' => ['renderer' => 'composite'],
		'credit-card' => ['renderer' => 'composite'],
		'date' => ['renderer' => 'date'],
		'date-time' => ['renderer' => 'datetime-local'],
		'duration' => ['renderer' => 'text'],
		'email-address' => ['renderer' => 'email', 'autocompleteToken' => 'email'],
		'enum' => ['renderer' => 'radiogroup', 'placeholder' => 'Please select an option'],
		'file' => ['renderer' => 'file'],
		'money' => ['renderer' => 'composite'],
		'name' => ['renderer' => 'text', 'autocompleteToken' => 'name'],
		'number' => ['renderer' => 'number'],
		'password' => ['renderer' => 'password', 'autocompleteToken' => 'current-password'],
		'phone-number' => ['renderer' => 'composite'],
		'slot' => [],
		'text' => ['multiline' => false, 'renderer' => 'text'],
		'time' => ['renderer' => 'time'],
		'uri' => ['renderer' => 'url', 'autocompleteToken' => 'url'],
		'uuid' => ['renderer' => 'text'],
	];

	/**
	 * Each part of a record, as the record names it. The autocomplete tokens are the HTML
	 * spec's names, which differ from ours. An address's locality, subdivision and postal code
	 * labels here are the country-agnostic fallbacks; {@see AddressVocabulary} replaces them
	 * with the terms the allowed country uses.
	 */
	private const PARTS = [
		'address' => [
			'street' => ['label' => 'Street address', 'autocompleteToken' => 'street-address'],
			'dependent_locality' => ['label' => 'Dependent Locality', 'autocompleteToken' => 'address-level3'],
			'locality' => ['label' => 'Locality', 'autocompleteToken' => 'address-level2'],
			'subdivision' => ['label' => 'Administrative Area', 'autocompleteToken' => 'address-level1'],
			'postal_code' => ['label' => 'Postal Code', 'autocompleteToken' => 'postal-code'],
			'country' => ['label' => 'Country', 'autocompleteToken' => 'country', 'placeholder' => 'Please select an option'],
		],
		'credit-card' => [
			'number' => ['label' => 'Card number', 'autocompleteToken' => 'cc-number'],
			'expiry' => ['label' => 'Expiry', 'autocompleteToken' => 'cc-exp'],
			'name' => ['label' => 'Name on card', 'autocompleteToken' => 'cc-name'],
			'security_code' => ['label' => 'Security code', 'autocompleteToken' => 'cc-csc'],
		],
		'money' => [
			'currency' => ['label' => 'Currency', 'placeholder' => 'Please select an option'],
			'amount' => ['label' => 'Amount'],
		],
		'phone-number' => [
			'country' => ['label' => 'Country', 'placeholder' => 'Please select an option'],
			'number' => ['label' => 'Phone number', 'autocompleteToken' => 'tel'],
		],
	];

	/** The input each kind of slot is entered with. */
	private const SLOT_RENDERERS = ['date' => 'date', 'date-time' => 'datetime-local', 'time' => 'time'];

	private const GLOBAL_DEFAULTS = [
		'readonly'  => false,
		'disabled'  => false,
		'hidden'    => false,
		'autofocus' => false,
	];

	/**
	 * @param array<string, mixed> $options the caller's options for this field (see
	 *        FormOptions::configureOptionsFor()), plus `input_name` and `path` when the
	 *        field is drawn inside another
	 */
	public function resolve(View\Field $field, array $options = []): object
	{
		$options = array_merge(self::GLOBAL_DEFAULTS, $this->defaultsFor($field), $options);

		$options['input_name'] ??= $field->name;
		$options['path'] ??= $field->name;
		$options['id'] ??= self::idFor($options['input_name']);
		$options['label'] ??= self::labelFor($field->name);
		$options['type'] ??= $field->type;
		$options['autocomplete'] = $this->autocompleteFor($options);

		return (object) $options;
	}

	/**
	 * One part of a record: the part's defaults, then what the renderer derived for it (an
	 * address part's label in the allowed country's terms), then the caller's options for it.
	 *
	 * @param object $record the record's resolved options
	 * @param array<string, mixed> $derived
	 */
	public function resolvePart(object $record, View\Field $field, string $part, array $derived = []): object
	{
		$options = array_merge(
			self::GLOBAL_DEFAULTS,
			['readonly' => $record->readonly, 'disabled' => $record->disabled],
			self::PARTS[$field->type][$part] ?? [],
			$derived,
			(array) ($record->{$part} ?? []),
		);

		$options['input_name'] = "{$record->input_name}[{$part}]";
		$options['path'] = "{$record->path}.{$part}";
		$options['id'] ??= self::idFor($options['input_name']);
		$options['label'] ??= self::labelFor($part);
		$options['autocomplete'] = $this->autocompleteFor($options);

		return (object) $options;
	}

	/** @return array<string, mixed> */
	private function defaultsFor(View\Field $field): array
	{
		$defaults = self::DEFAULTS[$field->type] ?? [];

		if ($field->type === 'slot') {
			$defaults['renderer'] = self::SLOT_RENDERERS[$field->setting('slotType')] ?? 'datetime-local';
		}

		return $defaults;
	}

	/**
	 * Collapses the semantic token for this field or part (`autocompleteToken`) and the
	 * caller's own wish (`autocomplete`, see FieldOptions::autocomplete()) into the
	 * attribute's final value.
	 *
	 * `null` means emit nothing, which is what fields with no meaningful token want —
	 * guessing a token is worse than leaving autofill to the browser's own heuristics.
	 *
	 * @param array<string, mixed> $options
	 */
	private function autocompleteFor(array $options): ?string
	{
		$token = $options['autocompleteToken'] ?? null;
		$requested = $options['autocomplete'] ?? null;

		return match (true) {
			$requested === false => 'off',
			is_string($requested) => $requested,
			default => is_string($token) ? $token : null,
		};
	}

	private static function idFor(string $inputName): string
	{
		return 'input-' . hash('sha256', $inputName);
	}

	/**
	 * A name's words in sentence case, whether it joins them with underscores (`favourite_colour`)
	 * or with camel case (`emailAddress`): "Favourite colour", "Email address". A word in capitals
	 * is an abbreviation and stays one: `businessABN` is "Business ABN".
	 */
	private static function labelFor(string $name): string
	{
		$spaced = (string) preg_replace(
			['/(?<=[a-z0-9])(?=[A-Z])/', '/(?<=[A-Z])(?=[A-Z][a-z])/'],
			' ',
			str_replace('_', ' ', $name),
		);
		$words = array_map(
			static fn(string $word): string => strlen($word) > 1 && strtoupper($word) === $word ? $word : strtolower($word),
			explode(' ', $spaced),
		);

		return ucfirst(implode(' ', $words));
	}
}
