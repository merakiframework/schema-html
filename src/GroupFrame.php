<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

/**
 * Puts a group's drawn fields in the frame its {@see Wizard\Container} names: a fieldset under
 * a legend, a `<details>` under a summary, or a `<dialog>` opened by a button.
 *
 * Shared by the single-page form and the wizard, which differ only in what a dialog's confirm
 * button does and whether a disclosure starts open.
 */
final readonly class GroupFrame
{
	public function __construct(private DialogView $dialogs = new DialogView())
	{
	}

	/**
	 * @param list<Element> $elements the group's drawn fields
	 * @param string|null $action what a dialog's confirm button asks the wizard to do (`next`,
	 *        `submit`); null to submit the form plainly
	 * @param bool|null $open whether a disclosure or dialog starts open; null for the group's own setting
	 */
	public function around(
		Wizard\Group $group,
		int $index,
		Wizard\Container $container,
		array $elements,
		Control\Drawing $drawing,
		?string $action = null,
		?bool $open = null,
	): Element {
		$open ??= $group->open;

		if ($container === Wizard\Container::Dialog) {
			$drawing->needsStyles();

			return $this->dialogs->render(new Dialog(
				id: 'mf-group-' . $index,
				open: $open,
				trigger: $group->trigger !== 'Open' ? $group->trigger : $group->title,
				confirm: $group->confirm,
				close: $group->close,
				action: $action,
			), $elements);
		}

		if ($container === Wizard\Container::Details) {
			$drawing->needsStyles();
			$details = new Element('details', ['class' => 'mf-group', 'open' => $open]);
			$details->append((new Element('summary'))->setText($group->title));

			foreach ($elements as $element) {
				$details->append($element);
			}

			return $details;
		}

		$fieldset = (new Element('fieldset', ['class' => 'mf-group']))->append((new Element('legend'))->setText($group->title));

		foreach ($elements as $element) {
			$fieldset->append($element);
		}

		return $fieldset;
	}
}
