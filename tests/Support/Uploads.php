<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Support;

use Psr\Http\Message\StreamInterface;

/**
 * Uploaded files as PHP keeps them: real bytes in a temporary file, so their type can be read
 * from what they hold rather than from what the browser claimed.
 */
final class Uploads
{
	public const string PDF = "%PDF-1.4\n";
	public const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0";
	public const string SVG = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

	/** @var list<string> */
	private static array $files = [];

	/** A temporary file holding these bytes, as PHP stores an upload. */
	public static function stored(string $bytes): string
	{
		$path = tempnam(sys_get_temp_dir(), 'upload');
		file_put_contents($path, $bytes);
		self::$files[] = $path;

		return $path;
	}

	public static function removeAll(): void
	{
		foreach (self::$files as $path) {
			@unlink($path);
		}

		self::$files = [];
	}

	/** A stream over these bytes with no file behind it, left at this position. */
	public static function inMemory(string $bytes, int $position = 0): StreamInterface
	{
		return new class($bytes, $position) implements StreamInterface {
			public function __construct(private string $bytes, private int $position) {}
			public function __toString(): string { return $this->bytes; }
			public function close(): void {}
			public function detach() { return null; }
			public function getSize(): ?int { return strlen($this->bytes); }
			public function tell(): int { return $this->position; }
			public function eof(): bool { return $this->position >= strlen($this->bytes); }
			public function isSeekable(): bool { return true; }
			public function seek(int $offset, int $whence = SEEK_SET): void { $this->position = $offset; }
			public function rewind(): void { $this->position = 0; }
			public function isWritable(): bool { return false; }
			public function write(string $string): int { throw new \LogicException('Read-only.'); }
			public function isReadable(): bool { return true; }
			public function read(int $length): string
			{
				$chunk = substr($this->bytes, $this->position, $length);
				$this->position += strlen($chunk);

				return $chunk;
			}
			public function getContents(): string { return $this->read(PHP_INT_MAX); }
			public function getMetadata(?string $key = null) { return $key === null ? [] : null; }
		};
	}

	/** A stream whose bytes are in the file at this path, as a server's uploads are. */
	public static function onDisk(string $path): StreamInterface
	{
		$stream = self::inMemory((string) file_get_contents($path));

		return new class($stream, $path) implements StreamInterface {
			public function __construct(private StreamInterface $inner, private string $path) {}
			public function __toString(): string { return (string) $this->inner; }
			public function close(): void {}
			public function detach() { return null; }
			public function getSize(): ?int { return $this->inner->getSize(); }
			public function tell(): int { return $this->inner->tell(); }
			public function eof(): bool { return $this->inner->eof(); }
			public function isSeekable(): bool { return true; }
			public function seek(int $offset, int $whence = SEEK_SET): void { $this->inner->seek($offset, $whence); }
			public function rewind(): void { $this->inner->rewind(); }
			public function isWritable(): bool { return false; }
			public function write(string $string): int { throw new \LogicException('Read-only.'); }
			public function isReadable(): bool { return true; }
			public function read(int $length): string { throw new \LogicException('A stream with a file behind it is not read to tell its type.'); }
			public function getContents(): string { return $this->inner->getContents(); }
			public function getMetadata(?string $key = null) { return $key === 'uri' ? $this->path : null; }
		};
	}
}
