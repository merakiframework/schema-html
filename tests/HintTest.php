<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Dom\Element as DomElement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A hint is text the user reads while answering: what to enter, in what form, or why it is
 * asked. It is shown between the label and the control, and read out with the control.
 *
 * A placeholder is text inside an empty control. It disappears as soon as the user types, so
 * it is for an example of the answer, never for anything they need while answering.
 */
#[Group('html')]
#[CoversClass(FieldOptions::class)]
#[CoversClass(FormOptionResolver::class)]
#[CoversClass(Control\Markup::class)]
#[CoversClass(FieldDrawer::class)]
final class HintTest extends HtmlTestCase
{
	/** @return array<string, array{string, string}> what to draw, and the control it is drawn with */
	public static function controls(): array
	{
		return [
			'a text box' => ['text', 'input'],
			'a text area' => ['textarea', 'textarea'],
			'a number' => ['number', 'input'],
			'a date' => ['date', 'input'],
			'a duration' => ['duration', 'input'],
			'an email address' => ['email', 'input'],
			'a password' => ['password', 'input'],
			'a file' => ['file', 'input'],
			'a combobox' => ['combobox', 'input'],
			'a dropdown' => ['dropdown', 'select'],
		];
	}

	#[Test]
	#[DataProvider('controls')]
	public function a_hint_is_shown_between_the_label_and_the_control_and_describes_it(string $kind, string $tag): void
	{
		$schema = $this->definition();
		$schema->add(match ($kind) {
			'number' => $schema->createNumberField('answer'),
			'date' => $schema->createDateField('answer'),
			'duration' => $schema->createDurationField('answer'),
			'email' => $schema->createEmailAddressField('answer'),
			'password' => $schema->createPasswordField('answer'),
			'file' => $schema->createFileField('answer'),
			'dropdown' => $schema->createEnumField('answer', ['yes', 'no']),
			default => $schema->createTextField('answer'),
		});

		$options = new FormOptions();
		$answer = $options->configure('answer')->hint('Say it in your own words');
		match ($kind) {
			'textarea' => $answer->renderAsTextarea(),
			'combobox' => $answer->allowAddingOptions(['maybe' => 'Maybe']),
			'dropdown' => $answer->renderAsDropdown(),
			default => $answer,
		};

		$html = $this->draw($schema->resolve(), $options);
		$control = $this->one($html, "{$tag}[name=answer]");
		$hint = $this->hintOf($html, $control);

		$this->assertSame(['label', 'p', $tag], array_slice($this->childrenOf($html, '[data-name=answer]'), 0, 3));
		$this->assertSame('Say it in your own words', $hint->textContent);
		$this->assertSame('hint', $hint->getAttribute('class'));
		$this->assertFalse($control->hasAttribute('placeholder'));
	}

	#[Test]
	public function a_control_that_failed_is_described_by_its_hint_then_its_errors(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$options = new FormOptions();
		$options->configure('nickname')->hint('What should we call you?');

		$html = $this->draw($this->validated($schema, (object) []), $options);
		$id = $this->one($html, 'input[name=nickname]')->getAttribute('id');

		$this->assertSame("{$id}-hint {$id}-errors", $this->one($html, 'input[name=nickname]')->getAttribute('aria-describedby'));
	}

	#[Test]
	public function a_hint_is_text_not_markup(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$options = new FormOptions();
		$options->configure('nickname')->hint('<b>Short</b> & sweet');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertSame('<b>Short</b> & sweet', $this->one($html, '.hint')->textContent);
		$this->assertNone($html, '.hint b');
	}

	#[Test]
	public function an_empty_hint_draws_nothing(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$options = new FormOptions();
		$options->configure('nickname')->hint('');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertNone($html, '.hint');
		$this->assertFalse($this->one($html, 'input[name=nickname]')->hasAttribute('aria-describedby'));
	}

	#[Test]
	public function a_placeholder_is_shown_inside_the_empty_control_and_is_not_a_hint(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$options = new FormOptions();
		$options->configure('nickname')->placeholder('e.g. Jo');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertSame('e.g. Jo', $this->one($html, 'input[name=nickname]')->getAttribute('placeholder'));
		$this->assertNone($html, '.hint');
	}

	#[Test]
	public function a_hint_and_a_placeholder_can_be_given_together(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createDurationField('length'));

