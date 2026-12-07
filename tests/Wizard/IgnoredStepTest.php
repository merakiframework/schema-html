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
 * A step whose every field the rules ignored has nothing to ask, so the wizard steps over it —
 * going forward, going back, and when it starts — as 1.x skipped a group its rules hid.
 *
 * Whether a step is skipped is judged against the answers so far, so a step skipped once is
 * asked again when the answer that skipped it changes. An answer the rules ignored is dropped
 * from the answers so far as soon as it is ignored — whichever store keeps them — so it is not
 * listed on the review or handed over at the end, and switching back asks for it afresh.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(Steps::class)]
#[CoversClass(StepRenderer::class)]
#[CoversClass(Summary::class)]
#[CoversClass(SessionStore::class)]
final class IgnoredStepTest extends HtmlTestCase
{
	private function contact(): Definition
	{
		$schema = $this->definition('contact');
		$schema->add(
			$method = $schema->createEnumField('method', ['email', 'phone']),
			$schema->createTextField('notes')->makeOptional(),
			$phone = $schema->createTextField('phone'),
			$email = $schema->createEmailAddressField('email'),
		);
		$schema->addRules(
			$method->when()->equals('email')->thenIgnore($phone),
			$method->when()->equals('phone')->thenIgnore($email),
		);

		return $schema;
	}

	private function steps(): FormOptions
	{
		$options = new FormOptions();
		$options->group('How', ['method', 'notes']);
		$options->group('By phone', ['phone']);
		$options->group('By email', ['email']);

		return $options;
	}

	private function wizard(?FormOptions $options = null, ?Definition $schema = null, ?StateStore $store = null): Form
	{
		return new Form($schema ?? $this->contact(), $options ?? $this->steps(), $store ?? new HiddenFieldStore(), $this->messages());
	}

	private function stepOf(string $html): string
	{
		return $this->one($html, 'input[name="__wizard[step]"]')->getAttribute('value') ?? '';
	}

	/** @param array<string, string|null> $fill */
	private function press(Form $wizard, string $html, string $button, array $fill = []): Result
	{
		return $wizard->handle($this->posted($html, $fill, $button), 'en');
	}

	/** The page after pressing `$button`, failing the test if the wizard finished instead. */
	private function next(Form $wizard, string $html, string $button, array $fill = []): string
	{
		$result = $this->press($wizard, $html, $button, $fill);

		$this->assertFalse($result->completed, 'The wizard finished where a page was expected.');

		return $result->html ?? '';
	}

	/**
	 * By email, answered; back to How, where phone is chosen instead; then By phone, the last
	 * step left to ask.
	 */
	private function changedToPhone(Form $wizard): string
	{
		$byEmail = $this->next($wizard, $wizard->start(), 'next', ['method' => 'email']);
		$how = $this->next($wizard, $byEmail, 'back', ['email' => 'ada@example.com']);

		return $this->next($wizard, $how, 'next', ['method' => 'phone']);
	}

	#[Test]
	public function going_forward_steps_over_a_step_whose_every_field_was_ignored(): void
	{
		$wizard = $this->wizard();

		$html = $this->next($wizard, $wizard->start(), 'next', ['method' => 'email']);

		$this->assertSame('2', $this->stepOf($html));
		$this->one($html, '[data-name=email]');
		$this->assertNone($html, '[data-name=phone]');
	}

	#[Test]
	public function going_back_steps_over_it_too(): void
	{
		$wizard = $this->wizard();
		$byEmail = $this->next($wizard, $wizard->start(), 'next', ['method' => 'email']);

		$html = $this->next($wizard, $byEmail, 'back');

		$this->assertSame('0', $this->stepOf($html));
		$this->one($html, '[data-name=method]');
	}

	#[Test]
	public function the_step_is_asked_again_once_the_answer_that_skipped_it_changes(): void
	{
		$html = $this->changedToPhone($this->wizard());

		$this->assertSame('1', $this->stepOf($html));
		$this->one($html, '[data-name=phone]');
	}

	#[Test]
	public function the_last_step_left_to_ask_submits_rather_than_moving_on(): void
	{
		$html = $this->changedToPhone($this->wizard());

		$this->one($html, 'button[name="__wizard[action]"][value=submit]');
		$this->assertNone($html, 'button[value=next]');
	}

	#[Test]
	public function submitting_it_hands_over_every_answer_but_the_ignored_ones(): void
	{
		$wizard = $this->wizard();

		$result = $this->press($wizard, $this->changedToPhone($wizard), 'submit', ['phone' => '0412 345 678']);

		$this->assertTrue($result->completed);
		$this->assertSame('phone', $result->data?->method);
		$this->assertSame('0412 345 678', $result->data?->phone);
		$this->assertObjectNotHasProperty('email', $result->data);
	}

