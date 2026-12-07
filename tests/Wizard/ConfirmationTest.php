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
 * Before the answers go anywhere, the user can be shown them; and when the check of everything
 * together fails on something an earlier step asked, the user is shown that, too.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(StepRenderer::class)]
#[CoversClass(Summary::class)]
#[CoversClass(ConfirmationOptions::class)]
#[CoversClass(FinalFailure::class)]
final class ConfirmationTest extends HtmlTestCase
{
	private function booking(): Definition
	{
		$schema = $this->definition('booking');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createAddressField('home', ['AU']),
			$schema->createMoneyField('deposit', ['AUD' => 2]),
			$schema->createEnumField('plan', ['casual', 'weekly']),
			$schema->createBooleanField('newsletter'),
			$schema->createPasswordField('secret')->makeOptional(),
		);

		return $schema;
	}

	private function reviewed(): FormOptions
	{
		$options = new FormOptions();
		$options->group('You', ['full_name', 'home', 'secret']);
		$options->group('Plan', ['deposit', 'plan', 'newsletter']);
		$options->requireConfirmation('Check your booking');
		$options->configure('plan')->labelOption('weekly', 'Every week');

		return $options;
	}

	/** Kept in the session: the booking asks for a secret, which must not travel in the page. */
	private function wizard(?Definition $schema = null, ?FormOptions $options = null): Form
	{
		return new Form($schema ?? $this->booking(), $options ?? $this->reviewed(), new SessionStore(new InMemoryStorage()), $this->messages());
	}

	private function stepOf(string $html): string
	{
		return $this->one($html, 'input[name="__wizard[step]"]')->getAttribute('value') ?? '';
	}

	/** Walks the booking to its review page. */
	private function review(Form $wizard): string
	{
		$second = $wizard->handle($this->posted($wizard->start(), [
			'full_name' => 'Ada Lovelace',
			'home[street][0]' => '1 King St',
			'home[locality]' => 'Brisbane',
			'home[subdivision]' => 'AU-QLD',
			'home[postal_code]' => '4000',
			'secret' => 'correct horse battery staple',
		], 'next'))->html;

		return $wizard->handle($this->posted($second, [
			'deposit[amount]' => '50.00',
			'plan' => 'weekly',
			'newsletter' => 'on',
		], 'next'))->html;
	}

	#[Test]
	public function the_review_lists_every_answer_by_its_label(): void
	{
		$html = $this->review($this->wizard());

		$this->assertSame('2', $this->stepOf($html));
		$this->assertSame(['Full name', 'Home', 'Deposit', 'Plan', 'Newsletter'], $this->texts($html, 'dl.wizard-summary dt'));
		$this->assertSame(
			['Ada Lovelace', '1 King St, Brisbane, Queensland 4000, Australia', 'AUD 50.00', 'Every week', 'Yes'],
			$this->texts($html, 'dl.wizard-summary dd'),
		);
		$this->assertNone($html, 'input:not([type=hidden])');
	}

	/** A secret is never written back into a page, not even to show the user what they typed. */
	#[Test]
	public function the_review_leaves_out_a_secret(): void
	{
		$html = $this->review($this->wizard());

		$this->assertStringNotContainsString('correct horse', $html);
		$this->assertNotContains('Secret', $this->texts($html, 'dl.wizard-summary dt'));
	}

	#[Test]
	public function confirming_completes(): void
	{
		$wizard = $this->wizard();

		$done = $wizard->handle($this->posted($this->review($wizard), [], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertSame('weekly', $done->data?->plan);
		$this->assertSame('Brisbane', $done->data?->home->locality);
	}

	#[Test]
	public function back_from_the_review_returns_to_the_last_step(): void
	{
		$wizard = $this->wizard();

		$back = $wizard->handle($this->posted($this->review($wizard), [], 'back'));

		$this->assertSame('1', $this->stepOf($back->html));
		$this->assertSame('50.00', $this->one($back->html, 'input[name="deposit[amount]"]')->getAttribute('value'));
	}

	#[Test]
	public function the_review_can_be_a_dialog_over_the_whole_form(): void
	{
		$options = new FormOptions();
		$options->group('You', ['full_name', 'home', 'secret']);
		$options->group('Plan', ['deposit', 'plan', 'newsletter']);
		$options->requireConfirmation()
			->asDialog(confirm: 'Book it', edit: 'Make changes')
			->heading('Ready to book?')
			->content('<p class="terms">You agree to our terms.</p>');

		$html = $this->review($this->wizard(options: $options));

		$this->one($html, 'input[name=full_name][value="Ada Lovelace"]');
		$this->one($html, 'select[name="home[subdivision]"]');
		$this->one($html, 'dialog[open] dl.wizard-summary');
		$this->assertSame('Ready to book?', $this->one($html, 'dialog .mf-dialog-heading')->textContent);
		$this->one($html, 'dialog p.terms');
		$this->assertSame('Book it', $this->one($html, 'dialog button[value=submit]')->textContent);
		$this->one($html, 'button[value=update][formnovalidate]');
	}

	/** With no JS, a rule cannot rerun as the user edits; Update redraws the review instead. */
	#[Test]
	public function update_redraws_the_review_with_the_edits_and_checks_nothing(): void
	{
		$options = new FormOptions();
		$options->group('You', ['full_name', 'home', 'secret']);
		$options->group('Plan', ['deposit', 'plan', 'newsletter']);
		$options->requireConfirmation()->asDialog();

		$wizard = $this->wizard(options: $options);

		$updated = $wizard->handle($this->posted($this->review($wizard), ['full_name' => 'Grace Hopper', 'deposit[amount]' => ''], 'update'));

		$this->assertFalse($updated->completed);
		$this->assertSame('2', $this->stepOf($updated->html));
		$this->assertContains('Grace Hopper', $this->texts($updated->html, 'dl.wizard-summary dd'));
		$this->assertSame([], $this->texts($updated->html, '.errors p'));
	}

	// When the check of everything fails on an earlier step's field.

	/**
	 * Company is asked first and is optional, until the account type chosen later turns out to
	 * be business: then the final check fails on a field two steps back.
	 */
	private function account(): Definition
	{
		$schema = $this->definition('account');
		$company = $schema->createTextField('company')->makeOptional();
		$type = $schema->createEnumField('account_type', ['personal', 'business']);
		$schema->add($company, $schema->createNameField('full_name'), $type);
		$schema->addRule($schema->when($type)->equals('business')->then($company->makeRequired()));

		return $schema;
	}

	private function accountSteps(): FormOptions
	{
		$options = new FormOptions();
		$options->group('Company', ['company']);
		$options->group('You', ['full_name']);
		$options->group('Account', ['account_type']);

		return $options;
	}

	private function failLate(Form $wizard): string
	{
		$html = $wizard->start();
		$html = $wizard->handle($this->posted($html, ['company' => ''], 'next'))->html;
		$html = $wizard->handle($this->posted($html, ['full_name' => 'Ada Lovelace'], 'next'))->html;

		return $wizard->handle($this->posted($html, ['account_type' => 'business'], 'submit'), 'en')->html;
	}

	#[Test]
	public function by_default_a_late_failure_shows_the_whole_form_with_every_message(): void
	{
		$html = $this->failLate($this->wizard($this->account(), $this->accountSteps()));

		$this->one($html, 'input[name="__wizard[whole]"][value="1"]');
		$this->one($html, 'input[name=company]');
		$this->one($html, 'input[name=full_name][value="Ada Lovelace"]');
		$this->one($html, 'input[name=account_type][value=business][checked]');
		$this->assertSame(['This value is required.'], $this->texts($html, '[data-name=company] .errors p'));
		$this->one($html, 'button[value=submit]');
		$this->one($html, 'button[value=update][formnovalidate]');
	}

	#[Test]
	public function fixing_the_whole_form_completes(): void
	{
		$wizard = $this->wizard($this->account(), $this->accountSteps());

		$done = $wizard->handle($this->posted($this->failLate($wizard), ['company' => 'Analytical Engines'], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertSame('Analytical Engines', $done->data?->company);
	}

	#[Test]
	public function a_late_failure_can_return_to_the_first_step_that_failed(): void
	{
		$options = $this->accountSteps()->onFinalFailure(FinalFailure::ReturnToFailingStep);

		$html = $this->failLate($this->wizard($this->account(), $options));

		$this->assertSame('0', $this->stepOf($html));
		$this->assertNone($html, 'input[name="__wizard[whole]"]');
		$this->assertSame(['This value is required.'], $this->texts($html, '[data-name=company] .errors p'));
		$this->assertNone($html, '[data-name=full_name]');
	}

	/** The whole form is drawn on the review's step when there is one, and shows the review's answers. */
	#[Test]
	public function a_late_failure_is_caught_before_the_review(): void
	{
		$options = $this->accountSteps();
		$options->requireConfirmation();

		$html = $this->failLate($this->wizard($this->account(), $options));

		$this->assertSame('3', $this->stepOf($html));
		$this->one($html, 'input[name="__wizard[whole]"][value="1"]');
		$this->assertSame(['This value is required.'], $this->texts($html, '[data-name=company] .errors p'));
	}
}
