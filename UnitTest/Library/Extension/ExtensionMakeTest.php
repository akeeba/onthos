<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Extension;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\Extension;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Extension::make() turns an #__extensions row into the right object — or refuses, in one predictable way.
 *
 * The `type` column is not ours. It is whatever is in the database, and Onthos is for sites whose database
 * is in a state Joomla cannot cope with, so a nonsense value is exactly the sort of thing it will meet.
 * Every unsupported type has to come back as InvalidArgumentException, which the callers handle: a
 * different kind of failure takes the whole page down. Security audit finding I4.
 */
#[CoversClass(Extension::class)]
class ExtensionMakeTest extends TestCase
{
	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function provideUnsupportedTypes(): array
	{
		return [
			// Resolved to the abstract base class itself, which class_exists() confirms and `new` then
			// refuses: an Error, not the documented exception.
			'the abstract base class'      => ['extension'],
			'the base class, capitalised'  => ['Extension'],
			'the interface'                => ['ExtensionInterface'],
			'a trait in the namespace'     => ['FilesystemOperationsTrait'],
			'a made-up type'               => ['nonsense'],
			'an empty type'                => [''],
			'a missing type'               => [null],
			'a non-string type'            => [42],
			'a type which is only punctuation' => ['../..'],
		];
	}

	#[DataProvider('provideUnsupportedTypes')]
	public function testAnUnsupportedTypeIsRefusedWithTheDocumentedException(mixed $type): void
	{
		$this->expectException(InvalidArgumentException::class);

		Extension::make(
			(object) [
				'extension_id' => random_int(1000, 99999),
				'type'         => $type,
				'element'      => 'e2e_unsupported',
				'folder'       => '',
				'client_id'    => 0,
			]
		);
	}

	/**
	 * The guard must not become a list of names that drifts away from the classes beside it: every concrete
	 * extension type has to keep resolving.
	 */
	public function testEveryKnownTypeResolvesToAConcreteSubclass(): void
	{
		foreach (Extension::KNOWN_TYPES as $type)
		{
			$className = 'Akeeba\\Component\\Onthos\\Administrator\\Library\\Extension\\' . ucfirst($type);

			$this->assertTrue(
				is_subclass_of($className, Extension::class),
				"Extension::make() would refuse the known type '$type'."
			);
		}
	}
}
