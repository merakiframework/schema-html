<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Field\Address;
use Meraki\Schema\ValueScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(AddressVocabulary::class)]
final class AddressRenderTest extends HtmlTestCase
{
	// Labels follow the country when exactly one is allowed.

	#[Test]
	#[DataProvider('countrySpecificLabels')]
	public function it_labels_a_part_the_way_the_single_allowed_country_does(string $country, string $part, string $expected): void
	{
		$html = $this->render(['billing' => $country]);

		$this->assertSame($expected, $this->one($html, "[data-name=\"billing.{$part}\"] label")->textContent);
	}

	public static function countrySpecificLabels(): array
	{
		return [
			'Australia calls it a suburb' => ['AU', 'locality', 'Suburb'],
			'Australia calls it a state' => ['AU', 'subdivision', 'State'],
			'the United States calls it a city' => ['US', 'locality', 'City'],
			'the United States has ZIP codes' => ['US', 'postal_code', 'ZIP Code'],
			'Japan has prefectures' => ['JP', 'subdivision', 'Prefecture'],
			'Ireland has counties' => ['IE', 'subdivision', 'County'],
			'Ireland has eircodes' => ['IE', 'postal_code', 'Eircode'],
		];
	}

	/**
	 * With several countries allowed no single term is correct, so the label generalises
	 * and the hint carries the alternatives.
	 */
	#[Test]
	public function it_generalises_the_label_and_hints_the_terms_when_several_countries_are_allowed(): void
	{
		$html = $this->render(['billing' => ['AU', 'CA']]);

		$this->assertSame('Administrative Area', $this->one($html, '[data-name="billing.subdivision"] label')->textContent);
		$this->assertSame('State or province', $this->one($html, '[data-name="billing.subdivision"] .hint')->textContent);
		$this->assertFalse($this->one($html, 'input[name="billing[subdivision]"]')->hasAttribute('placeholder'));
	}

	#[Test]
	public function a_free_form_address_hints_broadly(): void
	{
		$html = $this->render(['billing' => []]);

		$this->assertSame('Administrative Area', $this->one($html, '[data-name="billing.subdivision"] label')->textContent);
		$this->assertSame('State, province, region, or territory', $this->one($html, '[data-name="billing.subdivision"] .hint')->textContent);
		$this->assertFalse($this->one($html, 'input[name="billing[subdivision]"]')->hasAttribute('placeholder'));
	}

	// The street.

	/**
	 * The street is a list of lines in the core, and one box is the simpler way to type it: a
	 * row for each line the country allows, and the browser's street-address autofill.
	 */
	#[Test]
	public function the_street_is_one_box_with_a_row_for_each_line_the_country_allows(): void
	{
		$html = $this->render(['billing' => 'AU']);

		$street = $this->one($html, 'textarea[name="billing[street]"]');
		$this->assertSame('3', $street->getAttribute('rows'));
		$this->assertSame('street-address', $street->getAttribute('autocomplete'));
		$this->assertTrue($street->hasAttribute('required'));
		$this->assertNone($html, 'input[name^="billing[street]"]');
	}

	#[Test]
	public function the_street_is_labelled_once(): void
	{
		$html = $this->render(['billing' => 'AU']);

		$this->assertSame(['Street address'], $this->texts($html, '[data-name="billing.street"] label'));
		$this->assertSame(
			$this->one($html, 'textarea[name="billing[street]"]')->getAttribute('id'),
			$this->one($html, '[data-name="billing.street"] label')->getAttribute('for'),
		);
	}

	#[Test]
	public function the_street_label_can_be_changed(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU']));
		$options = new FormOptions();
		$options->configureOptionsFor('billing')->configureOptionsFor('street')->label('Street');

		$this->assertSame(['Street'], $this->texts($this->draw($schema->resolve(), $options), '[data-name="billing.street"] label'));
	}

	#[Test]
	public function the_street_lines_given_are_drawn_back_one_to_a_row(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU']));

		$html = $this->draw($schema->resolve((object) ['billing' => (object) ['street' => ['Unit 4', '1 King St'], 'country' => 'AU']]));

		$this->assertSame("Unit 4\n1 King St", $this->one($html, 'textarea[name="billing[street]"]')->textContent);
	}

