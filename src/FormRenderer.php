<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\SchemaValidationResult;

/**
 * Draws a resolution as a single-page HTML `<form>`.
 *
 * Everything about the form at this moment comes from the resolution: which fields are
 * required once the rules have run, which the rules ignored, what was given, the limits each
 * constraint applied, and the messages to show — already in the user's language. The renderer
 * decides only how that looks. It holds no rule logic, so a field a rule changes is redrawn on
 * the next round trip.
 *
 * A field the rules ignored is not drawn, nor a group whose every field they ignored: nothing
 * is asked of it, so there is nothing to show.
 *
 * Each field is drawn by the {@see Control} for its type, through {@see FieldDrawer}; groups are
 * framed by {@see GroupFrame}. To draw one step at a time, use {@see Wizard\Form}.
 */
class FormRenderer
{
	public function __construct(
		private readonly FieldDrawer $fields = new FieldDrawer(),
		private readonly GroupFrame $frame = new GroupFrame(),
	) {
	}

	/**
	 * @param SchemaValidationResult|array<string, mixed>|View\Form $resolution a result from
	 *        `resolve()` or `validate()`, its decoded document, or a form already read
	 * @throws View\UnreadableResolution if a document is not a v1 resolution
	 */
	public function render(SchemaValidationResult|array|View\Form $resolution, ?FormOptions $options = null): string
	{
		$form = View\Form::of($resolution);
		$options ??= new FormOptions();
		$drawing = new Control\Drawing($this->fields);

		$element = $this->startForm($form, $options);

		if ($options->groups !== []) {
			$this->drawGroupedInto($element, $form, $options, $drawing);
		} else {
			foreach ($form->fields as $field) {
				if (!$field->ignored) {
					$element->append($this->fields->draw($field, $options->fields[$field->name] ?? [], $drawing));
				}
			}
		}

		$element->append((new Element('button', ['type' => 'submit']))->setText('Submit'));

		return $this->withDefaultStyles((string) $element, $form, $options, $drawing);
	}

	/**
	 * Opens the `<form>` element (id, method, action, multipart encoding when a file is asked
	 * for, the hidden `_method` for methods HTML cannot send, and the CSRF token) without any
	 * fields.
	 */
	public function startForm(View\Form $form, FormOptions $options): Element
	{
		$element = new Element('form', [
			'id' => $form->name,
			// The round trip is the validation: the server's messages are the ones shown, so the
			// browser's own bubbles would only ever contradict them.
			'novalidate' => true,
			'action' => $options->action,
			// HTML forms only send GET and POST; anything else tunnels through POST with `_method`.
			'method' => $options->method !== 'get' ? 'post' : 'get',
		]);

		if ($form->hasFileField()) {
			$element->setAttribute('enctype', 'multipart/form-data');
		}

		if ($options->method !== 'post' && $options->method !== 'get') {
			$element->append(new Element('input', ['type' => 'hidden', 'name' => '_method', 'value' => $options->method]));
		}

		// GET forms are excluded: the token would land in the query string, leaking through
		// Referer headers, logs and history, and a GET should not be changing state anyway.
		if ($options->csrf !== null && $options->method !== 'get') {
			$element->append($options->csrf->hiddenInput());
		}

		return $element;
	}

	/**
	 * Prepends the scoped default stylesheet when a dialog, disclosure or customisable select
	 * was drawn and the default styles are enabled.
	 */
	public function withDefaultStyles(string $html, View\Form $form, FormOptions $options, Control\Drawing $drawing): string
	{
		return $options->defaultStyles && $drawing->usedStyles() ? DialogStyles::for($form->name) . $html : $html;
	}

	/** The label a field is drawn with: its name, or the one configured. */
	public function labelFor(View\Field $field, FormOptions $options): string
	{
		return $this->fields->labelFor($field, $options->fields[$field->name] ?? []);
	}

	/**
	 * Every group in order, each in its frame, then any field no group names — left out, it
	 * would never be submitted. A confirmation group belongs to a wizard and has nothing to
	 * show on one page, and a group whose every field the rules ignored has nothing to ask.
	 */
	private function drawGroupedInto(Element $element, View\Form $form, FormOptions $options, Control\Drawing $drawing): void
	{
		$grouped = [];

		foreach ($options->groups as $index => $group) {
			$named = array_filter(array_map($form->field(...), $group->fieldNames));

			foreach ($named as $field) {
				$grouped[$field->name] = true;
			}

			if ($group->confirmation || $form->ignoredEvery($group->fieldNames)) {
				continue;
			}

			$elements = [];

			foreach ($named as $field) {
				if (!$field->ignored) {
					$elements[] = $this->fields->draw($field, $options->fields[$field->name] ?? [], $drawing);
				}
			}

			$element->append($this->frame->around($group, $index, $group->containerOr($options->defaultContainer), $elements, $drawing));
		}

		foreach ($form->fields as $field) {
			if (!isset($grouped[$field->name]) && !$field->ignored) {
				$element->append($this->fields->draw($field, $options->fields[$field->name] ?? [], $drawing));
			}
		}
	}
}
