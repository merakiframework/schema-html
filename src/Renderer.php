<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

enum Renderer: string
{
	case Composite = 'composite';
	case Text = 'text';
	case Textarea = 'textarea';
	case Email = 'email';
	case Password = 'password';
	case Number = 'number';
	case Tel = 'tel';
	case Url = 'url';
	case Date = 'date';
	case DateTimeLocal = 'datetime-local';
	case Time = 'time';
	case File = 'file';
	case Checkbox = 'checkbox';
	case Radio = 'radio';
	case RadioGroup = 'radiogroup';
	case ButtonGroup = 'buttongroup';
	case Dropdown = 'dropdown';

	/**
	 * The renderers a field of this type can be drawn with. Empty for a type this library does
	 * not know, which a port drawing its own type is free to render however it likes.
	 *
	 * @return list<self>
	 */
	public static function validFor(View\Field $field): array
	{
		return match ($field->type) {
			'address', 'collection', 'credit-card', 'money', 'phone-number' => [self::Composite],
			'text' => [self::Text, self::Textarea],
			'enum' => [self::Radio, self::RadioGroup, self::ButtonGroup, self::Dropdown],
			'boolean' => [self::Checkbox],
			'email-address' => [self::Email],
			'number' => [self::Number, self::Text],
			'uri' => [self::Url],
			'date' => [self::Date],
			'date-time' => [self::DateTimeLocal],
			'time' => [self::Time],
			'slot' => match ($field->setting('slotType')) {
				'date' => [self::Date],
				'time' => [self::Time],
				default => [self::DateTimeLocal],
			},
			'file' => [self::File],
			'password' => [self::Password],
			'name', 'duration', 'uuid' => [self::Text],
			default => [],
		};
	}

	public static function isValidFor(self $renderer, View\Field $field): bool
	{
		return in_array($renderer, self::validFor($field), true);
	}
}
