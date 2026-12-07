<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/**
 * Each row under its key, then a blank row under a new key. Adding and removing are submit
 * buttons carrying an action, so both work with no JS; {@see \Meraki\Schema\Html\Submission}
 * applies them.
 */
final readonly class CollectionControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$children = [];

		foreach ($field->rows as $row) {
			$children[] = $this->row($options, $row->key, $row->fields, $drawing, removable: true);
		}

		$blank = $field->template();
		$first = $field->rows[0] ?? null;
		$inherited = is_array($options->inheritInNewItems ?? null) ? $options->inheritInNewItems : [];

		foreach ($blank as $index => $templateField) {
			if ($first !== null && in_array($templateField->name, $inherited, true)) {
				$blank[$index] = $templateField->prefilledWith($first->field($templateField->name)?->value());
			}
		}

		$children[] = (new Element('div', ['class' => 'collection-add']))
			->append($this->row($options, self::freeKey($field->rows), $blank, $drawing, removable: false))
			->append((new Element('button', [
				'type' => 'submit',
				'name' => '__wizard[action]',
				'value' => 'add:' . $options->path,
			]))->setText('Add'));

		return $this->markup->wrapIn(
			new Element('fieldset', ['class' => 'field collection', 'id' => $options->id]),
			$field,
			$options,
			$options->id,
			$field->messages->whole,
			(new Element('legend'))->setText($options->label),
			...$children,
		);
	}

	/**
	 * @param list<View\Field> $fields
	 */
	private function row(object $options, string $key, array $fields, Drawing $drawing, bool $removable): Element
	{
		$row = new Element('div', ['class' => 'collection-item', 'data-key' => $key]);

		foreach ($fields as $field) {
			$row->append($drawing->field(
				$field,
				(array) ($options->{$field->name} ?? []),
				"{$options->input_name}[{$key}][{$field->name}]",
				"{$options->path}.{$key}.{$field->name}",
			));
		}

		if ($removable) {
			$row->append((new Element('button', [
				'type' => 'submit',
				'name' => '__wizard[action]',
				'value' => "remove:{$options->path}:{$key}",
				'formnovalidate' => true,
			]))->setText('Remove'));
		}

		return $row;
	}

	/**
	 * The first `rowN` no row has. A row key has to be usable as a field name, which rules
	 * out a bare number.
	 *
	 * @param list<View\Row> $rows
	 */
	private static function freeKey(array $rows): string
	{
		$taken = array_map(static fn(View\Row $row): string => $row->key, $rows);

		for ($n = 1; ; $n++) {
			if (!in_array("row{$n}", $taken, true)) {
				return "row{$n}";
			}
		}
	}
}
