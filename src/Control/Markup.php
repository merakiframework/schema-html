<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/**
 * The markup every control shares: the wrapper a field sits in, its label and hint, the messages
 * beside it, and the attributes that say what the resolution decided — `required`,
 * `aria-invalid`, `aria-describedby` — so each control states only what is particular to it.
 *
 * Given to the controls rather than inherited by them, so a control is free to draw something
 * none of these fit, and a change here is a change to one class rather than to a base class
 * every control is welded to.
 */
final class Markup
{
	/**
	 * A field's usual wrapper: the children, then its messages. A null child is left out, so a
	 * control can pass {@see self::hint()} whether or not the field has one.
	 */
	public function wrap(View\Field $field, object $o, Element|string|null ...$children): Element
	{
		return $this->wrapIn(new Element('div', ['class' => 'field']), $field, $o, $o->id, $field->messages->whole, ...$children);
	}

	/**
	 * @param list<string> $messages
	 */
	public function wrapIn(Element $wrapper, View\Field $field, object $o, string $id, array $messages, Element|string|null ...$children): Element
	{
		$wrapper->setAttributes(['data-type' => $field->type, 'data-name' => $o->path]);

		// Hidden means not shown at all, screen readers included, so the whole wrapper goes —
		// label and messages too.
		if ($o->hidden) {
			$wrapper->setAttributes(['hidden' => true, 'tabindex' => '-1']);
		} elseif ($o->disabled || $o->readonly) {
			$wrapper->setAttribute('tabindex', '-1');
		}

		foreach ($children as $child) {
			if ($child !== null) {
				$wrapper->append($child);
			}
		}

		return $wrapper->append($this->errors($id, $messages));
	}

	/**
	 * A record: a fieldset named by its legend and described by its hint, holding a wrapper per
	 * part.
	 *
	 * @param list<Element|string> $children
	 */
	public function wrapAsRecord(View\Field $field, object $o, array $children): Element
	{
		return $this->wrapIn(
			$this->fieldset(['class' => 'field composite-field'], $o),
			$field,
			$o,
			$o->id,
			$field->messages->whole,
			...$this->legendFor($o),
			...$children,
		);
	}

	/**
	 * A fieldset for a field drawn as a group, described by the field's hint.
	 *
	 * @param array<string, mixed> $attributes
	 */
	public function fieldset(array $attributes, object $o): Element
	{
		return new Element('fieldset', [...$attributes, 'id' => $o->id, 'aria-describedby' => $this->hintId($o)]);
	}

	/**
	 * What opens a fieldset: its legend, then its hint when it has one.
	 *
	 * @return list<Element>
	 */
	public function legendFor(object $o): array
	{
		return array_values(array_filter([(new Element('legend'))->setText($o->label), $this->hint($o)]));
	}

	/**
	 * A record with only one part to ask for is drawn as that one control, so everything said
	 * about the record — and about the part submitted for it — is said beside it.
	 *
	 * @param list<Element|null> $children the label, the hint, the control and any hidden parts
	 */
	public function wrapAsOne(View\Field $field, object $o, object $control, array $children): Element
	{
		$messages = $field->messages->whole;

		foreach ($field->messages->parts as $said) {
			$messages = [...$messages, ...$said];
		}

		foreach ($children as $child) {
			if ($child?->getAttribute('id') === $control->id) {
				$child->setAttributes([
					'aria-invalid' => $field->failed() ? 'true' : null,
					'aria-describedby' => $this->describedBy($control->id, $messages, self::hasHint($control)),
				]);
			}
		}

		return $this->wrapIn(new Element('div', ['class' => 'field']), $field, $o, $control->id, $messages, ...$children);
	}

	/**
	 * What a record asked for as one control gives that control: its label, hint and
	 * placeholder, since the control is all of the field the user sees.
	 *
	 * @return array<string, mixed>
	 */
	public static function askedAsOne(object $o): array
	{
		return array_filter(
			['label' => $o->label, 'hint' => $o->hint ?? null, 'placeholder' => $o->placeholder ?? null],
			static fn(mixed $value): bool => $value !== null,
		);
	}

