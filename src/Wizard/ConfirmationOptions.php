<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Html\FormOptions;

/**
 * Configures the review a wizard ends on, returned by
 * {@see FormOptions::requireConfirmation()}.
 *
 * By default the review lists every answer under its label, with Back and Submit.
 * {@see self::asDialog()} instead draws the whole form, editable, under a dialog holding that
 * list.
 */
final class ConfirmationOptions
{
	public function __construct(
		private readonly FormOptions $root,
		private readonly Group $group,
	) {
	}

	/**
	 * The review as a dialog over the whole form: `$confirm` submits, `$edit` closes the dialog
	 * so the form beneath can be changed, and `$update` redraws the form and the list after an
	 * edit — with no JavaScript, a rule cannot rerun as the user types.
	 *
	 * @param bool $open whether the dialog is open on arrival
	 */
	public function asDialog(bool $open = true, string $confirm = 'Confirm', string $edit = 'Make changes', string $update = 'Update'): self
	{
		$this->group->container = Container::Dialog;
		$this->group->open = $open;
		$this->group->confirm = $confirm;
		$this->group->close = $edit;
		$this->group->update = $update;

		return $this;
	}

	/** A heading over the list. */
	public function heading(string $heading): self
	{
		$this->group->heading = $heading;

		return $this;
	}

	/**
	 * HTML drawn under the list as it is given — terms to agree to, say. It is not escaped, so
	 * it must not carry anything a user wrote.
	 */
	public function content(string $html): self
	{
		$this->group->content = $html;

		return $this;
	}

	public function done(): FormOptions
	{
		return $this->root;
	}
}
