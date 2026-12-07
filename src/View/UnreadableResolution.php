<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

use InvalidArgumentException;

/**
 * What was handed to {@see Form::of()} is not a resolution document this library can draw.
 *
 * Raised for the document's shape only: a field that failed validation is a perfectly readable
 * resolution. The message names the JSON pointer of the first thing that could not be read.
 */
final class UnreadableResolution extends InvalidArgumentException
{
	public static function notAResolution(mixed $schema): self
	{
		return new self(sprintf(
			'This is not a resolution document: `$schema` is %s, where %s was expected.',
			is_string($schema) ? "`{$schema}`" : 'missing',
			\Meraki\Schema\Json\ResolutionVersion::V1->value,
		));
	}

	public static function at(string $pointer, string $expected): self
	{
		return new self("The resolution document cannot be read at `{$pointer}`: expected {$expected}.");
	}
}