	/** One part of a record, with what was said about that part. A null child is left out. */
	public function wrapPart(View\Field $field, object $po, string $part, Element|string|null ...$children): Element
	{
		$wrapper = new Element('div', ['class' => 'field', 'data-part' => $part, 'data-name' => $po->path, 'hidden' => (bool) $po->hidden]);

		foreach ($children as $child) {
			if ($child !== null) {
				$wrapper->append($child);
			}
		}

		return $wrapper->append($this->errors($po->id, $field->messages->forPart($part)));
	}

	/**
	 * @param list<string> $messages
	 */
	public function errors(string $id, array $messages): Element
	{
		$errors = new Element('div', ['class' => 'errors', 'id' => $id . '-errors']);

		foreach ($messages as $message) {
			$errors->append((new Element('p'))->setText($message));
		}

		return $errors;
	}

	public function label(object $o): Element
	{
		return (new Element('label', ['for' => $o->id]))->setText($o->label);
	}

	/**
	 * The field's hint (see FieldOptions::hint()), drawn after its label or legend: null when
	 * it has none. Its id is the control's with `-hint`, which {@see self::describedBy()} names.
	 */
	public function hint(object $o): ?Element
	{
		$id = $this->hintId($o);

		return $id === null ? null : (new Element('p', ['class' => 'hint', 'id' => $id]))->setText($o->hint);
	}

	/** The id of the field's hint, or null when it has none. */
	public function hintId(object $o): ?string
	{
		return self::hasHint($o) ? $o->id . '-hint' : null;
	}

	/**
	 * An input for one part of a record.
	 *
	 * @param array<string, mixed> $attributes
	 * @param string|null $errorsOf deprecated since 1.0.2 and removed in 2.0: whose messages
	 *        describe it, when not its own. Only the street's second and third inputs used it,
	 *        and the street is now one box, so nothing in this library passes it.
	 */
	public function partInput(View\Field $field, object $po, string $part, string $type, ?string $value, bool $required, array $attributes = [], ?string $errorsOf = null): Element
	{
		$input = new Element('input', ['type' => $type, 'id' => $po->id, 'name' => $po->input_name, 'value' => $value]);
		$input->setAttributes($attributes);
		$this->applyPlaceholder($input, $po);
		$this->applyPartAttributes($input, $field, $po, $part, $required, $errorsOf);

		return $input;
	}

	/**
	 * A box for a part typed on several lines, such as an address's street.
	 *
	 * @param list<string> $lines what it holds, one to a row
	 */
	public function partTextarea(View\Field $field, object $po, string $part, array $lines, int $rows, bool $required): Element
	{
		$textarea = new Element('textarea', ['id' => $po->id, 'name' => $po->input_name, 'rows' => (string) $rows]);

		if ($lines !== []) {
			$textarea->setText(implode("\n", $lines));
		}

		$this->applyPlaceholder($textarea, $po);
		$this->applyPartAttributes($textarea, $field, $po, $part, $required);

		return $textarea;
	}

	/**
	 * A dropdown of a part's choices, or a text input where the field leaves them open.
	 *
	 * @param array<string, string> $choices value => label
	 */
	public function partChoice(View\Field $field, object $po, string $part, array $choices, bool $required): Element
	{
		$selected = self::scalar($field->part($part));

		if ($choices === []) {
			return $this->partInput($field, $po, $part, 'text', $selected, $required);
		}

		$select = new Element('select', ['id' => $po->id, 'name' => $po->input_name]);
		$this->applyPartAttributes($select, $field, $po, $part, $required);
		$this->appendOptions($select, $choices, $po->options ?? [], $selected, $po->placeholder ?? 'Please select an option');

		return $select;
	}

	/** A part the field has settled: submitted, so the value is whole, but not asked. */
	public function hiddenPart(object $po, string $value): Element
	{
		return new Element('input', ['type' => 'hidden', 'name' => $po->input_name, 'value' => $value]);
	}

	/**
	 * @param array<array-key, string> $choices value => label
	 * @param array<string, mixed> $labels the caller's option labels (FieldOptions::labelOption())
	 */
	public function appendOptions(Element $select, array $choices, array $labels, ?string $selected, string $placeholder): void
	{
		$hasSelection = $selected !== null && array_key_exists($selected, $choices);

		// With nothing selected, a placeholder that cannot be chosen: it submits nothing, so a
		// required choice left alone fails on the server rather than quietly taking the first.
		if (!$hasSelection) {
			$select->append((new Element('option', ['value' => '', 'disabled' => true, 'selected' => true, 'hidden' => true]))->setText($placeholder));
		}

		foreach ($choices as $value => $label) {
			$value = (string) $value;
			$select->append((new Element('option', ['value' => $value, 'selected' => $selected === $value]))
				->setText((string) ($labels[$value]['label'] ?? $label)));
		}
	}

