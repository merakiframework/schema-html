<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\AddressVocabulary;
use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FormOptionResolver;
use Meraki\Schema\Html\View;

/**
 * Each part in the allowed countries' own terms, drawn as the resolution says it is required,
 * optional or ignored. An ignored part is left out: nothing sent for it would be kept.
 *
 * Until the country is known out of several, the core cannot say how present a part the
 * country decides is, so the renderer asks for it where any allowed country has a place for
 * it, and requires none of them. Once a country has been submitted the resolution speaks for
 * that country, so the next round trip draws exactly what it asks for.
 */
final readonly class AddressControl implements Control
{
	private const PARTS = ['dependent_locality', 'locality', 'subdivision', 'postal_code'];

	public function __construct(
		private Markup $markup = new Markup(),
		private FormOptionResolver $options = new FormOptionResolver(),
		private AddressVocabulary $vocabulary = new AddressVocabulary(),
	) {
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$countries = $field->choicesFor('country');
		$settled = $field->settled('country');

		$children = [];

		if ($this->asksFor($field, 'street', $countries)) {
			$children[] = $this->street($field, $options);
		}

		foreach (self::PARTS as $part) {
			if ($this->asksFor($field, $part, $countries)) {
				$children[] = $this->part($field, $options, $part, $countries, $settled);
			}
		}

		$country = $this->options->resolvePart($options, $field, 'country');

		$children[] = $settled !== null
			? $this->markup->hiddenPart($country, $settled)
			: $this->markup->wrapPart($field, $country, 'country', $this->markup->label($country), $this->markup->partChoice(
				$field,
				$country,
				'country',
				$this->vocabulary->countryNames($countries),
				$field->presenceOf('country') === 'required',
			));

		return $this->markup->wrapAsRecord($field, $options, $children);
	}

	/**
	 * @param list<string> $countries
	 */
	private function asksFor(View\Field $field, string $part, array $countries): bool
	{
		return match ($field->presenceOf($part)) {
			'required', 'optional' => true,
			'ignored' => false,
			default => $this->vocabulary->isUsedByAny($part, $countries),
		};
	}

	/** As many lines as the country allows, each its own input, submitted as a list. */
	private function street(View\Field $field, object $options): Element
	{
		$street = $this->options->resolvePart($options, $field, 'street');
		$limit = $field->bound('streetLineLimit', 'street');
		$lines = $field->part('street');
		$lines = is_array($lines) ? array_values($lines) : [];
		$tokenOverridden = array_key_exists('autocomplete', (array) ($options->street ?? []));
		$children = [];

		for ($line = 0; $line < (is_int($limit) && $limit > 0 ? $limit : 3); $line++) {
			$lo = clone $street;
			$lo->input_name = "{$street->input_name}[{$line}]";
			$lo->id = $street->id . '-' . $line;
			$lo->label = match ($line) {
				0 => $street->label,
				1 => 'Apartment, unit, etc.',
				default => 'Address line ' . ($line + 1),
			};
			$lo->autocomplete = $tokenOverridden ? $street->autocomplete : ($line < 3 ? 'address-line' . ($line + 1) : null);
			$lo->hint = $line === 0 ? ($street->hint ?? null) : null;

			$children[] = $this->markup->label($lo);
			$children[] = $this->markup->partInput(
				$field,
				$lo,
				'street',
				'text',
				Markup::scalar($lines[$line] ?? null),
				$line === 0 && $field->presenceOf('street') === 'required',
				errorsOf: $street->id,
			);
		}

		return $this->markup->wrapPart($field, $street, 'street', ...$children);
	}

	/**
	 * @param list<string> $countries
	 */
	private function part(View\Field $field, object $options, string $part, array $countries, ?string $settled): Element
	{
		$po = $this->options->resolvePart($options, $field, $part, array_filter([
			'label' => $this->vocabulary->labelFor($part, $countries),
			'hint' => $this->vocabulary->hintFor($part, $countries),
		]));

		$required = $field->presenceOf($part) === 'required';
		$value = Markup::scalar($field->part($part));

		// A closed list only once the country is settled: with several allowed, which list
		// applies is not known until one is chosen, and a stale list could not hold the answer.
		$subdivisions = $part === 'subdivision' && $settled !== null ? $this->vocabulary->subdivisionNames($settled) : [];

		if ($subdivisions !== []) {
			$control = $this->markup->partChoice($field, $po, $part, $subdivisions, $required);
		} else {
			$attributes = [];
			$pattern = $part === 'postal_code' ? $field->bound('postalCodeFormat', 'postal_code') : null;

			if (is_string($pattern)) {
				$attributes['pattern'] = $pattern;
				$attributes['inputmode'] = $this->vocabulary->postalCodeIsNumeric($pattern) ? 'numeric' : null;
			}

			$control = $this->markup->partInput($field, $po, $part, 'text', $value, $required, $attributes);
		}

		return $this->markup->wrapPart($field, $po, $part, $this->markup->label($po), $control);
	}
}