	#[Test]
	public function a_street_is_written_into_the_box_as_text_not_markup(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU']));

		$html = $this->draw($schema->resolve((object) ['billing' => (object) ['street' => ['</textarea><b>1 King St</b>'], 'country' => 'AU']]));

		$this->assertSame('</textarea><b>1 King St</b>', $this->one($html, 'textarea[name="billing[street]"]')->textContent);
		$this->assertNone($html, 'b');
	}

	#[Test]
	public function a_street_message_is_shown_beside_the_street(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU']));

		$html = $this->draw($this->validated($schema, (object) ['billing' => (object) [
			'street' => ['1', '2', '3', '4'],
			'locality' => 'Brisbane',
			'subdivision' => 'AU-QLD',
			'postal_code' => '4000',
			'country' => 'AU',
		]]));

		$street = $this->one($html, 'textarea[name="billing[street]"]');
		$this->assertSame(['An address can have 3 or fewer lines.'], $this->texts($html, '[data-name="billing.street"] .errors p'));
		$this->assertSame('true', $street->getAttribute('aria-invalid'));
		$this->assertSame($street->getAttribute('id') . '-errors', $street->getAttribute('aria-describedby'));
	}

	// How precise the address must be.

	/**
	 * The field's precision decides which of the country's parts it asks for: an area needs no
	 * street, and a state needs neither a street nor a suburb. A part it does not ask for is
	 * still drawn, since a more precise answer is accepted, but not required.
	 *
	 * @param list<string> $required
	 * @param list<string> $optional
	 */
	#[Test]
	#[DataProvider('precisions')]
	public function the_precision_the_field_asks_for_decides_which_parts_are_required(Address\Precision $precision, array $required, array $optional): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU'])->minPrecisionOf($precision));

		$html = $this->draw($schema->resolve());

		foreach ($required as $part) {
			$this->assertTrue($this->one($html, "[name=\"billing[{$part}]\"]")->hasAttribute('required'), "{$part} is required");
		}

