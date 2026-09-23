<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Minimal Joomla (and PSR) symbol stubs for the unit test suite.
 *
 * The issue detectors, the core-extension list and the filesystem/table helpers reference a handful of
 * CMS symbols: `Text` for labels and error messages, `Version` for the running Joomla version,
 * `LogLevel` for severities, `DatabaseDriver::splitSql()` for reading SQL files. These stubs make the
 * classes loadable and runnable in isolation; they do not make the CMS available, and they are not
 * meant to.
 *
 * Three rules keep this file honest.
 *
 * 1. **Every declaration is guarded with `class_exists(..., false)`**. If a real Joomla is on the
 *    autoloader, the real class always wins.
 * 2. **A stub carries no behaviour a test could mistake for the real thing.** Where a method has to
 *    return something, it returns the most inert value that lets the caller proceed. `Text` returns the
 *    language key itself, so a test asserts on keys, never on translated wording.
 * 3. **Where fidelity genuinely matters, the real implementation is copied and the provenance is
 *    stated.** `LogLevel`'s constants are copied verbatim from psr/log, because severities are compared
 *    as strings. `DatabaseDriver::splitSql()` is the one deliberate simplification; its docblock says
 *    why that cannot change any outcome a test asserts.
 *
 * Keep this file short. A growing stub set is a signal that the class under test wants a seam, or that
 * it belongs in the end-to-end suite instead. See tests/README.md.
 */

namespace Psr\Log {
	defined('_JEXEC') || die;

	/**
	 * Copied verbatim from psr/log 3.0 (Psr\Log\LogLevel).
	 */
	if (!class_exists(LogLevel::class, false))
	{
		class LogLevel
		{
			const EMERGENCY = 'emergency';
			const ALERT     = 'alert';
			const CRITICAL  = 'critical';
			const ERROR     = 'error';
			const WARNING   = 'warning';
			const NOTICE    = 'notice';
			const INFO      = 'info';
			const DEBUG     = 'debug';
		}
	}
}

namespace Joomla\CMS\Language {
	/**
	 * Returns language keys untranslated. sprintf/plural append their arguments, so a test can still see
	 * which values were passed without depending on any wording.
	 */
	if (!class_exists(Text::class, false))
	{
		class Text
		{
			public static function _($string, ...$ignored)
			{
				return $string;
			}

			public static function sprintf($string, ...$args)
			{
				return implode(' ', array_merge([$string], array_map('strval', $args)));
			}

			public static function plural($string, $n, ...$args)
			{
				return implode(' ', array_merge([$string, (string) $n], array_map('strval', $args)));
			}
		}
	}
}

namespace Joomla\CMS {
	/**
	 * The running Joomla version, as far as CoreExtensions is concerned. Matches JVERSION in the
	 * bootstrap.
	 */
	if (!class_exists(Version::class, false))
	{
		final class Version
		{
			public const MAJOR_VERSION = 6;
			public const MINOR_VERSION = 1;
			public const PATCH_VERSION = 0;
		}
	}
}

namespace Joomla\Registry {
	/**
	 * Stand-in for Joomla\Registry\Registry: a flat key/value store with no dot-notation traversal.
	 * Nothing under test reads anything but top-level keys.
	 */
	if (!class_exists(Registry::class, false))
	{
		class Registry
		{
			/** @var array<string,mixed> */
			private $data = [];

			public function __construct($data = null)
			{
				if (\is_string($data))
				{
					$data = json_decode($data, true);
				}

				if (\is_object($data))
				{
					$data = get_object_vars($data);
				}

				$this->data = \is_array($data) ? $data : [];
			}

			public function get($key, $default = null)
			{
				return $this->data[$key] ?? $default;
			}

			public function set($key, $value = null)
			{
				$this->data[$key] = $value;

				return $value;
			}
		}
	}
}

namespace Joomla\Database {
	/**
	 * Only splitSql() is provided, and in simplified form.
	 *
	 * The real DatabaseDriver::splitSql() understands quoted strings, comments and custom delimiters.
	 * This one splits on a semicolon that ends a line. The tests feed it only statements with no embedded
	 * semicolons and no comments, for which both implementations produce the same statements — so the
	 * simplification cannot change any outcome a test asserts. What is under test is what the component
	 * does with each statement, not how Joomla splits a file.
	 */
	if (!class_exists(DatabaseDriver::class, false))
	{
		abstract class DatabaseDriver
		{
			public static function splitSql($sql)
			{
				$statements = preg_split('/;\s*$/m', (string) $sql) ?: [];

				return array_values(array_filter(array_map('trim', $statements), static fn($s) => $s !== ''));
			}
		}
	}

	/**
	 * The database-awareness contract UpgradeModel implements. Nothing under test opens a connection; the
	 * stubs exist so the class can be loaded and its pure helpers exercised.
	 */
	if (!interface_exists(DatabaseAwareInterface::class, false))
	{
		interface DatabaseAwareInterface
		{
		}
	}

	if (!trait_exists(DatabaseAwareTrait::class, false))
	{
		trait DatabaseAwareTrait
		{
			private $db;

			public function setDatabase($db): void
			{
				$this->db = $db;
			}

			protected function getDatabase()
			{
				return $this->db;
			}
		}
	}
}

namespace Joomla\CMS\MVC\Model {
	/**
	 * Stand-in for Joomla's model base class. UpgradeModel only needs it to exist: everything the tests
	 * reach is declared on UpgradeModel itself.
	 */
	if (!class_exists(BaseModel::class, false))
	{
		abstract class BaseModel
		{
			public function __construct($config = [])
			{
			}
		}
	}
}

namespace Joomla\Filter {
	/**
	 * Only the CMD filter is provided, copied from Joomla's InputFilter::clean(): strip anything which is
	 * not a letter, digit, underscore, dot or dash, then strip leading dots. Extension::make() uses it to
	 * sanitise an extension `type` before turning it into a class name, so the exact character set matters.
	 */
	if (!class_exists(InputFilter::class, false))
	{
		class InputFilter
		{
			public function clean($source, $type = 'string')
			{
				if (strtoupper($type) !== 'CMD')
				{
					return $source;
				}

				return ltrim((string) preg_replace('/[^A-Z0-9_\.-]/i', '', (string) $source), '.');
			}
		}
	}
}

