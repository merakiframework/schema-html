<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Control;

use Meraki\Schema\Html\Control;
use Meraki\Schema\Html\Element;
use Meraki\Schema\Html\View;

/** A file upload, offering only the types the field allows. */
final readonly class FileControl implements Control
{
	public function __construct(private Markup $markup = new Markup())
	{
	}

	public function draw(View\Field $field, object $options, Drawing $drawing): Element
	{
		$types = $field->bound('allowedTypes');

		$input = new Element('input', [
			'type' => 'file',
			'id' => $options->id,
			'name' => $options->input_name,
			'accept' => is_array($types) && $types !== [] ? implode(',', array_map(strval(...), $types)) : null,
		]);

		$this->markup->applyFieldAttributes($input, $field, $options);

		return $this->markup->wrap($field, $options, $this->markup->label($options), $this->markup->hint($options), $input);
	}
}
