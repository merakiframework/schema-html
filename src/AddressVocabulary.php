<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use CommerceGuys\Addressing\AddressFormat\AddressFormat;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepository;
use CommerceGuys\Addressing\Country\CountryRepository;
use Meraki\Schema\Field\Address\Precision;
use Meraki\Schema\Field\Address\Requirements;

/**
 * The words and lists needed to draw an address.
 *
 * What a country calls the thing in the `subdivision` box is a presentation concern, so the
 * resolution does not carry it: this asks `commerceguys/addressing` for the terms. What a
 * country *uses* and which subdivisions it has are facts the core already answers
 * ({@see Requirements}), so those are read from there rather than rebuilt, and the two cannot
 * drift apart.
 *
 * The rule for labels, given the countries a field allows:
 *
 *  - exactly one term applies — use it, so Australia says "Suburb" and "State", Japan
 *    says "Prefecture", and the United States says "City", "State" and "ZIP Code";
 *  - none or several — use the neutral term as the label and list the alternatives as the
 *    field's hint, so allowing Australia and Canada gives "Administrative Area" hinted
 *    with "State or province".
 */
final class AddressVocabulary
{
	/**
	 * Every term libaddressinput uses, per part. These are closed sets — the whole vocabulary
	 * of the upstream data — so a missing key means the data gained a term, not that a
	 * country is unusual.
	 */
	private const TERMS = [
		'subdivision' => [
			'area' => 'Area',
			'canton' => 'Canton',
			'county' => 'County',
			'department' => 'Department',
			'district' => 'District',
			'do_si' => 'Do/Si',
			'emirate' => 'Emirate',
			'island' => 'Island',
			'parish' => 'Parish',
			'prefecture' => 'Prefecture',
			'province' => 'Province',
			'region' => 'Region',
			'state' => 'State',
		],
		'locality' => [
			'city' => 'City',
			'district' => 'District',
			'post_town' => 'Post Town',
			'suburb' => 'Suburb',
			'town_city' => 'Town/City',
		],
		'dependent_locality' => [
			'district' => 'District',
			'neighborhood' => 'Neighbourhood',
			'suburb' => 'Suburb',
			'townland' => 'Townland',
			'village_township' => 'Village/Township',
		],
		'postal_code' => [
			'eircode' => 'Eircode',
			'pin' => 'PIN Code',
			'postal' => 'Postal Code',
			'zip' => 'ZIP Code',
		],
	];

	/** Used when no single country's term applies. */
	private const NEUTRAL_TERMS = [
		'subdivision' => 'Administrative Area',
		'locality' => 'Locality',
		'dependent_locality' => 'Dependent Locality',
		'postal_code' => 'Postal Code',
	];

	/**
	 * Hints for a free-form address, where there is no country to take terms from. Kept
	 * deliberately broad, since the field really will accept anything.
	 */
	private const FREE_FORM_HINTS = [
		'subdivision' => 'State, province, region, or territory',
		'locality' => 'City, town, or suburb',
		'dependent_locality' => 'Suburb, district, or neighbourhood',
		'postal_code' => 'Postal code, ZIP code, or postcode',
	];

	/**
	 * The label for a part, or null to leave the default alone (which is what the parts that
	 * mean the same thing everywhere — the street, the country — want).
	 *
	 * @param list<string> $allowedCountries
	 */
	public function labelFor(string $part, array $allowedCountries): ?string
	{
		if (!isset(self::NEUTRAL_TERMS[$part])) {
			return null;
		}

		$terms = $this->termsFor($part, $allowedCountries);

		return count($terms) === 1 ? reset($terms) : self::NEUTRAL_TERMS[$part];
	}

	/**
	 * The hint for a part: null when the label already names the thing precisely, otherwise
	 * the alternatives the label had to generalise over.
	 *
	 * @param list<string> $allowedCountries
	 */
	public function hintFor(string $part, array $allowedCountries): ?string
	{
		if (!isset(self::NEUTRAL_TERMS[$part])) {
			return null;
		}

		$terms = $this->termsFor($part, $allowedCountries);

		// No terms with countries allowed means none of them uses this part at all (an
		// address restricted to Singapore has no subdivision), so there is nothing to hint at
		// — the renderer leaves it out. Only a free-form address gets the broad hint.
		if ($terms === []) {
			return $allowedCountries === [] ? self::FREE_FORM_HINTS[$part] ?? null : null;
		}

		return count($terms) === 1 ? null : $this->asList($terms);
	}

