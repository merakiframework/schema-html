<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/**
 * A no-JS combobox: a text input bound to a native `<datalist>` of suggestions, so the user can
 * pick an option or type a new one. Whatever is in the input is submitted. Drawn in place of a
 * field's usual control when FieldOptions::allowAddingOptions() asks for it.
 */
final readonly class ComboboxControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$listId = $options->id . '-options';

		$input = new Element('input', [
			'type' => 'text',
			'id' => $options->id,
			'name' => $options->input_name,
			'list' => $listId,
			'class' => 'mf-combobox',
			'value' => Markup::scalar($field->value()),
		]);

		$this->markup->applyFieldAttributes($input, $field, $options);
		$input->setAttribute('autocomplete', 'off');
		$this->markup->applyPlaceholder($input, $options);

		$datalist = new Element('datalist', ['id' => $listId]);
		$configs = $options->options ?? [];
		$choices = $field->type === 'enum' ? array_map(strval(...), (array) $field->setting('cases', [])) : array_map(strval(...), array_keys($configs));

		foreach ($choices as $value) {
			$config = $configs[$value] ?? null;
			$label = is_array($config) ? ($config['label'] ?? $value) : ($config ?? $value);
			$datalist->append((new Element('option', ['value' => $value]))->setText((string) $label));
		}

		return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $input, $datalist);
	}
}
