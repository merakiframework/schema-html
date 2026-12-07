<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Definition;
use Meraki\Schema\Html\Csrf\SynchroniserToken;
use Meraki\Schema\Html\Csrf\TokenMismatch;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\HtmlTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Unlike a single-page form, the wizard has a request side, so it verifies the token itself —
 * before the submission reaches the store, the schema or the host.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(HiddenFieldStore::class)]
final class CsrfStepTest extends HtmlTestCase
{
	private SynchroniserToken $tokens;

	protected function setUp(): void
	{
		$this->tokens = new SynchroniserToken(new InMemoryStorage());
	}

	private function signup(): Definition
	{
		$schema = $this->definition('signup');
		$schema->add($schema->createNameField('full_name'), $schema->createEmailAddressField('email'));

		return $schema;
	}

	private function wizard(bool $protected = true): Form
	{
		$options = new FormOptions();
		$options->group('Account', ['full_name']);
		$options->group('Contact', ['email']);

		if ($protected) {
			$options->withCsrfProtection($this->tokens);
		}

		return new Form($this->signup(), $options, new HiddenFieldStore());
	}

	#[Test]
	public function every_step_carries_the_token(): void
	{
		$wizard = $this->wizard();
		$first = $wizard->start();
		$second = $wizard->handle($this->posted($first, ['full_name' => 'Ada Lovelace'], 'next'))->html;

		foreach ([$first, $second] as $html) {
			$this->assertSame([$this->tokens->issue()], array_map(
				static fn($input): string => $input->getAttribute('value') ?? '',
				$this->all($html, 'input[name=_token]'),
			));
		}
	}

	#[Test]
	public function a_step_with_a_wrong_token_is_refused(): void
	{
		$wizard = $this->wizard();

		$this->expectException(TokenMismatch::class);

		$wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace', '_token' => 'forged'], 'next'));
	}

	#[Test]
	public function a_step_with_no_token_is_refused(): void
	{
		$this->expectException(TokenMismatch::class);

		$this->wizard()->handle(['full_name' => 'Ada Lovelace', '__wizard' => ['step' => '0', 'action' => 'next']]);
	}

	#[Test]
	public function the_token_is_neither_carried_nor_handed_over(): void
	{
		$wizard = $this->wizard();
		$second = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'))->html;

		$done = $wizard->handle($this->posted($second, ['email' => 'ada@example.com'], 'submit'));

		$this->assertTrue($done->completed);
		$this->assertEquals((object) ['full_name' => 'Ada Lovelace', 'email' => 'ada@example.com'], $done->data);
	}

	#[Test]
	public function an_unprotected_wizard_asks_for_no_token(): void
	{
		$wizard = $this->wizard(protected: false);

		$this->assertNone($wizard->start(), 'input[name=_token]');
		$this->assertFalse($wizard->handle(['full_name' => 'Ada Lovelace', '__wizard' => ['step' => '0', 'action' => 'next']])->completed);
	}
}
