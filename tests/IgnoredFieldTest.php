<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Definition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A field the schema's rules ignored is not drawn, as 1.x hid a field its rules resolved away.
 *
 * The core says so on each entry of the resolution, so the form runs no rule of its own: it leaves
 * out what the resolution says was ignored. Nothing is asked of an ignored field, so leaving it out
 * never hides something the user has to fix. Without JavaScript a rule reruns only when the form is
 * sent, so a field appears or disappears on the next round trip.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(Control\CollectionControl::class)]
#[CoversClass(Submission::class)]
final class IgnoredFieldTest extends HtmlTestCase
{
	private function contact(): Definition
	{
		$schema = $this->definition('contact');
		$schema->add(
			$method = $schema->createEnumField('method', ['email', 'phone']),
			$email = $schema->createEmailAddressField('email'),
			$phone = $schema->createTextField('phone'),
			$schema->createTextField('notes')->makeOptional(),
		);
		$schema->addRules(
			$method->when()->equals('email')->thenIgnore($phone),
			$method->when()->equals('phone')->thenIgnore($email),
		);

		return $schema;
	}

	/** A delivery address only for a line that is posted. */
	private function order(): Definition
	{
		$schema = $this->definition('order');
		$kind = $schema->createEnumField('kind', ['digital', 'physical']);
		$address = $schema->createTextField('address');
		$schema->add(
			$schema->createCollectionField('lines', $kind, $address)
				->forEachRow($kind->when()->equals('digital')->thenIgnore($address)),
		);

		return $schema;
	}

	#[Test]
	public function a_field_a_rule_ignored_is_not_drawn(): void
	{
		$html = $this->draw($this->validated($this->contact(), (object) ['method' => 'email']));

		$this->one($html, '[data-name=email]');
		$this->assertNone($html, '[data-name=phone]');
		$this->assertNone($html, '[name=phone]');
	}

	#[Test]
	public function every_field_is_drawn_while_no_rule_has_ignored_it(): void
	{
		$html = $this->draw($this->contact()->resolve());

		$this->one($html, '[data-name=email]');
		$this->one($html, '[data-name=phone]');
	}

	#[Test]
	public function in_a_group_only_the_ignored_field_is_left_out(): void
	{
		$options = new FormOptions();
		$options->group('How to reach you', ['method', 'email', 'phone']);
		$options->group('Anything else', ['notes']);

		$html = $this->draw($this->contact()->resolve((object) ['method' => 'phone']), $options);

		$this->assertSame(['How to reach you', 'Anything else'], $this->texts($html, 'fieldset.mf-group > legend'));
		$this->one($html, '[data-name=phone]');
		$this->assertNone($html, '[data-name=email]');
	}

	#[Test]
	public function a_group_whose_every_field_was_ignored_is_not_drawn(): void
	{
		$options = new FormOptions();
		$options->group('How', ['method']);
		$options->group('By phone', ['phone']);
		$options->group('By email', ['email']);

		$html = $this->draw($this->contact()->resolve((object) ['method' => 'email']), $options);

		$this->assertSame(['How', 'By email'], $this->texts($html, 'fieldset.mf-group > legend'));
	}

	#[Test]
	public function a_field_ignored_in_one_row_is_drawn_in_the_next(): void
	{
		$html = $this->draw($this->order()->resolve((object) ['lines' => [
			'download' => (object) ['kind' => 'digital'],
			'parcel' => (object) ['kind' => 'physical'],
		]]));

		$this->assertNone($html, '[data-key=download] [data-name="lines.download.address"]');
		$this->one($html, '[data-key=parcel] [data-name="lines.parcel.address"]');
	}

	#[Test]
	public function what_was_sent_for_an_ignored_field_is_left_out_of_the_answers(): void
	{
		$schema = $this->contact();
		$submission = Submission::read(
			['method' => 'email', 'email' => 'ada@example.com', 'phone' => '0412 345 678'],
			$schema->resolve(),
		);

		$answers = $submission->withoutIgnored($schema->validate($submission->data))->data;

		$this->assertSame(['method' => 'email', 'email' => 'ada@example.com'], (array) $answers);
	}

	#[Test]
	public function what_was_sent_for_a_field_ignored_in_a_row_is_left_out_of_that_row(): void
	{
		$schema = $this->order();
		$submission = Submission::read(['lines' => [
			'download' => ['kind' => 'digital', 'address' => 'stale'],
			'parcel' => ['kind' => 'physical', 'address' => '1 King St'],
		]], $schema->resolve());

		$lines = $submission->withoutIgnored($schema->validate($submission->data))->data->lines;

		$this->assertEquals((object) ['kind' => 'digital'], $lines['download']);
		$this->assertEquals((object) ['kind' => 'physical', 'address' => '1 King St'], $lines['parcel']);
	}

	/** A wizard keeps the request as it came between steps, so it drops answers from that shape. */
	#[Test]
	public function the_request_as_sent_loses_what_was_ignored_too_rows_included(): void
	{
		$schema = $this->order();
		$request = [
			'lines' => [
				'download' => ['kind' => 'digital', 'address' => 'stale'],
				'parcel' => ['kind' => 'physical', 'address' => '1 King St'],
			],
			'__wizard' => ['step' => '0'],
		];

		$judged = $schema->resolve(Submission::read($request, $schema->resolve())->data);

		$this->assertSame([
			'lines' => [
				'download' => ['kind' => 'digital'],
				'parcel' => ['kind' => 'physical', 'address' => '1 King St'],
			],
			'__wizard' => ['step' => '0'],
		], Submission::requestWithoutIgnored($request, $judged));
	}
}
