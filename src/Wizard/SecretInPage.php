<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use LogicException;

/**
 * A wizard that asks for a secret was given a store that would write it into the page.
 *
 * Every answer not on the current step travels with the page in an {@see InPageStore}, so a
 * password or a card number typed on one step would sit in a hidden input on every page after
 * it. Thrown when the wizard is built, not when a user first types one.
 */
final class SecretInPage extends LogicException
{
	public static function field(string $name): self
	{
		return new self(sprintf(
			'"%s" holds a secret, which a store that keeps the answers in the page would write into it; keep them on the server with SessionStore.',
			$name,
		));
	}
}