	/**
	 * Sets the `placeholder` (see FieldOptions::placeholder()). Dropdowns take it as their
	 * unchoosable first option instead.
	 */
	public function applyPlaceholder(Element $element, object $o): void
	{
		if (is_string($o->placeholder ?? null) && $o->placeholder !== '') {
			$element->setAttribute('placeholder', $o->placeholder);
		}
	}

	/**
	 * @deprecated since 1.1.0 and removed in 2.0: a hint is drawn as text now
	 *             ({@see self::hint()}), so this sets the placeholder, as its new name
	 *             {@see self::applyPlaceholder()} says.
	 */
	public function applyHint(Element $element, object $o): void
	{
		$this->applyPlaceholder($element, $o);
	}

	public function applyLengthLimits(Element $element, View\Field $field): void
	{
		$min = $field->bound('minLength');
		$max = $field->bound('maxLength');

		$element->setAttributes([
			'minlength' => is_int($min) && $min > 0 ? (string) $min : null,
			'maxlength' => is_int($max) ? (string) $max : null,
		]);
	}

	public function applyFieldAttributes(Element $element, View\Field $field, object $o): void
	{
		$this->applyGlobalAttributes($element, $o, $field->isRequired(), $field->failed(), $this->describedBy($o->id, $field->messages->whole, self::hasHint($o)));
	}

	/**
	 * A part is required to fill in only where the record itself is: an optional address may
	 * be left out whole, so none of its parts is required.
	 *
	 * @param string|null $errorsOf deprecated since 1.0.2 and removed in 2.0; see {@see self::partInput()}
	 */
	public function applyPartAttributes(Element $element, View\Field $field, object $po, string $part, bool $required, ?string $errorsOf = null): void
	{
		$errors = $this->describedBy($errorsOf ?? $po->id, $field->messages->forPart($part));
		$hint = $this->hintId($po);

		$this->applyGlobalAttributes(
			$element,
			$po,
			$required && $field->isRequired(),
			$field->failedOn($part),
			$hint === null ? $errors : trim("{$hint} {$errors}"),
		);
	}

	public function applyGlobalAttributes(Element $element, object $o, bool $required, bool $invalid, ?string $describedBy): void
	{
		$element->setAttributes([
			'required' => $required,
			'readonly' => (bool) $o->readonly,
			'disabled' => (bool) $o->disabled,
			'hidden' => (bool) $o->hidden,
			'autofocus' => (bool) $o->autofocus,
			// Null emits nothing: no token applies (FormOptionResolver::autocompleteFor()).
			'autocomplete' => $o->autocomplete,
			'aria-invalid' => $invalid ? 'true' : null,
			'aria-describedby' => $describedBy,
		]);

		if ($o->hidden || $o->disabled || $o->readonly) {
			$element->setAttribute('tabindex', '-1');
		}
	}

	/**
	 * What describes the control with this id: its hint, when it has one, then its messages,
	 * when there are any.
	 *
	 * @param list<string> $messages
	 */
	public function describedBy(string $id, array $messages, bool $hinted = false): ?string
	{
		$ids = array_filter([$hinted ? $id . '-hint' : null, $messages === [] ? null : $id . '-errors']);

		return $ids === [] ? null : implode(' ', $ids);
	}

	/** Whether the field has a hint to draw. */
	public static function hasHint(object $o): bool
	{
		return is_string($o->hint ?? null) && $o->hint !== '';
	}

	/** A value as an attribute takes it, or null for nothing to write. */
	public static function scalar(mixed $value): ?string
	{
		return is_scalar($value) && !is_bool($value) && $value !== '' ? (string) $value : null;
	}

	/** `postal_code` as a constraint name spells it: `postalCode`. */
	public static function camel(string $part): string
	{
		return lcfirst(str_replace('_', '', ucwords($part, '_')));
	}
}
