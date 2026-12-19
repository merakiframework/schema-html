<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FormOptionResolver;
use Meraki\Schema\Html\View;

/**
 * A card's number, expiry, name and security code, each drawn as the resolution says it is
 * required, optional or ignored. The number and security code are never drawn back: the core
 * redacts them, and they are typed again, as on every payment form.
 */
final readonly class CreditCardControl implements Control
{
	public function __construct(
		private Markup $markup = new Markup(),
		private FormOptionResolver $options = new FormOptionResolver(),
	) {
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$parts = [
			'number' => ['text', null, ['inputmode' => 'numeric']],
			'expiry' => ['month', Markup::scalar($field->part('expiry')), []],
			'name' => ['text', Markup::scalar($field->part('name')), []],
			'security_code' => ['text', null, ['inputmode' => 'numeric']],
		];

		$children = [];

		foreach ($parts as $part => [$type, $value, $attributes]) {
			// Nothing sent for an ignored part would be kept, so it is not asked for.
			if ($field->presenceOf($part) === 'ignored') {
				continue;
			}

			$po = $this->options->resolvePart($options, $field, $part);
			$required = $field->presenceOf($part) === 'required';

			$children[] = $this->markup->wrapPart(
				$field,
				$po,
				$part,
				$this->markup->label($po),
				$this->markup->hint($po),
				$this->markup->partInput($field, $po, $part, $type, $value, $required, $attributes),
			);
		}

		return $this->markup->wrapAsRecord($field, $options, $children);
	}
}
