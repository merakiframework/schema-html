<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\HtmlTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Adding and removing a collection's rows are round trips like any other, so on a step they
 * keep the user on that step, check nothing, and lose none of the answers so far.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(StepRenderer::class)]
final class CollectionStepTest extends HtmlTestCase
{
	private function lessons(): Definition
	{
		$schema = $this->definition('lessons');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createCollectionField('lessons', $schema->createDateField('date'), $schema->createTextField('notes')->makeOptional())->minCountOf(1),
		);

		return $schema;
	}

	private function wizard(bool $inherit = false): Form
	{
		$options = new FormOptions();
		$options->group('You', ['full_name']);
		$options->group('Lessons', ['lessons']);

		if ($inherit) {
			$options->configure('lessons')->inheritInNewItems('notes');
		}

		return new Form($this->lessons(), $options, new HiddenFieldStore(), $this->messages());
	}

	private function stepOf(string $html): string
	{
		return $this->one($html, 'input[name="__wizard[step]"]')->getAttribute('value') ?? '';
	}

	private function lessonsStep(Form $wizard): string
	{
		return $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'))->html;
	}

	#[Test]
	public function adding_a_row_stays_on_the_step_and_grows_the_list(): void
	{
		$wizard = $this->wizard();

		$result = $wizard->handle($this->posted($this->lessonsStep($wizard), ['lessons[row1][date]' => '2027-01-04'], 'add:lessons'));

		$this->assertFalse($result->completed);
		$this->assertSame('1', $this->stepOf($result->html));
		$this->one($result->html, '[data-key=row1] input[name="lessons[row1][date]"][value="2027-01-04"]');
		$this->one($result->html, '.collection-add [data-key=row2]');
		$this->assertSame([], $this->texts($result->html, '.errors p'));
		$this->one($result->html, 'input[type=hidden][name=full_name][value="Ada Lovelace"]');
	}

	#[Test]
	public function removing_a_row_drops_it_and_stays_on_the_step(): void
	{
		$wizard = $this->wizard();
		$two = $wizard->handle($this->posted($this->lessonsStep($wizard), ['lessons[row1][date]' => '2027-01-04'], 'add:lessons'))->html;
		$two = $wizard->handle($this->posted($two, ['lessons[row2][date]' => '2027-01-11'], 'add:lessons'))->html;

		$result = $wizard->handle($this->posted($two, [], 'remove:lessons:row1'));

		$this->assertSame('1', $this->stepOf($result->html));
		$this->assertNone($result->html, '[data-key=row1] input[value="2027-01-04"]');
		$this->one($result->html, '[data-key=row2] input[value="2027-01-11"]');
	}

	#[Test]
	public function moving_on_checks_how_many_rows_there_are(): void
	{
		$wizard = $this->wizard();

		$result = $wizard->handle($this->posted($this->lessonsStep($wizard), [], 'submit'), 'en');

		$this->assertFalse($result->completed);
		$this->assertSame('1', $this->stepOf($result->html));
		$this->assertSame(['Add at least 1.'], $this->texts($result->html, '[data-name=lessons] > .errors p'));
	}

	#[Test]
	public function a_row_filled_in_before_moving_on_is_kept(): void
	{
		$wizard = $this->wizard();

		$done = $wizard->handle($this->posted($this->lessonsStep($wizard), ['lessons[row1][date]' => '2027-01-04'], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertSame(['row1'], array_keys($done->data?->lessons ?? []));
	}

	/**
	 * The blank row arrives with the first row's notes already in it. Unless the user pressed
	 * Add or filled in something of their own, it is not a row they asked for.
	 */
	#[Test]
	public function an_inherited_blank_row_is_not_a_new_row(): void
	{
		$wizard = $this->wizard(inherit: true);
		$one = $wizard->handle($this->posted($this->lessonsStep($wizard), ['lessons[row1][date]' => '2027-01-04', 'lessons[row1][notes]' => 'Bring docs'], 'add:lessons'))->html;
		$this->assertSame('Bring docs', $this->one($one, '[data-key=row2] input[name="lessons[row2][notes]"]')->getAttribute('value'));

		$done = $wizard->handle($this->posted($one, [], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertSame(['row1'], array_keys($done->data?->lessons ?? []));
	}

	#[Test]
	public function an_inherited_blank_row_the_user_filled_in_is_a_new_row(): void
	{
		$wizard = $this->wizard(inherit: true);
		$one = $wizard->handle($this->posted($this->lessonsStep($wizard), ['lessons[row1][date]' => '2027-01-04', 'lessons[row1][notes]' => 'Bring docs'], 'add:lessons'))->html;

		$done = $wizard->handle($this->posted($one, ['lessons[row2][date]' => '2027-01-11'], 'submit'));

		$this->assertSame(['row1', 'row2'], array_keys($done->data?->lessons ?? []));
	}

	#[Test]
	public function removing_a_row_does_not_keep_the_inherited_blank_one(): void
	{
		$wizard = $this->wizard(inherit: true);
		$one = $wizard->handle($this->posted($this->lessonsStep($wizard), ['lessons[row1][date]' => '2027-01-04', 'lessons[row1][notes]' => 'Bring docs'], 'add:lessons'))->html;

		$result = $wizard->handle($this->posted($one, [], 'remove:lessons:row1'));

		$this->assertNone($result->html, '.collection-item:not(.collection-add .collection-item)');
		$this->assertSame(1, count($this->all($result->html, '.collection-item')));
	}
}
