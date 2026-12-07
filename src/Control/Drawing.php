<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\FieldDrawer;
use Meraki\Schema\Html\View;

/**
 * One drawing of a form, as the controls in it see it.
 *
 * Lets a control draw a field inside its own (a collection's rows) with the same controls and
 * options as everything else, and say that it drew something the default stylesheet styles. It
 * lives for one render, so nothing one form drew leaks into the next.
 */
final class Drawing
{
	private bool $styled = false;

	public function __construct(private readonly FieldDrawer $fields)
	{
	}

	/**
	 * A field drawn inside another, named and addressed under it.
	 *
	 * @param array<string, mixed> $options the caller's options for the inner field
	 */
	public function field(View\Field $field, array $options, string $inputName, string $path): Element
	{
		return $this->fields->draw($field, $options, $this, $inputName, $path);
	}

	/** A dialog, disclosure or customisable select was drawn: the default stylesheet applies. */
	public function needsStyles(): void
	{
		$this->styled = true;
	}

	public function usedStyles(): bool
	{
		return $this->styled;
	}
}
