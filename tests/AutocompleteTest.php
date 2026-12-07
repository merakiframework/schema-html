<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Autocomplete applies to every field, not just addresses: each type emits the semantic
 * token a browser needs to autofill it, and any field can opt out.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(FormOptionResolver::class)]
#[CoversClass(FieldOptions::class)]
final class AutocompleteTest extends HtmlTestCase
{
	#[Test]
	#[DataProvider('fieldsWithTokens')]
	public function it_emits_the_semantic_token_for_a_field_type(string $method, string $expectedToken): void
	{
		$schema = $this->definition();
		$schema->add($schema->{$method}('subject'));

		$this->assertSame($expectedToken, $this->one($this->draw($schema->resolve()), '[name=subject]')->getAttribute('autocomplete'));
	}

	public static function fieldsWithTokens(): array
	{
		return [
			'email address' => ['createEmailAddressField', 'email'],
			'name' => ['createNameField', 'name'],
			'uri' => ['createUriField', 'url'],
			'password' => ['createPasswordField', 'current-password'],
		];
	}

	#[Test]
	#[DataProvider('recordPartsWithTokens')]
	public function it_emits_tokens_for_a_records_parts(string $method, string $part, string $expectedToken): void
	{
		$schema = $this->definition();
		$schema->add($method === 'createAddressField' ? $schema->createAddressField('subject', ['AU', 'NZ']) : $schema->{$method}('subject'));

		$this->assertSame($expectedToken, $this->one($this->draw($schema->resolve()), "[name=\"subject[{$part}]\"]")->getAttribute('autocomplete'));
	}

	/**
	 * A part's token says what it is within its record — a locality is `address-level2` — so
	 * it comes from the record and the part rather than from any type of its own.
	 */
	public static function recordPartsWithTokens(): array
	{
		return [
			'street line 1' => ['createAddressField', 'street][0', 'address-line1'],
			'street line 2' => ['createAddressField', 'street][1', 'address-line2'],
			'dependent locality' => ['createAddressField', 'dependent_locality', 'address-level3'],
			'locality' => ['createAddressField', 'locality', 'address-level2'],
			'subdivision' => ['createAddressField', 'subdivision', 'address-level1'],
			'postal code' => ['createAddressField', 'postal_code', 'postal-code'],
			'country' => ['createAddressField', 'country', 'country'],
			'card number' => ['createCreditCardField', 'number', 'cc-number'],
			'card name' => ['createCreditCardField', 'name', 'cc-name'],
			'card expiry' => ['createCreditCardField', 'expiry', 'cc-exp'],
			'card security code' => ['createCreditCardField', 'security_code', 'cc-csc'],
			'phone number' => ['createPhoneNumberField', 'number', 'tel'],
		];
	}

	#[Test]
	public function it_emits_nothing_for_a_field_with_no_meaningful_token(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createTextField('nickname'));

		$this->assertStringNotContainsString('autocomplete', $this->draw($schema->resolve()));
	}

	#[Test]
	public function autofill_can_be_turned_off_for_a_field(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEmailAddressField('email'));

		$options = new FormOptions();
		$options->configureOptionsFor('email')->autocomplete(false);

		$this->assertSame('off', $this->one($this->draw($schema->resolve(), $options), '[name=email]')->getAttribute('autocomplete'));
	}

	#[Test]
	public function a_token_can_be_overridden(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPasswordField('password'));

		$options = new FormOptions();
		$options->configureOptionsFor('password')->autocomplete('new-password');

		$this->assertSame('new-password', $this->one($this->draw($schema->resolve(), $options), '[name=password]')->getAttribute('autocomplete'));
	}

	#[Test]
	public function a_parts_token_can_be_overridden(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('delivery', ['AU']));

		$options = new FormOptions();
		$options->configureOptionsFor('delivery')->configureOptionsFor('postal_code')->autocomplete('shipping postal-code');

		$this->assertSame('shipping postal-code', $this->one($this->draw($schema->resolve(), $options), '[name="delivery[postal_code]"]')->getAttribute('autocomplete'));
	}

	/** `none` was never a valid value for the attribute; `off` is. */
	#[Test]
	public function a_dropdown_does_not_emit_an_invalid_autocomplete_value(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createEnumField('plan', ['free', 'pro']));

		$options = new FormOptions();
		$options->configureOptionsFor('plan')->renderAsDropdown();

		$html = $this->draw($schema->resolve(), $options);

		$this->one($html, 'select');
		$this->assertStringNotContainsString('autocomplete="none"', $html);
	}
}
