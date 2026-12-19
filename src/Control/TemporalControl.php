<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use DateInterval;
use DateTimeImmutable;
use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/** Dates, date-times, times and slots, with the range and interval their constraints applied. */
final readonly class TemporalControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		[$min, $max] = self::rangeOf($field);

		$input = new Element('input', [
			'type' => $options->renderer,
			'id' => $options->id,
			'name' => $options->input_name,
			'value' => Markup::scalar($field->value()),
			'min' => $min,
			'max' => $max,
			'step' => self::stepOf($field),
			'data-slot-source' => $field->type === 'slot' ? Markup::scalar($field->setting('source')) : null,
		]);

		$this->markup->applyPlaceholder($input, $options);
		$this->markup->applyFieldAttributes($input, $field, $options);

		return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $input);
	}

	/**
	 * The inclusive range a temporal field allows. A day is the smallest step a date takes, so
	 * a date's exclusive bounds become the days just inside them; a time's cannot be written
	 * exactly, and are left to the server.
	 *
	 * @return array{0: ?string, 1: ?string}
	 */
	private static function rangeOf(View\Field $field): array
	{
		$min = Markup::scalar($field->bound('from'));
		$max = Markup::scalar($field->bound('through'));

		if ($field->type === 'date') {
			$min ??= self::shiftDate($field->bound('after'), '+1 day');
			$max ??= self::shiftDate($field->bound('until'), '-1 day');
		}

		return [$min, $max];
	}

	/**
	 * The `step` for a temporal field's interval: days for a date, seconds otherwise. Nothing
	 * where the browser's own step already matches (a day, a minute) or where the interval
	 * cannot be written as one (a month).
	 */
	private static function stepOf(View\Field $field): ?string
	{
		$interval = $field->bound('interval');

		if (!is_string($interval)) {
			return null;
		}

		try {
			$interval = new DateInterval($interval);
		} catch (\Exception) {
			return null;
		}

		if ($interval->y !== 0 || $interval->m !== 0) {
			return null;
		}

		if ($field->type === 'date') {
			return $interval->h === 0 && $interval->i === 0 && $interval->s === 0 && $interval->d > 1 ? (string) $interval->d : null;
		}

		$seconds = $interval->d * 86400 + $interval->h * 3600 + $interval->i * 60 + $interval->s;

		return $seconds > 0 && $seconds !== 60 ? (string) $seconds : null;
	}

	private static function shiftDate(mixed $date, string $by): ?string
	{
		if (!is_string($date)) {
			return null;
		}

		$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

		return $parsed === false ? null : $parsed->modify($by)->format('Y-m-d');
	}
}
