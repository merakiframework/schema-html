<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/** A number, with the range and step its constraints applied. */
final readonly class NumberControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$input = new Element('input', [
			'type' => $options->renderer,
			'id' => $options->id,
			'name' => $options->input_name,
			'value' => Markup::scalar($field->value()),
			'min' => Markup::scalar($field->bound('minValue')),
			'max' => Markup::scalar($field->bound('maxValue')),
			'step' => Markup::scalar($field->bound('step')) ?? self::stepForScale($field->bound('scale')),
		]);

		$this->markup->applyPlaceholder($input, $options);
		$this->markup->applyFieldAttributes($input, $field, $options);

		return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $input);
	}

	private static function stepForScale(mixed $scale): string
	{
		if (!is_int($scale) || $scale < 0) {
			return 'any';
		}

		return $scale === 0 ? '1' : '0.' . str_repeat('0', $scale - 1) . '1';
	}
}
