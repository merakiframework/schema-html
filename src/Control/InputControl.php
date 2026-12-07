<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Field\Password\Strength;
use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/**
 * Name, email address, password, URI, UUID and duration: one input of the resolved type. A
 * password is never drawn back, and shows how strong the last one was.
 */
final readonly class InputControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$secret = $field->type === 'password';

		$input = new Element('input', [
			'type' => $options->renderer,
			'id' => $options->id,
			'name' => $options->input_name,
			// The core redacts a secret anyway; this keeps it out even of a document that did not.
			'value' => $secret ? null : Markup::scalar($field->value()),
		]);

		$this->markup->applyLengthLimits($input, $field);
		$this->markup->applyHint($input, $options);
		$this->markup->applyFieldAttributes($input, $field, $options);

		$meter = $secret ? self::strengthMeter($field) : null;

		return $meter === null
			? $this->markup->wrap($field, $options, $this->markup->label($options), $input)
			: $this->markup->wrap($field, $options, $this->markup->label($options), $input, $meter);
	}

	private static function strengthMeter(View\Field $field): ?Element
	{
		$tier = $field->strength === null ? null : Strength::tryFrom($field->strength);

		if ($tier === null) {
			return null;
		}

		$tiers = Strength::cases();

		return (new Element('meter', [
			'class' => 'mf-strength',
			'min' => '0',
			'max' => (string) count($tiers),
			'value' => (string) ((int) array_search($tier, $tiers, true) + 1),
		]))->setText($tier->value);
	}
}
