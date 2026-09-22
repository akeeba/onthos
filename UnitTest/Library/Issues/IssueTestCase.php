<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use Akeeba\Onthos\UnitTest\Stubs\SiteRoot;
use PHPUnit\Framework\TestCase;

/**
 * Base class for the issue detector tests.
 *
 * Detectors decide on paths RELATIVE to JPATH_ROOT, which they test with the real
 * fileReallyExists(). present() creates a real file there; missing() names one that does not exist.
 */
abstract class IssueTestCase extends TestCase
{
	protected SiteRoot $site;

	protected function setUp(): void
	{
		parent::setUp();

		$this->site = new SiteRoot();
	}

	protected function tearDown(): void
	{
		$this->site->remove();

		parent::tearDown();
	}

	protected function present(string $name): string
	{
		return $this->site->file($name);
	}

	protected function presentDir(string $name): string
	{
		return $this->site->dir($name);
	}

	protected function missing(string $name): string
	{
		return $this->site->path($name);
	}

	protected function extension(array $row = [], array $properties = []): FakeExtension
	{
		return FakeExtension::make($row, $properties);
	}
}
