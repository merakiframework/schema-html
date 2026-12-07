<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

/**
 * A store that keeps the answers so far in the page itself, as hidden inputs, where anyone with
 * the page — its source, the browser's cache, a shared screen — can read them.
 *
 * A wizard refuses one for a schema that asks for a secret ({@see SecretInPage}); keep those
 * answers on the server with {@see SessionStore}.
 */
interface InPageStore extends StateStore
{
}
