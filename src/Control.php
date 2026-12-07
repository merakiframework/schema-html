<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

/**
 * Draws one kind of field.
 *
 * A control is given the field as the resolution describes it — after rules, with its limits,
 * what was given and what was said about it — and the options resolved for it (`id`, `label`,
 * `input_name`, `path`, `renderer`, `hint` and the rest; see {@see FormOptionResolver}). It
 * returns the element to put in the form. It decides only how the field looks: whether it is
 * required, what it allows and what failed all come from the field.
 *
 * {@see FieldDrawer} picks the control for a field by its type. Give it your own to draw a type
 * this library does not know, or to draw a known one another way.
 */
interface Control
{
	public function draw(View\Field $field, object $options, Control\Drawing $drawing): Element;
}
