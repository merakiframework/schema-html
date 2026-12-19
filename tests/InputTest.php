<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Field\ShapeProblem;
use Meraki\Schema\Field\Unreceived;
use Meraki\Schema\Html\Support\Uploads;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[Group('http')]
#[CoversClass(Input::class)]
#[CoversClass(UploadFailed::class)]
final class InputTest extends TestCase
{
	protected function tearDown(): void
	{
		$_POST = [];
		$_FILES = [];
		Uploads::removeAll();
	}

	#[Test]
	public function empty_strings_become_null_and_checkboxes_become_true(): void
	{
		$input = new Input(['name' => 'Jane', 'bio' => '', 'subscribe' => 'on']);

		$this->assertSame('Jane', $input->get('name'));
		$this->assertNull($input->get('bio'));
		$this->assertTrue($input->get('subscribe'));
	}

	#[Test]
	public function presence_is_recoverable_even_for_empty_fields(): void
	{
		$input = new Input(['name' => 'Jane', 'bio' => '']);

		$this->assertTrue($input->has('name'));        // submitted with a value
		$this->assertTrue($input->has('bio'));         // submitted but empty
		$this->assertNull($input->get('bio'));
		$this->assertFalse($input->has('dob'));        // not submitted at all
		$this->assertSame('fallback', $input->get('missing', 'fallback'));
	}

	#[Test]
	public function nested_values_are_accessible_by_chained_get_array_and_object(): void
	{
		$input = new Input(['price' => ['currency' => 'AUD', 'amount' => '1500']]);

		$this->assertSame('1500', $input->get('price', [])->get('amount', '0.00'));
		$this->assertSame('AUD', $input['price']['currency']);
		$this->assertSame('1500', $input->price->amount);
		$this->assertSame('0.00', $input->get('nope', [])->get('amount', '0.00'));
	}

	#[Test]
	public function it_is_read_only(): void
	{
		$input = new Input(['a' => 'b']);

		$this->expectException(\LogicException::class);

		$input['a'] = 'c';
	}

	#[Test]
	public function from_globals_merges_post_and_a_single_uploaded_file(): void
	{
		$_POST = ['full_name' => 'Jane', 'bio' => '', 'subscribe' => 'on'];
		$_FILES = ['resume' => [
			'name' => 'cv.pdf',
			'type' => 'application/pdf',
			'size' => 1024,
			'tmp_name' => Uploads::stored(Uploads::PDF),
			'error' => UPLOAD_ERR_OK,
		]];

		$input = Input::fromGlobals();

		$this->assertSame('Jane', $input->get('full_name'));
		$this->assertNull($input->get('bio'));
		$this->assertTrue($input->get('subscribe'));
		$this->assertSame(
			['name' => 'cv.pdf', 'type' => 'application/pdf', 'size' => 1024],
			$input->get('resume')->toArray(),
		);
	}

	#[Test]
	public function from_globals_normalizes_multiple_files_and_skips_empty_uploads(): void
	{
		$_FILES = [
			'docs' => [
				'name' => ['a.pdf', 'b.pdf'],
				'type' => ['application/pdf', 'application/pdf'],
				'size' => [10, 20],
				'tmp_name' => [Uploads::stored(Uploads::PDF), Uploads::stored(Uploads::PDF)],
				'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
			],
			'avatar' => [
				'name' => '',
				'type' => '',
				'size' => 0,
				'tmp_name' => '',
				'error' => UPLOAD_ERR_NO_FILE,
			],
		];

		$input = Input::fromGlobals();

		$this->assertSame([
			['name' => 'a.pdf', 'type' => 'application/pdf', 'size' => 10],
			['name' => 'b.pdf', 'type' => 'application/pdf', 'size' => 20],
		], $input->get('docs')->toArray());
		$this->assertFalse($input->has('avatar'));
	}

