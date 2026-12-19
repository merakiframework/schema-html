<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\AddressVocabulary;
use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FormOptionResolver;
use Meraki\Schema\Html\View;

/**
 * A phone number from one country asks only for the number, labelled as the field; the country
 * is submitted with it. From several, it asks which country too.
 */
final readonly class PhoneNumberControl implements Control
{
	public function __construct(
		private Markup $markup = new Markup(),
		private FormOptionResolver $options = new FormOptionResolver(),
		private AddressVocabulary $vocabulary = new AddressVocabulary(),
	) {
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$settled = $field->settled('country');
		$numberRequired = self::cannotBeWithout($field, 'number');

		if ($settled !== null) {
			$number = $this->options->resolvePart($options, $field, 'number', Markup::askedAsOne($options));

			return $this->markup->wrapAsOne($field, $options, $number, [
				$this->markup->label($number),
				$this->markup->hint($number),
				$this->markup->partInput($field, $number, 'number', 'tel', Markup::scalar($field->part('number')), $numberRequired),
				$this->markup->hiddenPart($this->options->resolvePart($options, $field, 'country'), $settled),
			]);
		}

		$country = $this->options->resolvePart($options, $field, 'country');
		$number = $this->options->resolvePart($options, $field, 'number');

		return $this->markup->wrapAsRecord($field, $options, [
			$this->markup->wrapPart($field, $country, 'country', $this->markup->label($country), $this->markup->hint($country), $this->markup->partChoice(
				$field,
				$country,
				'country',
				$this->vocabulary->countryNames($field->choicesFor('country')),
				self::cannotBeWithout($field, 'country'),
			)),
			$this->markup->wrapPart($field, $number, 'number', $this->markup->label($number), $this->markup->hint($number), $this->markup->partInput(
				$field,
				$number,
				'number',
				'tel',
				Markup::scalar($field->part('number')),
				$numberRequired,
			)),
		]);
	}

	/**
	 * A phone number is a number read in a country, and is not one without either, so both are
	 * asked for whenever the field is. The resolution says so of each part under `parts`; where
	 * it has not — a collection's blank row, a document written before it did — the answer is
	 * the same.
	 */
	private static function cannotBeWithout(View\Field $field, string $part): bool
	{
		return in_array($field->presenceOf($part), ['required', null], true);
	}
}
