<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

final class FormOptions implements Options
{
	public private(set) string $method = 'post';
	public private(set) string $action = '';
	public private(set) array $fields = [];

	/** @var list<Wizard\Group> */
	public private(set) array $groups = [];

	public private(set) Wizard\Container $defaultContainer = Wizard\Container::Fieldset;

	public private(set) bool $defaultStyles = true;

	/** CSRF protection, off unless {@see self::withCsrfProtection()} turns it on. */
	public private(set) ?Csrf\Guard $csrf = null;

	/** What a wizard shows when the final check fails on an earlier step's field. */
	public private(set) Wizard\FinalFailure $finalFailure = Wizard\FinalFailure::ShowWholeForm;

	/** Each group a `<fieldset>` (the default). */
	public function asSinglePage(): self
	{
		$this->defaultContainer = Wizard\Container::Fieldset;
		return $this;
	}

	/** Each group a collapsible `<details>`. */
	public function asAccordion(): self
	{
		$this->defaultContainer = Wizard\Container::Details;
		return $this;
	}

	/** Each group a `<dialog>`, opened by a button. */
	public function asDialogs(): self
	{
		$this->defaultContainer = Wizard\Container::Dialog;
		return $this;
	}

	/**
	 * Opt out of the small default dialog stylesheet ({@see DialogStyles}); the host
	 * then supplies its own styles for `.mf-dialog`.
	 */
	public function withoutDefaultStyles(): self
	{
		$this->defaultStyles = false;
		return $this;
	}

	/**
	 * Append a group of related fields (presentation-only, rendered in order). Its
	 * {@see Wizard\Container} defaults to the form's default. Returns a
	 * {@see Wizard\GroupOptions} builder.
	 *
	 * @param list<string> $fieldNames
	 */
	public function group(string $title, array $fieldNames): Wizard\GroupOptions
	{
		$group = new Wizard\Group($title, $fieldNames);
		$this->groups[] = $group;
		return new Wizard\GroupOptions($this, $group);
	}

	/**
	 * End a wizard on a review of every answer, under its label, before anything is handed
	 * over. Has to come after the last group; a single-page form leaves it out. Returns a
	 * {@see Wizard\ConfirmationOptions} builder: {@see Wizard\ConfirmationOptions::asDialog()}
	 * draws the review as a dialog over the whole form instead.
	 */
	public function requireConfirmation(string $title = 'Review'): Wizard\ConfirmationOptions
	{
		$group = new Wizard\Group($title, [], confirmation: true);
		$this->groups[] = $group;

		return new Wizard\ConfirmationOptions($this, $group);
	}

	/**
	 * What a wizard shows when the check of every answer together fails on a field an earlier
	 * step asked. {@see Wizard\FinalFailure::ShowWholeForm} unless changed here.
	 */
	public function onFinalFailure(Wizard\FinalFailure $failure): self
	{
		$this->finalFailure = $failure;

		return $this;
	}

	/**
	 * Protect this form against cross-site request forgery: a hidden token input is
	 * rendered into the form, and the host verifies it before reading the submission:
	 *
	 *     $options->csrf?->verify($_POST);
	 *
	 * Pass {@see Csrf\SynchroniserToken} when you have a session,
	 * {@see Csrf\SignedToken} when you do not, or your own {@see Csrf\TokenProvider}
	 * to defer to the host framework's existing CSRF machinery.
	 */
	public function withCsrfProtection(Csrf\TokenProvider $provider, string $fieldName = '_token'): self
	{
		$this->csrf = new Csrf\Guard($provider, $fieldName);
		return $this;
	}

	public function postTo(string $url): self
	{
		$this->method = 'post';
		$this->action = $url;
		return $this;
	}

	public function putTo(string $url): self
	{
		$this->method = 'put';
		$this->action = $url;
		return $this;
	}

	public function getFrom(string $url): self
	{
		$this->method = 'get';
		$this->action = $url;
		return $this;
	}

	public function configureOptionsFor(string $fieldName): FieldOptions
	{
		return new FieldOptions($this, [$fieldName]);
	}

	/**
	 * @alias configureOptionsFor
	 */
	public function configure(string $fieldName): FieldOptions
	{
		return $this->configureOptionsFor($fieldName);
	}

	public function toArray(): array
	{
		return [
			'method' => $this->method,
			'action' => $this->action,
			'fields' => $this->fields,
		];
	}

	/** @internal */
	public function setNestedValue(array $keys, mixed $value): void
	{
		$ref = &$this->fields;
		$lastKey = array_pop($keys);

		foreach ($keys as $key) {
			if (!isset($ref[$key]) || !is_array($ref[$key])) {
				$ref[$key] = [];
			}
			$ref = &$ref[$key];
		}

		$ref[$lastKey] = $value;
	}
}
