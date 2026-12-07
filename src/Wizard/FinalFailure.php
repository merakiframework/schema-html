<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

/**
 * What the wizard shows when the check of every answer together fails on a field an earlier
 * step asked — a rule that a later answer switched on, say. Each step is checked only on its
 * own fields, so this is the one failure no step could have caught.
 *
 * Set with {@see \Meraki\Schema\Html\FormOptions::onFinalFailure()}.
 */
enum FinalFailure
{
	/**
	 * Every field on one page, each with its messages, so everything wrong is seen and fixed at
	 * once. Drawn on the review's step when there is a review.
	 */
	case ShowWholeForm;

	/** Back to the first step with a field that failed, drawn with its messages. */
	case ReturnToFailingStep;
}
