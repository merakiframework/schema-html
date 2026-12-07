<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\HtmlTestCase;
use Meraki\Schema\Html\Input;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A wizard asks for a schema one group at a time. Each step is checked on its own fields, the
 * answers so far travel with the form, and the last step hands the host everything, checked
 * as a whole.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(StepRenderer::class)]
#[CoversClass(HiddenFieldStore::class)]
#[CoversClass(SessionStore::class)]
#[CoversClass(State::class)]
#[CoversClass(Action::class)]
#[CoversClass(Result::class)]
final class WizardTest extends HtmlTestCase
{
	private function signup(): Definition
	{
		$schema = $this->definition('signup');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createEmailAddressField('email'),
			$schema->createEnumField('plan', ['free', 'pro']),
		);

		return $schema;
	}

	private function steps(): FormOptions
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name']);
		$options->group('Contact', ['email']);
		$options->group('Plan', ['plan']);

		return $options;
	}

	private function wizard(?Definition $schema = null, ?FormOptions $options = null, ?StateStore $store = null): Form
	{
		return new Form($schema ?? $this->signup(), $options ?? $this->steps(), $store ?? new HiddenFieldStore(), $this->messages());
	}

	private function stepOf(string $html): string
	{
		return $this->one($html, 'input[name="__wizard[step]"]')->getAttribute('value') ?? '';
	}

	#[Test]
	public function it_starts_on_the_first_step_alone(): void
	{
		$html = $this->wizard()->start();

		$this->one($html, '[data-name=full_name]');
		$this->assertNone($html, '[data-name=email]');
		$this->assertNone($html, '[data-name=plan]');
		$this->assertSame('0', $this->stepOf($html));
		$this->one($html, 'button[name="__wizard[action]"][value=next]');
		$this->assertNone($html, 'button[value=back]');
	}

	#[Test]
	public function the_next_step_carries_the_answers_so_far(): void
	{
		$wizard = $this->wizard();

		$result = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'));

		$this->assertFalse($result->completed);
		$this->assertSame('1', $this->stepOf($result->html));
		$this->one($result->html, '[data-name=email]');
		$this->one($result->html, 'input[type=hidden][name=full_name][value="Ada Lovelace"]');
		$this->assertNone($result->html, '[data-name=full_name]');
		$this->one($result->html, 'button[value=back][formnovalidate]');
	}

	/** Later steps are not answered yet, so only what this step asked can hold it up. */
	#[Test]
	public function a_step_is_held_up_only_by_its_own_fields(): void
	{
		$wizard = $this->wizard();

		$stuck = $wizard->handle($this->posted($wizard->start(), ['full_name' => ''], 'next'), 'en');

		$this->assertSame('0', $this->stepOf($stuck->html));
		$this->assertSame(['This name is required.'], $this->texts($stuck->html, '[data-name=full_name] .errors p'));

		$moved = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'));

		$this->assertSame('1', $this->stepOf($moved->html));
		$this->assertSame([], $this->texts($moved->html, '.errors p'));
	}

	#[Test]
	public function back_returns_to_the_previous_step_without_checking_anything(): void
	{
		$wizard = $this->wizard();
		$second = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'))->html;

		$back = $wizard->handle($this->posted($second, ['email' => 'not an email'], 'back'));

		$this->assertSame('0', $this->stepOf($back->html));
		$this->assertSame('Ada Lovelace', $this->one($back->html, 'input[name=full_name]')->getAttribute('value'));
		$this->assertSame([], $this->texts($back->html, '.errors p'));
		$this->one($back->html, 'input[type=hidden][name=email][value="not an email"]');
	}

	#[Test]
	public function the_last_step_completes_with_every_answer_shaped_for_the_core(): void
	{
		$wizard = $this->wizard();
		$html = $wizard->start();

		foreach ([['full_name' => 'Ada Lovelace'], ['email' => 'ada@example.com']] as $answers) {
			$html = $wizard->handle($this->posted($html, $answers, 'next'))->html;
		}

		$done = $wizard->handle($this->posted($html, ['plan' => 'pro'], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertNull($done->html);
		$this->assertEquals((object) ['full_name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'plan' => 'pro'], $done->data);
		$this->assertFalse($done->resolution?->anyFailed());
	}

	#[Test]
	public function the_last_step_says_submit(): void
	{
		$wizard = $this->wizard();
		$html = $wizard->start();

		foreach ([['full_name' => 'Ada Lovelace'], ['email' => 'ada@example.com']] as $answers) {
			$html = $wizard->handle($this->posted($html, $answers, 'next'))->html;
		}

		$this->one($html, 'button[name="__wizard[action]"][value=submit]');
		$this->assertNone($html, 'button[value=next]');
	}

	/** A rule runs on the answers so far, so a later step is drawn as an earlier answer left it. */
	#[Test]
	public function an_earlier_answer_decides_how_a_later_step_is_drawn(): void
	{
		$schema = $this->definition('contact');
		$method = $schema->createEnumField('contact_method', ['email', 'phone']);
		$email = $schema->createEmailAddressField('email_address');
		$schema->add($method, $email);
		$schema->addRule($schema->when($method)->notEquals('email')->then($email->makeOptional())->thenIgnore($email));

		$options = new FormOptions();
		$options->group('How', ['contact_method']);
		$options->group('Where', ['email_address']);

		$wizard = $this->wizard($schema, $options);

		$byPhone = $wizard->handle($this->posted($wizard->start(), ['contact_method' => 'phone'], 'next'))->html;
		$byEmail = $wizard->handle($this->posted($wizard->start(), ['contact_method' => 'email'], 'next'))->html;

		$this->assertFalse($this->one($byPhone, 'input[name=email_address]')->hasAttribute('required'));
		$this->assertTrue($this->one($byEmail, 'input[name=email_address]')->hasAttribute('required'));
	}

	#[Test]
	public function the_session_store_keeps_answers_out_of_the_page(): void
	{
		$storage = new InMemoryStorage();
		$wizard = $this->wizard(store: new SessionStore($storage));

		$result = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'));

		$this->assertSame('1', $this->stepOf($result->html));
		$this->assertStringNotContainsString('Ada Lovelace', $result->html);
		$this->assertSame(['full_name' => 'Ada Lovelace'], $storage->read('meraki_wizard'));
	}

	/**
	 * An unticked checkbox sends nothing, so with answers kept on the server, "sent nothing" has
	 * to mean no for a box this step drew, or a yes from an earlier visit would stick.
	 */
	#[Test]
	public function a_box_unticked_on_a_later_visit_is_no_with_the_session_store(): void
	{
		$schema = $this->definition('prefs');
		$schema->add($schema->createBooleanField('newsletter'), $schema->createNameField('full_name'));

		$options = new FormOptions();
		$options->group('Mail', ['newsletter']);
		$options->group('You', ['full_name']);

		$wizard = $this->wizard($schema, $options, new SessionStore(new InMemoryStorage()));

		$second = $wizard->handle($this->posted($wizard->start(), ['newsletter' => 'on'], 'next'))->html;
		$first = $wizard->handle($this->posted($second, [], 'back'))->html;
		$this->assertTrue($this->one($first, 'input[name=newsletter]')->hasAttribute('checked'));

		$second = $wizard->handle($this->posted($first, ['newsletter' => null], 'next'))->html;
		$done = $wizard->handle($this->posted($second, ['full_name' => 'Ada Lovelace'], 'submit'));

		$this->assertFalse($done->data?->newsletter);
	}

	#[Test]
	public function a_ticked_box_is_carried_as_yes_in_hidden_fields(): void
	{
		$schema = $this->definition('prefs');
		$schema->add($schema->createBooleanField('newsletter'), $schema->createNameField('full_name'));

		$options = new FormOptions();
		$options->group('Mail', ['newsletter']);
		$options->group('You', ['full_name']);

		$wizard = $this->wizard($schema, $options);

		$second = $wizard->handle($this->posted($wizard->start(), ['newsletter' => 'on'], 'next'))->html;
		$done = $wizard->handle($this->posted($second, ['full_name' => 'Ada Lovelace'], 'submit'));

		$this->assertTrue($done->data?->newsletter);
	}

	/** A prefill is one user's data: it is handed in with each request, never kept by the wizard. */
	#[Test]
	public function a_prefill_is_drawn_into_its_step(): void
	{
		$wizard = $this->wizard();
		$prefill = (object) ['full_name' => 'Ada Lovelace', 'email' => 'ada@example.com'];

		$first = $wizard->start($prefill);
		$this->assertSame('Ada Lovelace', $this->one($first, 'input[name=full_name]')->getAttribute('value'));

		$second = $wizard->handle($this->posted($first, [], 'next'), prefilledWith: $prefill)->html;
		$this->assertSame('ada@example.com', $this->one($second, 'input[name=email]')->getAttribute('value'));
	}

	#[Test]
	public function a_request_can_be_given_as_input(): void
	{
		$wizard = $this->wizard();

		$result = $wizard->handle(new Input($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next')));

		$this->assertSame('1', $this->stepOf($result->html));
	}

	#[Test]
	public function each_step_is_framed_by_its_group(): void
	{
		$options = $this->steps();

		$html = $this->wizard(options: $options)->start();

		$this->assertSame('Account', $this->one($html, 'fieldset.mf-group > legend')->textContent);
	}

	#[Test]
	public function a_step_can_be_drawn_in_a_dialog_whose_confirm_moves_on(): void
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name'])->asDialog(trigger: 'Start', confirm: 'Continue');
		$options->group('Contact', ['email']);
		$options->group('Plan', ['plan']);

		$html = $this->wizard(options: $options)->start();

		$this->one($html, 'dialog [data-name=full_name]');
		$this->assertSame('Continue', $this->one($html, 'dialog button[type=submit][name="__wizard[action]"][value=next]')->textContent);
		$this->assertStringContainsString('.mf-dialog', $html);
	}
}
