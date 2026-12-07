<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\SchemaValidationResult;
use stdClass;

/**
 * What handling one request of a wizard came to: a page to send back, or every answer, checked
 * as a whole and passed, for the host to act on.
 */
final readonly class Result
{
	private function __construct(
		public bool $completed,
		public ?string $html,
		public ?stdClass $data,
		public ?SchemaValidationResult $resolution,
	) {
	}

	/** Another page: the next step, the same one with its messages, or the review. */
	public static function render(string $html): self
	{
		return new self(false, $html, null, null);
	}

	/**
	 * @param SchemaValidationResult $resolution the check of every answer, which passed
	 * @param stdClass $data every answer, shaped as the core takes it
	 */
	public static function completed(SchemaValidationResult $resolution, stdClass $data): self
	{
		return new self(true, null, $data, $resolution);
	}
}
