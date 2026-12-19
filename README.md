# meraki/schema-html

Draw an HTML form from a [`meraki/schema`](https://github.com/merakiframework/schema)
resolution.

The core says what a form *is* after rules have run: which fields apply, which are
required, what limits each has, what was submitted and what failed. This library
draws that as HTML and reads the browser's submission back. It decides nothing about
the data: every limit, every requirement and every message comes from the resolution.

It draws a form on one page, or one group at a time as a wizard ending on a review.

> **1.0 requires `meraki/schema` 2.0**, a breaking rewrite of the core; see
> [Upgrading from 0.x](#upgrading-from-0x). This library's 0.x releases work only with the
> core's 1.x, which should not be used.

## Usage

```php
use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\FormRenderer;
use Meraki\Schema\Html\Input;
use Meraki\Schema\Html\Submission;

$schema = new Definition('Australia/Brisbane', 'signup');
$schema->add(
    $schema->createNameField('full_name'),
    $schema->createEmailAddressField('email'),
    $schema->createBooleanField('subscribe')->makeOptional(),
);

$options = (new FormOptions())->postTo('/signup');
$options->configure('email')->label('Your email address');

$renderer = new FormRenderer();

// A blank form is a resolution with nothing submitted.
echo $renderer->render($schema->resolve(), $options);
```

On the way back, read the request against the form it came from, validate it, and draw
the result. The same form comes back with what was submitted filled in and each message
against the field, or the part of a field, that failed:

```php
$submission = Submission::read(Input::fromGlobals(), $schema->resolve());
$result = $schema->validate($submission->data, locale: 'en', messages: $wording);

if ($result->anyFailed()) {
    echo $renderer->render($result, $options);
} else {
    save($submission->withoutIgnored($result)->data);   // less anything a rule ignored
}
```

### What `render()` takes

A `SchemaValidationResult`, the resolution document it serialises to
(`json_decode(json_encode($result), true)`), or a `View\Form` already read from either.
The document is the contract, so a form can be drawn from a resolution produced
somewhere else (another process, another language's implementation of the core) without
the definition that produced it. A document with the wrong `$schema` is refused with
`View\UnreadableResolution`.

`View\Form`, `View\Field`, `View\Constraint`, `View\Messages` and `View\Row` are the typed
read model the renderer works from. They are public, so a host can draw something this
library does not.

### Rules

Rules run in the core, on the server. A rule that makes a field optional or narrows its
limits shows in the form the next time it is drawn, which is after the next submission.
Nothing runs in the browser.

A rule that ignores a field (`thenIgnore()`) takes it out of the form. The field is not
drawn, and neither is a group whose every field was ignored. In a collection each row
draws only the fields its own rules left in. Nothing is asked of an ignored field, so
hiding it never hides something the user has to fix. The browser may still send a value
for it, if the field was drawn before the answer that ignores it. The core judges that
value on nothing, and `Submission::withoutIgnored($result)` leaves it out of what you
save. A field a rule only made optional is still drawn.

## What comes from the resolution

The form is drawn from what each field's entry says *after* rules ran, never from the
definition alone:

| From the resolution | Drawn as |
|---|---|
| a field that is not optional | `required` |
| `minLength` / `maxLength` | `minlength` (only above 0) / `maxlength` |
| a text field's `pattern` | `pattern`, when it is a plain `/…/` or `/…/u` expression |
| a number's `minValue`, `maxValue`, `step`, `scale` | `min`, `max`, `step` (`1` for scale 0, `0.01` for 2, `any` with none) |
| a date, time or slot's range and interval | `min`, `max`, `step` |
| a boolean that must be accepted | `required` on the checkbox (otherwise never) |
| a file's `allowedTypes` | `accept` |
| a password's strength tier | `<meter class="mf-strength">` (the secret itself is never echoed) |
| a part that is required (`parts`) | `required` on that part, only when the field is required too |
| a part an incomplete value arrived without (`missingParts`) | `aria-invalid` on that part, beside the message about it |
| a part that is ignored (`parts`) | left out |
| a single allowed country or currency | settled: hidden, and still submitted |
| a field a rule ignored (`ignored`) | not drawn; nor is a group or step whose every field was ignored |
| messages, whole or per part | `<div class="errors">` beside the field or part, with `aria-invalid` and `aria-describedby` |

What was submitted is filled back in, except a password, a card number and a security
code, which the resolution never carries.

A field is labelled with its name as a sentence: `emergency_contact` is "Emergency
contact" and `emailAddress` is "Email address", whatever its type. A word in capitals stays
one: `businessABN` is "Business ABN". `configure($name)->label()` replaces it.

### Messages

This library holds no wording. Messages are whatever the core produced, so give
`validate()` a provider and a locale:

```php
use Meraki\Schema\Message\Mf2\Mf2Provider;

$wording = Mf2Provider::fromPackage('meraki/schema-language-english');
$result = $schema->validate($submission->data, locale: 'en-AU', messages: $wording);
```

Without one, each field that failed is still marked `aria-invalid`, with no sentences
beside it.

## Form options

`FormOptions` is a fluent builder producing the array the renderer consumes:

- `postTo($url)`, `putTo($url)`, `getFrom($url)`: the form's method and action. A
  method other than GET or POST is sent as POST with a hidden `_method`.
- `withCsrfProtection($provider)`: see below.
- `group($title, $fieldNames)` with `asSinglePage()`, `asAccordion()` or `asDialogs()`:
  fields drawn together in a fieldset, a `<details>` or a `<dialog>`. Fields no group
  names are drawn after the groups.
- `withoutDefaultStyles()`: leave out the small default dialog stylesheet and style
  `.mf-dialog` yourself.
- `requireConfirmation($title)` and `onFinalFailure()`: a wizard's review, and what it
  shows when the last check fails. See [Wizards](#wizards).
- `configure($name)` (or `configureOptionsFor($name)`) returns `FieldOptions`:
  `label()`, `hint()`, `placeholder()`, `renderAs(Renderer)`, `renderAsDropdown()`,
  `renderAsRadioGroup()`, `renderAsButtonGroup()`, `renderAsSelect()`,
  `renderAsTextarea()`, `allowAddingOptions()`, `readonly()`, `disabled()`, `hidden()`,
  `autocomplete()`, `labelOption($value, $label)` / `labelOptions()` (enum),
  `revealInline()`, `revealWithPopup()`, `revealWithDialog()`, `inheritInNewItems()`
  (collection), and `configureFor($part)` for a part of a record.

`Renderer::validFor($field)` lists the renderers a field's type allows.

### Hints and placeholders

A **hint** is text the user reads while answering: what to enter, in what form, or why it
is asked. It is drawn between the label and the control, and the control names it in
`aria-describedby`, so a screen reader reads it with the control:

```php
$options->configure('duration')->hint('An ISO 8601 duration, such as PT1H30M for 1½ hours');
```

```html
<div class="field" data-type="duration" data-name="duration">
  <label for="…">Duration</label>
  <p class="hint" id="…-hint">An ISO 8601 duration, such as PT1H30M for 1½ hours</p>
  <input type="text" id="…" name="duration" aria-describedby="…-hint" …>
  <div class="errors" id="…-errors"></div>
</div>
```

- A field drawn as a group (radios, a record, a collection) has its hint after its
  `<legend>`. Each radio is described by it; a record's or a collection's fieldset is.
- A checkbox's hint follows its label.
- A part of a record has its own hint: `configure('home')->configureFor('postal_code')->hint(…)`.
  An address part whose label had to generalise over several countries gets one already
  (see [Addresses](#addresses)).
- A record asked for as one box (a phone number in one country, money in one currency)
  shows the field's hint beside that box.
- When the field has failed, the control is described by its hint, then its messages.
- A hint is plain text, escaped. Style it with `.field .hint`.

A **placeholder** is text inside the empty control. It disappears once the user types, so
keep it to an example of the answer:

```php
$options->configure('phone')->placeholder('0412 345 678');
$options->configure('plan')->renderAsDropdown()->placeholder('Choose a plan');
```

It is the `placeholder` attribute on inputs and text areas, and the unchoosable first
option of a dropdown, which reads "Please select an option" unless you give one.

Until 1.1.0 `hint()` set the placeholder. If you used it for an example of the answer,
call `placeholder()` instead; if you used it to explain the field, it is now shown where
the user can read it while answering.

### Autocomplete

Every field emits the `autocomplete` token a browser needs to fill it in: `email` for
an email address, `tel` for a phone number, `cc-number` and `street-address` for those
parts of a card or address, or nothing where no token means anything.

`autocomplete(false)` emits `autocomplete="off"` for anything a browser should not
remember; a token string replaces the default outright:

```php
$options->configure('password')->autocomplete('new-password');
$options->configure('one_time_code')->autocomplete(false);
```

## Records

An address, a phone number, an amount of money and a card are records: one field with
parts, drawn as a `<fieldset>` with a control per part and submitted as `name[part]`.
A phone number or an amount of money whose field allows exactly one country or currency
is drawn as one control: one `tel` input, or one amount input with the currency beside
it.

### Addresses

What a country calls the thing in the `subdivision` box is presentation, so the
resolution does not carry it. `AddressVocabulary` asks `commerceguys/addressing`, and
asks the core which parts a country uses, so the two cannot disagree.

- **Labels follow the country** when exactly one is allowed: Australia gets "Suburb"
  and "State", Japan "Prefecture", the US "City" and "ZIP Code". With several allowed,
  the label is neutral ("Administrative Area") and the part's hint, shown under it, lists
  the alternatives ("State or province").
- **Dropdowns show names and submit codes**: "Queensland" for `AU-QLD`, "Australia" for
  `AU`. The subdivision is a dropdown only when the country is settled; otherwise which
  subdivisions are valid depends on the country chosen, so it stays a text input and the
  core checks it.
- **Each part is drawn as the resolution's `parts` says**: required, optional, or
  ignored and left out. Singapore has no subdivision and Hong Kong no postal code, so
  those are ignored there; an author who asks for a part the country has no place for,
  such as a council area in Australia, gets it drawn. While the country is still one of
  several the core cannot say, so a part is asked for, and not required, where any
  allowed country uses it. Once a country has been submitted the resolution speaks for
  that country.
- **How precise the address must be is part of that.** A field that asks only for a
  suburb (`minPrecisionOf(Address\Precision::Locality)`) still draws the street, since a
  street is still accepted, but does not require it; one that asks for a state requires
  neither the street nor the suburb. Set it on the field and the form follows.
- **The street is one box**, a `<textarea name="…[street]">` with a row for each of the
  `streetLineLimit` lines the country allows (3 by default), labelled "Street address",
  with the `street-address` autofill token. `Submission` splits it back into its lines.
  1.0.0 and 1.0.1 drew an input per line by mistake; `Submission` still reads that form,
  so a page they drew still submits.
- **`pattern` and `inputmode`** come from the postal code format for the country.
  `inputmode="numeric"` is set only where the code really is digits: a numeric keyboard
  cannot type Canada's `K1A 0B1` or an Irish eircode.

## Collections

A collection is drawn as one row per item, each with a Remove button, then a blank row
and an Add button. Rows are named `name[key][field]`, with the core's row keys; a new
row gets the first free `rowN`.

Both buttons submit the form. `Submission` applies a Remove, and says when the user
changed a collection rather than submitting, so the form can be drawn again without
covering the half-finished rest of it in messages:

```php
$result = $submission->changesACollection()
    ? $schema->resolve($submission->data)
    : $schema->validate($submission->data, locale: 'en', messages: $wording);

echo $renderer->render($result, $options);
```

`inheritInNewItems('notes')` starts the blank row with the first row's notes. A blank
row is otherwise dropped because nothing is in it, and an inherited value would stop
that, so the form also says which of its values were inherited. Unless the user pressed
Add or filled in something of their own, `Submission` drops the row.

## Wizards

`Wizard\Form` asks a schema one group at a time. Each group is a step, in order:

```php
use Meraki\Schema\Html\Wizard;

$options = new FormOptions();
$options->group('You', ['full_name', 'email']);
$options->group('Your plan', ['plan', 'newsletter']);
$options->requireConfirmation('Check your answers');

$wizard = new Wizard\Form($schema, $options, new Wizard\HiddenFieldStore(), $wording);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo $wizard->start();
} else {
    $result = $wizard->handle(Input::fromGlobals(), 'en');

    if ($result->completed) {
        save($result->data);       // every answer, shaped for the core, checked as a whole
    } else {
        echo $result->html;        // the next step, this one with its messages, or the review
    }
}
```

- **Every field is on exactly one step.** A field on no step, on two, or one the schema
  lacks is refused with `Wizard\InvalidSteps` when the wizard is built, not found by a
  user stuck on a step.
- **A step is held up only by its own fields.** Each request is checked against the
  whole schema, so a rule sees every answer so far, but later steps are not answered
  yet. A later step is drawn as the earlier answers left it.
- **Back and Update check nothing.** Add and Remove in a collection stay on the step.
- **A step whose every field a rule ignored is skipped**, going forward, going back, and
  at the start. It is judged against the answers so far, so the step is asked again
  once the answer that ignored its fields changes. The last step left to ask shows
  Submit (or leads to the review), and the first shows no Back.
- **An ignored answer is dropped** from the answers so far as soon as a rule ignores it,
  in the page or on the server. It is never on the review or in `$result->data`, and
  switching back asks for it afresh.
- **The last step checks everything together.** That can fail on an earlier step's
  field, when a later answer switched a rule on. By default the whole form is drawn with
  every message (on the review's step, when there is one).
  `onFinalFailure(Wizard\FinalFailure::ReturnToFailingStep)` goes back to the first
  step that failed instead.
- **The review** lists every answer under its label: choices by their labels, an
  address on one line with its region and country named, an amount after its currency.
  Passwords are left out. `requireConfirmation()->asDialog()` puts the list in a dialog
  over the whole form, still editable, with Update to redraw it after a change.
- **Messages** use the provider given to the constructor and the locale given to
  `handle()`. With no locale there are no messages, as with `validate()`.
- **A prefill** is one user's data, so the wizard never keeps it. Pass it to `start()`
  and to every `handle()`. Rules see it as they would an answer, so a step a prefilled
  choice leaves nothing to ask is skipped from the start.
- **CSRF** works as on one page, but `handle()` verifies the token itself.

### Where the answers are kept

A store keeps the answers between requests, exactly as the browser sent them:

- **`HiddenFieldStore`** carries them in the page as hidden inputs. It needs no session,
  but anyone with the page can read them.
- **`SignedHiddenFieldStore`** does the same and signs them, so an earlier step's
  answers cannot be edited on a later one (`Wizard\StateTampered`). They are still
  readable.
- **`SessionStore`** keeps them in a `Storage` (`SessionStorage` for `$_SESSION`), and
  only the step number travels in the page.

A wizard whose schema asks for a password or a card refuses either hidden-field store
with `Wizard\SecretInPage`, because the secret would sit in a hidden input on every page
after the step that asked for it. Use `SessionStore` for those.

An upload that never arrived is never carried: the step that asks for the file draws its
input again.

## Drawing a type your own way

Each type is drawn by a `Control`, and `FieldDrawer` picks one by type. Pass your own,
keyed by type, to draw a type this library does not know or a known one another way:

```php
use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\FieldDrawer;

final readonly class SignatureControl implements Control
{
    public function __construct(private Control\Markup $markup = new Control\Markup()) {}

    public function draw(View\Field $field, object $options, Control\Drawing $drawing): Element
    {
        $input = new Element('input', ['type' => 'text', 'name' => $options->input_name, 'id' => $options->id]);
        $this->markup->applyFieldAttributes($input, $field, $options);

        // The wrapper adds the field's messages. The label, then the hint (null when there is
        // none, and left out), go in before the input; applyFieldAttributes() pointed the
        // input's aria-describedby at the hint.
        return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $input);
    }
}

$fields = new FieldDrawer(['signature' => new SignatureControl()]);
$renderer = new FormRenderer($fields);
$steps = new Wizard\StepRenderer($fields);
```

`Control\Markup` holds the shared pieces (the field's wrapper, label, hint, placeholder,
messages, and the `required`, length and ARIA attributes) so a custom control draws them the same way the
built-in ones do.

## Request input

`Input` normalises request data, smoothing over PHP's quirks:

- a present but unfilled field arrives as `''` and becomes `null` (presence is still
  recoverable with `has()`);
- a ticked checkbox submits `'on'` and becomes `true`;
- uploaded files are merged in by input name as `{ name, type, size }`, where `type` is
  the one the file's bytes show (see [An upload's type](#an-uploads-type));
- nested names like `price[amount]` are reachable with chained `get()`, `ArrayAccess`
  or object access.

```php
use Meraki\Schema\Html\Input;

$input = Input::fromGlobals();                 // $_POST + $_FILES
$input = Input::fromPsrRequest($request);      // PSR-7 parsed body + uploads
$input = new Input([...]);                     // already-merged array (tests)
```

### An upload's type

An upload's `type` is read from its bytes with PHP's `fileinfo`, never taken from what the
browser said. The browser's claim is whatever the sender wrote, so a page saved as
`photo.png` would otherwise pass `allowTypes('image/png')`. Read from its bytes it is
`text/html` or `image/svg+xml`, and the field refuses it.

- `fromGlobals()` reads the file PHP stored the upload in (`tmp_name`).
- `fromPsrRequest()` reads the file behind the upload's stream when there is one, as a
  server's uploads have. A stream held only in memory has its first 64 KiB read and is
  put back where it was, so your code still saves the whole file.
- An upload whose bytes cannot be read (its file is gone, it was already moved, or its
  stream cannot be put back after reading) is `Input::UNKNOWN_TYPE`,
  `application/octet-stream`, which no type list accepts unless it names it.

The client's name for the file is still passed on as `name`. Do not use its extension to
decide how to serve the file: save it under a name of your own, with the extension the
type says.

### When an upload fails

An upload that never arrived is not passed on as file details, because a partial
upload's name, type and size look fine and it would pass. What happens depends on who
can fix it:

| PHP's error | What `Input` does | What the user sees |
|---|---|---|
| `UPLOAD_ERR_NO_FILE` | leaves the field out | "required", if it is |
| `UPLOAD_ERR_INI_SIZE`, `UPLOAD_ERR_FORM_SIZE` | hands on `Unreceived::oversized()` | the pack's `file.shape.oversized` |
| `UPLOAD_ERR_PARTIAL` | hands on `Unreceived::interrupted()` | the pack's `file.shape.interrupted` |
| `UPLOAD_ERR_NO_TMP_DIR`, `CANT_WRITE`, `EXTENSION` | raises `UploadFailed` | your server error page |

Either kind of `Unreceived` fails the field, even an optional one, because the user did
send something. The last row is the server's fault rather than the user's: every upload
fails until it is fixed, so let `UploadFailed` reach your error handler and be logged.
`$e->field` names the input and `$e->error` is PHP's code.

This decides what the user is told. It does not move a file: check `UPLOAD_ERR_OK` (or
`UploadedFileInterface::getError()`) yourself before you do.

`Submission::read($input, $form)` then turns it into what `validate()` takes, reading
it against the form so it knows what shape each field takes:

- a record becomes an object of the parts filled in, and a record with nothing but its
  settled parts was left out;
- an address's spacing is tidied, since spacing is how a part looks and not what it
  says: runs of spaces, tabs and no-break spaces become one space, the ends are trimmed,
  and a part left with nothing in it is left out, because the core reads an empty part
  as unreadable. Its street becomes a line for each line typed, without blank ones. A
  street sent a line to an input (`…[street][0]`, `…[street][1]`), as a wizard carries
  it between steps, is read and tidied the same way;
- a collection becomes its rows keyed by row key, without the blank one;
- a checkbox the form drew that sent nothing is `false`;
- anything the form did not draw (a CSRF token, `_method`, a field someone added in
  devtools) is not passed on.

A value of the wrong shape is passed on for the core to refuse, so the user hears the
core's message about it.

## CSRF protection

Off by default. `withCsrfProtection()` draws a hidden token into the form (never into a
GET form, where it would end up in the URL):

```php
use Meraki\Schema\Html\Csrf\SynchroniserToken;
use Meraki\Schema\Html\Wizard\SessionStorage;

session_start();

$options = (new FormOptions())
    ->postTo('/signup')
    ->withCsrfProtection(new SynchroniserToken(new SessionStorage()));
```

Two providers ship with the library:

- **`SynchroniserToken`**: a random token held in `Storage` and mirrored into the form.
  Use it whenever you have a session. `issue()` is idempotent, so drawing the form again
  never invalidates a token another tab is holding; call `rotate()` after a login or
  other privilege change.
- **`SignedToken`**: an expiring HMAC-signed token verified by recomputing the
  signature, so nothing is stored server-side.

  ```php
  new SignedToken(new Signer($secret), binding: session_id(), ttl: 7200);
  ```

  The `binding` is required, and it is what makes the token CSRF protection rather than
  a formality: it must be a per-visitor value an attacker can neither read nor set
  (`session_id()`, or a random value in a `SameSite=Lax`, `HttpOnly` cookie). Without
  one, every visitor gets a validly signed token and an attacker simply uses their own.

Hosts that already have CSRF machinery should implement `Csrf\TokenProvider` over it and
pass that instead.

**Verifying** is the host's job, before anything else touches the request:

```php
$options->csrf?->verify($_POST);          // throws Csrf\TokenMismatch
$submission = Submission::read(Input::fromGlobals(), $schema->resolve());
```

`TokenMismatch` is an exception rather than a validation failure because it is not
user-correctable: answer 403 (or 419), don't draw the form again.

## Upgrading from 0.x

- `render()` takes a resolution (`$schema->resolve()` or a validation result), not a
  schema plus an optional result.
- `ValidationMessages` and `ValidationMessageProvider` are gone. Messages come from the
  core's message provider, through the resolution.
- Rule behaviours (`ConditionUiBehaviour`, `HideOptionalFieldsResolvedByRules`) are
  gone. Rules run in the core and the form shows what they decided.
- Fields are keyed by the core's 2.0 type and part names: `subdivision` rather than
  `administrative_area`, `street` lines rather than `line1`/`line2`, and ISO 3166-2
  subdivision codes.
- Pass `Submission::read(...)->data` to `validate()`, not `Input::toArray()`.
- Fields no group names are now drawn; 0.x left them out.
- An enum's option labels are escaped; 0.x wrote them into the page as raw HTML.
- A field is labelled with its name. 0.x labelled some types by type ("Full Name",
  "Phone Number").
- `registerFieldRenderer()` is gone. Pass controls to `new FieldDrawer([...])`.
- `Wizard\Form::handle()` takes the locale (and any prefill) per request. Its `Result`
  has `data` as the core takes it (a `stdClass`, records as objects, a ticked box as
  `true`) and the passing `resolution`.
- A wizard refuses steps that leave a field out (0.x drew it on no step), and refuses a
  hidden-field store for a schema with a password or a card.
- A field is hidden when a rule ignored it (`thenIgnore()`), not when a rule made it
  optional as `HideOptionalFieldsResolvedByRules` did. A rule that means "not asked
  here" should ignore the field. The core no longer needs it made optional as well. A
  step whose every field is hidden is skipped, as in 0.x.
- `Action::fromRequest()` is gone.
- A failed upload is no longer passed on as file details, and `Input` raises
  `UploadFailed` for one the server could not store. See
  [When an upload fails](#when-an-upload-fails).

## Examples

Runnable scripts live in [`examples/`](examples/):

- [`render.php`](examples/render.php): a blank form, then the same form drawn from a
  validation result. It writes HTML to stdout, so redirect it to a file to open it.
- [`multi-step.php`](examples/multi-step.php): a booking wizard with a rule, a
  collection, and a review in a dialog. Serve it (`php -S localhost:8000
  examples/multi-step.php`).
- [`csrf.php`](examples/csrf.php): a token-protected form and the verify-on-POST
  branch. Serve it (`php -S localhost:8000 -t examples`), since it needs a session and
  a real submission.

## Local development

```
composer install
composer test
```

`composer.json` requires the core's release from Packagist, so the tests run against what a
user installs. To try a change to `meraki/schema` before it is released, point Composer at a
sibling `../schema` checkout for the time being:

```
composer config repositories.schema '{"type": "path", "url": "../schema", "options": {"symlink": true}}'
composer require meraki/schema:2.0.x-dev
```

The checkout resolves as `dev-main`, aliased to `2.0.x-dev` by the core's
`extra.branch-alias`. Do not commit the result: `git checkout composer.json composer.lock`
and `composer install` put the release back.
