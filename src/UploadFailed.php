<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use RuntimeException;

/**
 * An upload the server could not store, which the user cannot fix: there was no temporary folder,
 * the disk could not be written to, or a PHP extension stopped it.
 *
 * Raised by {@see Input} rather than reported on the form, because telling the user to try again
 * would send them round in a circle — every upload fails until the server is fixed. Let it reach
 * the error handler, so it is logged and answered as a server error.
 *
 * An upload the user *can* do something about — too large, or cut off — is not this: it is handed
 * on as {@see \Meraki\Schema\Field\Unreceived}, and the field fails with a message.
 */
final class UploadFailed extends RuntimeException
{
	private function __construct(
		/** The input's name, as the form drew it — `references[first][letter]` for one in a row. */
		public readonly string $field,
		/** PHP's `UPLOAD_ERR_*` code. */
		public readonly int $error,
	) {
		parent::__construct(sprintf('The upload for "%s" could not be stored: %s (error %d).', $field, self::reason($error), $error));
	}

	public static function onTheServer(string $field, int $error): self
	{
		return new self($field, $error);
	}

	private static function reason(int $error): string
	{
		return match ($error) {
			UPLOAD_ERR_NO_TMP_DIR => 'the server has no temporary folder',
			UPLOAD_ERR_CANT_WRITE => 'the server could not write it to disk',
			UPLOAD_ERR_EXTENSION => 'a PHP extension stopped it',
			default => 'PHP reported an error this library does not know',
		};
	}
}