	#[Test]
	public function it_builds_from_a_psr7_request_merging_parsed_body_and_uploads(): void
	{
		$file = $this->createMock(UploadedFileInterface::class);
		$file->method('getError')->willReturn(UPLOAD_ERR_OK);
		$file->method('getClientFilename')->willReturn('cv.pdf');
		$file->method('getClientMediaType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(2048);
		$file->method('getStream')->willReturn(Uploads::onDisk(Uploads::stored(Uploads::PDF)));

		$request = $this->createMock(ServerRequestInterface::class);
		$request->method('getParsedBody')->willReturn(['full_name' => 'Jane', 'bio' => '']);
		$request->method('getUploadedFiles')->willReturn(['resume' => $file]);

		$input = Input::fromPsrRequest($request);

		$this->assertSame('Jane', $input->get('full_name'));
		$this->assertNull($input->get('bio'));
		$this->assertSame(
			['name' => 'cv.pdf', 'type' => 'application/pdf', 'size' => 2048],
			$input->get('resume')->toArray(),
		);
	}

	/**
	 * A claim is whatever the sender wrote: a page renamed photo.png would otherwise pass as a PNG.
	 */
	#[Test]
	public function an_upload_is_the_type_its_bytes_show_not_the_type_it_claims(): void
	{
		$_FILES = ['photo' => [
			'name' => 'photo.png',
			'type' => 'image/png',
			'size' => strlen(Uploads::SVG),
			'tmp_name' => Uploads::stored(Uploads::SVG),
			'error' => UPLOAD_ERR_OK,
		]];

		$this->assertSame('image/svg+xml', Input::fromGlobals()->get('photo')->toArray()['type']);
	}

	#[Test]
	public function an_upload_whose_stored_file_cannot_be_read_is_of_an_unknown_type(): void
	{
		$_FILES = ['photo' => [
			'name' => 'photo.png',
			'type' => 'image/png',
			'size' => 1024,
			'tmp_name' => sys_get_temp_dir() . '/no-such-upload-' . bin2hex(random_bytes(8)),
			'error' => UPLOAD_ERR_OK,
		]];

		$this->assertSame(Input::UNKNOWN_TYPE, Input::fromGlobals()->get('photo')->toArray()['type']);
	}

	/**
	 * Some PSR-7 libraries keep small uploads in memory. Its first bytes show the type, and the
	 * stream is left where it was, so the application still saves the whole file.
	 */
	#[Test]
	public function a_psr7_upload_held_in_memory_is_read_for_its_type_and_left_where_it_was(): void
	{
		$stream = Uploads::inMemory(Uploads::PNG, position: 5);
		$file = $this->createMock(UploadedFileInterface::class);
		$file->method('getError')->willReturn(UPLOAD_ERR_OK);
		$file->method('getClientFilename')->willReturn('cv.pdf');
		$file->method('getClientMediaType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(strlen(Uploads::PNG));
		$file->method('getStream')->willReturn($stream);

		$request = $this->createMock(ServerRequestInterface::class);
		$request->method('getParsedBody')->willReturn([]);
		$request->method('getUploadedFiles')->willReturn(['resume' => $file]);

		$this->assertSame('image/png', Input::fromPsrRequest($request)->get('resume')->toArray()['type']);
		$this->assertSame(5, $stream->tell());
	}

	#[Test]
	public function a_psr7_upload_already_moved_away_is_of_an_unknown_type(): void
	{
		$file = $this->createMock(UploadedFileInterface::class);
		$file->method('getError')->willReturn(UPLOAD_ERR_OK);
		$file->method('getClientFilename')->willReturn('cv.pdf');
		$file->method('getClientMediaType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(2048);
		$file->method('getStream')->willThrowException(new \RuntimeException('Moved.'));

		$request = $this->createMock(ServerRequestInterface::class);
		$request->method('getParsedBody')->willReturn([]);
		$request->method('getUploadedFiles')->willReturn(['resume' => $file]);

		$this->assertSame(Input::UNKNOWN_TYPE, Input::fromPsrRequest($request)->get('resume')->toArray()['type']);
	}

	/** @return array<string, array{int, ShapeProblem}> */
	public static function uploadsTheUserCanFix(): array
	{
		return [
			'larger than upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, ShapeProblem::Oversized],
			'larger than the form\'s MAX_FILE_SIZE' => [UPLOAD_ERR_FORM_SIZE, ShapeProblem::Oversized],
			'cut off partway' => [UPLOAD_ERR_PARTIAL, ShapeProblem::Interrupted],
		];
	}

	/** @return array<string, array{int}> */
	public static function uploadsOnlyTheServerCanFix(): array
	{
		return [
			'no temporary folder' => [UPLOAD_ERR_NO_TMP_DIR],
			'could not write to disk' => [UPLOAD_ERR_CANT_WRITE],
			'stopped by an extension' => [UPLOAD_ERR_EXTENSION],
		];
	}

	/**
	 * Not the scraps: a partial upload's name, type and size look fine, so handing them on would
	 * pass a file that is not there.
	 */
	#[Test]
	#[DataProvider('uploadsTheUserCanFix')]
	public function an_upload_that_never_arrived_is_handed_on_as_unreceived(int $error, ShapeProblem $problem): void
	{
		$_FILES = ['resume' => ['name' => 'cv.pdf', 'type' => 'application/pdf', 'size' => 0, 'tmp_name' => '', 'error' => $error]];

		$resume = Input::fromGlobals()->get('resume');

		$this->assertInstanceOf(Unreceived::class, $resume);
		$this->assertSame($problem, $resume->problem);
	}

	#[Test]
	public function one_failed_file_among_several_is_reported_on_its_own(): void
	{
		$_FILES = ['docs' => [
			'name' => ['a.pdf', 'b.pdf'],
			'type' => ['application/pdf', 'application/pdf'],
			'size' => [10, 0],
			'tmp_name' => [Uploads::stored(Uploads::PDF), ''],
			'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_PARTIAL],
		]];

		$docs = Input::fromGlobals()->get('docs')->toArray();

		$this->assertSame(['name' => 'a.pdf', 'type' => 'application/pdf', 'size' => 10], $docs[0]);
		$this->assertEquals(Unreceived::interrupted(), $docs[1]);
	}

	/**
	 * Telling the user to try again would send them round in a circle: every upload fails until
	 * the server is fixed.
	 */
	#[Test]
	#[DataProvider('uploadsOnlyTheServerCanFix')]
	public function an_upload_the_server_could_not_store_raises(int $error): void
	{
		$_FILES = ['references' => [
			'name' => ['first' => ['letter' => 'ref.pdf']],
			'type' => ['first' => ['letter' => 'application/pdf']],
			'size' => ['first' => ['letter' => 2048]],
			'tmp_name' => ['first' => ['letter' => '']],
			'error' => ['first' => ['letter' => $error]],
		]];

		try {
			Input::fromGlobals();
			$this->fail('A server-side upload failure was handed on as an answer.');
		} catch (UploadFailed $failed) {
			$this->assertSame('references[first][letter]', $failed->field);
			$this->assertSame($error, $failed->error);
		}
	}

	#[Test]
	#[DataProvider('uploadsTheUserCanFix')]
	public function a_psr7_upload_that_never_arrived_is_handed_on_as_unreceived(int $error, ShapeProblem $problem): void
	{
		$resume = Input::fromPsrRequest($this->requestUploading(['resume' => $this->upload($error)]))->get('resume');

		$this->assertInstanceOf(Unreceived::class, $resume);
		$this->assertSame($problem, $resume->problem);
	}

	#[Test]
	#[DataProvider('uploadsOnlyTheServerCanFix')]
	public function a_psr7_upload_the_server_could_not_store_raises(int $error): void
	{
		$this->expectException(UploadFailed::class);

		Input::fromPsrRequest($this->requestUploading(['docs' => [$this->upload(UPLOAD_ERR_OK), $this->upload($error)]]));
	}

	private function upload(int $error): UploadedFileInterface
	{
		$file = $this->createStub(UploadedFileInterface::class);
		$file->method('getError')->willReturn($error);
		$file->method('getClientFilename')->willReturn('cv.pdf');
		$file->method('getClientMediaType')->willReturn('application/pdf');
		$file->method('getSize')->willReturn($error === UPLOAD_ERR_OK ? 2048 : 0);

		return $file;
	}

	/** @param array<array-key, mixed> $files */
	private function requestUploading(array $files): ServerRequestInterface
	{
		$request = $this->createStub(ServerRequestInterface::class);
		$request->method('getParsedBody')->willReturn([]);
		$request->method('getUploadedFiles')->willReturn($files);

		return $request;
	}
}
