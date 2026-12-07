<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Definition;
use Meraki\Schema\Field\Unreceived;
use Meraki\Schema\Html\FormOptions;
use Meraki\Schema\Html\HtmlTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * A step asking for a file, when the upload never arrived. The step holds the user up and says
 * why, as any step does, and an upload that never arrived is nothing to carry to another step.
 */
#[Group('html')]
#[Group('wizard')]
#[CoversClass(Form::class)]
#[CoversClass(HiddenFieldStore::class)]
final class UploadStepTest extends HtmlTestCase
{
	private function application(): Definition
	{
		$schema = $this->definition('apply');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createFileField('cv'),
		);

		return $schema;
	}

	private function wizard(): Form
	{
		$options = new FormOptions();
		$options->group('You', ['full_name']);
		$options->group('Documents', ['cv']);

		return new Form($this->application(), $options, new HiddenFieldStore(), $this->messages());
	}

	/** The documents step, posted with an upload that never arrived and `$press` pressed. */
	private function failedUpload(Form $wizard, string $press): Result
	{
		$documents = $wizard->handle($this->posted($wizard->start(), ['full_name' => 'Ada Lovelace'], 'next'), 'en')->html ?? '';
		$request = $this->posted($documents, [], $press);
		$request['cv'] = Unreceived::interrupted();

		return $wizard->handle($request, 'en');
	}

	#[Test]
	public function the_step_holds_the_user_up_and_says_the_upload_did_not_finish(): void
	{
		$result = $this->failedUpload($this->wizard(), 'next');

		$this->assertFalse($result->completed);
		$this->assertSame(['The upload did not finish. Try again.'], $this->texts($result->html ?? '', '[data-name=cv] .errors p'));
	}

	#[Test]
	public function going_back_carries_nothing_for_it(): void
	{
		$html = $this->failedUpload($this->wizard(), 'back')->html ?? '';

		$this->one($html, '[data-name=full_name]');
		$this->assertNone($html, 'input[type=hidden][name^=cv]');
	}
}
