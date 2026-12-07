<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Dialog;
use Meraki\Schema\Html\DialogView;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FieldDrawer;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\FormRenderer;
use Meraki\Schema\Html\GroupFrame;
use Meraki\Schema\Html\View;

/**
 * Draws one page of a wizard from a resolution: a step, the review, or — after the final check
 * failed — the whole form.
 *
 * - **A step** draws its group's fields in the group's frame, with Back and Next (Submit on the
 *   last step left to ask when there is no review; no Back when no step is left before it). A
 *   dialog's confirm button moves on; a disclosure starts open.
 * - **The review** lists every answer under its label with Back and Submit, or, drawn as a
 *   dialog, puts that list in a dialog over the whole form with Back and Update beneath.
 * - **The whole form** draws every step's fields, each group as a fieldset so nothing that
 *   failed is hidden in a closed frame, with Back, Update and Submit (Next when the review is
 *   still to come).
 *
 * A field the rules ignored is drawn nowhere — not as an input, not on the review — and the whole
 * form leaves out a step whose every field they ignored. Every answer not drawn as an input on
 * another step travels in the page through the {@see StateStore}. Like {@see FormRenderer}, it
 * decides only how things look; {@see Form} decides which page.
 */
final readonly class StepRenderer
{
	private FormRenderer $form;

	private Summary $summary;

	public function __construct(
		private FieldDrawer $fields = new FieldDrawer(),
		private GroupFrame $frame = new GroupFrame(),
		?Summary $summary = null,
		private DialogView $dialogs = new DialogView(),
	) {
		$this->form = new FormRenderer($fields, $frame);
		$this->summary = $summary ?? new Summary($fields);
	}

	public function render(View\Form $form, FormOptions $options, Steps $steps, StateStore $store, State $state): string
	{
		$drawing = new Control\Drawing($this->fields);
		$element = $this->form->startForm($form, $options);
		$index = $state->currentStepIndex;

		match (true) {
			$state->wholeForm => $this->wholeForm($element, $form, $options, $steps, $drawing),
			$steps->isReview($index) && $steps->review !== null => $this->review($element, $form, $options, $steps, $steps->review, $drawing),
			default => $this->step($element, $form, $options, $steps, $index, $drawing),
		};

		$carried = array_diff_key($state->data, array_flip($steps->drawnOn($index, $state->wholeForm)));

		foreach ($store->carry($state, $carried) as $input) {
			$element->append($input);
		}

		$element->append(new Element('input', ['type' => 'hidden', 'name' => '__wizard[step]', 'value' => (string) $index]));

		if ($state->wholeForm) {
			$element->append(new Element('input', ['type' => 'hidden', 'name' => '__wizard[whole]', 'value' => '1']));
		}

		return $this->form->withDefaultStyles((string) $element, $form, $options, $drawing);
	}

	private function step(Element $element, View\Form $form, FormOptions $options, Steps $steps, int $index, Control\Drawing $drawing): void
	{
		$group = $steps->asking[$index];
		$container = $group->containerOr($options->defaultContainer);
		$finishes = $steps->after($index, $form) === null && $steps->review === null;

		$element->append($this->frame->around(
			$group,
			$index,
			$container,
			$this->drawn($group, $form, $options, $drawing),
			$drawing,
			action: $finishes ? Action::Submit->value : Action::Next->value,
			// A step is the only thing on its page, so its disclosure has nothing to hide behind.
			open: $container === Container::Details ? true : null,
		));

		$element->append(self::nav(
			$steps->before($index, $form) !== null ? self::back() : null,
			$finishes ? self::button(Action::Submit, 'Submit') : self::button(Action::Next, 'Next'),
		));
	}

	private function review(Element $element, View\Form $form, FormOptions $options, Steps $steps, Group $review, Control\Drawing $drawing): void
	{
		$summary = $this->summary->render($form, $options, $steps->allFields());

		if ($review->container !== Container::Dialog) {
			$element->append($summary);
			$element->append(self::nav(self::back(), self::button(Action::Submit, 'Submit')));

			return;
		}

		$this->everyField($element, $form, $options, $steps, $drawing);
		$element->append(self::nav(self::back(), self::update($review->update)));

		$drawing->needsStyles();
		$element->append($this->dialogs->render(new Dialog(
			id: 'mf-review',
			open: $review->open,
			trigger: $review->title,
			confirm: $review->confirm,
			close: $review->close,
			heading: $review->heading,
			content: $review->content,
			action: Action::Submit->value,
		), [$summary]));
	}

	/** With a review, passing leads to it rather than handing everything over. */
	private function wholeForm(Element $element, View\Form $form, FormOptions $options, Steps $steps, Control\Drawing $drawing): void
	{
		$this->everyField($element, $form, $options, $steps, $drawing);

		$element->append(self::nav(
			self::back(),
			self::update($steps->review->update ?? 'Update'),
			$steps->review === null ? self::button(Action::Submit, 'Submit') : self::button(Action::Next, 'Next'),
		));
	}

	private function everyField(Element $element, View\Form $form, FormOptions $options, Steps $steps, Control\Drawing $drawing): void
	{
		foreach ($steps->asking as $index => $group) {
			if (!$steps->skips($index, $form)) {
				$element->append($this->frame->around($group, $index, Container::Fieldset, $this->drawn($group, $form, $options, $drawing), $drawing));
			}
		}
	}

	/**
	 * @return list<Element>
	 */
	private function drawn(Group $group, View\Form $form, FormOptions $options, Control\Drawing $drawing): array
	{
		$elements = [];

		foreach ($group->fieldNames as $name) {
			$field = $form->field($name);

			if ($field !== null && !$field->ignored) {
				$elements[] = $this->fields->draw($field, $options->fields[$name] ?? [], $drawing);
			}
		}

		return $elements;
	}

	private static function nav(?Element ...$buttons): Element
	{
		$nav = new Element('div', ['class' => 'wizard-nav']);

		foreach ($buttons as $button) {
			if ($button !== null) {
				$nav->append($button);
			}
		}

		return $nav;
	}

	private static function button(Action $action, string $label): Element
	{
		return (new Element('button', ['type' => 'submit', 'name' => '__wizard[action]', 'value' => $action->value]))->setText($label);
	}

	/** Going back checks nothing, so the browser must not hold it up either. */
	private static function back(): Element
	{
		return self::button(Action::Back, 'Back')->setAttribute('formnovalidate', true);
	}

	/** Redrawing checks nothing, so it works while fields are still empty. */
	private static function update(string $label): Element
	{
		return self::button(Action::Update, $label)->setAttribute('formnovalidate', true);
	}
}
