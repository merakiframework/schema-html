<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use LogicException;

/**
 * The groups a wizard was given cannot be walked as steps.
 *
 * Thrown when the wizard is built, because each of these would otherwise surface as a user
 * stuck on a step: a field no step asks can never be answered, a field the schema lacks is
 * never drawn, and a field asked twice is answered twice with only one answer kept.
 */
final class InvalidSteps extends LogicException
{
	public static function none(): self
	{
		return new self('A wizard needs at least one step: put the fields in groups with FormOptions::group().');
	}

	/**
	 * @param list<string> $names
	 */
	public static function ungrouped(array $names): self
	{
		return new self(sprintf('Every field has to be asked on a step; no step asks %s.', implode(', ', array_map(
			static fn(string $name): string => "\"{$name}\"",
			$names,
		))));
	}

	public static function unknownField(string $step, string $name): self
	{
		return new self(sprintf('The step "%s" asks for "%s", which the schema does not have.', $step, $name));
	}

	public static function askedTwice(string $name): self
	{
		return new self(sprintf('"%s" is asked on more than one step.', $name));
	}

	public static function reviewNotLast(): self
	{
		return new self('The review has to be the last step: call FormOptions::requireConfirmation() after the last group.');
	}
}
