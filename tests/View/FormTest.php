<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

use Meraki\Schema\Field\Address;
use Meraki\Schema\Html\HtmlTestCase;
use Meraki\Schema\Json\ResolutionVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('view')]
#[CoversClass(Form::class)]
#[CoversClass(Field::class)]
#[CoversClass(Constraint::class)]
#[CoversClass(Messages::class)]
#[CoversClass(Row::class)]
#[CoversClass(UnreadableResolution::class)]
final class FormTest extends HtmlTestCase
{
	#[Test]
	public function it_reads_what_the_resolution_says_about_the_form(): void
	{
		$schema = $this->definition('signup');
		$schema->add($schema->createNameField('full_name'));

		$form = Form::of($this->validated($schema, (object) ['full_name' => 'Ada']));

		$this->assertSame('signup', $form->name);
		$this->assertSame('Australia/Brisbane', $form->timeZone);
		$this->assertSame($schema->fingerprint(), $form->fingerprint);
		$this->assertSame('en', $form->locale);
		$this->assertSame('passed', $form->status);
		$this->assertSame(['full_name'], array_map(static fn(Field $f): string => $f->name, $form->fields));
	}

	/** A document that crossed a wire reads the same as the result it was written from. */
	#[Test]
	public function a_decoded_document_reads_the_same_as_the_result(): void
	{
		$schema = $this->definition('signup');
		$schema->add($schema->createNameField('full_name'));
		$result = $this->validated($schema, (object) ['full_name' => 'Ada']);

		$decoded = json_decode((string) json_encode($result), true);

		$this->assertEquals(Form::of($result), Form::of($decoded));
	}

