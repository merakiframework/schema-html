<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use DateInterval;
use DateTimeImmutable;
use Meraki\Schema\Field\Password\Strength;
use Meraki\Schema\SchemaValidationResult;
use RuntimeException;

/**
 * Draws a resolution as an HTML `<form>`.
 *
 * Everything about the form at this moment comes from the resolution: which fields are
 * required once the rules have run, what was given, the limits each constraint applied, and
 * the messages to show — already in the user's language. The renderer decides only how that
 * looks. It holds no rule logic, so a field a rule changes is redrawn on the next round trip.
 *
 * Option resolution and defaults live in {@see FormOptionResolver}, address terms in
 * {@see AddressVocabulary}; elements are built with {@see Element}, so attribute types
 * (booleans, null) are handled natively and every value is escaped.
 */
class FormRenderer
{
	/** @var array<string, callable(View\Field, object): Element> */
	private array $fieldRenderers = [];

	/** Whether a dialog, disclosure or customisable select was emitted this render. */
	private bool $emittedStyledWidget = false;

	public function __construct(
		private readonly FormOptionResolver $optionResolver = new FormOptionResolver(),
		private readonly AddressVocabulary $addressVocabulary = new AddressVocabulary(),
	) {
		$this->registerDefaultFieldRenderers();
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
		$this->emittedStyledWidget = false;

		$element = $this->startForm($form, $options);

		if ($options->groups !== []) {
			$this->renderGroupedInto($element, $form, $options);
		} else {
			foreach ($form->fields as $field) {
				$element->append($this->renderField($field, $options->fields[$field->name] ?? []));
			}
		}

		$element->append((new Element('button', ['type' => 'submit']))->setText('Submit'));

		return $this->withDialogStyles((string) $element, $form, $options);
	}

