<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use stdClass;

/**
 * A browser submits strings in nested arrays. The core takes typed shapes: records as
 * objects, a collection's rows keyed by name, a yes/no as a real boolean. A submission is read
 * against the form it came from, which says what shape each field takes.
 */
#[Group('html')]
#[CoversClass(Submission::class)]
final class SubmissionTest extends HtmlTestCase
{
	#[Test]
	public function a_value_is_passed_on_and_a_blank_one_is_left_out(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'), $schema->createEmailAddressField('email')->makeOptional());

		$data = Submission::read(new Input(['nickname' => 'Al', 'email' => '']), $schema->resolve())->data;

		$this->assertEquals((object) ['nickname' => 'Al'], $data);
	}

	/** An unticked checkbox sends nothing at all, so a box the form drew and nothing came back for is no. */
	#[Test]
	public function a_ticked_box_is_yes_and_an_unticked_one_is_no(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createBooleanField('terms'), $schema->createBooleanField('newsletter'));

		$data = Submission::read(new Input(['terms' => 'on']), $schema->resolve())->data;

		$this->assertSame(true, $data->terms);
		$this->assertSame(false, $data->newsletter);
	}

	#[Test]
	public function a_files_details_become_a_record(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createFileField('cv'));

		$data = Submission::read(new Input(['cv' => ['name' => 'cv.pdf', 'type' => 'application/pdf', 'size' => 2048]]), $schema->resolve())->data;

		$this->assertEquals((object) ['name' => 'cv.pdf', 'type' => 'application/pdf', 'size' => 2048], $data->cv);
	}

	#[Test]
	public function a_record_becomes_an_object_of_the_parts_filled_in(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCreditCardField('card'));

		$data = Submission::read(new Input(['card' => ['number' => '4111111111111111', 'expiry' => '2030-12', 'name' => '', 'security_code' => '123']]), $schema->resolve())->data;

		$this->assertEquals((object) ['number' => '4111111111111111', 'expiry' => '2030-12', 'security_code' => '123'], $data->card);
	}

	#[Test]
	public function the_street_is_a_line_for_each_line_typed(): void
	{
		$data = $this->home(['street' => "Unit 4\n1 King St"]);

		$this->assertSame(['Unit 4', '1 King St'], $data->home->street);
		$this->assertSame('AU-QLD', $data->home->subdivision);
	}

	/** Browsers send CRLF; a pasted address can bring any of them. */
	#[Test]
	#[DataProvider('lineBreaks')]
	public function every_kind_of_line_break_starts_a_new_line(string $break): void
	{
		$this->assertSame(['Unit 4', '1 King St'], $this->home(['street' => "Unit 4{$break}1 King St"])->home->street);
	}

	public static function lineBreaks(): array
	{
		return ['CRLF' => ["\r\n"], 'LF' => ["\n"], 'CR' => ["\r"]];
	}

	/** Spacing is how a line looks, not what it says, so it is tidied and blank lines dropped. */
	#[Test]
	public function the_spaces_in_a_street_are_tidied_and_blank_lines_dropped(): void
	{
		$data = $this->home(['street' => "  Unit   4 \r\n\r\n \t\n\t1  King\u{00A0}St  \r\n"]);

		$this->assertSame(['Unit 4', '1 King St'], $data->home->street);
	}

	/**
	 * A street sent a line to an input — a wizard carrying it between steps, or a page drawn
	 * before the street was one box — is read the same way, and tidied the same way.
	 */
	#[Test]
	public function a_street_sent_as_lines_is_still_read_and_tidied(): void
	{
		$data = $this->home(['street' => ['  1  King St ', '', '   ']]);

		$this->assertSame(['1 King St'], $data->home->street);
	}

	#[Test]
	public function the_spaces_in_every_other_part_of_an_address_are_tidied(): void
	{
		$data = $this->home(['locality' => '  Fortitude   Valley ', 'postal_code' => ' 4006 ']);

		$this->assertSame('Fortitude Valley', $data->home->locality);
		$this->assertSame('4006', $data->home->postal_code);
	}

	/** The core reads an empty part as unreadable rather than as nothing, so none is sent. */
	#[Test]
	public function a_part_of_nothing_but_spaces_is_left_out(): void
	{
		$data = $this->home(['street' => " \r\n  \t ", 'locality' => '   ']);

		$this->assertObjectNotHasProperty('street', $data->home);
		$this->assertObjectNotHasProperty('locality', $data->home);
	}

	#[Test]
	public function an_optional_address_of_nothing_but_spaces_was_left_out(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('home', ['AU'])->makeOptional());

		$submission = Submission::read(new Input([
			'home' => ['street' => "  \r\n ", 'locality' => ' ', 'subdivision' => '', 'postal_code' => '  ', 'country' => 'AU'],
		]), $schema->resolve());

		$this->assertEquals(new stdClass(), $submission->data);
	}

	/**
	 * An Australian home address as a form drawn for it sends it, with any part given replacing
	 * the filled-in default.
	 *
	 * @param array<string, mixed> $parts
	 */
	private function home(array $parts): stdClass
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('home', ['AU']));

		return Submission::read(new Input(['home' => [
			'street' => "1 King St",
			'locality' => 'Brisbane',
			'subdivision' => 'AU-QLD',
			'postal_code' => '4000',
			'country' => 'AU',
			...$parts,
		]]), $schema->resolve())->data;
	}

	/**
	 * A part the field settled is submitted from a hidden input whether or not the user filled
	 * anything in. On its own it is not an answer: an optional address left blank is left out.
	 */
	#[Test]
	public function a_record_with_nothing_but_its_settled_parts_was_left_out(): void
	{
		$schema = $this->definition();
		$schema->add(
			$schema->createAddressField('home', ['AU'])->makeOptional(),
			$schema->createMoneyField('tip', ['AUD' => 2])->makeOptional(),
			$schema->createPhoneNumberField('mobile', ['AU'])->makeOptional(),
		);

		$submission = Submission::read(new Input([
			'home' => ['street' => ['', '', ''], 'locality' => '', 'subdivision' => '', 'postal_code' => '', 'country' => 'AU'],
			'tip' => ['currency' => 'AUD', 'amount' => ''],
			'mobile' => ['country' => 'AU', 'number' => ''],
		]), $schema->resolve());

		$this->assertEquals(new stdClass(), $submission->data);
		$this->assertFalse($this->validated($schema, $submission->data)->anyFailed());
	}

	#[Test]
	public function a_settled_part_stays_when_anything_else_was_filled_in(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('tip', ['AUD' => 2]));

		$data = Submission::read(new Input(['tip' => ['currency' => 'AUD', 'amount' => '5']]), $schema->resolve())->data;

		$this->assertEquals((object) ['currency' => 'AUD', 'amount' => '5'], $data->tip);
	}

	#[Test]
	public function a_collections_rows_keep_their_keys_and_a_blank_row_is_dropped(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('full_name'), $schema->createBooleanField('vegetarian')));

		$data = Submission::read(new Input(['guests' => [
			'ann' => ['full_name' => 'Ann', 'vegetarian' => 'on'],
			'bob' => ['full_name' => 'Bob'],
			'row1' => ['full_name' => ''],
		]]), $schema->resolve())->data;

		$this->assertEquals([
			'ann' => (object) ['full_name' => 'Ann', 'vegetarian' => true],
			'bob' => (object) ['full_name' => 'Bob', 'vegetarian' => false],
		], $data->guests);
	}

	#[Test]
	public function a_collection_with_no_rows_was_left_out(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('full_name')));

		$data = Submission::read(new Input(['guests' => ['row1' => ['full_name' => '']]]), $schema->resolve())->data;

		$this->assertFalse(isset($data->guests));
	}

	#[Test]
	public function a_row_can_hold_a_record(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('stops', $schema->createAddressField('place', ['AU'])));

		$data = Submission::read(new Input(['stops' => [
			'first' => ['place' => ['street' => ['1 King St', ''], 'locality' => 'Brisbane', 'subdivision' => 'AU-QLD', 'postal_code' => '4000', 'country' => 'AU']],
			'row1' => ['place' => ['street' => ['', ''], 'country' => 'AU']],
		]]), $schema->resolve())->data;

		$this->assertSame(['first'], array_keys($data->stops));
		$this->assertSame('Brisbane', $data->stops['first']->place->locality);
	}

	#[Test]
	public function removing_a_row_drops_it_and_changes_the_collection(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('full_name')));

		$submission = Submission::read(new Input([
			'guests' => ['ann' => ['full_name' => 'Ann'], 'bob' => ['full_name' => 'Bob']],
			'__wizard' => ['action' => 'remove:guests:ann'],
		]), $schema->resolve());

		$this->assertSame(['bob'], array_keys($submission->data->guests));
		$this->assertSame('remove:guests:ann', $submission->action);
		$this->assertTrue($submission->changesACollection());
	}

	#[Test]
	public function adding_a_row_keeps_it_and_changes_the_collection(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('full_name')));

		$submission = Submission::read(new Input([
			'guests' => ['ann' => ['full_name' => 'Ann'], 'row1' => ['full_name' => 'Bob']],
			'__wizard' => ['action' => 'add:guests'],
		]), $schema->resolve());

		$this->assertSame(['ann', 'row1'], array_keys($submission->data->guests));
		$this->assertTrue($submission->changesACollection());
	}

	#[Test]
	public function a_plain_submit_changes_no_collection(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$submission = Submission::read(new Input(['note' => 'hi']), $schema->resolve());

		$this->assertNull($submission->action);
		$this->assertFalse($submission->changesACollection());
	}

	#[Test]
	public function anything_the_form_did_not_draw_is_ignored(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$data = Submission::read(new Input(['note' => 'hi', '_token' => 'abc', '_method' => 'put', 'is_admin' => '1']), $schema->resolve())->data;

		$this->assertEquals((object) ['note' => 'hi'], $data);
	}

	/** The core decides what a value means; a submission only shapes it. */
	#[Test]
	public function a_value_of_the_wrong_shape_is_passed_on_for_the_core_to_refuse(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$submission = Submission::read(new Input(['note' => ['not', 'text']]), $schema->resolve());

		$this->assertSame(['not', 'text'], $submission->data->note);
		$this->assertSame('unreadable', \Meraki\Schema\Html\View\Form::of($schema->validate($submission->data))->field('note')?->shape);
	}

	#[Test]
	public function a_plain_array_is_read_as_input(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createBooleanField('subscribe'), $schema->createEmailAddressField('email')->makeOptional());

		$data = Submission::read(['subscribe' => 'on', 'email' => ''], $schema->resolve())->data;

		$this->assertEquals((object) ['subscribe' => true], $data);
	}

	/**
	 * A blank row prefilled from the first one (FieldOptions::inheritInNewItems()) is drawn with
	 * a marker naming what it inherited. It is a new row only if the user pressed Add or filled
	 * in something it did not inherit.
	 */
	#[Test]
	public function an_inherited_blank_row_is_a_row_only_once_the_user_adds_it_or_fills_it_in(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('lessons', $schema->createDateField('date'), $schema->createTextField('notes')->makeOptional()));
		$options = new FormOptions();
		$options->configure('lessons')->inheritInNewItems('notes');

		$html = $this->draw($schema->resolve((object) ['lessons' => ['row1' => (object) ['date' => '2027-01-04', 'notes' => 'Bring docs']]]), $options);

		$left = Submission::read($this->posted($html), $schema->resolve())->data;
		$filled = Submission::read($this->posted($html, ['lessons[row2][date]' => '2027-01-11']), $schema->resolve())->data;
		$added = Submission::read($this->posted($html, [], 'add:lessons'), $schema->resolve())->data;

		$this->assertSame(['row1'], array_keys($left->lessons));
		$this->assertSame(['row1', 'row2'], array_keys($filled->lessons));
		$this->assertSame(['row1', 'row2'], array_keys($added->lessons));
	}

	/** What a drawn form submits validates without the port shaping anything itself. */
	#[Test]
	public function what_the_form_submits_validates(): void
	{
		$schema = $this->definition('checkout');
		$schema->add(
			$schema->createMoneyField('price', ['AUD' => 2])->minAmountOf('AUD', '0.00'),
			$schema->createBooleanField('subscribe')->makeOptional(),
			$schema->createEmailAddressField('email')->makeOptional(),
		);

		$submission = Submission::read(new Input([
			'price' => ['currency' => 'AUD', 'amount' => '1500'],
			'subscribe' => 'on',
			'email' => '',
		]), $schema->resolve());

		$this->assertFalse($schema->validate($submission->data)->anyFailed());
	}
}
