<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FormOptionResolver;
use Meraki\Schema\Html\View;

/**
 * Money in one currency asks only for the amount, showing the currency beside it; the currency
 * is submitted with it. In several, it asks which currency too.
 */
final readonly class MoneyControl implements Control
{
	public function __construct(
		private Markup $markup = new Markup(),
		private FormOptionResolver $options = new FormOptionResolver(),
	) {
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$settled = $field->settled('currency');
		$amountRequired = self::cannotBeWithout($field, 'amount');
		$amountValue = Markup::scalar($field->part('amount'));

		if ($settled !== null) {
			$amount = $this->options->resolvePart($options, $field, 'amount', Markup::askedAsOne($options));

			return $this->markup->wrapAsOne($field, $options, $amount, [
				$this->markup->label($amount),
				$this->markup->hint($amount),
				(new Element('span', ['class' => 'mf-affix']))->setText($settled),
				$this->markup->partInput($field, $amount, 'amount', 'text', $amountValue, $amountRequired, ['inputmode' => 'decimal']),
				$this->markup->hiddenPart($this->options->resolvePart($options, $field, 'currency'), $settled),
			]);
		}

		$currency = $this->options->resolvePart($options, $field, 'currency');
		$amount = $this->options->resolvePart($options, $field, 'amount');
		$currencies = $field->choicesFor('currency');

		return $this->markup->wrapAsRecord($field, $options, [
			$this->markup->wrapPart($field, $currency, 'currency', $this->markup->label($currency), $this->markup->hint($currency), $this->markup->partChoice(
				$field,
				$currency,
				'currency',
				array_combine($currencies, $currencies),
				self::cannotBeWithout($field, 'currency'),
			)),
			$this->markup->wrapPart($field, $amount, 'amount', $this->markup->label($amount), $this->markup->hint($amount), $this->markup->partInput(
				$field,
				$amount,
				'amount',
				'text',
				$amountValue,
				$amountRequired,
				['inputmode' => 'decimal'],
			)),
		]);
	}

	/**
	 * Money is a currency and an amount, and is not money without either, so both are asked for
	 * whenever the field is. The resolution says so of each part under `parts`; where it has not
	 * — a collection's blank row, a document written before it did — the answer is the same.
	 */
	private static function cannotBeWithout(View\Field $field, string $part): bool
	{
		return in_array($field->presenceOf($part), ['required', null], true);
	}
}
