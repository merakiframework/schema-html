<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\View;

use Meraki\Schema\Json\ResolutionVersion;
use Meraki\Schema\SchemaValidationResult;

/**
 * A resolution document, read into what a renderer needs to draw a form.
 *
 * The renderer takes a resolution rather than a definition because a resolution is a
 * definition *at a moment*: what the rules left required, what was given, which constraints
 * failed, and the messages to show for them — already in the user's language. Drawing from it
 * means the renderer works out none of that itself, and draws the same form from a
 * {@see SchemaValidationResult} in this process as from a document that came over a wire.
 */
final readonly class Form
{
	/**
	 * @param list<Field> $fields
	 */
	public function __construct(
		public string $name,
		public string $timeZone,
		public ?string $fingerprint,
		public ?string $locale,
		public string $status,
		public array $fields,
	) {
	}

	/**
	 * @param SchemaValidationResult|array<string, mixed>|self $resolution a result, the decoded
	 *        document (`json_decode($json, true)`), or a form already read
	 * @throws UnreadableResolution if the document is not a v1 resolution
	 */
	public static function of(SchemaValidationResult|array|self $resolution): self
	{
		if ($resolution instanceof self) {
			return $resolution;
		}

		// Through the document even in-process, so there is one reading and it is the one a
		// document from anywhere else gets.
		if ($resolution instanceof SchemaValidationResult) {
			$resolution = (array) json_decode(json_encode($resolution, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
		}

		return self::read($resolution);
	}

	/** @param array<string, mixed> $document */
	private static function read(array $document): self
	{
		if (($document['$schema'] ?? null) !== ResolutionVersion::V1->value) {
			throw UnreadableResolution::notAResolution($document['$schema'] ?? null);
		}

		$definition = $document['definition'] ?? null;

		if (!is_array($definition) || !is_string($definition['name'] ?? null)) {
			throw UnreadableResolution::at('#/definition/name', 'the form\'s name');
		}

		if (!is_array($document['fields'] ?? null) || !array_is_list($document['fields'])) {
			throw UnreadableResolution::at('#/fields', 'a list of field entries');
		}

		$fields = [];

		foreach ($document['fields'] as $index => $entry) {
			$fields[] = Field::fromEntry((array) $entry, "#/fields/{$index}");
		}

		return new self(
			$definition['name'],
			is_string($definition['timeZone'] ?? null) ? $definition['timeZone'] : 'UTC',
			is_string($definition['fingerprint'] ?? null) ? $definition['fingerprint'] : null,
			is_string($document['locale'] ?? null) ? $document['locale'] : null,
			is_string($document['status'] ?? null) ? $document['status'] : 'pending',
			$fields,
		);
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

	/**
	 * Whether the rules ignored every one of these fields, so a group or step of them has
	 * nothing to ask. A name the form lacks is passed over; naming none it has is not "every".
	 *
	 * @param list<string> $names
	 */
	public function ignoredEvery(array $names): bool
	{
		$named = array_filter(array_map($this->field(...), $names));

		return $named !== [] && array_all($named, static fn(Field $field): bool => $field->ignored);
	}

	/** Whether the form asks for a file anywhere — a collection's rows included — and so must be sent multipart. */
	public function hasFileField(): bool
	{
		return self::asksForAFile($this->fields);
	}

	/** @param list<Field> $fields */
	private static function asksForAFile(array $fields): bool
	{
		foreach ($fields as $field) {
			if ($field->type === 'file' || ($field->type === 'collection' && self::asksForAFile($field->template()))) {
				return true;
			}
		}

		return false;
	}
}