	#[Test]
	public function an_answer_is_dropped_from_the_page_once_it_is_ignored(): void
	{
		$html = $this->changedToPhone($this->wizard());

		$this->assertNone($html, 'input[type=hidden][name=email]');
	}

	#[Test]
	public function an_answer_is_dropped_from_the_session_once_it_is_ignored(): void
	{
		$storage = new InMemoryStorage();

		$this->changedToPhone($this->wizard(store: new SessionStore($storage)));
		$kept = $storage->read('meraki_wizard');

		$this->assertArrayNotHasKey('email', $kept);
		$this->assertSame('phone', $kept['method'] ?? null);
	}

	#[Test]
	public function switching_back_asks_for_it_afresh(): void
	{
		$wizard = $this->wizard();
		$how = $this->next($wizard, $this->changedToPhone($wizard), 'back');

		$byEmail = $this->next($wizard, $how, 'next', ['method' => 'email']);

		$this->assertSame('', $this->one($byEmail, 'input[name=email]')->getAttribute('value') ?? '');
	}

	#[Test]
	public function the_review_leaves_out_what_was_ignored(): void
	{
		$options = $this->steps();
		$options->requireConfirmation();
		$wizard = $this->wizard($options);

		$review = $this->next($wizard, $this->changedToPhone($wizard), 'next', ['phone' => '0412 345 678']);

		$this->assertSame(['Method', 'Phone'], $this->texts($review, '.wizard-summary dt'));
	}

	#[Test]
	public function going_back_from_the_review_lands_on_the_last_step_asked(): void
	{
		$options = new FormOptions();
		$options->group('How', ['method', 'notes']);
		$options->group('By email', ['email']);
		$options->group('By phone', ['phone']);
		$options->requireConfirmation();
		$wizard = $this->wizard($options);
		$byEmail = $this->next($wizard, $wizard->start(), 'next', ['method' => 'email']);
		$review = $this->next($wizard, $byEmail, 'next', ['email' => 'ada@example.com']);

		$html = $this->next($wizard, $review, 'back');

		$this->assertSame('1', $this->stepOf($html));
		$this->one($html, '[data-name=email]');
	}

	/** A rule that already holds with nothing answered leaves a step out from the start. */
	#[Test]
	public function a_step_ignored_before_anything_is_answered_is_not_started_on_and_offers_no_way_back(): void
	{
		$schema = $this->definition('contact');
		$schema->add(
			$phone = $schema->createTextField('phone'),
			$method = $schema->createEnumField('method', ['email', 'phone']),
		);
		$schema->addRule($method->when()->equals('phone')->elseIgnore($phone));
		$options = new FormOptions();
		$options->group('By phone', ['phone']);
		$options->group('How', ['method']);

		$html = $this->wizard($options, $schema)->start();

		$this->assertSame('1', $this->stepOf($html));
		$this->one($html, '[data-name=method]');
		$this->assertNone($html, 'button[value=back]');
	}

	/** A rule sees a prefill as it would an answer, so a returning user's saved choice counts at once. */
	#[Test]
	public function a_step_a_prefill_leaves_nothing_to_ask_is_not_started_on(): void
	{
		$options = new FormOptions();
		$options->group('By phone', ['phone']);
		$options->group('How', ['method', 'notes']);
		$options->group('By email', ['email']);

		$html = $this->wizard($options)->start((object) ['method' => 'email']);

		$this->assertSame('1', $this->stepOf($html));
		$this->assertTrue($this->one($html, 'input[name=method][value=email]')->hasAttribute('checked'));
		$this->assertNone($html, 'button[value=back]');
	}

	#[Test]
	public function the_whole_form_leaves_out_a_step_whose_every_field_was_ignored(): void
	{
		$schema = $this->definition('contact');
		$schema->add(
			$phone = $schema->createTextField('phone'),
			$notes = $schema->createTextField('notes')->makeOptional(),
			$method = $schema->createEnumField('method', ['email', 'phone']),
		);
		$schema->addRules(
			$method->when()->equals('email')->thenIgnore($phone),
			$method->when()->equals('email')->then($notes->makeRequired()),
		);
		$options = new FormOptions();
		$options->group('By phone', ['phone']);
		$options->group('Anything else', ['notes']);
		$options->group('How', ['method']);
		$wizard = $this->wizard($options, $schema);
		$notesStep = $this->next($wizard, $wizard->start(), 'next', ['phone' => '0412 345 678']);
		$how = $this->next($wizard, $notesStep, 'next');

		$html = $this->next($wizard, $how, 'submit', ['method' => 'email']);

		$this->assertSame(['Anything else', 'How'], $this->texts($html, 'fieldset.mf-group > legend'));
		$this->assertNone($html, '[data-name=phone]');
	}
}
