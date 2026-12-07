<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

/**
 * Where the user asked the wizard to go: the value of the shared `__wizard[action]` submit
 * button. Anything else is taken as {@see self::Next}, which is what pressing Enter in a field
 * sends.
 *
 * A collection's Add and Remove (`add:…`, `remove:…`) are not among these: they change the
 * step's answers rather than moving off it.
 */
enum Action: string
{
	case Next = 'next';
	case Back = 'back';
	case Submit = 'submit';

	/** Draw the step again with what was sent, checking nothing — a rule may have changed it. */
	case Update = 'update';
}
