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
 * A wizard draws only what its steps name, so steps that leave a field out, name one the
 * schema does not have, or ask the same thing twice are refused when the wizard is built —
 * not discovered by a user stuck on a step they cannot get past.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(InvalidSteps::class)]
#[CoversClass(SecretInPage::class)]
final class StepsTest extends HtmlTestCase
{
	private function signup(): Definition
	{
		$schema = $this->definition('signup');
		$schema->add($schema->createNameField('full_name'), $schema->createEmailAddressField('email'));

		return $schema;
	}

	#[Test]
	public function a_wizard_needs_a_step(): void
	{
		$this->expectExceptionObject(InvalidSteps::none());

		new Form($this->signup(), new FormOptions(), new HiddenFieldStore());
	}

	#[Test]
	public function a_field_in_no_step_is_refused(): void
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name']);

		$this->expectExceptionObject(InvalidSteps::ungrouped(['email']));

		new Form($this->signup(), $options, new HiddenFieldStore());
	}

	#[Test]
	public function a_step_naming_a_field_the_schema_lacks_is_refused(): void
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name', 'emial']);
		$options->group('Contact', ['email']);

		$this->expectExceptionObject(InvalidSteps::unknownField('Account', 'emial'));

		new Form($this->signup(), $options, new HiddenFieldStore());
	}

	#[Test]
	public function a_field_asked_on_two_steps_is_refused(): void
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name', 'email']);
		$options->group('Contact', ['email']);

		$this->expectExceptionObject(InvalidSteps::askedTwice('email'));

		new Form($this->signup(), $options, new HiddenFieldStore());
	}

	#[Test]
	public function the_review_has_to_be_the_last_step(): void
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name']);
		$options->requireConfirmation();
		$options->group('Contact', ['email']);

		$this->expectExceptionObject(InvalidSteps::reviewNotLast());

		new Form($this->signup(), $options, new HiddenFieldStore());
	}

	/** Every answer travels in the page with these stores, so a secret would sit in a hidden input. */
	#[Test]
	public function a_secret_cannot_be_kept_in_the_page(): void
	{
		$schema = $this->signup();
		$schema->add($schema->createPasswordField('secret'));

		$options = new FormOptions();
		$options->group('Account', ['full_name', 'secret']);
		$options->group('Contact', ['email']);

		foreach ([new HiddenFieldStore(), new SignedHiddenFieldStore(new Signer('state-secret'))] as $store) {
			try {
				new Form($schema, $options, $store);
				$this->fail('A store that keeps answers in the page was accepted for a password.');
			} catch (SecretInPage $refused) {
				$this->assertEquals(SecretInPage::field('secret'), $refused);
			}
		}
	}

	#[Test]
	public function a_card_in_a_row_cannot_be_kept_in_the_page_either(): void
	{
		$schema = $this->signup();
		$schema->add($schema->createCollectionField('cards', $schema->createCreditCardField('card')));

		$options = new FormOptions();
		$options->group('Account', ['full_name', 'email']);
		$options->group('Cards', ['cards']);

		$this->expectExceptionObject(SecretInPage::field('card'));

		new Form($schema, $options, new HiddenFieldStore());
	}

	#[Test]
	public function a_secret_can_be_kept_on_the_server(): void
	{
		$schema = $this->signup();
		$schema->add($schema->createPasswordField('secret'));

		$options = new FormOptions();
		$options->group('Account', ['full_name', 'secret']);
		$options->group('Contact', ['email']);

		$html = (new Form($schema, $options, new SessionStore(new InMemoryStorage())))->start();

		$this->one($html, 'input[type=password][name=secret]');
	}

	#[Test]
	public function a_review_alone_is_not_a_step(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createNameField('full_name'));

		$options = new FormOptions();
		$options->requireConfirmation();

		$this->expectExceptionObject(InvalidSteps::none());

		new Form($schema, $options, new HiddenFieldStore());
	}
}
