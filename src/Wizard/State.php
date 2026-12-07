<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

/**
 * A wizard in progress: the step the user is on, everything they have answered so far — as the
 * request sent it, not yet shaped for the core — and whether that step is showing the whole
 * form after the final check failed.
 */
final class State
{
	/**
	 * @param array<array-key, mixed> $data
	 */
	public function __construct(
		public readonly int $currentStepIndex = 0,
		public readonly array $data = [],
		public readonly bool $wholeForm = false,
	) {
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	public function mergedWith(array $data): self
	{
		return new self($this->currentStepIndex, array_merge($this->data, $data), $this->wholeForm);
	}

	/**
	 * @param array<array-key, mixed> $data
	 */
	public function withData(array $data): self
	{
		return new self($this->currentStepIndex, $data, $this->wholeForm);
	}

	/** The given step, drawn as a step. */
	public function movedTo(int $index): self
	{
		return new self(max(0, $index), $this->data);
	}

	/** The given step, drawn as the whole form. */
	public function showingWholeFormOn(int $index): self
	{
		return new self(max(0, $index), $this->data, true);
	}
}
