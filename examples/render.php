<?php
/**
 * Drawing a form from a resolution, then drawing it again from a validation result.
 *
 * Run: php examples/render.php > form.html
 */
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\FormRenderer;
use Meraki\Schema\Html\Submission;
use Meraki\Schema\Message\Mf2\Mf2Provider;

// Allowing only Australia settles the country, so the address gets a four-digit postcode, a
// dropdown of the eight states labelled "State", a "Suburb" rather than a "City", and no country
// control at all: the country is hidden, and still submitted. The phone number is one tel input
// for the same reason.
$schema = new Definition('Australia/Brisbane', 'booking');

$schema->add(
	$schema->createNameField('full_name'),
	$schema->createEmailAddressField('email_address'),
	$schema->createPhoneNumberField('phone_number', ['AU']),
	$schema->createAddressField('pickup_location', ['AU']),
	$schema->createEnumField('transmission_type', ['automatic', 'manual'])->defaultsTo('automatic'),
	$schema->createBooleanField('use_own_vehicle')->makeOptional(),
);

$options = (new FormOptions())->postTo('/bookings');

// Per-field UI tweaks. Everything else (labels, autocomplete tokens, limits, the postcode's
// pattern and numeric keyboard) comes from the resolution, so it does not need configuring.
$options->configure('transmission_type')->renderAsButtonGroup();
$options->configure('email_address')->label('Your email address');

// Messages are installed, not written. In an application the pack is the
// `meraki/schema-language-english` Composer package:
//
//     $wording = Mf2Provider::fromPackage('meraki/schema-language-english');
//
// This example writes a small one to a temporary directory so it runs from a fresh clone.
$pack = sys_get_temp_dir() . '/meraki-html-example-lang';
@mkdir($pack);
file_put_contents($pack . '/en.mfr', <<<'MFR'
	@locale = en

	shape.missing = This {$kind} is required.
	shape.unreadable = That is not a valid {$kind}.

	kind.address = address
	kind.email-address = email address
	kind.phone-number = phone number

	part.postal_code = postcode
	part.subdivision = state

	postalCodeFormat = That is not a valid {$part} for the country you chose.
	knownSubdivision = That is not a {$part} we recognise for the country you chose.
	MFR);
$wording = Mf2Provider::fromDirectory($pack);

$renderer = new FormRenderer();

echo "<!doctype html>\n<html lang=\"en\"><head><meta charset=\"utf-8\"><title>Booking</title></head><body>\n";

// A blank form is a resolution with nothing submitted.
echo "<h1>Empty form</h1>\n";
echo $renderer->render($schema->resolve(), $options), "\n";

// What a browser would post. Submission reads it against the form it came from, turning the
// strings into what the core takes: records as objects, a ticked box as true.
$posted = [
	'full_name' => 'Jane Doe',
	'email_address' => 'not-an-email',
	'phone_number' => ['country' => 'AU', 'number' => '0411 222 333'],
	'pickup_location' => [
		'street' => ['1 Queen St', '', ''],
		'locality' => 'Brisbane',
		'subdivision' => 'AU-QLD',
		'postal_code' => 'not-a-postcode',
		'country' => 'AU',
	],
	'transmission_type' => 'automatic',
];

$submission = Submission::read($posted, $schema->resolve());
$result = $schema->validate($submission->data, locale: 'en', messages: $wording);

// The result draws the same form with what was submitted filled back in and each message
// against the part that failed, not the address as a whole.
echo "<h1>After validation</h1>\n";
echo $renderer->render($result, $options), "\n";

echo "</body></html>\n";
