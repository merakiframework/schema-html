<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Definition;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\Input;
use Meraki\Schema\Html\Submission;
use Meraki\Schema\Html\View;
use Meraki\Schema\Message;
use Meraki\Schema\SchemaValidationResult;

/**
 * A schema asked one group at a time: each group of {@see FormOptions::group()} is a step, and
 * {@see FormOptions::requireConfirmation()} ends on a review.
 *
 *     $wizard = new Wizard\Form($schema, $options, new Wizard\SessionStore($storage), $pack);
 *
 *     $html = $wizard->start();                                 // GET: the first step
 *     $result = $wizard->handle(Input::fromGlobals(), 'en');    // POST: whatever comes next
 *
 *     if ($result->completed) {
 *         save($result->data);                                  // checked as a whole, passed
 *     } else {
 *         echo $result->html;
 *     }
 *
 * Each request is judged against the whole schema, so a rule sees every answer given so far,
 * but a step is held up only by its own fields: later steps are not answered yet. Back and
 * Update check nothing. Leaving the last step checks everything together; a failure there can
 * only be on an earlier step's field — a rule a later answer switched on — and is shown as
 * {@see FormOptions::onFinalFailure()} says.
 *
 * A field the rules ignored is not drawn, and a step whose every field they ignored is passed
 * over going forward or back, so the last step left to ask is the one that finishes. An answer
 * they ignored is dropped from the answers so far as soon as it is ignored, so it is never
 * listed on the review or handed over at the end.
 *
 * The answers so far live in the {@see StateStore}, exactly as the request sent them; they are
 * shaped for the core ({@see Submission}) only to be judged. A prefill is one user's data, so
 * it is never kept: pass it to every call.
 */
final class Form
{
	private readonly View\Form $blank;

	private readonly Steps $steps;

	/**
	 * @param Message\Provider|null $messages the language pack a step's messages come from
	 * @throws InvalidSteps if the groups cannot be walked as steps: a field asked on none or on
	 *         two, a field the schema lacks, a review that is not last, or no group at all
	 * @throws SecretInPage if the schema asks for a password or a card and the store keeps the
	 *         answers in the page
	 */
	public function __construct(
		private readonly Definition $schema,
		private readonly FormOptions $options,
		private readonly StateStore $store,
		private readonly ?Message\Provider $messages = null,
		private readonly StepRenderer $renderer = new StepRenderer(),
	) {
		$this->blank = View\Form::of($schema->resolve());
		$this->steps = Steps::of($options, $this->blank);

		if ($store instanceof InPageStore) {
			self::refuseSecrets($this->blank->fields);
		}
	}

	/**
	 * The first step, empty but for any prefill. A store that keeps the answers on the server
	 * forgets any it kept, so starting again starts from nothing.
	 */
	public function start(?object $prefilledWith = null): string
	{
		$form = View\Form::of($this->schema->resolve(null, $prefilledWith));

		return $this->draw($form, new State($this->steps->first($form)));
	}