		$options = new FormOptions();
		$options->configure('length')->hint('An ISO 8601 duration')->placeholder('PT1H30M');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertSame('An ISO 8601 duration', $this->one($html, '.hint')->textContent);
		$this->assertSame('PT1H30M', $this->one($html, 'input[name=length]')->getAttribute('placeholder'));
	}

	#[Test]
	public function a_dropdowns_placeholder_rewords_its_unchoosable_first_option(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configure('plan')->renderAsDropdown()->placeholder('Choose a plan');

		$this->assertStringContainsString('<option value="" disabled selected hidden>Choose a plan</option>', $this->draw($schema->resolve(), $options));
	}

	#[Test]
	public function a_dropdowns_hint_leaves_its_first_option_alone(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configure('plan')->renderAsDropdown()->hint('You can change plans at any time');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertSame('Please select an option', $this->texts($html, 'option')[0]);
		$this->assertSame('You can change plans at any time', $this->one($html, '.hint')->textContent);
	}

	#[Test]
	public function a_radio_groups_hint_follows_its_legend_and_describes_every_radio(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configure('plan')->hint('You can change plans at any time');

		$html = $this->draw($schema->resolve(), $options);
		$id = $this->one($html, 'fieldset.mf-radiogroup')->getAttribute('id');

		$this->assertSame(['legend', 'p', 'label', 'label'], $this->childrenOf($html, 'fieldset.mf-radiogroup'));
		$this->assertSame('You can change plans at any time', $this->one($html, "#{$id}-hint")->textContent);

		foreach ($this->all($html, 'input[type=radio]') as $radio) {
			$this->assertSame("{$id}-hint", $radio->getAttribute('aria-describedby'));
		}
	}

	#[Test]
	public function a_checkboxs_hint_follows_its_label(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createBooleanField('newsletter'));

		$options = new FormOptions();
		$options->configure('newsletter')->hint('About once a month');

		$html = $this->draw($schema->resolve(), $options);
		$checkbox = $this->one($html, 'input[type=checkbox]');

		$this->assertSame(['label', 'p', 'input', 'div'], $this->childrenOf($html, '[data-name=newsletter]'));
		$this->assertSame('About once a month', $this->hintOf($html, $checkbox)->textContent);
	}

	#[Test]
	public function a_records_hint_follows_its_legend_and_describes_the_whole_record(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$options = new FormOptions();
		$options->configure('price')->hint('Including GST');

		$html = $this->draw($schema->resolve(), $options);
		$fieldset = $this->one($html, 'fieldset[data-name=price]');

		$this->assertSame(['legend', 'p'], array_slice($this->childrenOf($html, 'fieldset[data-name=price]'), 0, 2));
		$this->assertSame('Including GST', $this->hintOf($html, $fieldset)->textContent);
	}

	#[Test]
	public function a_parts_hint_is_shown_beside_that_part(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('home', ['AU']));

		$options = new FormOptions();
		$options->configure('home')->configureFor('postal_code')->hint('Four digits');

		$html = $this->draw($schema->resolve(), $options);
		$input = $this->one($html, 'input[name="home[postal_code]"]');

		$this->assertSame(['label', 'p', 'input', 'div'], $this->childrenOf($html, '[data-name="home.postal_code"]'));
		$this->assertSame('Four digits', $this->hintOf($html, $input)->textContent);
	}

	/**
	 * A phone number in a country already settled is asked for as one box, so what is said
	 * about the field is said beside that box.
	 */
	#[Test]
	public function a_record_asked_for_in_one_control_shows_its_hint_and_placeholder_on_that_control(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPhoneNumberField('mobile', ['AU']));

		$options = new FormOptions();
		$options->configure('mobile')->hint('We text you when your instructor is on the way')->placeholder('0412 345 678');

		$html = $this->draw($schema->resolve(), $options);
		$input = $this->one($html, 'input[name="mobile[number]"]');

		$this->assertSame(['label', 'p', 'input'], array_slice($this->childrenOf($html, '[data-name=mobile]'), 0, 3));
		$this->assertSame('We text you when your instructor is on the way', $this->hintOf($html, $input)->textContent);
		$this->assertSame('0412 345 678', $input->getAttribute('placeholder'));
	}

	#[Test]
	public function a_collections_hint_follows_its_legend(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('fullName')));

		$options = new FormOptions();
		$options->configure('guests')->hint('Everyone coming with you');

		$html = $this->draw($schema->resolve(), $options);
		$fieldset = $this->one($html, 'fieldset.collection');

		$this->assertSame(['legend', 'p'], array_slice($this->childrenOf($html, 'fieldset.collection'), 0, 2));
		$this->assertSame('Everyone coming with you', $this->hintOf($html, $fieldset)->textContent);
	}

	/**
	 * A control written for 1.0 called applyHint() to put the hint in its placeholder. It still
	 * puts the placeholder there, so it shows the same text the caller now gives placeholder().
	 */
	#[Test]
	public function the_deprecated_apply_hint_sets_the_placeholder(): void
	{
		$input = new Element('input', ['type' => 'text']);

		(new Control\Markup())->applyHint($input, (object) ['hint' => 'Shown above', 'placeholder' => 'e.g. Jo']);

		$this->assertSame('e.g. Jo', $input->getAttribute('placeholder'));
	}

	/** @return list<string> the tag names of the element's children, in order */
	private function childrenOf(string $html, string $selector): array
	{
		return array_map(
			static fn(DomElement $child): string => $child->localName,
			iterator_to_array($this->one($html, $selector)->children),
		);
	}

	/** The hint the element is described by, which must be the first thing it is described by. */
	private function hintOf(string $html, DomElement $element): DomElement
	{
		$described = explode(' ', (string) $element->getAttribute('aria-describedby'));
		$this->assertSame($element->getAttribute('id') . '-hint', $described[0]);

		return $this->one($html, '#' . $described[0]);
	}
}
