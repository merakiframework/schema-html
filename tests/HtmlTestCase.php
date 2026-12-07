<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Dom\Element as DomElement;
use Dom\HTMLDocument;
use Meraki\Schema\Definition;
use Meraki\Schema\Message\Mf2\Mf2Provider;
use Meraki\Schema\SchemaValidationResult;
use PHPUnit\Framework\TestCase;

/**
 * What every rendering test needs: a definition to build fields on, the fixture message pack,
 * and a way to draw a resolution and query the markup it produced.
 *
 * Assertions go through the DOM rather than the markup string wherever the order of attributes
 * is not what the test is about, so a test fails for the behaviour it names and not for a
 * reshuffle of `<input>` attributes.
 */
abstract class HtmlTestCase extends TestCase
{
	protected function definition(string $name = 'f'): Definition
	{
		return new Definition('Australia/Brisbane', $name);
	}

	protected function messages(): Mf2Provider
	{
		return Mf2Provider::fromDirectory(__DIR__ . '/fixtures/lang');
	}

	/** Validates with the fixture pack, so failures carry English messages. */
	protected function validated(Definition $definition, ?object $data): SchemaValidationResult
	{
		return $definition->validate($data, locale: 'en', messages: $this->messages());
	}

	/**
	 * @param SchemaValidationResult|array<string, mixed>|View\Form $resolution
	 */
	protected function draw(SchemaValidationResult|array|View\Form $resolution, ?FormOptions $options = null): string
	{
		return (new FormRenderer())->render($resolution, $options);
	}

	protected function dom(string $html): HTMLDocument
	{
		return HTMLDocument::createFromString('<!doctype html><body>' . $html, LIBXML_NOERROR);
	}

	/** The one element the selector matches; fails the test if it matches none. */
	protected function one(string $html, string $selector): DomElement
	{
		$element = $this->dom($html)->querySelector($selector);

		$this->assertNotNull($element, "Nothing matches `{$selector}` in:\n{$html}");

		return $element;
	}

	/** @return list<DomElement> */
	protected function all(string $html, string $selector): array
	{
		return iterator_to_array($this->dom($html)->querySelectorAll($selector), false);
	}

	protected function assertNone(string $html, string $selector): void
	{
		$this->assertNull($this->dom($html)->querySelector($selector), "Expected nothing to match `{$selector}` in:\n{$html}");
	}

	/** The text of each element the selector matches, trimmed. @return list<string> */
	protected function texts(string $html, string $selector): array
	{
		return array_map(static fn(DomElement $e): string => trim($e->textContent ?? ''), $this->all($html, $selector));
	}
}