		foreach ($optional as $part) {
			$this->assertFalse($this->one($html, "[name=\"billing[{$part}]\"]")->hasAttribute('required'), "{$part} is optional");
		}
	}

	public static function precisions(): array
	{
		return [
			'a street address' => [Address\Precision::Street, ['street', 'locality', 'subdivision', 'postal_code'], []],
			'a suburb' => [Address\Precision::Locality, ['locality', 'subdivision', 'postal_code'], ['street']],
			'a state' => [Address\Precision::Subdivision, ['subdivision'], ['street', 'locality', 'postal_code']],
		];
	}

	// Dropdowns.

	/** The core takes a subdivision as ISO 3166-2 writes it, so that is what the dropdown submits. */
	#[Test]
	public function a_single_allowed_country_draws_its_subdivisions_as_a_dropdown_of_names(): void
	{
		$html = $this->render(['billing' => 'AU']);

		$this->one($html, 'select[name="billing[subdivision]"][required]');
		$this->assertStringContainsString('<option value="AU-QLD">Queensland</option>', $html);
		$this->assertStringContainsString('<option value="AU-NSW">New South Wales</option>', $html);
	}

	#[Test]
	public function the_chosen_subdivision_is_selected(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU']));

		$html = $this->draw($schema->resolve((object) ['billing' => (object) ['subdivision' => 'AU-QLD', 'country' => 'AU']]));

		$this->assertStringContainsString('<option value="AU-QLD" selected>Queensland</option>', $html);
	}

	/**
	 * Which subdivisions are valid depends on the country chosen, so with several allowed
	 * there is no closed set to put in a dropdown.
	 */
	#[Test]
	public function several_allowed_countries_draw_the_subdivision_as_a_text_input(): void
	{
		$html = $this->render(['billing' => ['AU', 'CA']]);

		$this->one($html, 'input[type=text][name="billing[subdivision]"]');
		$this->one($html, 'select[name="billing[country]"]');
		$this->assertSame(['Please select an option', 'Australia', 'Canada'], $this->texts($html, 'select[name="billing[country]"] option'));
	}

	#[Test]
	public function a_free_form_address_offers_every_country(): void
	{
		$html = $this->render(['billing' => []]);

		$this->assertGreaterThan(200, count($this->all($html, 'select[name="billing[country]"] option')));
	}

	// A country the field has settled.

	#[Test]
	public function a_settled_country_is_submitted_but_not_asked(): void
	{
		$html = $this->render(['billing' => 'AU']);

		$this->one($html, 'input[type=hidden][name="billing[country]"][value=AU]');
		$this->assertNone($html, 'select[name="billing[country]"]');
		$this->assertNone($html, '[data-name="billing.country"]');
	}

	/**
	 * Nothing uses every part. Asking a Singaporean for a state, or a Hong Konger for a
	 * postcode, is worse than not asking.
	 */
	#[Test]
	#[DataProvider('unusedParts')]
	public function it_does_not_ask_for_a_part_no_allowed_country_uses(string|array $countries, string $part): void
	{
		$html = $this->render(['billing' => $countries]);

		$this->assertNone($html, "[data-name=\"billing.{$part}\"]");
		$this->assertNone($html, "[name=\"billing[{$part}]\"]");
	}

	public static function unusedParts(): array
	{
		return [
			'Singapore has no administrative area' => ['SG', 'subdivision'],
			'Hong Kong has no postal code' => ['HK', 'postal_code'],
			'Australia has no dependent locality' => ['AU', 'dependent_locality'],
			'neither Australia nor the United States has one' => [['AU', 'US'], 'dependent_locality'],
		];
	}

	#[Test]
	public function a_part_some_allowed_country_uses_is_asked(): void
	{
		$this->one($this->render(['billing' => ['AU', 'SG']]), '[data-name="billing.subdivision"]');
	}

	// What the author says about a part.

	/** A council area, say, which Australia's postal format has nowhere to put. */
	#[Test]
	public function a_part_the_author_asks_for_is_drawn_where_the_country_has_no_place_for_it(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU'])->makePartOptional(Address\Part::DependentLocality));

		$input = $this->one($this->draw($schema->resolve()), 'input[name="billing[dependent_locality]"]');

		$this->assertFalse($input->hasAttribute('required'));
	}

	#[Test]
	public function a_part_the_author_makes_required_is_required(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU'])->makePartRequired(Address\Part::DependentLocality));

		$this->one($this->draw($schema->resolve()), 'input[name="billing[dependent_locality]"][required]');
	}

	#[Test]
	public function a_part_the_author_makes_optional_is_not_required(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU'])->makePartOptional(Address\Part::PostalCode));

		$this->assertFalse($this->one($this->draw($schema->resolve()), 'input[name="billing[postal_code]"]')->hasAttribute('required'));
	}

	/** Whatever the country: nothing sent for it would be kept. */
	#[Test]
	#[DataProvider('partsAnAuthorCanIgnore')]
	public function a_part_the_author_ignores_is_not_drawn(Address\Part $part, string $selector): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU', 'NZ'])->ignorePart($part));

		$html = $this->draw($schema->resolve());

		$this->assertNone($html, "[data-name=\"billing.{$part->value}\"]");
		$this->assertNone($html, $selector);
	}

	public static function partsAnAuthorCanIgnore(): array
	{
		return [
			'the street' => [Address\Part::Street, '[name="billing[street]"]'],
			'the postal code' => [Address\Part::PostalCode, '[name="billing[postal_code]"]'],
			'the subdivision' => [Address\Part::Subdivision, '[name="billing[subdivision]"]'],
		];
	}

	/**
	 * A rule on the country asks for the part only there, so it is drawn once that country
	 * has been submitted.
	 */
	#[Test]
	public function a_part_a_rule_asks_for_is_drawn_once_the_rule_applies(): void
	{
		$schema = $this->definition();
		$schema->add($billing = $schema->createAddressField('billing', ['AU', 'US']));
		$schema->addRule(
			$schema->when(ValueScope::of('billing', Address\Part::Country))->equals('AU')
				->then($billing->makePartOptional(Address\Part::DependentLocality)),
		);

		$this->assertNone($this->draw($schema->resolve()), '[data-name="billing.dependent_locality"]');
		$this->one($this->draw($this->validated($schema, (object) ['billing' => (object) ['country' => 'AU']])), 'input[name="billing[dependent_locality]"]');
		$this->assertNone($this->draw($this->validated($schema, (object) ['billing' => (object) ['country' => 'US']])), '[data-name="billing.dependent_locality"]');
	}

	// Postal code input hints.

	#[Test]
	public function it_hints_the_postal_code_format_for_a_single_allowed_country(): void
	{
		$input = $this->one($this->render(['billing' => 'AU']), 'input[name="billing[postal_code]"]');

		$this->assertSame('\d{4}', $input->getAttribute('pattern'));
		$this->assertSame('numeric', $input->getAttribute('inputmode'));
	}

	/**
	 * A numeric keyboard cannot type a letter, so it must only appear where the postal code
	 * really is digits-only.
	 */
	#[Test]
	#[DataProvider('countriesWithAlphanumericPostalCodes')]
	public function it_does_not_ask_for_a_numeric_keyboard_where_postal_codes_contain_letters(string $country): void
	{
		$this->assertStringNotContainsString('inputmode="numeric"', $this->render(['billing' => $country]));
	}

	public static function countriesWithAlphanumericPostalCodes(): array
	{
		return [['CA'], ['IE'], ['NL'], ['GB']];
	}

	/** With several countries allowed we cannot know whose format applies yet. */
	#[Test]
	public function it_hints_no_postal_code_format_when_several_countries_are_allowed(): void
	{
		$this->assertFalse($this->one($this->render(['billing' => ['AU', 'CA']]), 'input[name="billing[postal_code]"]')->hasAttribute('pattern'));
	}

	/** Once a country has been submitted, the resolution's bounds are that country's. */
	#[Test]
	public function after_a_country_is_submitted_its_rules_are_drawn(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU', 'NZ']));

		$html = $this->draw($this->validated($schema, (object) ['billing' => (object) ['country' => 'AU']]));

		$this->assertSame('\d{4}', $this->one($html, 'input[name="billing[postal_code]"]')->getAttribute('pattern'));
		$this->assertNone($html, '[data-name="billing.dependent_locality"]');
		$this->assertStringContainsString('<option value="AU" selected>Australia</option>', $html);
	}

	// Requiredness.

	#[Test]
	public function the_parts_a_country_requires_are_required(): void
	{
		$html = $this->render(['billing' => 'AU']);

		$this->assertTrue($this->one($html, 'input[name="billing[locality]"]')->hasAttribute('required'));
		$this->assertTrue($this->one($html, 'input[name="billing[postal_code]"]')->hasAttribute('required'));
	}

	/** An optional address may be left out whole, so none of its parts is required to fill in. */
	#[Test]
	public function no_part_of_an_optional_address_is_required(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU'])->makeOptional());

		$this->assertNone($this->draw($schema->resolve()), '[required]');
	}

	// Messages.

	#[Test]
	public function a_postal_code_message_is_shown_beside_the_postal_code(): void
	{
		$schema = $this->definition();
		$schema->add($schema->createAddressField('billing', ['AU']));

		$html = $this->draw($this->validated($schema, (object) ['billing' => (object) [
			'street' => ['1 King St'],
			'locality' => 'Brisbane',
			'subdivision' => 'AU-QLD',
			'postal_code' => '40',
			'country' => 'AU',
		]]));

		$this->assertSame(['That is not a valid postal code for the country you chose.'], $this->texts($html, '[data-name="billing.postal_code"] .errors p'));
		$this->assertSame('true', $this->one($html, 'input[name="billing[postal_code]"]')->getAttribute('aria-invalid'));
		$this->assertSame('Brisbane', $this->one($html, 'input[name="billing[locality]"]')->getAttribute('value'));
	}

	/** @param array<string, string|list<string>> $addressFields name => allowed countries */
	private function render(array $addressFields): string
	{
		$schema = $this->definition('checkout');

		foreach ($addressFields as $name => $countries) {
			$schema->add($schema->createAddressField($name, is_array($countries) ? $countries : [$countries]));
		}

		return $this->draw($schema->resolve());
	}
}
