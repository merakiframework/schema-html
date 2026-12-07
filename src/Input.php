<?php
declare(strict_types=1);

namespace Meraki\Schema\Html;

use Meraki\Schema\Field\Unreceived;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use ArrayAccess;

/**
 * A normalized, read-only view over request input that smooths over PHP's
 * request-data quirks so it can be fed straight to a schema:
 *
 * - Empty strings (a present-but-unfilled field) become null. Presence is still
 *   recoverable via has(): a submitted-but-empty field is has()===true with
 *   get()===null, whereas an absent field is has()===false.
 * - The checkbox convention 'on' becomes boolean true.
 * - Uploaded files are merged in alongside body fields, keyed by input name,
 *   each as a { name, type, size } metadata array (ready for the File field).
 *   One that never arrived — too large, or cut off — is an {@see Unreceived}
 *   instead, so the field fails saying so; one the server could not store
 *   raises {@see UploadFailed}. No file chosen is no entry at all.
 * - Nested names like price[amount] are accessible as arrays, objects, or via
 *   chained get(): $input->get('price')->get('amount').
 *
 * Build it from PSR-7 (fromPsrRequest), the superglobals (fromGlobals), or a
 * single already-merged array (the constructor, mainly for tests).
 *
 * @implements ArrayAccess<string, mixed>
 */
final class Input implements ArrayAccess
{
	/** @var array<array-key, mixed> */
	private array $data;

	/**
	 * @param array<array-key, mixed> $data A single, already-merged body+files array.
	 */
	public function __construct(array $data)
	{
		$this->data = self::normalize($data);
	}

	/**
	 * @throws UploadFailed if the server could not store an upload
	 */
	public static function fromGlobals(): self
	{
		return new self(array_replace_recursive($_POST, self::normalizeUploadedFiles($_FILES)));
	}

	/**
	 * @throws UploadFailed if the server could not store an upload
	 */
	public static function fromPsrRequest(ServerRequestInterface $request): self
	{
		$body = $request->getParsedBody();
		$body = is_array($body) ? $body : [];

		return new self(array_replace_recursive($body, self::normalizePsrFiles($request->getUploadedFiles())));
	}

	public function get(string $name, mixed $default = null): mixed
	{
		$value = array_key_exists($name, $this->data) ? $this->data[$name] : $default;

		return is_array($value) ? new self($value) : $value;
	}

	public function has(string $name): bool
	{
		return array_key_exists($name, $this->data);
	}

	/**
	 * @return array<array-key, mixed>
	 */
	public function toArray(): array
	{
		return $this->data;
	}

	public function offsetExists(mixed $offset): bool
	{
		return $this->has((string) $offset);
	}

	public function offsetGet(mixed $offset): mixed
	{
		return $this->get((string) $offset);
	}

	public function offsetSet(mixed $offset, mixed $value): void
	{
		throw new \LogicException('Input is read-only.');
	}

	public function offsetUnset(mixed $offset): void
	{
		throw new \LogicException('Input is read-only.');
	}

	public function __get(string $name): mixed
	{
		return $this->get($name);
	}

	public function __isset(string $name): bool
	{
		return $this->has($name);
	}

	/**
	 * @param array<array-key, mixed> $data
	 * @return array<array-key, mixed>
	 */
	private static function normalize(array $data): array
	{
		$normalized = [];

		foreach ($data as $key => $value) {
			$normalized[$key] = self::normalizeValue($value);
		}

		return $normalized;
	}

	private static function normalizeValue(mixed $value): mixed
	{
		if (is_array($value)) {
			return self::normalize($value);
		}

		// A present-but-unfilled field arrives as '' rather than being absent.
		if ($value === '') {
			return null;
		}

		// Checked checkboxes submit the string 'on'; unchecked ones are absent.
		if ($value === 'on') {
			return true;
		}

		return $value;
	}

