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
		$key = self::freeKey($field->rows);
		$first = $field->rows[0] ?? null;
		$inheritable = is_array($options->inheritInNewItems ?? null) ? $options->inheritInNewItems : [];
		$add = new Element('div', ['class' => 'collection-add']);
		$inherited = [];

		foreach ($blank as $index => $templateField) {
			$value = $first !== null && in_array($templateField->name, $inheritable, true) ? $first->field($templateField->name)?->value() : null;

			if ($value !== null) {
				$blank[$index] = $templateField->prefilledWith($value);
				$inherited[] = $templateField->name;
			}
		}

		// Says which of the blank row's values it inherited, so a row the user neither added nor
		// filled in is not taken for one they asked for (Submission::withActionsApplied()).
		foreach ($inherited as $name) {
			$add->append(new Element('input', ['type' => 'hidden', 'name' => "__wizard[drafts][{$options->path}][{$key}][]", 'value' => $name]));
		}

		$children[] = $add
			->append($this->row($options, $key, $blank, $drawing, removable: false))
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
			// A rule in this row took the field out of it; the same field in the next row may stand.
			if ($field->ignored) {
				continue;
			}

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
