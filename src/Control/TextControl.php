<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\Renderer;
use Meraki\Schema\Html\View;

/** Text, on one line or several, with its length limits and pattern. */
final readonly class TextControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$value = Markup::scalar($field->value());

		if (($options->multiline ?? false) || $options->renderer === Renderer::Textarea->value) {
			$control = new Element('textarea', ['id' => $options->id, 'name' => $options->input_name]);

			if ($value !== null) {
				$control->setText($value);
			}
		} else {
			$control = new Element('input', ['type' => 'text', 'id' => $options->id, 'name' => $options->input_name, 'value' => $value]);
		}

		$this->markup->applyLengthLimits($control, $field);
		$control->setAttribute('pattern', self::htmlPattern($field->bound('pattern')));
		$this->markup->applyPlaceholder($control, $options);
		$this->markup->applyFieldAttributes($control, $field, $options);

		return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $control);
	}

	/**
	 * HTML's `pattern` is a JavaScript expression anchored at both ends. A PCRE written
	 * between slashes with no flags, or only `u`, reads the same there; anything else would
	 * mean something different, so it is left to the server.
	 */
	private static function htmlPattern(mixed $pcre): ?string
	{
		return is_string($pcre) && preg_match('~^/(.*)/u?$~s', $pcre, $match) === 1 ? $match[1] : null;
	}
}