	/**
	 * Reorganises the $_FILES superglobal into a name-keyed structure of
	 * { name, type, size } metadata arrays (mirroring nested input names).
	 *
	 * @param array<array-key, mixed> $files
	 * @return array<array-key, mixed>
	 * @throws UploadFailed
	 */
	private static function normalizeUploadedFiles(array $files): array
	{
		$normalized = [];

		foreach ($files as $key => $info) {
			if (!is_array($info) || !isset($info['name'])) {
				continue;
			}

			$entry = self::reorganizeFile($info, (string) $key);

			if ($entry !== null) {
				$normalized[$key] = $entry;
			}
		}

		return $normalized;
	}

	/**
	 * @param array{name: mixed, type: mixed, size: mixed, error?: mixed} $info
	 * @param string $field the input's name, for the message if the server could not store it
	 * @throws UploadFailed
	 */
	private static function reorganizeFile(array $info, string $field): mixed
	{
		if (!is_array($info['name'])) {
			return self::upload($info, $field);
		}

		$result = [];

		foreach (array_keys($info['name']) as $key) {
			$entry = self::reorganizeFile([
				'name' => $info['name'][$key],
				'type' => $info['type'][$key] ?? null,
				'size' => $info['size'][$key] ?? null,
				'error' => $info['error'][$key] ?? UPLOAD_ERR_OK,
			], "{$field}[{$key}]");

			if ($entry !== null) {
				$result[$key] = $entry;
			}
		}

		return $result === [] ? null : $result;
	}

	/**
	 * One upload as the core takes it: its details when it arrived, `null` when no file was chosen.
	 *
	 * @param array{name: mixed, type: mixed, size: mixed, error?: mixed} $info
	 * @return array{name: mixed, type: mixed, size: mixed}|Unreceived|null
	 * @throws UploadFailed
	 */
	private static function upload(array $info, string $field): array|Unreceived|null
	{
		$error = $info['error'] ?? UPLOAD_ERR_NO_FILE;

		return match ($error) {
			UPLOAD_ERR_OK => [
				'name' => $info['name'],
				'type' => $info['type'],
				'size' => $info['size'],
			],
			UPLOAD_ERR_NO_FILE => null,
			default => self::unreceived(is_int($error) ? $error : -1, $field),
		};
	}

	/**
	 * What the user is told about an upload that failed, or the reason it is not theirs to fix.
	 *
	 * Not the scraps that did arrive: a partial upload's name, type and size look fine, so handing
	 * them on would pass a file that is not there.
	 *
	 * @throws UploadFailed if the server could not store it, which every upload will keep hitting
	 *         until the server is fixed, so asking the user to try again would loop them
	 */
	private static function unreceived(int $error, string $field): Unreceived
	{
		return match ($error) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => Unreceived::oversized(),
			UPLOAD_ERR_PARTIAL => Unreceived::interrupted(),
			default => throw UploadFailed::onTheServer($field, $error),
		};
	}

	/**
	 * @param array<array-key, UploadedFileInterface|array> $files
	 * @return array<array-key, mixed>
	 * @throws UploadFailed
	 */
	private static function normalizePsrFiles(array $files, string $prefix = ''): array
	{
		$normalized = [];

		foreach ($files as $key => $file) {
			$field = $prefix === '' ? (string) $key : "{$prefix}[{$key}]";

			if (is_array($file)) {
				$nested = self::normalizePsrFiles($file, $field);

				if ($nested !== []) {
					$normalized[$key] = $nested;
				}

				continue;
			}

			if (!$file instanceof UploadedFileInterface) {
				continue;
			}

			$entry = match ($file->getError()) {
				UPLOAD_ERR_OK => [
					'name' => $file->getClientFilename(),
					'type' => $file->getClientMediaType(),
					'size' => $file->getSize(),
				],
				UPLOAD_ERR_NO_FILE => null,
				default => self::unreceived($file->getError(), $field),
			};

			if ($entry !== null) {
				$normalized[$key] = $entry;
			}
		}

		return $normalized;
	}
}
