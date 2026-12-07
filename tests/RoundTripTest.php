<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Dom\Element as DomElement;
use Meraki\Schema\Definition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * The whole trip: draw a form, fill in its controls the way a browser posts them, read the
 * submission back, and validate it. What the renderer names a control and what
 * {@see Submission} reads have to agree, and only a trip through both shows they do.
 */
#[Group('html')]
#[CoversClass(FormRenderer::class)]
#[CoversClass(Submission::class)]
final class RoundTripTest extends HtmlTestCase
{
	private function booking(): Definition
	{
		$schema = $this->definition('booking');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createEmailAddressField('email'),
			$schema->createPhoneNumberField('mobile', ['AU']),
			$schema->createAddressField('home', ['AU']),
			$schema->createMoneyField('deposit', ['AUD' => 2]),
			$schema->createEnumField('plan', ['casual', 'weekly']),
			$schema->createDateField('starts_on'),
			$schema->createCollectionField('guests', $schema->createNameField('guest_name'), $schema->createBooleanField('vegetarian')),
			$schema->createBooleanField('terms')->mustBeAccepted(),
			$schema->createTextField('notes')->makeOptional(),
		);

		return $schema;
	}

	#[Test]
	public function a_filled_in_form_validates(): void
	{
		$schema = $this->booking();

		$posted = $this->post($this->draw($schema->resolve()), [
			'full_name' => 'Ada Lovelace',
			'email' => 'ada@example.com',
			'mobile[number]' => '0412 345 678',
			'home[street][0]' => '1 King St',
			'home[locality]' => 'Brisbane',
			'home[subdivision]' => 'AU-QLD',
			'home[postal_code]' => '4000',
			'deposit[amount]' => '50.00',
			'plan' => 'weekly',
			'starts_on' => '2027-02-01',
			'guests[row1][guest_name]' => 'Grace Hopper',
			'guests[row1][vegetarian]' => 'on',
			'terms' => 'on',
		]);

		$result = $this->validated($schema, Submission::read($posted, $schema->resolve())->data);

		$this->assertSame('passed', View\Form::of($result)->status, $this->draw($result));
	}

	/** The second trip draws what the first one submitted, so a form survives being sent back. */
	#[Test]
	public function a_form_sent_back_submits_what_it_was_sent_with(): void
	{
		$schema = $this->booking();

		$first = $this->post($this->draw($schema->resolve()), [
			'full_name' => 'Ada Lovelace',
			'home[street][0]' => '1 King St',
			'home[locality]' => 'Brisbane',
			'plan' => 'weekly',
			'guests[row1][guest_name]' => 'Grace Hopper',
		]);
		$redrawn = $this->draw($this->validated($schema, Submission::read($first, $schema->resolve())->data));

		$second = Submission::read($this->post($redrawn, []), $schema->resolve())->data;

		$this->assertSame('Ada Lovelace', $second->full_name);
		$this->assertSame(['1 King St'], $second->home->street);
		$this->assertSame('weekly', $second->plan);
		$this->assertEquals(['row1' => (object) ['guest_name' => 'Grace Hopper', 'vegetarian' => false]], $second->guests);
	}

	#[Test]
	public function removing_a_row_redraws_the_form_without_it(): void
	{
		$schema = $this->booking();
		$withTwo = $schema->resolve((object) ['guests' => [
			'ann' => (object) ['guest_name' => 'Ann'],
			'bob' => (object) ['guest_name' => 'Bob'],
		]]);

		$submission = Submission::read($this->post($this->draw($withTwo), [], press: 'remove:guests:ann'), $schema->resolve());

		$this->assertTrue($submission->changesACollection());
		$redrawn = $this->draw($schema->resolve($submission->data));
		$this->assertNone($redrawn, '[data-key=ann]');
		$this->one($redrawn, '[data-key=bob]');
	}

	/**
	 * What a browser would post for this markup: every named control's current value with
	 * `$fill` typed over it, a checkbox or radio only when ticked, and the pressed button.
	 *
	 * @param array<string, string> $fill name => value
	 * @return array<array-key, mixed> the request body as PHP parses it
	 */
	private function post(string $html, array $fill, ?string $press = null): array
	{
		$pairs = [];

		foreach ($this->all($html, 'input[name], select[name], textarea[name]') as $control) {
			$name = $control->getAttribute('name') ?? '';
			$type = $control->getAttribute('type');

			if ($control->tagName === 'INPUT' && in_array($type, ['checkbox', 'radio'], true)) {
				$ticked = isset($fill[$name])
					? ($type === 'checkbox' || $fill[$name] === $control->getAttribute('value'))
					: $control->hasAttribute('checked');

				if ($ticked) {
					$pairs[] = [$name, $control->getAttribute('value') ?? 'on'];
				}

				continue;
			}

			$pairs[] = [$name, $fill[$name] ?? $this->currentValue($control)];
		}

		if ($press !== null) {
			$pairs[] = ['__wizard[action]', $press];
		}

		parse_str(implode('&', array_map(static fn(array $p): string => rawurlencode($p[0]) . '=' . rawurlencode($p[1]), $pairs)), $body);

		return $body;
	}

	private function currentValue(DomElement $control): string
	{
		return match ($control->tagName) {
			'SELECT' => $control->querySelector('option[selected]:not([disabled])')?->getAttribute('value') ?? '',
			'TEXTAREA' => $control->textContent ?? '',
			default => $control->getAttribute('value') ?? '',
		};
	}
}
