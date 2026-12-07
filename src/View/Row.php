<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

/**
 * One row of a collection: its key, how it fared, and an entry for each of its fields.
 */
final readonly class Row
{
	/**
	 * @param list<Field> $fields
	 */
	public function __construct(
		public string $key,
		public string $status,
		public array $fields,
	) {
	}

	/** @param array<string, mixed> $entry */
	public static function fromEntry(array $entry, string $at): self
	{
		if (!is_string($entry['key'] ?? null) && !is_int($entry['key'] ?? null)) {
			throw UnreadableResolution::at("{$at}/key", 'the row\'s key');
		}

		$fields = [];

		foreach ((array) ($entry['fields'] ?? []) as $index => $field) {
			$fields[] = Field::fromEntry((array) $field, "{$at}/fields/{$index}");
		}

		return new self((string) $entry['key'], is_string($entry['status'] ?? null) ? $entry['status'] : 'pending', $fields);
	}

	public function field(string $name): ?Field
	{
		foreach ($this->fields as $field) {
			if ($field->name === $name) {
				return $field;
			}
		}

		return null;
	}
}
