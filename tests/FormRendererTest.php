<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Field\Slot\Type as SlotType;
use Meraki\Schema\Html\Support\OpenSlots;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(FieldDrawer::class)]
#[CoversClass(FormOptionResolver::class)]
#[CoversClass(Renderer::class)]
final class FormRendererTest extends HtmlTestCase
{
	#[Test]
	public function it_draws_a_form_with_a_control_per_field_and_one_submit(): void
	{
		$schema = $this->definition('signup');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createEmailAddressField('email'),
			$schema->createBooleanField('subscribe')->makeOptional(),
			$schema->createEnumField('plan', ['free', 'pro']),
		);

		$html = $this->draw($schema->resolve());

		$form = $this->one($html, 'form#signup');
		$this->assertTrue($form->hasAttribute('novalidate'));
		$this->assertSame('post', $form->getAttribute('method'));
		$this->one($html, 'input[type=text][name=full_name][required]');
		$this->one($html, 'input[type=email][name=email][required]');
		$this->one($html, 'input[type=checkbox][name=subscribe]');
		$this->assertCount(2, $this->all($html, 'input[type=radio][name=plan]'));
		$this->assertStringContainsString('<button type="submit">Submit</button>', $html);
	}

	/** A result, the decoded document and a form already read all draw the same markup. */
	#[Test]
	public function it_draws_the_same_form_from_a_result_a_document_or_a_reading(): void
	{
		$schema = $this->definition('signup');
		$schema->add($schema->createEmailAddressField('email'));
		$result = $schema->resolve((object) ['email' => 'ada@example.com']);

		$fromResult = $this->draw($result);

		$this->assertSame($fromResult, $this->draw(json_decode((string) json_encode($result), true)));
		$this->assertSame($fromResult, $this->draw(View\Form::of($result)));
	}

	#[Test]
	public function boolean_attributes_render_bare_and_false_ones_are_omitted(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEmailAddressField('email'));

		$html = $this->draw($schema->resolve());

		$this->assertMatchesRegularExpression('/<input[^>]*\srequired(\s|>)/', $html);
		$this->assertStringNotContainsString('readonly', $html);
		$this->assertStringNotContainsString('disabled', $html);
	}

	/** `field` is the definition as the rules left it, so a field a rule made optional is drawn optional. */
	#[Test]
	public function an_optional_field_is_not_required(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->makeOptional());

		$this->assertFalse($this->one($this->draw($schema->resolve()), 'input[name=nickname]')->hasAttribute('required'));
	}

	#[Test]
	public function it_applies_form_options_for_method_action_and_labels(): void
	{
		$schema = $this->definition('signup');
		$schema->add($schema->createEmailAddressField('email'));

		$options = (new FormOptions())->postTo('/signup');
		$options->configureOptionsFor('email')->label('Your email address');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertSame('/signup', $this->one($html, 'form')->getAttribute('action'));
		$this->assertSame('Your email address', $this->one($html, 'label')->textContent);
	}

	#[Test]
	public function a_label_names_its_control(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('favourite_colour'));

		$html = $this->draw($schema->resolve());

		$label = $this->one($html, 'label');
		$this->assertSame('Favourite colour', $label->textContent);
		$this->assertSame($this->one($html, 'input[name=favourite_colour]')->getAttribute('id'), $label->getAttribute('for'));
	}

	/**
	 * A type says what kind of thing a field holds, not what it is for: an address field named
	 * `pickup_location` is the pickup location, not "Address".
	 */
	#[Test]
	public function every_type_is_labelled_by_its_field_name(): void
	{
		$schema = $this->definition();
		$schema->add(
			$schema->createNameField('emergency_contact'),
			$schema->createEmailAddressField('work_email'),
			$schema->createPasswordField('new_secret'),
			$schema->createPhoneNumberField('mobile', ['AU', 'NZ']),
			$schema->createAddressField('pickup_location', ['AU']),
			$schema->createCreditCardField('payment'),
		);

		$html = $this->draw($schema->resolve());

		$this->assertSame('Emergency contact', $this->one($html, '[data-name=emergency_contact] > label')->textContent);
		$this->assertSame('Work email', $this->one($html, '[data-name=work_email] > label')->textContent);
		$this->assertSame('New secret', $this->one($html, '[data-name=new_secret] > label')->textContent);
		$this->assertSame('Mobile', $this->one($html, 'fieldset[data-name=mobile] > legend')->textContent);
		$this->assertSame('Pickup location', $this->one($html, 'fieldset[data-name=pickup_location] > legend')->textContent);
		$this->assertSame('Payment', $this->one($html, 'fieldset[data-name=payment] > legend')->textContent);
	}

	/**
	 * A name joins its words with underscores or with camel case, and the label is those words in
	 * sentence case either way. A word in capitals is an abbreviation, and stays one.
	 */
	#[Test]
	#[DataProvider('namesAndTheirLabels')]
	public function a_names_words_become_the_labels_words(string $name, string $label): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField($name));

		$html = $this->draw($schema->resolve());

		$this->assertSame($label, $this->one($html, 'label')->textContent);
	}

	/** @return iterable<string, array{string, string}> */
	public static function namesAndTheirLabels(): iterable
	{
		yield 'one word' => ['mobile', 'Mobile'];
		yield 'underscores' => ['favourite_colour', 'Favourite colour'];
		yield 'camel case' => ['emailAddress', 'Email address'];
		yield 'camel case, three words' => ['dateOfBirth', 'Date of birth'];
		yield 'an abbreviation alone' => ['ABN', 'ABN'];
		yield 'an abbreviation last' => ['businessABN', 'Business ABN'];
		yield 'an abbreviation first' => ['ABNHolder', 'ABN holder'];
		yield 'a number stays with its word' => ['line1', 'Line1'];
	}

	#[Test]
	public function it_sends_multipart_when_a_file_is_asked_for(): void
	{
		$schema = $this->definition('upload');
		$schema->add($schema->createFileField('resume'));

		$html = $this->draw($schema->resolve());

		$this->assertSame('multipart/form-data', $this->one($html, 'form')->getAttribute('enctype'));
		$this->one($html, 'input[type=file][name=resume]');
	}

	#[Test]
	public function a_form_with_no_file_is_not_multipart(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$this->assertFalse($this->one($this->draw($schema->resolve()), 'form')->hasAttribute('enctype'));
	}

	#[Test]
	public function what_was_submitted_is_drawn_back(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'), $schema->createEnumField('plan', ['free', 'pro']));

		$html = $this->draw($schema->resolve((object) ['note' => 'hello "there"', 'plan' => 'pro']));

		$this->assertSame('hello "there"', $this->one($html, 'input[name=note]')->getAttribute('value'));
		$this->assertTrue($this->one($html, 'input[name=plan][value=pro]')->hasAttribute('checked'));
		$this->assertFalse($this->one($html, 'input[name=plan][value=free]')->hasAttribute('checked'));
	}

	#[Test]
	public function a_default_is_drawn_when_nothing_was_given(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('country_name')->defaultsTo('Australia'));

		$this->assertSame('Australia', $this->one($this->draw($schema->resolve()), 'input[name=country_name]')->getAttribute('value'));
	}

	#[Test]
	public function a_password_is_never_drawn_back(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('secret'));

		$html = $this->draw($schema->resolve((object) ['secret' => 'hunter2hunter2']));

		$this->assertStringNotContainsString('hunter2', $html);
		$this->assertFalse($this->one($html, 'input[type=password]')->hasAttribute('value'));
	}

	#[Test]
	public function a_checked_box_is_drawn_checked(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createBooleanField('subscribe')->makeOptional());

		$this->assertTrue($this->one($this->draw($schema->resolve((object) ['subscribe' => true])), 'input[name=subscribe]')->hasAttribute('checked'));
		$this->assertFalse($this->one($this->draw($schema->resolve((object) ['subscribe' => false])), 'input[name=subscribe]')->hasAttribute('checked'));
	}

	#[Test]
	#[DataProvider('inputTypes')]
	public function each_field_type_gets_the_input_that_fits_it(string $type, string $selector): void
	{
		$schema = $this->definition();
		$schema->add(match ($type) {
			'name' => $schema->createNameField('subject'),
			'email-address' => $schema->createEmailAddressField('subject'),
			'password' => $schema->createPasswordField('subject'),
			'uri' => $schema->createUriField('subject'),
			'uuid' => $schema->createUuidField('subject'),
			'number' => $schema->createNumberField('subject'),
			'duration' => $schema->createDurationField('subject'),
			'date' => $schema->createDateField('subject'),
			'date-time' => $schema->createDateTimeField('subject'),
			'time' => $schema->createTimeField('subject'),
			'file' => $schema->createFileField('subject'),
			'text' => $schema->createTextField('subject'),
		});

		$this->one($this->draw($schema->resolve()), $selector);
	}

	public static function inputTypes(): array
	{
		return [
			'name' => ['name', 'input[type=text][name=subject]'],
			'email address' => ['email-address', 'input[type=email][name=subject]'],
			'password' => ['password', 'input[type=password][name=subject]'],
			'uri' => ['uri', 'input[type=url][name=subject]'],
			'uuid' => ['uuid', 'input[type=text][name=subject]'],
			'number' => ['number', 'input[type=number][name=subject]'],
			'duration' => ['duration', 'input[type=text][name=subject]'],
			'date' => ['date', 'input[type=date][name=subject]'],
			'date-time' => ['date-time', 'input[type=datetime-local][name=subject]'],
			'time' => ['time', 'input[type=time][name=subject]'],
			'file' => ['file', 'input[type=file][name=subject]'],
			'text' => ['text', 'input[type=text][name=subject]'],
		];
	}

	/** A slot is a date, a date-time or a time, whichever its source offers. */
	#[Test]
	#[DataProvider('slotTypes')]
	public function a_slot_is_drawn_as_the_kind_of_input_its_source_offers(SlotType $slotType, string $inputType): void
	{
		$schema = $this->definition();
		$schema->add($schema->createSlotField('appointment', new OpenSlots($slotType, 'consults')));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=appointment]');

		$this->assertSame($inputType, $input->getAttribute('type'));
		$this->assertSame('consults', $input->getAttribute('data-slot-source'));
	}

	public static function slotTypes(): array
	{
		return [
			'date' => [SlotType::Date, 'date'],
			'date-time' => [SlotType::DateTime, 'datetime-local'],
			'time' => [SlotType::Time, 'time'],
		];
	}

	#[Test]
	public function it_refuses_a_renderer_that_does_not_fit_the_field(): void
	{
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Renderer "text" is not compatible with field type: boolean');

		$schema = $this->definition();
		$schema->add($schema->createBooleanField('subscribe'));

		$options = new FormOptions();
		$options->configureOptionsFor('subscribe')->renderAs(Renderer::Text);

		$this->draw($schema->resolve(), $options);
	}

	#[Test]
	public function text_can_be_drawn_as_a_textarea(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('bio'));

		$options = new FormOptions();
		$options->configureOptionsFor('bio')->renderAsTextarea();

		$html = $this->draw($schema->resolve((object) ['bio' => 'I <3 forms']), $options);

		$this->assertSame('I <3 forms', $this->one($html, 'textarea[name=bio]')->textContent);
	}

	#[Test]
	public function an_enum_supports_three_render_modes(): void
	{
		$cases = [
			['radiogroup', 'fieldset.mf-radiogroup input[type=radio]'],
			['buttongroup', 'fieldset.mf-buttongroup input[type=radio]'],
			['select', 'select.mf-select'],
		];

		foreach ($cases as [$mode, $selector]) {
			$schema = $this->definition();
			$schema->add($schema->createEnumField('plan', ['free', 'pro']));
			$options = new FormOptions();
			$field = $options->configureOptionsFor('plan');
			match ($mode) {
				'radiogroup' => $field->renderAsRadioGroup(),
				'buttongroup' => $field->renderAsButtonGroup(),
				'select' => $field->renderAsSelect(),
			};

			$html = $this->draw($schema->resolve(), $options);

			$this->one($html, $selector);
			$this->assertStringNotContainsString('<script', $html);
		}
	}

	#[Test]
	public function an_enum_defaults_to_a_radio_group(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$this->assertCount(2, $this->all($this->draw($schema->resolve()), 'fieldset.mf-radiogroup input[type=radio]'));
	}

	#[Test]
	public function an_enums_options_can_be_labelled(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configureOptionsFor('plan')->renderAsDropdown()->labelOptions(['free' => 'Free plan', 'pro' => 'Pro plan']);

		$this->assertSame(['Please select an option', 'Free plan', 'Pro plan'], $this->texts($this->draw($schema->resolve(), $options), 'option'));
	}

	#[Test]
	public function a_dropdown_without_a_selection_prepends_a_placeholder_that_cannot_be_chosen(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configureOptionsFor('plan')->renderAsDropdown();

		$html = $this->draw($schema->resolve(), $options);

		$this->assertStringContainsString('<option value="" disabled selected hidden>Please select an option</option>', $html);
		$this->assertStringContainsString('<option value="free">free</option>', $html);
	}

	#[Test]
	public function a_dropdown_with_a_selection_has_no_placeholder(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configureOptionsFor('plan')->renderAsDropdown();

		$html = $this->draw($schema->resolve((object) ['plan' => 'pro']), $options);

		$this->assertStringNotContainsString('Please select an option', $html);
		$this->assertStringContainsString('<option value="pro" selected>pro</option>', $html);
	}

	#[Test]
	public function a_dropdown_placeholder_can_be_reworded_with_a_hint(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configureOptionsFor('plan')->renderAsDropdown()->hint('Choose a plan');

		$this->assertStringContainsString('>Choose a plan</option>', $this->draw($schema->resolve(), $options));
	}

	#[Test]
	public function a_hint_is_an_inputs_placeholder(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$options = new FormOptions();
		$options->configureOptionsFor('nickname')->hint('What should we call you?');

		$this->assertSame('What should we call you?', $this->one($this->draw($schema->resolve(), $options), 'input[name=nickname]')->getAttribute('placeholder'));
	}

	#[Test]
	public function allowing_new_options_draws_a_datalist_combobox(): void
	{
		$schema = $this->definition('booking');
		$schema->add($schema->createTextField('participant'));

		$options = new FormOptions();
		$options->configureOptionsFor('participant')
			->allowAddingOptions(['jordan' => 'Jordan Lee', 'sam' => 'Sam Okafor'], hint: 'Pick or add someone');

		$html = $this->draw($schema->resolve(), $options);

		$input = $this->one($html, 'input[name=participant]');
		$this->assertSame('Pick or add someone', $input->getAttribute('placeholder'));
		$this->one($html, 'datalist#' . $input->getAttribute('list'));
		$this->assertStringContainsString('<option value="jordan">Jordan Lee</option>', $html);
		$this->assertStringNotContainsString('<script', $html);
	}

	#[Test]
	public function readonly_disabled_and_hidden_fields_are_taken_out_of_the_tab_order(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('a'), $schema->createTextField('b'), $schema->createTextField('c'));

		$options = new FormOptions();
		$options->configureOptionsFor('a')->readonly();
		$options->configureOptionsFor('b')->disabled();
		$options->configureOptionsFor('c')->hidden();

		$html = $this->draw($schema->resolve(), $options);

		$this->assertTrue($this->one($html, 'input[name=a]')->hasAttribute('readonly'));
		$this->assertTrue($this->one($html, 'input[name=b]')->hasAttribute('disabled'));
		$this->assertTrue($this->one($html, '[data-name=c]')->hasAttribute('hidden'));

		foreach (['a', 'b', 'c'] as $name) {
			$this->assertSame('-1', $this->one($html, "input[name={$name}]")->getAttribute('tabindex'));
		}
	}

	/** A port can draw a type of its own, or draw a built-in one its own way. */
	#[Test]
	public function a_control_can_be_given_for_a_type(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createUuidField('id'), $schema->createTextField('note'));

		$output = new class implements Control {
			public function draw(View\Field $field, object $options, Control\Drawing $drawing): Element
			{
				return new Element('output', ['name' => $options->input_name]);
			}
		};

		$html = (new FormRenderer(new FieldDrawer(['uuid' => $output])))->render($schema->resolve());

		$this->one($html, 'output[name=id]');
		$this->one($html, 'input[name=note]');
	}
}
