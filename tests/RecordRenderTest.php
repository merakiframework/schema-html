<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Field\CreditCard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * Phone numbers, money and cards are records: one value made of named parts, each part its
 * own control, submitted as `name[part]`.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(FormOptionResolver::class)]
final class RecordRenderTest extends HtmlTestCase
{
	// Phone numbers.

	#[Test]
	public function a_phone_number_from_one_country_asks_only_for_the_number(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPhoneNumberField('mobile', ['AU']));

		$html = $this->draw($schema->resolve());

		$this->one($html, 'input[type=hidden][name="mobile[country]"][value=AU]');
		$number = $this->one($html, 'input[type=tel][name="mobile[number]"][required]');
		$this->assertSame('tel', $number->getAttribute('autocomplete'));
		$this->assertSame('Mobile', $this->one($html, "label[for=\"{$number->getAttribute('id')}\"]")->textContent);
		$this->assertNone($html, 'fieldset');
	}

	#[Test]
	public function a_phone_number_from_several_countries_asks_which(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPhoneNumberField('mobile', ['AU', 'NZ']));

		$html = $this->draw($schema->resolve((object) ['mobile' => (object) ['number' => '021 123 4567', 'country' => 'NZ']]));

		$this->assertSame('Mobile', $this->one($html, 'fieldset[data-name=mobile] > legend')->textContent);
		$this->assertStringContainsString('<option value="NZ" selected>New Zealand</option>', $html);
		$this->assertSame('021 123 4567', $this->one($html, 'input[name="mobile[number]"]')->getAttribute('value'));
	}

	// Money.

	#[Test]
	public function money_in_one_currency_asks_only_for_the_amount_and_shows_the_currency(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2]));

		$html = $this->draw($schema->resolve());

		$this->one($html, 'input[type=hidden][name="price[currency]"][value=AUD]');
		$amount = $this->one($html, 'input[name="price[amount]"]');
		$this->assertSame('decimal', $amount->getAttribute('inputmode'));
		$this->assertSame('AUD', $this->one($html, '[data-name=price] .mf-affix')->textContent);
	}

	#[Test]
	public function money_in_several_currencies_asks_which(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$html = $this->draw($schema->resolve((object) ['price' => (object) ['currency' => 'NZD', 'amount' => '12.50']]));

		$this->assertStringContainsString('<option value="NZD" selected>NZD</option>', $html);
		$this->assertSame('12.50', $this->one($html, 'input[name="price[amount]"]')->getAttribute('value'));
	}

	#[Test]
	public function a_parts_options_are_configured_through_its_record(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$options = new FormOptions();
		$options->configureOptionsFor('price')->configureOptionsFor('amount')->label('How much?');
		$options->configureOptionsFor('price')->configureOptionsFor('currency')->labelOption('AUD', 'A$');

		$html = $this->draw($schema->resolve(), $options);

		$this->assertSame('How much?', $this->one($html, '[data-name="price.amount"] label')->textContent);
		$this->assertStringContainsString('<option value="AUD">A$</option>', $html);
	}

	// Half a value.

	/**
	 * Money with no amount is not money yet: the core reports the shape incomplete and names the
	 * amount, so the amount box is the one marked — not the currency somebody did choose.
	 */
	#[Test]
	public function half_of_an_amount_marks_the_part_it_is_missing(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]));

		$html = $this->draw($this->validated($schema, (object) ['price' => (object) ['currency' => 'NZD']]));

		$amount = $this->one($html, 'input[name="price[amount]"][required][aria-invalid=true]');
		$this->assertNone($html, 'select[name="price[currency]"][aria-invalid=true]');
		$this->assertSame(['Enter an amount.'], $this->texts($html, '[data-name="price.amount"] .errors p'));
		$this->assertStringContainsString((string) $this->one($html, '[data-name="price.amount"] .errors')->getAttribute('id'), (string) $amount->getAttribute('aria-describedby'));
	}

	#[Test]
	public function half_of_a_phone_number_marks_the_part_it_is_missing(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createPhoneNumberField('mobile', ['AU', 'NZ']));

		$html = $this->draw($this->validated($schema, (object) ['mobile' => (object) ['number' => '021 123 4567']]));

		$this->one($html, 'select[name="mobile[country]"][required][aria-invalid=true]');
		$this->assertNone($html, 'input[name="mobile[number]"][aria-invalid=true]');
		$this->assertSame('021 123 4567', $this->one($html, 'input[name="mobile[number]"][required]')->getAttribute('value'));
	}

	#[Test]
	public function the_parts_a_value_cannot_be_without_are_required_boxes(): void
	{
		$schema = $this->definition();
		$schema->add(
			$schema->createMoneyField('price', ['AUD' => 2, 'NZD' => 2]),
			$schema->createPhoneNumberField('mobile', ['AU', 'NZ']),
		);

		$html = $this->draw($schema->resolve());

		$this->one($html, 'select[name="price[currency]"][required]');
		$this->one($html, 'input[name="price[amount]"][required]');
		$this->one($html, 'select[name="mobile[country]"][required]');
		$this->one($html, 'input[name="mobile[number]"][required]');
	}

	// Cards.

	#[Test]
	public function a_card_asks_for_each_part_with_its_autofill_token(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCreditCardField('card'));

		$html = $this->draw($schema->resolve());

		$this->assertSame('cc-number', $this->one($html, 'input[name="card[number]"][required]')->getAttribute('autocomplete'));
		$this->assertSame('cc-exp', $this->one($html, 'input[type=month][name="card[expiry]"][required]')->getAttribute('autocomplete'));
		$this->assertSame('cc-name', $this->one($html, 'input[name="card[name]"]:not([required])')->getAttribute('autocomplete'));
		$this->assertSame('cc-csc', $this->one($html, 'input[name="card[security_code]"]:not([required])')->getAttribute('autocomplete'));
	}

	#[Test]
	public function a_card_part_the_author_makes_required_is_required(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCreditCardField('card')
			->makePartRequired(CreditCard\Part::Name)
			->makePartRequired(CreditCard\Part::SecurityCode));

		$html = $this->draw($schema->resolve());

		$this->one($html, 'input[name="card[name]"][required]');
		$this->one($html, 'input[name="card[security_code]"][required]');
	}

	/** A form taking cards where no security code is asked for does not ask for one. */
	#[Test]
	public function a_card_part_the_author_ignores_is_not_drawn(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCreditCardField('card')->ignorePart(CreditCard\Part::SecurityCode));

		$html = $this->draw($schema->resolve());

		$this->assertNone($html, '[data-name="card.security_code"]');
		$this->assertNone($html, '[name="card[security_code]"]');
		$this->one($html, 'input[name="card[name]"]');
	}

	/** The number and security code are redacted by the core, so they are typed again. */
	#[Test]
	public function a_cards_secrets_are_never_drawn_back(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createCreditCardField('card'));

		$html = $this->draw($schema->resolve((object) ['card' => (object) [
			'number' => '4111111111111111',
			'expiry' => '2030-12',
			'name' => 'Ada Lovelace',
			'security_code' => '123',
		]]));

		$this->assertStringNotContainsString('4111', $html);
		$this->assertStringNotContainsString('"123"', $html);
		$this->assertSame('2030-12', $this->one($html, 'input[name="card[expiry]"]')->getAttribute('value'));
		$this->assertSame('Ada Lovelace', $this->one($html, 'input[name="card[name]"]')->getAttribute('value'));
	}
}
