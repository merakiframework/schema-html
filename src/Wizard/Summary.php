<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Html\AddressVocabulary;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FieldDrawer;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\View;

/**
 * Every answer under the label its field was drawn with, as a `<dl class="wizard-summary">`,
 * for a wizard's review.
 *
 * Each answer is written the way the user would say it back: a choice by its label, an address
 * on one line with its region and country named, an amount after its currency. A secret is
 * never written back into a page, so a password is left out, and so is anything not answered
 * or that the rules ignored.
 */
final readonly class Summary
{
	public function __construct(
		private FieldDrawer $fields = new FieldDrawer(),
		private AddressVocabulary $vocabulary = new AddressVocabulary(),
		private string $yes = 'Yes',
		private string $no = 'No',
	) {
	}

	/**
	 * @param list<string> $names the fields to list, in order
	 */
	public function render(View\Form $form, FormOptions $options, array $names): Element
	{
		$list = new Element('dl', ['class' => 'wizard-summary']);

		foreach ($names as $name) {
			$field = $form->field($name);
			$fieldOptions = $options->fields[$name] ?? [];
			$answer = $field === null ? null : $this->answer($field, is_array($fieldOptions) ? $fieldOptions : []);

			if ($field === null || $answer === null) {
				continue;
			}

			$list->append((new Element('dt'))->setText($this->fields->labelFor($field, is_array($fieldOptions) ? $fieldOptions : [])));
			$list->append($answer instanceof Element ? (new Element('dd'))->append($answer) : (new Element('dd'))->setText($answer));
		}

		return $list;
	}

	/**
	 * @param array<array-key, mixed> $options the caller's options for this field
	 */
	private function answer(View\Field $field, array $options): string|Element|null
	{
		$value = $field->value();

		if ($field->ignored || $field->type === 'password' || $value === null || $value === '' || $value === []) {
			return null;
		}

		$answer = match ($field->type) {
			'boolean' => $value === true ? $this->yes : $this->no,
			'enum' => $this->choice($value, $options),
			'address' => is_array($value) ? $this->address($value) : null,
			'money' => is_array($value) ? self::joined([$value['currency'] ?? null, $value['amount'] ?? null], ' ') : null,
			'phone-number' => is_array($value) ? self::text($value['number'] ?? null) : null,
			// The card's number and security code never come back from the core, so there is
			// nothing to show of them; who it belongs to and when it expires are enough to tell
			// two cards apart.
			'credit-card' => is_array($value) ? self::joined([$value['name'] ?? null, $value['expiry'] ?? null], ', ') : null,
			'file' => is_array($value) ? self::text($value['name'] ?? null) : null,
			'collection' => $this->rows($field, $options),
			default => self::text($value),
		};

		return $answer === '' ? null : $answer;
	}

	/**
	 * @param array<array-key, mixed> $options
	 */
	private function choice(mixed $value, array $options): ?string
	{
		$labels = is_array($options['options'] ?? null) ? $options['options'] : [];
		$chosen = is_array($value) ? $value : [$value];
		$named = [];

		foreach ($chosen as $one) {
			$one = self::text($one);

			if ($one !== null) {
				$named[] = (string) ($labels[$one]['label'] ?? $one);
			}
		}

		return self::joined($named, ', ');
	}

	/**
	 * One line, as it would be written on an envelope read left to right: the street, the
	 * suburb, the town, the region with its postcode, then the country — each named rather
	 * than coded.
	 *
	 * @param array<array-key, mixed> $address
	 */
	private function address(array $address): ?string
	{
		$country = self::text($address['country'] ?? null);
		$subdivision = self::text($address['subdivision'] ?? null);
		$street = is_array($address['street'] ?? null) ? $address['street'] : [$address['street'] ?? null];

		if ($country !== null && $subdivision !== null) {
			$subdivision = $this->vocabulary->subdivisionNames($country)[$subdivision] ?? $subdivision;
		}

		return self::joined([
			...array_map(self::text(...), $street),
			self::text($address['dependent_locality'] ?? null),
			self::text($address['locality'] ?? null),
			self::joined([$subdivision, self::text($address['postal_code'] ?? null)], ' '),
			$country === null ? null : ($this->vocabulary->countryNames([$country])[$country] ?? $country),
		], ', ');
	}

	/**
	 * Each row on its own line, its answers in the order the row asks them.
	 *
	 * @param array<array-key, mixed> $options
	 */
	private function rows(View\Field $field, array $options): ?Element
	{
		if ($field->rows === []) {
			return null;
		}

		$list = new Element('ol', ['class' => 'wizard-summary-rows']);

		foreach ($field->rows as $row) {
			$answers = [];

			foreach ($field->template() as $template) {
				$inRow = $row->field($template->name);
				$answer = $inRow === null ? null : $this->answer($inRow, (array) ($options[$template->name] ?? []));
				$answers[] = $answer instanceof Element ? null : $answer;
			}

			$list->append((new Element('li'))->setText(self::joined($answers, ', ') ?? ''));
		}

		return $list;
	}

	private static function text(mixed $value): ?string
	{
		return is_scalar($value) && $value !== '' ? (string) $value : null;
	}

	/**
	 * @param list<string|null> $parts
	 */
	private static function joined(array $parts, string $glue): ?string
	{
		$parts = array_filter($parts, static fn(?string $part): bool => $part !== null && $part !== '');

		return $parts === [] ? null : implode($glue, $parts);
	}
}
