<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use RuntimeException;

/**
 * Draws one field: resolves its options, hands it to the {@see Control} for its type, and puts
 * the result in a dialog or behind a reveal when its options ask for one.
 *
 * The controls are fixed when it is built. Pass your own, keyed by type, to draw a type this
 * library does not know or to draw a known one another way; they replace the built-in control
 * for that type and leave every other type alone:
 *
 *     new FormRenderer(new FieldDrawer(['signature' => new SignatureControl()]));
 */
final class FieldDrawer
{
	/** @var array<string, Control> */
	private readonly array $controls;

	private readonly Control $combobox;

	/**
	 * @param array<string, Control> $controls type => control, over the built-in ones
	 */
	public function __construct(
		array $controls = [],
		private readonly FormOptionResolver $options = new FormOptionResolver(),
		AddressVocabulary $vocabulary = new AddressVocabulary(),
		Control\Markup $markup = new Control\Markup(),
		private readonly DialogView $dialogs = new DialogView(),
	) {
		$this->controls = [...self::builtIn($markup, $this->options, $vocabulary), ...$controls];
		$this->combobox = new Control\ComboboxControl($markup);
	}

	/**
	 * @param array<string, mixed> $options the caller's options for this field
	 * @param string|null $inputName the name to submit it under, when it is inside another field
	 * @param string|null $path how options and actions address it, when it is inside another field
	 */
	public function draw(View\Field $field, array $options, Control\Drawing $drawing, ?string $inputName = null, ?string $path = null): Element
	{
		$control = $this->controls[$field->type]
			?? throw new RuntimeException("No control for field type: {$field->type}");

		if ($inputName !== null) {
			$options['input_name'] = $inputName;
			$options['path'] = $path ?? $inputName;
		}

		$o = $this->options->resolve($field, $options);
		$this->assertRendererFits($o, $field);

		// A "pick or add" combobox stands in for the type's own control (FieldOptions::allowAddingOptions()).
		$element = ($o->addOptions ?? false) ? $this->combobox->draw($field, $o, $drawing) : $control->draw($field, $o, $drawing);

		if (is_array($o->dialog ?? null)) {
			return $this->inDialog($o, $element, $drawing);
		}

		if (is_array($o->reveal ?? null)) {
			return $this->revealable($o, $element, $drawing);
		}

		return $element;
	}

	/**
	 * The label a field is drawn with: its name, or the one configured.
	 *
	 * @param array<string, mixed> $options the caller's options for this field
	 */
	public function labelFor(View\Field $field, array $options): string
	{
		return $this->options->resolve($field, $options)->label;
	}

	/** @return array<string, Control> */
	private static function builtIn(Control\Markup $markup, FormOptionResolver $options, AddressVocabulary $vocabulary): array
	{
		$input = new Control\InputControl($markup);
		$temporal = new Control\TemporalControl($markup);

		return [
			'address' => new Control\AddressControl($markup, $options, $vocabulary),
			'boolean' => new Control\CheckboxControl($markup),
			'collection' => new Control\CollectionControl($markup),
			'credit-card' => new Control\CreditCardControl($markup, $options),
			'date' => $temporal,
			'date-time' => $temporal,
			'duration' => $input,
			'email-address' => $input,
			'enum' => new Control\ChoiceControl($markup),
			'file' => new Control\FileControl($markup),
			'money' => new Control\MoneyControl($markup, $options),
			'name' => $input,
			'number' => new Control\NumberControl($markup),
			'password' => $input,
			'phone-number' => new Control\PhoneNumberControl($markup, $options, $vocabulary),
			'slot' => $temporal,
			'text' => new Control\TextControl($markup),
			'time' => $temporal,
			'uri' => $input,
			'uuid' => $input,
		];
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
	 * A drawn field in a no-JS dialog (a `show-modal` invoker and a `<dialog>`), for
	 * FieldOptions::revealWithDialog().
	 */
	private function inDialog(object $o, Element $field, Control\Drawing $drawing): Element
	{
		$drawing->needsStyles();
		$spec = $o->dialog;

		return $this->dialogs->render(new Dialog(
			id: $o->id . '-dialog',
			open: (bool) ($spec['open'] ?? false),
			trigger: $spec['trigger'] ?? 'Open',
			confirm: $spec['confirm'] ?? 'Save',
			close: $spec['close'] ?? 'Cancel',
		), [$field]);
	}

	/**
	 * A field behind a native no-JS toggle: `<details>`/`<summary>` (mode "inline") or a
	 * command-invoker popover (mode "popup"). See FieldOptions::revealInline() and
	 * FieldOptions::revealWithPopup().
	 */
	private function revealable(object $o, Element $field, Control\Drawing $drawing): Element
	{
		$drawing->needsStyles();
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
}
