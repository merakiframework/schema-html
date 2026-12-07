<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\SchemaValidationResult;
use stdClass;

/**
 * What a drawn form sent back, in the shape the core's `validate()` takes.
 *
 * A browser submits strings in nested arrays; the core takes typed shapes — a record as an
 * object, a collection's rows keyed by name, a yes/no as a real boolean — and leaves turning
 * one into the other to whatever read the request. This is that, for forms this library drew.
 * It is read against the form, because the form says what shape each field takes:
 *
 *     $blank = $schema->resolve();
 *     $submission = Submission::read(Input::fromGlobals(), $blank);
 *
 *     $result = $submission->changesACollection()
 *         ? $schema->resolve($submission->data)
 *         : $schema->validate($submission->data, locale: 'en', messages: $pack);
 *
 * It shapes and decides nothing else. A value of the wrong shape is passed on for the core to
 * refuse, so what the user hears about it is the core's message, not this class's.
 */
final readonly class Submission
{
	private function __construct(
		public stdClass $data,
		public ?string $action,
	) {
	}

	/**
	 * @param Input|array<array-key, mixed> $input the request, or its body and files merged
	 * @param SchemaValidationResult|array<string, mixed>|View\Form $form the form it was
	 *        submitted from; a blank `resolve()` is enough, since only the fields' types and
	 *        settled parts are read
	 */
	public static function read(Input|array $input, SchemaValidationResult|array|View\Form $form): self
	{
		$values = ($input instanceof Input ? $input : new Input($input))->toArray();
		$action = self::actionIn($values);

		if ($action !== null) {
			$values = self::applied($action, $values);
		}

		$data = new stdClass();

		foreach (View\Form::of($form)->fields as $field) {
			$value = self::shape($field, $values[$field->name] ?? null);

			if ($value !== null) {
				$data->{$field->name} = $value;
			}
		}

		return new self($data, $action);
	}

	/**
	 * Whether the user pressed a collection's Add or Remove rather than submitting the form.
	 * The form is then drawn again, resolved rather than validated, so the half-finished rest
	 * of it is not covered in messages.
	 */
	public function changesACollection(): bool
	{
		return $this->action !== null && (str_starts_with($this->action, 'add:') || str_starts_with($this->action, 'remove:'));
	}

	/** @param array<array-key, mixed> $values */
	private static function actionIn(array $values): ?string
	{
		$meta = $values['__wizard'] ?? null;
		$action = is_array($meta) ? ($meta['action'] ?? null) : null;

		return is_string($action) && $action !== '' ? $action : null;
	}

	/**
	 * Removing a row drops it before anything is shaped. Adding needs nothing: the new row
	 * came in with the rest of the form.
	 *
	 * @param array<array-key, mixed> $values
	 * @return array<array-key, mixed>
	 */
	private static function applied(string $action, array $values): array
	{
		$parts = explode(':', $action, 3);

		if ($parts[0] === 'remove' && count($parts) === 3 && is_array($values[$parts[1]] ?? null)) {
			unset($values[$parts[1]][$parts[2]]);
		}

		return $values;
	}

	/**
	 * The value as the core takes it, or null for a field left out.
	 */
	private static function shape(View\Field $field, mixed $raw): mixed
	{
		return match ($field->type) {
			// An unticked checkbox sends nothing, so a box the form drew that sent nothing is no.
			'boolean' => $raw === true,
			'file' => is_array($raw) ? (object) $raw : $raw,
			'address', 'credit-card', 'money', 'phone-number' => is_array($raw) ? self::record($field, $raw) : $raw,
			'collection' => is_array($raw) ? self::collection($field, $raw) : $raw,
			default => $raw,
		};
	}

	/**
	 * The parts filled in. A record with nothing but the parts the field settled — submitted
	 * from hidden inputs whether or not the user typed anything — was left out.
	 *
	 * @param array<array-key, mixed> $parts
	 */
	private static function record(View\Field $field, array $parts): ?object
	{
		if (is_array($parts['street'] ?? null)) {
			$parts['street'] = array_values(array_filter($parts['street'], static fn(mixed $line): bool => $line !== null));
		}

		$parts = array_filter($parts, static fn(mixed $part): bool => $part !== null && $part !== []);

		foreach ($parts as $name => $value) {
			if ($field->settled((string) $name) !== $value) {
				return (object) $parts;
			}
		}

		return null;
	}

	/**
	 * Each row under its key, shaped by the template. A row with nothing filled in — the
	 * blank row every collection is drawn with — is dropped.
	 *
	 * @param array<array-key, mixed> $rows
	 * @return array<array-key, object>|null
	 */
	private static function collection(View\Field $field, array $rows): ?array
	{
		$template = $field->template();
		$shaped = [];

		foreach ($rows as $key => $row) {
			if (!is_array($row)) {
				continue;
			}

			$values = new stdClass();
			$filledIn = false;

			foreach ($template as $templateField) {
				$value = self::shape($templateField, $row[$templateField->name] ?? null);

				if ($value === null) {
					continue;
				}

				$values->{$templateField->name} = $value;
				$filledIn = $filledIn || $value !== false;
			}

			if ($filledIn) {
				$shaped[$key] = $values;
			}
		}

		return $shaped === [] ? null : $shaped;
	}
}