	#[Test]
	public function a_form_is_its_own_reading(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));
		$form = Form::of($schema->resolve());

		$this->assertSame($form, Form::of($form));
	}

	#[Test]
	public function it_refuses_a_document_that_is_not_a_resolution(): void
	{
		$this->expectException(UnreadableResolution::class);
		$this->expectExceptionMessage('$schema');

		Form::of(['$schema' => 'https://example.com/something-else.json', 'definition' => ['name' => 'f'], 'fields' => []]);
	}

	#[Test]
	public function it_refuses_a_resolution_with_a_field_it_cannot_read(): void
	{
		$this->expectException(UnreadableResolution::class);
		$this->expectExceptionMessage('#/fields/0/field/type');

		Form::of([
			'$schema' => ResolutionVersion::V1->value,
			'definition' => ['name' => 'f', 'timeZone' => 'UTC'],
			'status' => 'pending',
			'fields' => [['field' => ['name' => 'nameless']]],
		]);
	}

	#[Test]
	public function a_field_reads_its_kind_state_and_definition(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3)->makeOptional());

		$field = Form::of($this->validated($schema, (object) ['nickname' => 'Al']))->field('nickname');

		$this->assertNotNull($field);
		$this->assertSame('text', $field->type);
		$this->assertSame('Al', $field->given);
		$this->assertSame('submitted', $field->source);
		$this->assertSame('failed', $field->status);
		$this->assertSame('passed', $field->shape);
		$this->assertTrue($field->isOptional());
		$this->assertFalse($field->isRequired());
		$this->assertSame(3, $field->setting('minLength'));
		$this->assertFalse($field->alteredByRule);
	}

	#[Test]
	public function a_field_reads_whether_a_rule_ignored_it(): void
	{
		$schema = $this->definition();
		$schema->add(
			$method = $schema->createEnumField('method', ['email', 'phone']),
			$phone = $schema->createTextField('phone'),
		);
		$schema->addRule($method->when()->equals('email')->thenIgnore($phone));

		$form = Form::of($schema->resolve((object) ['method' => 'email']));

		$this->assertTrue($form->field('phone')?->ignored);
		$this->assertFalse($form->field('method')?->ignored);
	}

	/** A document written before the core said so: nothing was ignored. */
	#[Test]
	public function a_document_that_does_not_say_reads_as_not_ignored(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$document = (array) json_decode((string) json_encode($schema->resolve()), true);
		unset($document['fields'][0]['ignored']);

		$this->assertFalse(Form::of($document)->field('nickname')?->ignored);
	}

	#[Test]
	public function an_unknown_field_reads_as_null(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$this->assertNull(Form::of($schema->resolve())->field('missing'));
	}

	/** Baselines the definition document never carries are on the constraints. */
	#[Test]
	public function a_bound_is_read_from_the_constraint_that_applied_it(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('secret'));

		$field = Form::of($schema->resolve())->field('secret');

		$this->assertSame(8, $field?->bound('minLength'));
		$this->assertNull($field?->bound('maxLength'));
		$this->assertNull($field?->bound('noSuchConstraint'));
	}

	#[Test]
	public function a_bound_on_a_part_is_read_by_naming_the_part(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('home', ['AU']));

		$field = Form::of($schema->resolve())->field('home');

		$this->assertSame('\d{4}', $field?->bound('postalCodeFormat', 'postal_code'));
		$this->assertNull($field?->bound('postalCodeFormat'));
	}

	#[Test]
	public function a_part_reads_how_present_it_is(): void
	{
		$schema = $this->definition();
		$schema->add(
			$schema->createAddressField('home', ['AU'])->makePartOptional(Address\Part::PostalCode),
			$schema->createAddressField('away', ['AU', 'NZ']),
		);

		$form = Form::of($schema->resolve());

		$this->assertSame('required', $form->field('home')?->presenceOf('locality'));
		$this->assertSame('optional', $form->field('home')?->presenceOf('postal_code'));
		$this->assertSame('ignored', $form->field('home')?->presenceOf('dependent_locality'));
		$this->assertSame('required', $form->field('away')?->presenceOf('country'));
		$this->assertNull($form->field('away')?->presenceOf('dependent_locality'), 'it waits on the country');
		$this->assertNull($form->field('home')?->presenceOf('no_such_part'));
	}

	/** A document written before the core said so: nothing is known, so the renderer decides. */
	#[Test]
	public function a_document_that_does_not_say_reads_as_not_known(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('home', ['AU']));

		$document = (array) json_decode((string) json_encode($schema->resolve()), true);
		unset($document['fields'][0]['parts']);

		$this->assertNull(Form::of($document)->field('home')?->presenceOf('locality'));
	}

	#[Test]
	public function what_was_given_is_the_value_drawn(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$this->assertSame('hello', Form::of($schema->resolve((object) ['note' => 'hello']))->field('note')?->value());
	}

	/** A field standing on its default has nothing given; the default is on the definition. */
	#[Test]
	public function a_field_standing_on_its_default_draws_the_default(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro'])->defaultsTo('pro'));

		$field = Form::of($schema->resolve())->field('plan');

		$this->assertSame('default', $field?->source);
		$this->assertSame('pro', $field?->value());
	}

	#[Test]
	public function a_field_with_nothing_given_has_no_value(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$this->assertNull(Form::of($schema->resolve())->field('note')?->value());
	}

	#[Test]
	public function a_part_of_a_record_is_read_by_name(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$field = Form::of($schema->resolve((object) ['price' => (object) ['currency' => 'NZD', 'amount' => '4.50']]))->field('price');

		$this->assertSame('NZD', $field?->part('currency'));
		$this->assertSame('4.50', $field?->part('amount'));
		$this->assertNull($field?->part('nothing'));
	}

	#[Test]
	public function messages_about_the_whole_field_and_its_parts_are_read_apart(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note')->minLengthOf(5), $schema->createMoneyField('price', ['AUD' => 2]));

		$form = Form::of($this->validated($schema, (object) [
			'note' => 'hi',
			'price' => (object) ['currency' => 'USD', 'amount' => '1.00'],
		]));

		$this->assertSame(['Use at least 5 characters.'], $form->field('note')?->messages->whole);
		$this->assertSame([], $form->field('price')?->messages->whole);
		$this->assertSame(['Choose one of these currencies: AUD.'], $form->field('price')?->messages->forPart('currency'));
		$this->assertSame([], $form->field('price')?->messages->forPart('amount'));
		$this->assertTrue($form->field('price')?->failedOn('currency'));
		$this->assertFalse($form->field('price')?->failedOn('amount'));
	}

	/**
	 * Half a value is read as the core wrote it: the shape, the parts that never arrived, and a
	 * part that never arrived counts as one something is wrong with, message or not.
	 */
	#[Test]
	public function half_a_value_says_which_parts_it_lacks(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$field = Form::of($schema->validate((object) ['price' => (object) ['currency' => 'AUD']]))->field('price');

		$this->assertSame('incomplete', $field?->shape);
		$this->assertSame(['amount'], $field?->missingParts);
		$this->assertTrue($field?->isMissing('amount'));
		$this->assertFalse($field?->isMissing('currency'));
		$this->assertTrue($field?->failedOn('amount'));
		$this->assertFalse($field?->failedOn('currency'));
		$this->assertSame('required', $field?->presenceOf('amount'));
	}

	#[Test]
	public function a_whole_value_lacks_nothing(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2]));

		$field = Form::of($schema->validate((object) ['price' => (object) ['currency' => 'AUD', 'amount' => '4.50']]))->field('price');

		$this->assertSame([], $field?->missingParts);
		$this->assertFalse($field?->isMissing('amount'));
	}

	#[Test]
	public function a_part_with_only_one_choice_is_settled(): void
	{
		$schema = $this->definition();
		$schema->add(
			$schema->createPhoneNumberField('mobile', ['AU']),
			$schema->createPhoneNumberField('anywhere', ['AU', 'NZ']),
			$schema->createMoneyField('price', ['AUD' => 2]),
			$schema->createAddressField('home', ['AU']),
		);

		$form = Form::of($schema->resolve());

		$this->assertSame('AU', $form->field('mobile')?->settled('country'));
		$this->assertSame(['AU', 'NZ'], $form->field('anywhere')?->choicesFor('country'));
		$this->assertNull($form->field('anywhere')?->settled('country'));
		$this->assertSame('AUD', $form->field('price')?->settled('currency'));
		$this->assertSame('AU', $form->field('home')?->settled('country'));
		$this->assertNull($form->field('home')?->settled('locality'));
	}

	#[Test]
	public function a_collection_reads_its_rows_and_its_template(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField(
			'members',
			$schema->createTextField('first_name')->minLengthOf(2),
			$schema->createDateField('born')->makeOptional(),
		));

		$field = Form::of($this->validated($schema, (object) ['members' => [
			'ann' => (object) ['first_name' => 'A'],
			'bob' => (object) ['first_name' => 'Bob', 'born' => '2001-02-03'],
		]]))->field('members');

		$this->assertSame(['ann', 'bob'], array_map(static fn(Row $r): string => $r->key, $field->rows ?? []));
		$this->assertSame('failed', $field?->row('ann')?->status);
		$this->assertSame(['Use at least 2 characters.'], $field?->row('ann')?->field('first_name')?->messages->whole);
		$this->assertSame('2001-02-03', $field?->row('bob')?->field('born')?->value());
		$this->assertNull($field?->row('cat'));

		$template = $field?->template() ?? [];
		$this->assertSame(['first_name', 'born'], array_map(static fn(Field $f): string => $f->name, $template));
		$this->assertSame('pending', $template[0]->status);
		$this->assertSame(2, $template[0]->setting('minLength'));
	}

	/**
	 * A blank row's fields come from the template, which carries no constraints. Where a row
	 * exists, its fields applied the same constraints, so the blank row borrows their limits.
	 */
	#[Test]
	public function a_template_field_borrows_the_limits_an_existing_row_applied(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('members', $schema->createNameField('first_name')));

		$blank = Form::of($schema->resolve())->field('members')?->template()[0];
		$withRow = Form::of($schema->resolve((object) ['members' => ['ann' => (object) ['first_name' => 'Ann']]]))->field('members')?->template()[0];

		$this->assertNull($blank?->bound('maxLength'));
		$this->assertSame(255, $withRow?->bound('maxLength'));
		$this->assertNull($withRow?->value());
	}

	#[Test]
	public function a_password_reads_the_tier_it_reached(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('secret')->minStrengthOf(\Meraki\Schema\Field\Password\Strength::Strong));

		$form = Form::of($schema->resolve((object) ['secret' => 'correct horse battery staple']));

		$this->assertSame('paranoid', $form->field('secret')?->strength);
		$this->assertNull($form->field('secret')?->given);
	}

	#[Test]
	public function it_knows_when_a_file_is_asked_for_anywhere_in_the_form(): void
	{
		$plain = $this->definition();
		$plain->add($plain->createTextField('note'));

		$top = $this->definition();
		$top->add($top->createFileField('cv'));

		$nested = $this->definition();
		$nested->add($nested->createCollectionField('attachments', $nested->createFileField('document')));

		$this->assertFalse(Form::of($plain->resolve())->hasFileField());
		$this->assertTrue(Form::of($top->resolve())->hasFileField());
		$this->assertTrue(Form::of($nested->resolve())->hasFileField());
	}
}
