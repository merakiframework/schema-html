<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\View;

/**
 * A wizard's groups read as steps: one step per group, in order, then the review when there
 * is one. Checked once, when the wizard is built, against the schema's fields.
 *
 * @internal used by {@see Form} and {@see StepRenderer}
 */
final readonly class Steps
{
	/**
	 * @param list<Group> $asking the steps that ask for fields, in order
	 * @param Group|null $review the review the wizard ends on, if any
	 */
	private function __construct(
		public array $asking,
		public ?Group $review,
	) {
	}

	/**
	 * @throws InvalidSteps if a field is asked on no step or on two, a step asks for a field
	 *         the schema lacks, the review is not last, or nothing is asked at all
	 */
	public static function of(FormOptions $options, View\Form $form): self
	{
		$asking = [];
		$review = null;

		foreach ($options->groups as $group) {
			if ($review !== null) {
				throw InvalidSteps::reviewNotLast();
			}

			if ($group->confirmation) {
				$review = $group;
			} else {
				$asking[] = $group;
			}
		}

		if ($asking === []) {
			throw InvalidSteps::none();
		}

		$asked = [];

		foreach ($asking as $group) {
			foreach ($group->fieldNames as $name) {
				if ($form->field($name) === null) {
					throw InvalidSteps::unknownField($group->title, $name);
				}

				if (isset($asked[$name])) {
					throw InvalidSteps::askedTwice($name);
				}

				$asked[$name] = true;
			}
		}

		$ungrouped = array_values(array_filter(
			array_map(static fn(View\Field $field): string => $field->name, $form->fields),
			static fn(string $name): bool => !isset($asked[$name]),
		));

		if ($ungrouped !== []) {
			throw InvalidSteps::ungrouped($ungrouped);
		}

		return new self($asking, $review);
	}

	/** The last step that asks for fields. */
	public function lastAsking(): int
	{
		return count($this->asking) - 1;
	}

	/** The review's index, or null when the wizard has none. */
	public function reviewIndex(): ?int
	{
		return $this->review === null ? null : count($this->asking);
	}

	public function isReview(int $index): bool
	{
		return $index === $this->reviewIndex();
	}

	/** An index the request named, kept to a step that exists. */
	public function clamp(int $index): int
	{
		return max(0, min($index, $this->reviewIndex() ?? $this->lastAsking()));
	}

	/**
	 * The fields a step asks for.
	 *
	 * @return list<string>
	 */
	public function fieldsOn(int $index): array
	{
		return $this->asking[$index]->fieldNames ?? [];
	}

	/**
	 * Every field, in the order the steps ask them.
	 *
	 * @return list<string>
	 */
	public function allFields(): array
	{
		return array_merge(...array_map(static fn(Group $group): array => $group->fieldNames, $this->asking));
	}

	/**
	 * The fields drawn as inputs on a page: a step's own, every field for the whole form or a
	 * review drawn as a dialog over it, and none for a review that only lists the answers.
	 *
	 * @return list<string>
	 */
	public function drawnOn(int $index, bool $wholeForm): array
	{
		if ($wholeForm || ($this->isReview($index) && $this->review?->container === Container::Dialog)) {
			return $this->allFields();
		}

		return $this->isReview($index) ? [] : $this->fieldsOn($index);
	}

	/** Whether any field a step asks for failed. */
	public function failedOn(int $index, View\Form $form): bool
	{
		foreach ($this->fieldsOn($index) as $name) {
			if ($form->field($name)?->failed() === true) {
				return true;
			}
		}

		return false;
	}

	/** The first step with a field that failed, or null when none did. */
	public function firstFailing(View\Form $form): ?int
	{
		foreach (array_keys($this->asking) as $index) {
			if ($this->failedOn($index, $form)) {
				return $index;
			}
		}

		return null;
	}
}
