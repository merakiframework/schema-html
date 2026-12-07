<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Field\Password\Strength;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The limits a control carries come from the constraints the resolution reports, baselines
 * included. They are hints for the browser and for assistive technology: the form is
 * `novalidate`, and the server's validation is what decides.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(View\Field::class)]
final class LimitsTest extends HtmlTestCase
{
	#[Test]
	public function a_length_limit_becomes_minlength_and_maxlength(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname')->minLengthOf(3)->maxLengthOf(20));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=nickname]');

		$this->assertSame('3', $input->getAttribute('minlength'));
		$this->assertSame('20', $input->getAttribute('maxlength'));
	}

	/** The definition never writes a baseline down; the resolution does. */
	#[Test]
	public function a_baseline_the_definition_does_not_write_down_is_still_applied(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('secret'), $schema->createNameField('full_name'));

		$html = $this->draw($schema->resolve());

		$this->assertSame('8', $this->one($html, 'input[name=secret]')->getAttribute('minlength'));
		$this->assertSame('255', $this->one($html, 'input[name=full_name]')->getAttribute('maxlength'));
	}

	#[Test]
	public function no_minimum_length_draws_no_minlength(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('note'));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=note]');

		$this->assertFalse($input->hasAttribute('minlength'));
		$this->assertFalse($input->hasAttribute('maxlength'));
	}

	#[Test]
	public function a_textarea_carries_its_length_limits_too(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('bio')->maxLengthOf(500));

		$options = new FormOptions();
		$options->configureOptionsFor('bio')->renderAsTextarea();

		$this->assertSame('500', $this->one($this->draw($schema->resolve(), $options), 'textarea[name=bio]')->getAttribute('maxlength'));
	}

	/**
	 * HTML's `pattern` is a JavaScript expression anchored at both ends. A PCRE written between
	 * slashes with no flags (or only `u`) reads the same there; anything else is left to the
	 * server rather than drawn as a pattern that means something different.
	 */
	#[Test]
	#[DataProvider('patterns')]
	public function a_pattern_is_drawn_only_where_html_reads_it_the_same(string $pcre, ?string $expected): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('code')->mustMatch($pcre));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=code]');

		$this->assertSame($expected, $input->getAttribute('pattern'));
	}

	public static function patterns(): array
	{
		return [
			'slashes' => ['/^[A-Z]{3}$/', '^[A-Z]{3}$'],
			'unicode' => ['/^\p{Lu}+$/u', '^\p{Lu}+$'],
			'case-insensitive' => ['/^[a-z]+$/i', null],
			'other delimiters' => ['#^[a-z]+$#', null],
		];
	}

	#[Test]
	public function a_number_carries_its_range_and_step(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createNumberField('guests')->minValueOf(1)->maxValueOf(12)->inIncrementsOf(1));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=guests]');

		$this->assertSame('1', $input->getAttribute('min'));
		$this->assertSame('12', $input->getAttribute('max'));
		$this->assertSame('1', $input->getAttribute('step'));
	}

	/** Without a step, the scale decides how fine a number may be. */
	#[Test]
	#[DataProvider('scales')]
	public function a_numbers_scale_sets_its_step(?int $scale, string $step): void
	{
		$schema = $this->definition();
		$schema->add($schema->createNumberField('amount', $scale));

		$this->assertSame($step, $this->one($this->draw($schema->resolve()), 'input[name=amount]')->getAttribute('step'));
	}

	public static function scales(): array
	{
		return [
			'whole numbers' => [0, '1'],
			'cents' => [2, '0.01'],
			'any precision' => [null, 'any'],
		];
	}

	#[Test]
	public function a_date_carries_its_inclusive_range(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createDateField('arrival')->from('2027-01-01')->through('2027-12-31'));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=arrival]');

		$this->assertSame('2027-01-01', $input->getAttribute('min'));
		$this->assertSame('2027-12-31', $input->getAttribute('max'));
	}

	/** A day is the smallest step a date takes, so an exclusive bound is one day further in. */
	#[Test]
	public function a_dates_exclusive_bounds_become_the_days_inside_them(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createDateField('arrival')->after('2027-01-01')->until('2028-01-01'));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=arrival]');

		$this->assertSame('2027-01-02', $input->getAttribute('min'));
		$this->assertSame('2027-12-31', $input->getAttribute('max'));
	}

	#[Test]
	public function a_date_interval_of_more_than_a_day_becomes_its_step(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createDateField('weekly')->atIntervalsOf('P7D'), $schema->createDateField('daily'));

		$html = $this->draw($schema->resolve());

		$this->assertSame('7', $this->one($html, 'input[name=weekly]')->getAttribute('step'));
		$this->assertFalse($this->one($html, 'input[name=daily]')->hasAttribute('step'));
	}

	#[Test]
	public function a_time_carries_its_range_and_its_interval_in_seconds(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTimeField('start')->from('09:00')->through('17:00')->atIntervalsOf('PT15M'));

		$input = $this->one($this->draw($schema->resolve()), 'input[name=start]');

		$this->assertSame('09:00', $input->getAttribute('min'));
		$this->assertSame('17:00', $input->getAttribute('max'));
		$this->assertSame('900', $input->getAttribute('step'));
	}

	/** A minute is what a browser steps by already. */
	#[Test]
	public function a_one_minute_interval_draws_no_step(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createDateTimeField('starts_at'));

		$this->assertFalse($this->one($this->draw($schema->resolve()), 'input[name=starts_at]')->hasAttribute('step'));
	}

	#[Test]
	public function a_file_accepts_the_types_it_allows(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createFileField('cv')->allowTypes('application/pdf', 'image/png'), $schema->createFileField('any'));

		$html = $this->draw($schema->resolve());

		$this->assertSame('application/pdf,image/png', $this->one($html, 'input[name=cv]')->getAttribute('accept'));
		$this->assertFalse($this->one($html, 'input[name=any]')->hasAttribute('accept'));
	}

	/**
	 * `required` on a checkbox means "must be ticked", so it is drawn only where the box has
	 * to be accepted — a required yes/no question accepts no as an answer.
	 */
	#[Test]
	public function a_checkbox_is_required_only_when_it_has_to_be_accepted(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createBooleanField('terms')->mustBeAccepted(), $schema->createBooleanField('newsletter'));

		$html = $this->draw($schema->resolve());

		$this->assertTrue($this->one($html, 'input[name=terms]')->hasAttribute('required'));
		$this->assertFalse($this->one($html, 'input[name=newsletter]')->hasAttribute('required'));
	}

	#[Test]
	public function a_password_shows_the_tier_it_reached(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('secret')->minStrengthOf(Strength::Strong));

		$html = $this->draw($schema->resolve((object) ['secret' => 'correct horse battery staple']));

		$meter = $this->one($html, 'meter.mf-strength');
		$this->assertSame('4', $meter->getAttribute('value'));
		$this->assertSame('5', $meter->getAttribute('max'));
		$this->assertSame('paranoid', $meter->textContent);
	}

	#[Test]
	public function a_password_not_yet_given_shows_no_meter(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('secret')->minStrengthOf(Strength::Strong));

		$this->assertNone($this->draw($schema->resolve()), 'meter');
	}
}
