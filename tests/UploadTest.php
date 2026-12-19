<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Definition;
use Meraki\Schema\Html\Support\Uploads;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

/**
 * An upload that failed on the way in, from `$_FILES` to the page the user sees.
 *
 * It used to be handed on as file details: a partial upload passed, because its name, type and
 * size look fine, and one too large read as "not a valid file". Now it fails, under a message that
 * says what actually went wrong.
 */
#[Group('http')]
#[CoversClass(Input::class)]
#[CoversClass(Submission::class)]
#[CoversClass(FormRenderer::class)]
final class UploadTest extends HtmlTestCase
{
	protected function tearDown(): void
	{
		$_POST = [];
		$_FILES = [];
		Uploads::removeAll();
	}

	private function application(): Definition
	{
		$schema = $this->definition('apply');
		$schema->add(
			$schema->createNameField('full_name'),
			$schema->createFileField('cv')->allowDocuments(),
			$schema->createFileField('portfolio')->makeOptional(),
		);

		return $schema;
	}

	/** @param array<string, int> $errors each upload's error code, by field */
	private function submitted(array $errors): Submission
	{
		$_POST = ['full_name' => 'Ada Lovelace'];
		$_FILES = [];

		foreach ($errors as $field => $error) {
			$arrived = $error === UPLOAD_ERR_OK;
			$_FILES[$field] = [
				'name' => 'cv.pdf',
				'type' => 'application/pdf',
				'size' => $arrived ? 52_000 : 0,
				'tmp_name' => $arrived ? Uploads::stored(Uploads::PDF) : '',
				'error' => $error,
			];
		}

		return Submission::read(Input::fromGlobals(), $this->application()->resolve());
	}

	#[Test]
	public function an_upload_cut_off_partway_does_not_pass_and_says_the_upload_did_not_finish(): void
	{
		$result = $this->validated($this->application(), $this->submitted(['cv' => UPLOAD_ERR_PARTIAL])->data);

		$this->assertTrue($result->anyFailed());
		$this->assertSame(['The upload did not finish. Try again.'], $this->texts($this->draw($result), '[data-name=cv] .errors p'));
	}

	#[Test]
	public function a_file_too_large_does_not_pass_and_says_so(): void
	{
		$result = $this->validated($this->application(), $this->submitted(['cv' => UPLOAD_ERR_INI_SIZE])->data);

		$this->assertTrue($result->anyFailed());
		$this->assertSame(['That file is too large to upload. Choose a smaller one.'], $this->texts($this->draw($result), '[data-name=cv] .errors p'));
	}

	#[Test]
	public function an_optional_file_that_never_arrived_still_fails(): void
	{
		$result = $this->validated($this->application(), $this->submitted(['cv' => UPLOAD_ERR_OK, 'portfolio' => UPLOAD_ERR_FORM_SIZE])->data);

		$this->assertTrue($result->forField('portfolio')?->anyFailed());
		$this->assertFalse($result->forField('cv')?->anyFailed());
	}

	#[Test]
	public function a_file_that_arrived_still_passes(): void
	{
		$result = $this->validated($this->application(), $this->submitted(['cv' => UPLOAD_ERR_OK])->data);

		$this->assertFalse($result->anyFailed());
	}
}