	/**
	 * Whether any of the allowed countries uses a part at all. Nothing uses every part:
	 * Singapore has no subdivision, Hong Kong no postal code, and most countries no dependent
	 * locality.
	 *
	 * @param list<string> $allowedCountries
	 */
	public function isUsedByAny(string $part, array $allowedCountries): bool
	{
		// A free-form address makes no claim about which parts apply, so all of them do. Every
		// address has a country, whatever it allows.
		if ($allowedCountries === [] || $part === 'country') {
			return true;
		}

		foreach ($allowedCountries as $country) {
			// What a country uses does not depend on the precision asked for; only what it
			// requires does.
			if (in_array($part, Requirements::forCountry($country, Precision::Street)->usedParts, true)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Country names for the country dropdown's option labels, so it submits `AU` while
	 * showing "Australia".
	 *
	 * @param list<string> $only the countries to name, or none for all of them
	 * @return array<string, string> code => name
	 */
	public function countryNames(array $only = []): array
	{
		$names = self::countries()->getList();

		if ($only === []) {
			return $names;
		}

		$named = [];

		foreach ($only as $code) {
			$named[$code] = $names[$code] ?? $code;
		}

		return $named;
	}

	/**
	 * Subdivision names for the subdivision dropdown, keyed by their ISO 3166-2 code — what
	 * the core takes — so it submits `AU-QLD` while showing "Queensland". Empty for a country
	 * with none on file.
	 *
	 * @return array<string, string> code => name
	 */
	public function subdivisionNames(string $country): array
	{
		return Requirements::subdivisionsIn($country);
	}

	/**
	 * Whether a postal code pattern accepts nothing but digits, and so can safely be given
	 * a numeric on-screen keyboard.
	 *
	 * Deliberately conservative: plenty of postal codes are alphanumeric (Canada's
	 * `[ABCEGHJKLMNPRSTVXY]\d…`, Ireland's eircode, the Netherlands' `\d{4} ?[A-Z]{2}`),
	 * and a numeric keyboard on those cannot type the value at all. Anything that is not
	 * obviously digits-only is treated as not numeric.
	 */
	public function postalCodeIsNumeric(string $pattern): bool
	{
		// Take out the digit class, then look for a letter. One anywhere in what remains —
		// literal, or inside a character class like `[ABCEGHJKLMNPRSTVXY]` or `[\dA-Z]` —
		// means the code can contain letters, and a numeric keyboard could not type it.
		return preg_match('/[A-Za-z]/', str_replace('\\d', '', $pattern)) !== 1;
	}

	/**
	 * The distinct terms the allowed countries use for a part. A country that does not use
	 * the part at all contributes nothing — Singapore has no subdivision, so allowing only
	 * Singapore yields no term for it.
	 *
	 * @param list<string> $allowedCountries
	 * @return array<string, string>
	 */
	private function termsFor(string $part, array $allowedCountries): array
	{
		$terms = [];

		foreach ($allowedCountries as $country) {
			$key = $this->termKeyFor($part, self::formats()->get($country));

			if ($key !== null && isset(self::TERMS[$part][$key])) {
				$terms[$key] = self::TERMS[$part][$key];
			}
		}

		return $terms;
	}

	/**
	 * libaddressinput returns the term for a part the country uses (substituting its own
	 * default when the country's entry is silent) and null for a part it does not.
	 */
	private function termKeyFor(string $part, AddressFormat $format): ?string
	{
		if (!$this->formatUses($part, $format)) {
			return null;
		}

		return match ($part) {
			'subdivision' => $format->getAdministrativeAreaType(),
			'locality' => $format->getLocalityType(),
			'dependent_locality' => $format->getDependentLocalityType(),
			'postal_code' => $format->getPostalCodeType(),
			default => null,
		};
	}

	private function formatUses(string $part, AddressFormat $format): bool
	{
		$upstream = match ($part) {
			'subdivision' => 'administrativeArea',
			'locality' => 'locality',
			'dependent_locality' => 'dependentLocality',
			'postal_code' => 'postalCode',
			default => null,
		};

		return $upstream !== null && in_array($upstream, $format->getUsedFields(), true);
	}

	/**
	 * "State", "State or province", "State, province or prefecture" — only the first term
	 * keeps its capital, since the rest are mid-sentence.
	 *
	 * @param array<string, string> $terms
	 */
	private function asList(array $terms): string
	{
		$terms = array_values($terms);
		$terms = [array_shift($terms), ...array_map(lcfirst(...), $terms)];
		$last = array_pop($terms);

		return $terms === [] ? (string) $last : implode(', ', $terms) . ' or ' . $last;
	}

	private static function formats(): AddressFormatRepository
	{
		static $repository = null;

		return $repository ??= new AddressFormatRepository();
	}

	private static function countries(): CountryRepository
	{
		static $repository = null;

		return $repository ??= new CountryRepository();
	}
}
