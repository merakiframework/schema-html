<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The messages a renderer shows are the resolution's own, already in the user's language. It
 * writes none of its own: a field that failed with nothing to say is marked invalid and left
 * at that.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(View\Messages::class)]
final class MessagesTest extends HtmlTestCase
{
	#[Test]
	public function a_failed_field_shows_what_the_resolution_says(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3));

		$html = $this->draw($this->validated($schema, (object) ['nickname' => 'Al']));

		$this->assertSame(['Use at least 3 characters.'], $this->texts($html, '[data-name=nickname] .errors p'));
	}

	#[Test]
	public function a_failed_control_is_marked_invalid_and_described_by_its_messages(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3));

		$html = $this->draw($this->validated($schema, (object) ['nickname' => 'Al']));

		$input = $this->one($html, 'input[name=nickname]');
		$this->assertSame('true', $input->getAttribute('aria-invalid'));
		$this->one($html, '#' . $input->getAttribute('aria-describedby') . '.errors');
	}

	#[Test]
	public function a_field_that_passed_shows_nothing_and_is_not_marked(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3));

		$html = $this->draw($this->validated($schema, (object) ['nickname' => 'Alan']));

		$this->assertNone($html, '.errors p');
		$this->assertFalse($this->one($html, 'input[name=nickname]')->hasAttribute('aria-invalid'));
		$this->assertFalse($this->one($html, 'input[name=nickname]')->hasAttribute('aria-describedby'));
	}

	#[Test]
	public function a_form_drawn_before_anything_was_submitted_shows_nothing(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3));

		$this->assertNone($this->draw($schema->resolve()), '.errors p');
	}

	/** Without a message pack there is nothing to say, but the field is still invalid. */
	#[Test]
	public function a_failure_with_no_message_is_still_marked_invalid(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3));

		$html = $this->draw($schema->validate((object) ['nickname' => 'Al']));

		$this->assertNone($html, '.errors p');
		$this->assertSame('true', $this->one($html, 'input[name=nickname]')->getAttribute('aria-invalid'));
	}

	#[Test]
	public function a_missing_answer_says_so(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEmailAddressField('email'));

		$this->assertSame(['This email address is required.'], $this->texts($this->draw($this->validated($schema, (object) [])), '[data-name=email] .errors p'));
	}

	/** A message about one part sits beside that part, not at the top of the record. */
	#[Test]
	public function a_message_about_a_part_is_shown_beside_the_part(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$html = $this->draw($this->validated($schema, (object) ['price' => (object) ['currency' => 'USD', 'amount' => '5.00']]));

		$this->assertSame(['Choose one of these currencies: AUD or NZD.'], $this->texts($html, '[data-name="price.currency"] .errors p'));
		$this->assertSame([], $this->texts($html, '[data-name="price.amount"] .errors p'));
		$this->assertSame('true', $this->one($html, 'select[name="price[currency]"]')->getAttribute('aria-invalid'));
		$this->assertFalse($this->one($html, 'input[name="price[amount]"]')->hasAttribute('aria-invalid'));
	}

	#[Test]
	public function a_message_in_a_collection_row_is_shown_in_that_row(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('members', $schema->createTextField('first_name')->minLengthOf(2)));

		$html = $this->draw($this->validated($schema, (object) ['members' => [
			'ann' => (object) ['first_name' => 'A'],
			'bob' => (object) ['first_name' => 'Bob'],
		]]));

		$this->assertSame(['Use at least 2 characters.'], $this->texts($html, '[data-key=ann] .errors p'));
		$this->assertSame([], $this->texts($html, '[data-key=bob] .errors p'));
	}

	#[Test]
	public function a_message_can_never_inject_markup(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3));

		$document = json_decode((string) json_encode($this->validated($schema, (object) ['nickname' => 'Al'])), true);
		$document['fields'][0]['messages'] = ['<img src=x onerror=alert(1)>'];

		$html = $this->draw($document);

		$this->assertNone($html, 'img');
		$this->assertStringContainsString('&lt;img', $html);
	}
}
