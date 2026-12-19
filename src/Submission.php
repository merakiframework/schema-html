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
 * It shapes and decides nothing else, but for tidying an address's spacing and splitting its
 * street into lines, which the core leaves to whatever drew the form. A value of the wrong
 * shape is passed on for the core to refuse, so what the user hears about it is the core's
 * message, not this class's.
 *
 * Once judged, what is kept is what the rules left in: an answer to a field they ignored was
 * not asked for, so it is not saved either.
 *
 *     if (!$result->anyFailed()) {
 *         save($submission->withoutIgnored($result)->data);
 *     }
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
		$form = View\Form::of($form);
		$values = ($input instanceof Input ? $input : new Input($input))->toArray();
		$action = self::actionIn($values);
		$values = self::withActionsApplied($values, $form);

		$data = new stdClass();

		foreach ($form->fields as $field) {
			$value = self::shape($field, $values[$field->name] ?? null);

			if ($value !== null) {
				$data->{$field->name} = $value;
			}
		}

		return new self($data, $action);
	}

	/**
	 * The same answers less any the rules ignored when they were judged, a row's included: the
	 * browser may still have sent one — a field drawn before the answer that ignores it was
	 * given — and the core judged it on nothing.
	 *
	 * @param SchemaValidationResult|array<string, mixed>|View\Form $judged the `validate()` (or
	 *        `resolve()`) of this submission's data
	 */
	public function withoutIgnored(SchemaValidationResult|array|View\Form $judged): self
	{
		return new self((object) self::leftIn((array) $this->data, View\Form::of($judged)->fields), $this->action);
	}

	/**
	 * The request as it came, less any answer the rules ignored, a row's included. Anything that
	 * is not a field's answer, such as `__wizard`, is left as it is.
	 *
	 * {@see self::withoutIgnored()} does this to the shaped answers. It is public for
	 * {@see Wizard\Form}, which keeps the request as it came between steps and drops an answer
	 * from it as soon as a rule ignores it.
	 *
	 * @param array<array-key, mixed> $values the request, normalised by {@see Input}
	 * @param SchemaValidationResult|array<string, mixed>|View\Form $judged a resolution of it
	 * @return array<array-key, mixed>
	 */
	public static function requestWithoutIgnored(array $values, SchemaValidationResult|array|View\Form $judged): array
	{
		return self::leftIn($values, View\Form::of($judged)->fields);
	}

	/**
	 * Each answer the judged entries did not ignore. Rows are read in either shape: an array as
	 * the request sent it, or an object as {@see self::read()} shaped it — and kept in that shape.
	 *
	 * @param array<array-key, mixed> $answers by field name
	 * @param list<View\Field> $fields the judged entries these answers were given for
	 * @return array<array-key, mixed>
	 */
	private static function leftIn(array $answers, array $fields): array
	{
		foreach ($fields as $field) {
			if ($field->ignored) {
				unset($answers[$field->name]);

				continue;
			}

			$rows = $answers[$field->name] ?? null;

			if ($field->type !== 'collection' || !is_array($rows)) {
				continue;
			}

			foreach ($field->rows as $row) {
				$answer = $rows[$row->key] ?? null;

				if ($answer instanceof stdClass) {
					$rows[$row->key] = (object) self::leftIn((array) $answer, $row->fields);
				} elseif (is_array($answer)) {
					$rows[$row->key] = self::leftIn($answer, $row->fields);
				}
			}

			$answers[$field->name] = $rows;
		}

		return $answers;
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
	 * The request as the user meant it, still unshaped: the row a Remove named taken out, and
	 * any blank row drawn with inherited values the user neither added nor filled in dropped.
	 * Adding needs nothing: the new row came in with the rest of the form.
	 *
	 * {@see self::read()} does this itself. It is public for {@see Wizard\Form}, which keeps the
	 * request as it came, between steps, and has to keep it without those rows.
	 *
	 * @param array<array-key, mixed> $values the request, normalised by {@see Input}
	 * @param SchemaValidationResult|array<string, mixed>|View\Form $form the form it came from
	 * @return array<array-key, mixed>
	 */
	public static function withActionsApplied(array $values, SchemaValidationResult|array|View\Form $form): array
	{
		$form = View\Form::of($form);
		$action = self::actionIn($values) ?? '';
		$drafts = $values['__wizard']['drafts'] ?? null;

		if (is_array($values['__wizard'] ?? null)) {
			unset($values['__wizard']['drafts']);
		}

		if (str_starts_with($action, 'remove:')) {
			$parts = explode(':', $action, 3);

			if (count($parts) === 3) {
				self::removeRow($values, $parts[1], $parts[2]);
			}
		}

		foreach (is_array($drafts) ? $drafts : [] as $path => $rows) {
			if ($action === 'add:' . $path || !is_array($rows)) {
				continue;
			}

			$collection = self::fieldAt($form, (string) $path);

			foreach ($rows as $key => $inherited) {
				$row = self::rowAt($values, (string) $path, (string) $key);

				if ($collection !== null && $row !== null && !self::filledBeyond($collection, $row, is_array($inherited) ? $inherited : [])) {
					self::removeRow($values, (string) $path, (string) $key);
				}
			}
		}

		return $values;
	}

	/**
	 * Whether the user put anything into a row besides what it inherited.
	 *
	 * @param array<array-key, mixed> $row
	 * @param array<array-key, mixed> $inherited the template fields that were prefilled
	 */
	private static function filledBeyond(View\Field $collection, array $row, array $inherited): bool
	{
		foreach ($collection->template() as $field) {
			if (in_array($field->name, $inherited, true)) {
				continue;
			}

			$value = self::shape($field, $row[$field->name] ?? null);

			if ($value !== null && $value !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The collection a path names: a field of the form, or a collection inside a row of one
	 * (`stops.first.legs`).
	 */
	private static function fieldAt(View\Form $form, string $path): ?View\Field
	{
		$segments = explode('.', $path);
		$field = $form->field(array_shift($segments));

		while ($field !== null && count($segments) >= 2) {
			array_shift($segments);
			$name = array_shift($segments);
			$field = array_find($field->template(), static fn(View\Field $f): bool => $f->name === $name);
		}

		return $field?->type === 'collection' && $segments === [] ? $field : null;
	}

	/**
	 * @param array<array-key, mixed> $values
	 * @return array<array-key, mixed>|null
	 */
	private static function rowAt(array $values, string $path, string $key): ?array
	{
		foreach (explode('.', $path) as $segment) {
			$values = $values[$segment] ?? null;

			if (!is_array($values)) {
				return null;
			}
		}

		return is_array($values[$key] ?? null) ? $values[$key] : null;
	}

	/**
	 * @param array<array-key, mixed> $values
	 */
	private static function removeRow(array &$values, string $path, string $key): void
	{
		$rows = &$values;

		foreach (explode('.', $path) as $segment) {
			if (!is_array($rows[$segment] ?? null)) {
				return;
			}

			$rows = &$rows[$segment];
		}

		unset($rows[$key]);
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
		if ($field->type === 'address') {
			$parts = self::tidiedAddress($parts);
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
	 * An address as it was meant rather than as it was typed. Spacing is how a part looks, not
	 * what it says, so runs of it become one space and the ends are trimmed. The street, typed
	 * in one box, is split into its lines; one sent a line to an input — a wizard carrying it
	 * between steps — is tidied the same way. A line or a part left with nothing in it is left
	 * out, since the core reads an empty part as unreadable rather than as nothing.
	 *
	 * @param array<array-key, mixed> $parts
	 * @return array<array-key, mixed>
	 */
	private static function tidiedAddress(array $parts): array
	{
		foreach ($parts as $name => $value) {
			$parts[$name] = $name === 'street' ? self::streetLines($value) : self::tidied($value);
		}

		return $parts;
	}

	/** @return list<mixed>|mixed the lines, or what was sent when it is not a street at all */
	private static function streetLines(mixed $street): mixed
	{
		$lines = match (true) {
			is_string($street) => preg_split('/\R/u', $street) ?: [$street],
			is_array($street) => $street,
			default => null,
		};

		if ($lines === null) {
			return $street;
		}

		$lines = array_values(array_filter(array_map(self::tidied(...), $lines), static fn(mixed $line): bool => $line !== null));

		return $lines === [] ? null : $lines;
	}

	/** Text with its spacing tidied, null when nothing is left, and anything else as it was. */
	private static function tidied(mixed $text): mixed
	{
		if (!is_string($text)) {
			return $text;
		}

		// \h and \v take in the no-break and other wide spaces; text that is not UTF-8 falls back to ASCII spacing.
		$text = trim(preg_replace('/[\h\v]+/u', ' ', $text) ?? (string) preg_replace('/\s+/', ' ', $text));

		return $text === '' ? null : $text;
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
