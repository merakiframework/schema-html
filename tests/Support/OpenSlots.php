<?php
declare(strict_types=1);

namespace Meraki\Schema\Html\Support;

use Meraki\Schema\Field\Slot\Availability;
use Meraki\Schema\Field\Slot\Source;
use Meraki\Schema\Field\Slot\SourceId;
use Meraki\Schema\Field\Slot\Type;
use Meraki\Schema\Field\Slot\Value;

/**
 * A slot source that offers every slot, for tests that need a slot field and are about how it
 * is drawn rather than what it accepts.
 */
final readonly class OpenSlots implements Source
{
	public SourceId $id;

	public function __construct(
		public Type $slotType,
		string $id = 'open',
	) {
		$this->id = new SourceId($id);
	}

	public function availabilityOf(Value $slot): Availability
	{
		return Availability::Available;
	}
}