	/**
	 * @param Input|array<array-key, mixed> $request the submitted page, body and files merged
	 * @param string|null $locale the language a step's messages are in
	 * @param object|null $prefilledWith the same prefill given to {@see self::start()}
	 * @throws \Meraki\Schema\Html\Csrf\TokenMismatch if CSRF protection is on and the token is wrong
	 * @throws StateTampered if the store signs what it carries and the signature does not match
	 */
	public function handle(Input|array $request, ?string $locale = null, ?object $prefilledWith = null): Result
	{
		$sent = $this->verified(($request instanceof Input ? $request : new Input($request))->toArray());
		$meta = is_array($sent['__wizard'] ?? null) ? $sent['__wizard'] : [];
		$action = is_string($meta['action'] ?? null) ? $meta['action'] : '';
		$sent = Submission::withActionsApplied($sent, $this->blank);

		$loaded = $this->store->load($sent);
		$index = $this->steps->clamp($loaded->currentStepIndex);
		$whole = ($meta['whole'] ?? null) !== null;
		$state = new State($index, $this->forgettingUnsent($loaded->data, $sent, $index, $whole), $whole);
		$submission = Submission::read($state->data, $this->blank);
		$data = $submission->data;

		if (str_starts_with($action, 'add:') || str_starts_with($action, 'remove:') || $action === Action::Update->value) {
			return $this->page($this->schema->resolve($data, $prefilledWith), $state);
		}

		if ($action === Action::Back->value) {
			$resolved = $this->schema->resolve($data, $prefilledWith);
			$form = View\Form::of($resolved);
			$to = $whole || $this->steps->isReview($index) ? $this->steps->last($form) : $this->steps->before($index, $form);

			return $this->page($resolved, $state->movedTo($to ?? $index));
		}

		$result = $this->schema->validate($data, $prefilledWith, locale: $locale, messages: $this->messages);
		$checked = View\Form::of($result);

		if ($whole || $this->steps->isReview($index)) {
			return match (true) {
				$this->steps->firstFailing($checked) !== null => $this->page($result, $state->showingWholeFormOn($index)),
				$whole && $this->steps->review !== null => $this->page($result, $state->movedTo($this->steps->reviewIndex() ?? $index)),
				default => Result::completed($result, $submission->withoutIgnored($result)->data),
			};
		}

		if ($this->steps->failedOn($index, $checked)) {
			return $this->page($result, $state->movedTo($index));
		}

		$next = $this->steps->after($index, $checked);

		if ($next !== null) {
			return $this->page($this->schema->resolve($data, $prefilledWith), $state->movedTo($next));
		}

		$failing = $this->steps->firstFailing($checked);

		if ($failing !== null) {
			return $this->options->finalFailure === FinalFailure::ReturnToFailingStep
				? $this->page($result, $state->movedTo($failing))
				: $this->page($result, $state->showingWholeFormOn($this->steps->reviewIndex() ?? $index));
		}

		return $this->steps->review !== null
			? $this->page($result, $state->movedTo($this->steps->reviewIndex() ?? $index))
			: Result::completed($result, $submission->withoutIgnored($result)->data);
	}

	/**
	 * The request with its CSRF token checked and taken out, along with `_method`: neither is
	 * an answer, so neither is kept or handed over.
	 *
	 * @param array<array-key, mixed> $sent
	 * @return array<array-key, mixed>
	 */
	private function verified(array $sent): array
	{
		// The token is drawn into every page but a GET's, so only those can be asked for one.
		if ($this->options->csrf !== null && $this->options->method !== 'get') {
			$this->options->csrf->verify($sent);
			unset($sent[$this->options->csrf->fieldName]);
		}

		unset($sent['_method']);

		return $sent;
	}

	/**
	 * The answers kept, less any field the page drew that the browser did not send.
	 *
	 * A browser sends nothing for an unticked box, so when the answers are kept on the server,
	 * "sent nothing" has to mean no for a field this page drew — or a yes from an earlier visit
	 * to the step would stick.
	 *
	 * @param array<array-key, mixed> $kept
	 * @param array<array-key, mixed> $sent
	 * @return array<array-key, mixed>
	 */
	private function forgettingUnsent(array $kept, array $sent, int $index, bool $whole): array
	{
		foreach ($this->steps->drawnOn($index, $whole) as $name) {
			if (!array_key_exists($name, $sent)) {
				unset($kept[$name]);
			}
		}

		return $kept;
	}

	/**
	 * @param list<View\Field> $fields
	 * @throws SecretInPage
	 */
	private static function refuseSecrets(array $fields): void
	{
		foreach ($fields as $field) {
			if ($field->holdsASecret()) {
				throw SecretInPage::field($field->name);
			}

			if ($field->type === 'collection') {
				self::refuseSecrets($field->template());
			}
		}
	}

	/**
	 * The page for a resolution of the answers so far, which lose any answer it says was ignored:
	 * nothing is kept of a field the rules took out, in the page or on the server, so switching
	 * back asks for it afresh.
	 */
	private function page(SchemaValidationResult $resolution, State $state): Result
	{
		$form = View\Form::of($resolution);

		return Result::render($this->draw($form, $state->withData(Submission::requestWithoutIgnored($state->data, $form))));
	}

	private function draw(View\Form $form, State $state): string
	{
		return $this->renderer->render($form, $this->options, $this->steps, $this->store, $state);
	}
}
