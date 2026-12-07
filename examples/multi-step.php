<?php
/**
 * A booking asked one step at a time, ending on a review drawn as a dialog over the whole form.
 *
 *     php -S localhost:8000 examples/multi-step.php
 *
 * then open http://localhost:8000/. It shows:
 *   - one group per step, the answers so far carried in hidden inputs (no session needed);
 *   - a rule: only the way the user chose to be contacted is required;
 *   - a lessons list, grown and shrunk with Add and Remove without leaving its step;
 *   - an optional note revealed with <details>, and terms that must be accepted;
 *   - a review listing every answer, in a dialog over the whole (still editable) form.
 *
 * The library writes no JavaScript. Dialogs open with the command-invoker API; the optional
 * polyfill below adds it to browsers that lack it.
 */
declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\Input;
use Meraki\Schema\Html\Wizard\Form;
use Meraki\Schema\Html\Wizard\HiddenFieldStore;
use Meraki\Schema\Message\Mf2\Mf2Provider;

function booking(): Definition
{
	$schema = new Definition('Australia/Brisbane', 'booking');
	$method = $schema->createEnumField('contact_method', ['email', 'phone']);
	$email = $schema->createEmailAddressField('email_address');
	$phone = $schema->createPhoneNumberField('phone_number', ['AU']);

	$schema->add(
		$schema->createNameField('full_name'),
		$method,
		$email,
		$phone,
		$schema->createCollectionField('lessons', $schema->createDateField('date'), $schema->createTimeField('time'))->minCountOf(1),
		$schema->createTextField('notes')->makeOptional(),
		$schema->createBooleanField('terms')->mustBeAccepted(),
	);

	// The rules run on the answers so far, so the second step is drawn as the first left it:
	// the contact the user did not choose is optional, and set aside if they fill it in anyway.
	$schema->addRules(
		$schema->when($method)->notEquals('email')->then($email->makeOptional())->thenIgnore($email),
		$schema->when($method)->notEquals('phone')->then($phone->makeOptional())->thenIgnore($phone),
	);

	return $schema;
}

function steps(): FormOptions
{
	$options = new FormOptions();

	$options->configure('contact_method')->renderAsButtonGroup()->labelOptions(['email' => 'Email', 'phone' => 'Phone']);
	$options->configure('notes')->revealInline(trigger: 'Add a note');
	$options->configure('terms')->label('I agree to the terms and conditions');

	// Every field has to be on a step; a wizard built otherwise is refused.
	$options->group('You', ['full_name', 'contact_method']);
	$options->group('How to reach you', ['email_address', 'phone_number']);
	$options->group('Your lessons', ['lessons']);
	$options->group('Anything else?', ['notes', 'terms']);
	$options->requireConfirmation('Your booking')
		->asDialog(confirm: 'Book', edit: 'Make changes')
		->heading('Ready to book?');

	return $options;
}

/**
 * In an application the pack is the `meraki/schema-language-english` Composer package:
 *
 *     Mf2Provider::fromPackage('meraki/schema-language-english');
 *
 * This writes a small one to a temporary directory so the example runs from a fresh clone.
 */
function wording(): Mf2Provider
{
	$pack = sys_get_temp_dir() . '/meraki-html-example-wizard-lang';
	@mkdir($pack);
	file_put_contents($pack . '/en.mfr', <<<'MFR'
		@locale = en

		shape.missing = This {$kind} is required.
		shape.unreadable = That is not a valid {$kind}.

		kind.Name = name
		kind.Enum = choice
		kind.EmailAddress = email address
		kind.PhoneNumber = phone number
		kind.Collection = list
		kind.Date = date
		kind.Time = time
		kind.Boolean = answer

		minCount = Add at least {$bound}.
		accepted = You have to accept this to continue.
		MFR);

	return Mf2Provider::fromDirectory($pack);
}

function page(string $body): string
{
	$style = <<<'CSS'
		body { font: 16px/1.5 system-ui, sans-serif; max-width: 34rem; margin: 3rem auto; padding: 0 1rem; }
		.field { margin: 0 0 1rem; }
		.field label { display: block; font-weight: 600; }
		input, select { font: inherit; padding: .35rem; }
		.errors p { color: #b00020; margin: .25rem 0 0; }
		.wizard-nav, .mf-dialog-actions { display: flex; gap: .5rem; margin-top: 1rem; }
		button { font: inherit; padding: .45rem 1rem; cursor: pointer; }
		.collection-item { border-left: 3px solid #ddd; padding-left: .75rem; margin-bottom: .75rem; }
		.wizard-summary dt { font-weight: 600; }
		.wizard-summary dd { margin: 0 0 .5rem; }
		CSS;

	$polyfill = '<script type="module" src="https://unpkg.com/invokers-polyfill@1.0.5/invoker.min.js"></script>';

	return '<!doctype html><html lang="en"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width, initial-scale=1">'
		. "<title>Book lessons</title><style>{$style}</style>{$polyfill}</head><body>{$body}</body></html>";
}

// The answers travel in the page here, which needs no session. A schema that asks for a
// password or a card has to keep them on the server instead: new SessionStore(new SessionStorage()).
$wizard = new Form(booking(), steps(), new HiddenFieldStore(), wording());

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
	$result = $wizard->handle(Input::fromGlobals(), 'en');

	$body = $result->completed
		? '<h1>Booked</h1><p>We received your booking:</p><pre>'
			. htmlspecialchars(json_encode($result->data, JSON_PRETTY_PRINT) ?: '', ENT_QUOTES)
			. '</pre><p><a href="?">Start again</a></p>'
		: $result->html;
} else {
	$body = $wizard->start();
}

echo page($body ?? '');
