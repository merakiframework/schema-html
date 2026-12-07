<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Definition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A collection's rows are keyed, and each row's fields are submitted as `name[key][field]`.
 * Adding and removing a row is a round trip: the form is submitted with the action on the
 * button, and {@see Submission} applies it.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(FormOptionResolver::class)]
final class CollectionRenderTest extends HtmlTestCase
{
	private function lessons(): Definition
	{
		$schema = $this->definition('booking');
		$schema->add($schema->createCollectionField(
			'lessons',
			$schema->createDateField('date'),
			$schema->createTimeField('time')->makeOptional(),
		));

		return $schema;
	}

	#[Test]
	public function it_draws_each_row_under_its_key_with_a_remove_button(): void
	{
		$html = $this->draw($this->lessons()->resolve((object) ['lessons' => ['first' => (object) ['date' => '2027-01-01', 'time' => '10:00']]]));

		$row = $this->one($html, 'fieldset.collection[data-name=lessons] .collection-item[data-key=first]');
		$this->assertSame('2027-01-01', $this->one($html, 'input[name="lessons[first][date]"]')->getAttribute('value'));
		$this->one($html, 'input[name="lessons[first][time]"]');
		$this->assertSame('remove:lessons:first', $this->one($html, '[data-key=first] button[formnovalidate]')->getAttribute('value'));
		$this->assertSame('collection-item', $row->getAttribute('class'));
	}

	#[Test]
	public function a_blank_row_under_a_new_key_comes_with_an_add_button(): void
	{
		$html = $this->draw($this->lessons()->resolve((object) ['lessons' => ['row1' => (object) ['date' => '2027-01-01']]]));

		$this->one($html, '.collection-add input[name="lessons[row2][date]"]');
		$this->assertSame('add:lessons', $this->one($html, '.collection-add button')->getAttribute('value'));
		$this->assertSame('__wizard[action]', $this->one($html, '.collection-add button')->getAttribute('name'));
	}

	#[Test]
	public function an_empty_collection_draws_just_the_blank_row(): void
	{
		$html = $this->draw($this->lessons()->resolve());

		$this->assertCount(1, $this->all($html, '.collection-item'));
		$this->one($html, '.collection-add .collection-item input[name="lessons[row1][date]"]');
	}

	#[Test]
	public function a_rows_fields_are_labelled_from_their_names(): void
	{
		$html = $this->draw($this->lessons()->resolve());

		$this->assertSame(['Date', 'Time'], $this->texts($html, '.collection-add label'));
	}

	#[Test]
	public function a_template_fields_options_apply_to_every_row(): void
	{
		$options = new FormOptions();
		$options->configureOptionsFor('lessons')->configureOptionsFor('date')->label('Lesson date');

		$html = $this->draw($this->lessons()->resolve((object) ['lessons' => ['first' => (object) ['date' => '2027-01-01']]]), $options);

		$this->assertSame(['Lesson date', 'Lesson date'], $this->texts($html, '[data-type=date] label'));
	}

	#[Test]
	public function a_new_row_can_inherit_values_from_the_first(): void
	{
		$options = new FormOptions();
		$options->configureOptionsFor('lessons')->inheritInNewItems('time');

		$html = $this->draw($this->lessons()->resolve((object) ['lessons' => ['first' => (object) ['date' => '2027-01-01', 'time' => '10:00']]]), $options);

		$this->assertSame('10:00', $this->one($html, 'input[name="lessons[row1][time]"]')->getAttribute('value'));
		$this->assertFalse($this->one($html, 'input[name="lessons[row1][date]"]')->hasAttribute('value'));
	}

	#[Test]
	public function a_row_can_hold_a_record_with_doubly_nested_names(): void
	{
		$schema = $this->definition('booking');
		$schema->add($schema->createCollectionField(
			'lessons',
			$schema->createDateField('date'),
			$schema->createAddressField('pickup', ['AU']),
		));

		$html = $this->draw($schema->resolve((object) ['lessons' => ['first' => (object) [
			'date' => '2027-01-01',
			'pickup' => (object) ['street' => ['1 King St'], 'locality' => 'Brisbane', 'subdivision' => 'AU-QLD', 'postal_code' => '4000', 'country' => 'AU'],
		]]]));

		$this->assertSame('1 King St', $this->one($html, 'input[name="lessons[first][pickup][street][0]"]')->getAttribute('value'));
		$this->assertSame('Brisbane', $this->one($html, 'input[name="lessons[first][pickup][locality]"]')->getAttribute('value'));
		$this->one($html, 'input[name="lessons[row1][pickup][postal_code]"]');
		$this->one($html, 'input[type=hidden][name="lessons[row1][pickup][country]"][value=AU]');
	}

	/** A row's fields applied the same constraints as the blank row's will, so their limits carry over. */
	#[Test]
	public function the_blank_row_carries_the_limits_a_row_applied(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('full_name')));

		$html = $this->draw($schema->resolve((object) ['guests' => ['ann' => (object) ['full_name' => 'Ann']]]));

		$this->assertSame('255', $this->one($html, 'input[name="guests[row1][full_name]"]')->getAttribute('maxlength'));
	}

	#[Test]
	public function a_collection_level_message_is_shown_on_the_collection(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCollectionField('guests', $schema->createNameField('full_name'))->minCountOf(2));

		$html = $this->draw($this->validated($schema, (object) ['guests' => ['ann' => (object) ['full_name' => 'Ann']]]));

		$this->assertSame(['Add at least 2.'], $this->texts($html, '[data-name=guests] > .errors p'));
	}
}
