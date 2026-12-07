<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\HtmlTestCase;
use Meraki\Schema\Html\Signer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Answers carried in hidden inputs can be edited by the client after the step that checked them
 * moved on. Signing the carried names and values turns any such edit into a refusal.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(SignedHiddenFieldStore::class)]
#[CoversClass(StateTampered::class)]
#[CoversClass(Form::class)]
final class SignedStateTest extends HtmlTestCase
{
	private function signup(): Definition
	{
		$schema = $this->definition('signup');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createEmailAddressField('email'),
			$schema->createEnumField('plan', ['free', 'pro']),
			$schema->createBooleanField('newsletter'),
		);

		return $schema;
	}

	private function wizard(string $secret = 'state-secret'): Form
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name', 'newsletter']);
		$options->group('Contact', ['email']);
		$options->group('Plan', ['plan']);

		return new Form($this->signup(), $options, new SignedHiddenFieldStore(new Signer($secret)));
	}

	/** The second step, carrying the first step's signed answers. */
	private function second(): string
	{
		$wizard = $this->wizard();

		return $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace', 'newsletter' => 'on'], 'next'))->html;
	}

	#[Test]
	public function carried_answers_come_with_their_names_and_a_signature(): void
	{
		$html = $this->second();

		$this->one($html, 'input[type=hidden][name=full_name][value="Ada Lovelace"]');
		$this->assertSame('["full_name","newsletter"]', $this->one($html, 'input[name="__wizard[carried]"]')->getAttribute('value'));
		$this->one($html, 'input[name="__wizard[sig]"]');
	}

	#[Test]
	public function untouched_answers_are_accepted(): void
	{
		$result = $this->wizard()->handle($this->posted($this->second(), ['email' => 'ada@example.com'], 'next'));

		$this->assertSame('2', $this->one($result->html, 'input[name="__wizard[step]"]')->getAttribute('value'));
	}

	#[Test]
	public function an_edited_answer_is_refused(): void
	{
		$this->expectException(StateTampered::class);

		$this->wizard()->handle($this->posted($this->second(), ['full_name' => 'Mallory', 'email' => 'ada@example.com'], 'next'));
	}

	#[Test]
	public function a_removed_signature_is_refused(): void
	{
		$posted = $this->posted($this->second(), ['email' => 'ada@example.com'], 'next');
		unset($posted['__wizard']['sig']);

		$this->expectException(StateTampered::class);

		$this->wizard()->handle($posted);
	}

	#[Test]
	public function an_answer_dropped_from_the_signed_list_is_refused(): void
	{
		$posted = $this->posted($this->second(), ['email' => 'ada@example.com'], 'next');
		unset($posted['full_name']);
		$posted['__wizard']['carried'] = '["newsletter"]';

		$this->expectException(StateTampered::class);

		$this->wizard()->handle($posted);
	}

	#[Test]
	public function a_field_of_this_step_claimed_as_carried_is_refused(): void
	{
		$posted = $this->posted($this->second(), ['email' => 'ada@example.com'], 'next');
		$posted['__wizard']['carried'] = '["full_name","newsletter","email"]';

		$this->expectException(StateTampered::class);

		$this->wizard()->handle($posted);
	}

	#[Test]
	public function answers_signed_with_another_secret_are_refused(): void
	{
		$this->expectException(StateTampered::class);

		$this->wizard('other-secret')->handle($this->posted($this->second(), ['email' => 'ada@example.com'], 'next'));
	}

	#[Test]
	public function the_first_step_needs_no_signature(): void
	{
		$wizard = $this->wizard();

		$result = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'));

		$this->assertFalse($result->completed);
	}

	#[Test]
	public function a_signed_wizard_completes(): void
	{
		$wizard = $this->wizard();
		$third = $wizard->handle($this->posted($this->second(), ['email' => 'ada@example.com'], 'next'))->html;

		$done = $wizard->handle($this->posted($third, ['plan' => 'pro'], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertEquals(
			(object) ['full_name' => 'Ada Lovelace', 'email' => 'ada@example.com', 'plan' => 'pro', 'newsletter' => true],
			$done->data,
		);
	}
}
