<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

/**
 * One constraint a field applied, as the resolution reports it.
 *
 * The bound is what a renderer draws limits from — `minlength` from a `minLength` bound —
 * because it includes the baselines a definition never writes down, such as a password's
 * minimum of eight characters. `null` means the constraint applies no limit.
 */
final readonly class Constraint
{
	public function __construct(
		public string $name,
		public string $status = 'pending',
		public ?string $part = null,
		public mixed $bound = null,
	) {
	}

	/** @param array<string, mixed> $entry */
	public static function fromEntry(array $entry, string $at): self
	{
		if (!is_string($entry['name'] ?? null)) {
			throw UnreadableResolution::at("{$at}/name", 'the constraint\'s name');
		}

		return new self(
			$entry['name'],
			is_string($entry['status'] ?? null) ? $entry['status'] : 'pending',
			is_string($entry['part'] ?? null) ? $entry['part'] : null,
			$entry['bound'] ?? null,
		);
	}

	/** The same limit with nothing yet checked, for a field that has not been filled in. */
	public function unchecked(): self
	{
		return new self($this->name, 'pending', $this->part, $this->bound);
	}

	public function failed(): bool
	{
		return $this->status === 'failed';
	}
}
