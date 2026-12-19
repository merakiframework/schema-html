<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/** A yes/no question as a checkbox. */
final readonly class CheckboxControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$input = new Element('input', [
			'type' => 'checkbox',
			'id' => $options->id,
			'name' => $options->input_name,
			'checked' => $field->value() === true,
		]);

		// `required` on a checkbox means "must be ticked", which only acceptance asks for. A
		// required yes/no question takes no for an answer.
		$this->markup->applyGlobalAttributes(
			$input,
			$options,
			$field->bound('accepted') === true,
			$field->failed(),
			$this->markup->describedBy($options->id, $field->messages->whole, Markup::hasHint($options)),
		);

		return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $input);
	}
}