	/**
	 * Draws fields of a type this library does not know, or draws a known type another way.
	 * The callable is given the field and its resolved options (`id`, `label`, `input_name`
	 * and the rest) and returns the element to put in the form.
	 *
	 * @param callable(View\Field, object): Element $renderer
	 */
	public function registerFieldRenderer(string $type, callable $renderer): void
	{
		$this->fieldRenderers[$type] = $renderer;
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
	 * was emitted and the default styles are enabled.
	 */
	public function withDialogStyles(string $html, View\Form $form, FormOptions $options): string
	{
		return $options->defaultStyles && $this->emittedStyledWidget ? DialogStyles::for($form->name) . $html : $html;
	}

	/** The label a field is drawn with: its type's default, or the one configured. */
	public function labelFor(View\Field $field, FormOptions $options): string
	{
		return $this->optionResolver->resolve($field, $options->fields[$field->name] ?? [])->label;
	}

	private function registerDefaultFieldRenderers(): void
	{
		$this->registerFieldRenderer('address', $this->renderAddressField(...));
		$this->registerFieldRenderer('boolean', $this->renderBooleanField(...));
		$this->registerFieldRenderer('collection', $this->renderCollectionField(...));
		$this->registerFieldRenderer('credit-card', $this->renderCreditCardField(...));
		$this->registerFieldRenderer('date', $this->renderTemporalField(...));
		$this->registerFieldRenderer('date-time', $this->renderTemporalField(...));
		$this->registerFieldRenderer('duration', $this->renderInputField(...));
		$this->registerFieldRenderer('email-address', $this->renderInputField(...));
		$this->registerFieldRenderer('enum', $this->renderEnumField(...));
		$this->registerFieldRenderer('file', $this->renderFileField(...));
		$this->registerFieldRenderer('money', $this->renderMoneyField(...));
		$this->registerFieldRenderer('name', $this->renderInputField(...));
		$this->registerFieldRenderer('number', $this->renderNumberField(...));
		$this->registerFieldRenderer('password', $this->renderInputField(...));
		$this->registerFieldRenderer('phone-number', $this->renderPhoneNumberField(...));
		$this->registerFieldRenderer('slot', $this->renderTemporalField(...));
		$this->registerFieldRenderer('text', $this->renderTextField(...));
		$this->registerFieldRenderer('time', $this->renderTemporalField(...));
		$this->registerFieldRenderer('uri', $this->renderInputField(...));
		$this->registerFieldRenderer('uuid', $this->renderInputField(...));
	}

	/**
	 * Every group in order, each wrapped per its {@see Wizard\Container}, then any field no
	 * group names — left out, it would never be submitted.
	 */
	private function renderGroupedInto(Element $element, View\Form $form, FormOptions $options): void
	{
		$grouped = [];

		foreach ($options->groups as $index => $group) {
			$elements = [];

			foreach ($group->fieldNames as $name) {
				$field = $form->field($name);

				if ($field !== null) {
					$elements[] = $this->renderField($field, $options->fields[$name] ?? []);
					$grouped[$name] = true;
				}
			}

			$element->append($this->wrapGroup($group, $index, $options, $elements));
		}

		foreach ($form->fields as $field) {
			if (!isset($grouped[$field->name])) {
				$element->append($this->renderField($field, $options->fields[$field->name] ?? []));
			}
		}
	}

	/**
	 * @param list<Element> $elements
	 */
	private function wrapGroup(Wizard\Group $group, int $index, FormOptions $options, array $elements): Element
	{
		$container = $group->containerOr($options->defaultContainer);

		if ($container === Wizard\Container::Dialog) {
			$this->emittedStyledWidget = true;
			$dialog = new Dialog(
				id: 'mf-group-' . $index,
				open: $group->open,
				trigger: $group->trigger !== 'Open' ? $group->trigger : $group->title,
				confirm: $group->confirm,
				close: $group->close,
			);

			return (new DialogView())->render($dialog, $elements);
		}

		if ($container === Wizard\Container::Details) {
			$this->emittedStyledWidget = true;
			$details = new Element('details', ['class' => 'mf-group', 'open' => $group->open]);
			$details->append((new Element('summary'))->setText($group->title));

			foreach ($elements as $element) {
				$details->append($element);
			}

			return $details;
		}

		$fieldset = (new Element('fieldset', ['class' => 'mf-group']))->append((new Element('legend'))->setText($group->title));

		foreach ($elements as $element) {
			$fieldset->append($element);
		}

		return $fieldset;
	}

	/**
	 * @param array<string, mixed> $options the caller's options for this field
	 */
	private function renderField(View\Field $field, array $options, ?string $inputName = null, ?string $path = null): Element
	{
		$renderer = $this->fieldRenderers[$field->type]
			?? throw new RuntimeException("No renderer registered for field type: {$field->type}");

		if ($inputName !== null) {
			$options['input_name'] = $inputName;
			$options['path'] = $path ?? $inputName;
		}

		$o = $this->optionResolver->resolve($field, $options);
		$this->assertRendererFits($o, $field);

		// A "pick or add" combobox overrides the type's normal control (FieldOptions::allowAddingOptions).
		$element = ($o->addOptions ?? false) ? $this->renderCombobox($field, $o) : $renderer($field, $o);

		if (is_array($o->dialog ?? null)) {
			return $this->wrapFieldInDialog($o, $element);
		}

		if (is_array($o->reveal ?? null)) {
			return $this->wrapFieldRevealable($o, $element);
		}

		return $element;
	}

	private function assertRendererFits(object $o, View\Field $field): void
	{
		$fits = Renderer::validFor($field);

		// A type this library does not know is the port's to draw however it likes.
		if ($fits === []) {
			return;
		}

		$renderer = is_string($o->renderer ?? null) ? Renderer::tryFrom($o->renderer) : null;

		if ($renderer === null || !in_array($renderer, $fits, true)) {
			throw new RuntimeException(sprintf(
				'Renderer "%s" is not compatible with field type: %s',
				is_string($o->renderer ?? null) ? $o->renderer : '',
				$field->type,
			));
		}
	}

	/**
	 * Wraps a drawn field in a no-JS dialog (a `show-modal` invoker and a `<dialog>`) when its
	 * options carry a dialog spec (see FieldOptions::revealWithDialog()).
	 */
	private function wrapFieldInDialog(object $o, Element $field): Element
	{
		$this->emittedStyledWidget = true;
		$spec = $o->dialog;

		$dialog = new Dialog(
			id: $o->id . '-dialog',
			open: (bool) ($spec['open'] ?? false),
			trigger: $spec['trigger'] ?? 'Open',
			confirm: $spec['confirm'] ?? 'Save',
			close: $spec['close'] ?? 'Cancel',
		);

		return (new DialogView())->render($dialog, [$field]);
	}

	/**
	 * Reveals an (optional) field with a native no-JS toggle: `<details>`/`<summary>` (mode
	 * "inline") or a command-invoker popover (mode "popup"). See FieldOptions::revealInline()
	 * and FieldOptions::revealWithPopup().
	 */
	private function wrapFieldRevealable(object $o, Element $field): Element
	{
		$this->emittedStyledWidget = true;
		$spec = $o->reveal;
		$trigger = $spec['trigger'] ?? 'Show';

		if (($spec['mode'] ?? 'inline') === 'popup') {
			$id = $o->id . '-reveal';

			return (new Element('div', ['class' => 'mf-reveal']))
				->append((new Element('button', [
					'type'       => 'button',
					'command'    => 'toggle-popover',
					'commandfor' => $id,
					'class'      => 'mf-reveal-trigger',
				]))->setText($trigger))
				->append((new Element('div', ['id' => $id, 'popover' => 'auto', 'class' => 'mf-popup']))->append($field));
		}

		return (new Element('details', ['class' => 'mf-reveal', 'open' => (bool) ($spec['open'] ?? false)]))
			->append((new Element('summary'))->setText($trigger))
			->append($field);
	}

	// Atomic fields.

	private function renderTextField(View\Field $field, object $o): Element
	{
		$value = self::scalar($field->value());

		if (($o->multiline ?? false) || $o->renderer === Renderer::Textarea->value) {
			$control = new Element('textarea', ['id' => $o->id, 'name' => $o->input_name]);

			if ($value !== null) {
				$control->setText($value);
			}
		} else {
			$control = new Element('input', ['type' => 'text', 'id' => $o->id, 'name' => $o->input_name, 'value' => $value]);
		}

		$this->applyLengthLimits($control, $field);
		$control->setAttribute('pattern', self::htmlPattern($field->bound('pattern')));
		$this->applyHint($control, $o);
		$this->applyFieldAttributes($control, $field, $o);

		return $this->wrap($field, $o, $this->label($o), $control);
	}

	/** Name, email address, password, URI, UUID and duration: one input of the resolved type. */
	private function renderInputField(View\Field $field, object $o): Element
	{
		$secret = $field->type === 'password';

		$input = new Element('input', [
			'type' => $o->renderer,
			'id' => $o->id,
			'name' => $o->input_name,
			// The core redacts a secret anyway; this keeps it out even of a document that did not.
			'value' => $secret ? null : self::scalar($field->value()),
		]);

		$this->applyLengthLimits($input, $field);
		$this->applyHint($input, $o);
		$this->applyFieldAttributes($input, $field, $o);

		$meter = $secret ? $this->strengthMeter($field) : null;

		return $meter === null
			? $this->wrap($field, $o, $this->label($o), $input)
			: $this->wrap($field, $o, $this->label($o), $input, $meter);
	}

	private function renderNumberField(View\Field $field, object $o): Element
	{
		$input = new Element('input', [
			'type' => $o->renderer,
			'id' => $o->id,
			'name' => $o->input_name,
			'value' => self::scalar($field->value()),
			'min' => self::scalar($field->bound('minValue')),
			'max' => self::scalar($field->bound('maxValue')),
			'step' => self::scalar($field->bound('step')) ?? self::stepForScale($field->bound('scale')),
		]);

		$this->applyHint($input, $o);
		$this->applyFieldAttributes($input, $field, $o);

		return $this->wrap($field, $o, $this->label($o), $input);
	}

	/** Dates, date-times, times and slots, with the range and interval their constraints applied. */
	private function renderTemporalField(View\Field $field, object $o): Element
	{
		[$min, $max] = $this->rangeOf($field);

		$input = new Element('input', [
			'type' => $o->renderer,
			'id' => $o->id,
			'name' => $o->input_name,
			'value' => self::scalar($field->value()),
			'min' => $min,
			'max' => $max,
			'step' => $this->stepOf($field),
			'data-slot-source' => $field->type === 'slot' ? self::scalar($field->setting('source')) : null,
		]);

		$this->applyHint($input, $o);
		$this->applyFieldAttributes($input, $field, $o);

		return $this->wrap($field, $o, $this->label($o), $input);
	}

	private function renderBooleanField(View\Field $field, object $o): Element
	{
		$input = new Element('input', [
			'type' => 'checkbox',
			'id' => $o->id,
			'name' => $o->input_name,
			'checked' => $field->value() === true,
		]);

		// `required` on a checkbox means "must be ticked", which only acceptance asks for. A
		// required yes/no question takes no for an answer.
		$this->applyGlobalAttributes($input, $o, $field->bound('accepted') === true, $field->failed(), $this->describedBy($o->id, $field->messages->whole));

		return $this->wrap($field, $o, $this->label($o), $input);
	}

	private function renderFileField(View\Field $field, object $o): Element
	{
		$types = $field->bound('allowedTypes');

		$input = new Element('input', [
			'type' => 'file',
			'id' => $o->id,
			'name' => $o->input_name,
			'accept' => is_array($types) && $types !== [] ? implode(',', array_map(strval(...), $types)) : null,
		]);

		$this->applyFieldAttributes($input, $field, $o);

		return $this->wrap($field, $o, $this->label($o), $input);
	}

	private function renderEnumField(View\Field $field, object $o): Element
	{
		$cases = array_values(array_map(strval(...), array_filter((array) $field->setting('cases', []), is_scalar(...))));
		$selected = self::scalar($field->value());
		$labels = $o->options ?? [];

		if ($o->renderer === Renderer::Dropdown->value) {
			$customizable = (bool) ($o->customizable ?? false);
			$select = new Element('select', ['id' => $o->id, 'name' => $o->input_name, 'class' => $customizable ? 'mf-select' : null]);
			$this->applyFieldAttributes($select, $field, $o);
			$this->appendOptions($select, array_combine($cases, $cases), $labels, $selected, $o->hint ?? 'Please select an option');

			// Customizable <select> (appearance: base-select): a button trigger whose
			// <selectedcontent> mirrors the chosen option. Must be the select's first child.
			if ($customizable) {
				$this->emittedStyledWidget = true;
				$select->prepend((new Element('button', ['type' => 'button']))->append(new Element('selectedcontent')));
			}

			return $this->wrap($field, $o, $this->label($o), $select);
		}

		// A radio group (the default) or a button group: both are radios, so no JS. A button
		// group adds a class so the host can style the labels as a segmented control.
		$buttons = $o->renderer === Renderer::ButtonGroup->value;
		$fieldset = (new Element('fieldset', ['id' => $o->id, 'class' => $buttons ? 'mf-buttongroup' : 'mf-radiogroup']))
			->append((new Element('legend'))->setText($o->label));

		foreach ($cases as $case) {
			$radio = new Element('input', [
				'type' => 'radio',
				'name' => $o->input_name,
				'value' => $case,
				'checked' => $selected === $case,
			]);
			$this->applyFieldAttributes($radio, $field, $o);
			$radio->removeAttribute('autocomplete');

			$fieldset->append((new Element('label', ['class' => $buttons ? 'mf-button' : 'mf-radio']))
				->append($radio, htmlspecialchars($labels[$case]['label'] ?? $case, ENT_QUOTES)));
		}

		return $this->wrap($field, $o, $fieldset);
	}

	/**
	 * A no-JS combobox: a text input bound to a native `<datalist>` of suggestions, so the
	 * user can pick an option or type a new one. Whatever is in the input is submitted. See
	 * FieldOptions::allowAddingOptions().
	 */
	private function renderCombobox(View\Field $field, object $o): Element
	{
		$listId = $o->id . '-options';

		$input = new Element('input', [
			'type' => 'text',
			'id' => $o->id,
			'name' => $o->input_name,
			'list' => $listId,
			'class' => 'mf-combobox',
			'value' => self::scalar($field->value()),
		]);

		$this->applyFieldAttributes($input, $field, $o);
		$input->setAttribute('autocomplete', 'off');
		$this->applyHint($input, $o);

		$datalist = new Element('datalist', ['id' => $listId]);
		$configs = $o->options ?? [];
		$choices = $field->type === 'enum' ? array_map(strval(...), (array) $field->setting('cases', [])) : array_map(strval(...), array_keys($configs));

		foreach ($choices as $value) {
			$config = $configs[$value] ?? null;
			$label = is_array($config) ? ($config['label'] ?? $value) : ($config ?? $value);
			$datalist->append((new Element('option', ['value' => $value]))->setText((string) $label));
		}

		return $this->wrap($field, $o, $this->label($o), $input, $datalist);
	}

	// Records.

	/**
	 * A phone number from one country asks only for the number, labelled as the field; the
	 * country is submitted with it. From several, it asks which country too.
	 */
	private function renderPhoneNumberField(View\Field $field, object $o): Element
	{
		$settled = $field->settled('country');
		$numberRequired = $field->bound('numberRequired', 'number') === true;

		if ($settled !== null) {
			$number = $this->optionResolver->resolvePart($o, $field, 'number', ['label' => $o->label]);

			return $this->wrapAsOne($field, $o, $number, [
				$this->label($number),
				$this->partInput($field, $number, 'number', 'tel', self::scalar($field->part('number')), $numberRequired),
				$this->hiddenPart($this->optionResolver->resolvePart($o, $field, 'country'), $settled),
			]);
		}

		$country = $this->optionResolver->resolvePart($o, $field, 'country');
		$number = $this->optionResolver->resolvePart($o, $field, 'number');

		return $this->wrapAsRecord($field, $o, [
			$this->wrapPart($field, $country, 'country', $this->label($country), $this->partChoice(
				$field,
				$country,
				'country',
				$this->addressVocabulary->countryNames($field->choicesFor('country')),
				$field->bound('countryRequired', 'country') === true,
			)),
			$this->wrapPart($field, $number, 'number', $this->label($number), $this->partInput($field, $number, 'number', 'tel', self::scalar($field->part('number')), $numberRequired)),
		]);
	}

	/**
	 * Money in one currency asks only for the amount, showing the currency beside it; the
	 * currency is submitted with it. In several, it asks which currency too.
	 */
	private function renderMoneyField(View\Field $field, object $o): Element
	{
		$settled = $field->settled('currency');
		$amountRequired = $field->bound('amountRequired', 'amount') === true;
		$amountValue = self::scalar($field->part('amount'));

		if ($settled !== null) {
			$amount = $this->optionResolver->resolvePart($o, $field, 'amount', ['label' => $o->label]);

			return $this->wrapAsOne($field, $o, $amount, [
				$this->label($amount),
				(new Element('span', ['class' => 'mf-affix']))->setText($settled),
				$this->partInput($field, $amount, 'amount', 'text', $amountValue, $amountRequired, ['inputmode' => 'decimal']),
				$this->hiddenPart($this->optionResolver->resolvePart($o, $field, 'currency'), $settled),
			]);
		}

		$currency = $this->optionResolver->resolvePart($o, $field, 'currency');
		$amount = $this->optionResolver->resolvePart($o, $field, 'amount');
		$currencies = $field->choicesFor('currency');

		return $this->wrapAsRecord($field, $o, [
			$this->wrapPart($field, $currency, 'currency', $this->label($currency), $this->partChoice(
				$field,
				$currency,
				'currency',
				array_combine($currencies, $currencies),
				$field->bound('currencyRequired', 'currency') === true,
			)),
			$this->wrapPart($field, $amount, 'amount', $this->label($amount), $this->partInput($field, $amount, 'amount', 'text', $amountValue, $amountRequired, ['inputmode' => 'decimal'])),
		]);
	}

	/**
	 * The number and security code are never drawn back: the core redacts them, and they are
	 * typed again, as on every payment form.
	 */
	private function renderCreditCardField(View\Field $field, object $o): Element
	{
		$parts = [
			'number' => ['text', null, ['inputmode' => 'numeric']],
			'expiry' => ['month', self::scalar($field->part('expiry')), []],
			'name' => ['text', self::scalar($field->part('name')), []],
			'security_code' => ['text', null, ['inputmode' => 'numeric']],
		];

		$children = [];

		foreach ($parts as $part => [$type, $value, $attributes]) {
			$po = $this->optionResolver->resolvePart($o, $field, $part);
			$required = $field->bound(self::camel($part) . 'Required', $part) === true;

			$children[] = $this->wrapPart($field, $po, $part, $this->label($po), $this->partInput($field, $po, $part, $type, $value, $required, $attributes));
		}

		return $this->wrapAsRecord($field, $o, $children);
	}

	/**
	 * Each part in the allowed countries' own terms, leaving out any part none of them uses.
	 * Once a country has been submitted the resolution's bounds are that country's, so the next
	 * round trip draws exactly what it asks for.
	 */
	private function renderAddressField(View\Field $field, object $o): Element
	{
		$countries = $field->choicesFor('country');
		$settled = $field->settled('country');

		$children = [$this->renderStreet($field, $o)];

		foreach (['dependent_locality', 'locality', 'subdivision', 'postal_code'] as $part) {
			$used = $field->bound(self::camel($part) . 'Used', $part);

			if (is_bool($used) ? !$used : !$this->addressVocabulary->isUsedByAny($part, $countries)) {
				continue;
			}

			$children[] = $this->renderAddressPart($field, $o, $part, $countries, $settled);
		}

		$country = $this->optionResolver->resolvePart($o, $field, 'country');

		$children[] = $settled !== null
			? $this->hiddenPart($country, $settled)
			: $this->wrapPart($field, $country, 'country', $this->label($country), $this->partChoice(
				$field,
				$country,
				'country',
				$this->addressVocabulary->countryNames($countries),
				$field->bound('countryRequired', 'country') === true,
			));

		return $this->wrapAsRecord($field, $o, $children);
	}

	/** As many lines as the country allows, each its own input, submitted as a list. */
	private function renderStreet(View\Field $field, object $o): Element
	{
		$street = $this->optionResolver->resolvePart($o, $field, 'street');
		$limit = $field->bound('streetLineLimit', 'street');
		$lines = $field->part('street');
		$lines = is_array($lines) ? array_values($lines) : [];
		$tokenOverridden = array_key_exists('autocomplete', (array) ($o->street ?? []));
		$children = [];

		for ($line = 0; $line < (is_int($limit) && $limit > 0 ? $limit : 3); $line++) {
			$lo = clone $street;
			$lo->input_name = "{$street->input_name}[{$line}]";
			$lo->id = $street->id . '-' . $line;
			$lo->label = match ($line) {
				0 => $street->label,
				1 => 'Apartment, unit, etc.',
				default => 'Address line ' . ($line + 1),
			};
			$lo->autocomplete = $tokenOverridden ? $street->autocomplete : ($line < 3 ? 'address-line' . ($line + 1) : null);
			$lo->hint = $line === 0 ? ($street->hint ?? null) : null;

			$children[] = $this->label($lo);
			$children[] = $this->partInput(
				$field,
				$lo,
				'street',
				'text',
				self::scalar($lines[$line] ?? null),
				$line === 0 && $field->bound('streetRequired', 'street') === true,
				errorsOf: $street->id,
			);
		}

		return $this->wrapPart($field, $street, 'street', ...$children);
	}

	/**
	 * @param list<string> $countries
	 */
	private function renderAddressPart(View\Field $field, object $o, string $part, array $countries, ?string $settled): Element
	{
		$po = $this->optionResolver->resolvePart($o, $field, $part, array_filter([
			'label' => $this->addressVocabulary->labelFor($part, $countries),
			'hint' => $this->addressVocabulary->hintFor($part, $countries),
		]));

		$required = $field->bound(self::camel($part) . 'Required', $part) === true;
		$value = self::scalar($field->part($part));

		// A closed list only once the country is settled: with several allowed, which list
		// applies is not known until one is chosen, and a stale list could not hold the answer.
		$subdivisions = $part === 'subdivision' && $settled !== null ? $this->addressVocabulary->subdivisionNames($settled) : [];

		if ($subdivisions !== []) {
			$control = $this->partChoice($field, $po, $part, $subdivisions, $required);
		} else {
			$attributes = [];
			$pattern = $part === 'postal_code' ? $field->bound('postalCodeFormat', 'postal_code') : null;

			if (is_string($pattern)) {
				$attributes['pattern'] = $pattern;
				$attributes['inputmode'] = $this->addressVocabulary->postalCodeIsNumeric($pattern) ? 'numeric' : null;
			}

			$control = $this->partInput($field, $po, $part, 'text', $value, $required, $attributes);
		}

		return $this->wrapPart($field, $po, $part, $this->label($po), $control);
	}

	// Collections.

	/**
	 * Each row under its key, then a blank row under a new key. Adding and removing are
	 * submit buttons carrying an action, so both work with no JS; {@see Submission} applies
	 * them.
	 */
	private function renderCollectionField(View\Field $field, object $o): Element
	{
		$children = [];

		foreach ($field->rows as $row) {
			$children[] = $this->renderRow($o, $row->key, $row->fields, removable: true);
		}

		$blank = $field->template();
		$first = $field->rows[0] ?? null;
		$inherited = is_array($o->inheritInNewItems ?? null) ? $o->inheritInNewItems : [];

		foreach ($blank as $index => $templateField) {
			if ($first !== null && in_array($templateField->name, $inherited, true)) {
				$blank[$index] = $templateField->prefilledWith($first->field($templateField->name)?->value());
			}
		}

		$children[] = (new Element('div', ['class' => 'collection-add']))
			->append($this->renderRow($o, self::freeKey($field->rows), $blank, removable: false))
			->append((new Element('button', [
				'type' => 'submit',
				'name' => '__wizard[action]',
				'value' => 'add:' . $o->path,
			]))->setText('Add'));

		return $this->wrapIn(
			new Element('fieldset', ['class' => 'field collection', 'id' => $o->id]),
			$field,
			$o,
			$o->id,
			$field->messages->whole,
			(new Element('legend'))->setText($o->label),
			...$children,
		);
	}

	/**
	 * @param list<View\Field> $fields
	 */
	private function renderRow(object $o, string $key, array $fields, bool $removable): Element
	{
		$row = new Element('div', ['class' => 'collection-item', 'data-key' => $key]);

		foreach ($fields as $field) {
			$row->append($this->renderField(
				$field,
				array_merge(['label' => ucfirst(str_replace('_', ' ', $field->name))], (array) ($o->{$field->name} ?? [])),
				"{$o->input_name}[{$key}][{$field->name}]",
				"{$o->path}.{$key}.{$field->name}",
			));
		}

		if ($removable) {
			$row->append((new Element('button', [
				'type' => 'submit',
				'name' => '__wizard[action]',
				'value' => "remove:{$o->path}:{$key}",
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

	// Building blocks.

	/**
	 * @param list<Element|string> $children
	 */
	private function wrapAsRecord(View\Field $field, object $o, array $children): Element
	{
		return $this->wrapIn(
			new Element('fieldset', ['class' => 'field composite-field', 'id' => $o->id]),
			$field,
			$o,
			$o->id,
			$field->messages->whole,
			(new Element('legend'))->setText($o->label),
			...$children,
		);
	}

	/**
	 * A record with only one part to ask for is drawn as that one control, so everything said
	 * about the record — and about the part submitted for it — is said beside it.
	 *
	 * @param list<Element> $children the label, the control and any hidden parts
	 */
	private function wrapAsOne(View\Field $field, object $o, object $control, array $children): Element
	{
		$messages = $field->messages->whole;

		foreach ($field->messages->parts as $said) {
			$messages = [...$messages, ...$said];
		}

		foreach ($children as $child) {
			if ($child->getAttribute('id') === $control->id) {
				$child->setAttributes([
					'aria-invalid' => $field->failed() ? 'true' : null,
					'aria-describedby' => $this->describedBy($control->id, $messages),
				]);
			}
		}

		return $this->wrapIn(new Element('div', ['class' => 'field']), $field, $o, $control->id, $messages, ...$children);
	}

	private function wrap(View\Field $field, object $o, Element|string ...$children): Element
	{
		return $this->wrapIn(new Element('div', ['class' => 'field']), $field, $o, $o->id, $field->messages->whole, ...$children);
	}

	/**
	 * @param list<string> $messages
	 */
	private function wrapIn(Element $wrapper, View\Field $field, object $o, string $id, array $messages, Element|string ...$children): Element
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
			$wrapper->append($child);
		}

		return $wrapper->append($this->errors($id, $messages));
	}

	private function wrapPart(View\Field $field, object $po, string $part, Element|string ...$children): Element
	{
		$wrapper = new Element('div', ['class' => 'field', 'data-part' => $part, 'data-name' => $po->path, 'hidden' => (bool) $po->hidden]);

		foreach ($children as $child) {
			$wrapper->append($child);
		}

		return $wrapper->append($this->errors($po->id, $field->messages->forPart($part)));
	}

	/**
	 * @param list<string> $messages
	 */
	private function errors(string $id, array $messages): Element
	{
		$errors = new Element('div', ['class' => 'errors', 'id' => $id . '-errors']);

		foreach ($messages as $message) {
			$errors->append((new Element('p'))->setText($message));
		}

		return $errors;
	}

	/**
	 * @param array<string, mixed> $attributes
	 */
	private function partInput(View\Field $field, object $po, string $part, string $type, ?string $value, bool $required, array $attributes = [], ?string $errorsOf = null): Element
	{
		$input = new Element('input', ['type' => $type, 'id' => $po->id, 'name' => $po->input_name, 'value' => $value]);
		$input->setAttributes($attributes);
		$this->applyHint($input, $po);
		$this->applyPartAttributes($input, $field, $po, $part, $required, $errorsOf);

		return $input;
	}

	/**
	 * A dropdown of a part's choices, or a text input where the field leaves them open.
	 *
	 * @param array<string, string> $choices value => label
	 */
	private function partChoice(View\Field $field, object $po, string $part, array $choices, bool $required): Element
	{
		$selected = self::scalar($field->part($part));

		if ($choices === []) {
			return $this->partInput($field, $po, $part, 'text', $selected, $required);
		}

		$select = new Element('select', ['id' => $po->id, 'name' => $po->input_name]);
		$this->applyPartAttributes($select, $field, $po, $part, $required);
		$this->appendOptions($select, $choices, $po->options ?? [], $selected, $po->hint ?? 'Please select an option');

		return $select;
	}

	/** A part the field has settled: submitted, so the value is whole, but not asked. */
	private function hiddenPart(object $po, string $value): Element
	{
		return new Element('input', ['type' => 'hidden', 'name' => $po->input_name, 'value' => $value]);
	}

	/**
	 * @param array<string, string> $choices value => label
	 * @param array<string, mixed> $labels the caller's option labels (FieldOptions::labelOption())
	 */
	private function appendOptions(Element $select, array $choices, array $labels, ?string $selected, string $placeholder): void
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

	private function label(object $o): Element
	{
		return (new Element('label', ['for' => $o->id]))->setText($o->label);
	}

	/**
	 * Sets the `placeholder` from the field's hint (see FieldOptions::hint()). Dropdowns use
	 * the hint as their placeholder option instead.
	 */
	private function applyHint(Element $element, object $o): void
	{
		if (is_string($o->hint ?? null) && $o->hint !== '') {
			$element->setAttribute('placeholder', $o->hint);
		}
	}

	private function applyLengthLimits(Element $element, View\Field $field): void
	{
		$min = $field->bound('minLength');
		$max = $field->bound('maxLength');

		$element->setAttributes([
			'minlength' => is_int($min) && $min > 0 ? (string) $min : null,
			'maxlength' => is_int($max) ? (string) $max : null,
		]);
	}

	private function applyFieldAttributes(Element $element, View\Field $field, object $o): void
	{
		$this->applyGlobalAttributes($element, $o, $field->isRequired(), $field->failed(), $this->describedBy($o->id, $field->messages->whole));
	}

	/**
	 * A part is required to fill in only where the record itself is: an optional address may
	 * be left out whole, so none of its parts is required.
	 */
	private function applyPartAttributes(Element $element, View\Field $field, object $po, string $part, bool $required, ?string $errorsOf = null): void
	{
		$this->applyGlobalAttributes(
			$element,
			$po,
			$required && $field->isRequired(),
			$field->failedOn($part),
			$this->describedBy($errorsOf ?? $po->id, $field->messages->forPart($part)),
		);
	}

	private function applyGlobalAttributes(Element $element, object $o, bool $required, bool $invalid, ?string $describedBy): void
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
	 * @param list<string> $messages
	 */
	private function describedBy(string $id, array $messages): ?string
	{
		return $messages === [] ? null : $id . '-errors';
	}

	private function strengthMeter(View\Field $field): ?Element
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

	/**
	 * The inclusive range a temporal field allows. A day is the smallest step a date takes, so
	 * a date's exclusive bounds become the days just inside them; a time's cannot be written
	 * exactly, and are left to the server.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private function rangeOf(View\Field $field): array
	{
		$min = self::scalar($field->bound('from'));
		$max = self::scalar($field->bound('through'));

		if ($field->type === 'date') {
			$min ??= self::shiftDate($field->bound('after'), '+1 day');
			$max ??= self::shiftDate($field->bound('until'), '-1 day');
		}

		return [$min, $max];
	}

	/**
	 * The `step` for a temporal field's interval: days for a date, seconds otherwise. Nothing
	 * where the browser's own step already matches (a day, a minute) or where the interval
	 * cannot be written as one (a month).
	 */
	private function stepOf(View\Field $field): ?string
	{
		$interval = $field->bound('interval');

		if (!is_string($interval)) {
			return null;
		}

		try {
			$interval = new DateInterval($interval);
		} catch (\Exception) {
			return null;
		}

		if ($interval->y !== 0 || $interval->m !== 0) {
			return null;
		}

		if ($field->type === 'date') {
			return $interval->h === 0 && $interval->i === 0 && $interval->s === 0 && $interval->d > 1 ? (string) $interval->d : null;
		}

		$seconds = $interval->d * 86400 + $interval->h * 3600 + $interval->i * 60 + $interval->s;

		return $seconds > 0 && $seconds !== 60 ? (string) $seconds : null;
	}

	private static function shiftDate(mixed $date, string $by): ?string
	{
		if (!is_string($date)) {
			return null;
		}

		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

		return $parsed === false ? null : $parsed->modify($by)->format('Y-m-d');
	}

	private static function stepForScale(mixed $scale): string
	{
		if (!is_int($scale) || $scale < 0) {
			return 'any';
		}

		return $scale === 0 ? '1' : '0.' . str_repeat('0', $scale - 1) . '1';
	}

	/**
	 * HTML's `pattern` is a JavaScript expression anchored at both ends. A PCRE written
	 * between slashes with no flags, or only `u`, reads the same there; anything else would
	 * mean something different, so it is left to the server.
	 */
	private static function htmlPattern(mixed $pcre): ?string
	{
		return is_string($pcre) && preg_match('~^/(.*)/u?$~s', $pcre, $match) === 1 ? $match[1] : null;
	}

	private static function scalar(mixed $value): ?string
	{
		return is_scalar($value) && !is_bool($value) && $value !== '' ? (string) $value : null;
	}

	private static function camel(string $part): string
	{
		return lcfirst(str_replace('_', '', ucwords($part, '_')));
	}
}
