<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Wizard;

use Meraki\Schema\Field\Unreceived;
use Meraki\Schema\Html\Element;

/**
 * Default, stateless store: accumulated answers travel in the page as hidden
 * inputs, so no server-side storage is required. It cannot carry file uploads and
 * exposes prior answers in the DOM, so a wizard that asks for a secret refuses it.
 */
final class HiddenFieldStore implements InPageStore
{
	public function load(array $request): State
	{
		$meta = $request['__wizard'] ?? [];
		$step = is_array($meta) ? (int) ($meta['step'] ?? 0) : 0;

		$data = $request;
		unset($data['__wizard']);

		return new State($step, $data);
	}

	public function carry(State $state, array $carry): array
	{
		$inputs = [];

		foreach ($this->flatten($carry) as $name => $value) {
			$inputs[] = new Element('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
		}

		return $inputs;
	}

	/**
	 * Flattens nested (composite) values to bracketed input names, e.g.
	 * ['address' => ['street' => 'x']] => ['address[street]' => 'x']. Empty, null and
	 * false values are dropped (nothing to carry); true is carried as `on`.
	 *
	 * Public so {@see SignedHiddenFieldStore} can sign and re-derive exactly the
	 * same name/value pairs this store emits — two separate implementations would
	 * silently invalidate every signature the moment they drifted apart.
	 *
	 * @internal
	 * @param array<string, mixed> $data
	 * @return array<string, string>
	 */
	public function flatten(array $data, string $prefix = ''): array
	{
		$flat = [];

		foreach ($data as $key => $value) {
			$name = $prefix === '' ? (string) $key : $prefix . '[' . $key . ']';

			if (is_array($value)) {
				$flat += $this->flatten($value, $name);
				continue;
			}

			// A ticked box goes back as a browser sends it, so the next request reads it the same
			// way; an unticked one is sent as nothing, as a browser would.
			if ($value === null || $value === '' || $value === false) {
				continue;
			}

			// An upload that never arrived is nothing to carry: the step that asks for the file
			// draws its input again, empty, as a browser always draws a file input.
			if ($value instanceof Unreceived) {
				continue;
			}

			$flat[$name] = $value === true ? 'on' : (string) $value;
		}

		return $flat;
	}
}
