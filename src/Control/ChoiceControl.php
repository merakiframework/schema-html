<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\Renderer;
use Meraki\Schema\Html\View;

/** One of a closed set of cases, as radios, a button group or a dropdown. */
final readonly class ChoiceControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$cases = array_values(array_map(strval(...), array_filter((array) $field->setting('cases', []), is_scalar(...))));
		$selected = Markup::scalar($field->value());
		$labels = $options->options ?? [];

		if ($options->renderer === Renderer::Dropdown->value) {
			$customizable = (bool) ($options->customizable ?? false);
			$select = new Element('select', ['id' => $options->id, 'name' => $options->input_name, 'class' => $customizable ? 'mf-select' : null]);
			$this->markup->applyFieldAttributes($select, $field, $options);
			$this->markup->appendOptions($select, array_combine($cases, $cases), $labels, $selected, $options->placeholder ?? 'Please select an option');

			// Customizable <select> (appearance: base-select): a button trigger whose
			// <selectedcontent> mirrors the chosen option. Must be the select's first child.
			if ($customizable) {
				$drawing->needsStyles();
				$select->prepend((new Element('button', ['type' => 'button']))->append(new Element('selectedcontent')));
			}

			return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $select);
		}

		// A radio group (the default) or a button group: both are radios, so no JS. A button
		// group adds a class so the host can style the labels as a segmented control. Each
		// radio is described by the hint, as by the errors, so the group itself is not.
		$buttons = $options->renderer === Renderer::ButtonGroup->value;
		$fieldset = (new Element('fieldset', ['id' => $options->id, 'class' => $buttons ? 'mf-buttongroup' : 'mf-radiogroup']))
			->append(...$this->markup->legendFor($options));

		foreach ($cases as $case) {
			$radio = new Element('input', [
				'type' => 'radio',
				'name' => $options->input_name,
				'value' => $case,
				'checked' => $selected === $case,
			]);
			$this->markup->applyFieldAttributes($radio, $field, $options);
			$radio->removeAttribute('autocomplete');

			$fieldset->append((new Element('label', ['class' => $buttons ? 'mf-button' : 'mf-radio']))
				->append($radio, htmlspecialchars($labels[$case]['label'] ?? $case, ENT_QUOTES)));
		}

		return $this->markup->wrap($field, $options, $fieldset);
	}
}
