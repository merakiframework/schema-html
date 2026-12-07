<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

/**
 * What the resolution has to say to the user about a field, already in their language.
 *
 * A field made of parts reports some messages about the whole and some about one part, so a
 * renderer can put a postal code's message beside the postal code. An atomic field's are all
 * about the whole.
 */
final readonly class Messages
{
	/**
	 * @param list<string> $whole
	 * @param array<string, list<string>> $parts
	 */
	public function __construct(
		public array $whole = [],
		public array $parts = [],
	) {
	}

	/**
	 * Reads either form the resolution writes: a list, or `{whole, parts}`.
	 */
	public static function fromEntry(mixed $messages, string $at): self
	{
		if ($messages === null) {
			return new self();
		}

		if (!is_array($messages)) {
			throw UnreadableResolution::at($at, 'a list of messages, or an object of whole and parts');
		}

		if (array_is_list($messages)) {
			return new self(self::strings($messages, $at));
		}

		$parts = [];

		foreach ((array) ($messages['parts'] ?? []) as $part => $said) {
			$parts[(string) $part] = self::strings((array) $said, "{$at}/parts/{$part}");
		}

		return new self(self::strings((array) ($messages['whole'] ?? []), "{$at}/whole"), $parts);
	}

	/** @return list<string> */
	public function forPart(string $part): array
	{
		return $this->parts[$part] ?? [];
	}

	public function isEmpty(): bool
	{
		return $this->whole === [] && array_filter($this->parts) === [];
	}

	/**
	 * @param array<mixed> $messages
	 * @return list<string>
	 */
	private static function strings(array $messages, string $at): array
	{
		foreach ($messages as $index => $message) {
			if (!is_string($message)) {
				throw UnreadableResolution::at("{$at}/{$index}", 'a message');
			}
		}

		/** @var list<string> */
		return array_values($messages);
	}
}
