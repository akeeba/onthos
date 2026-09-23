<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Model;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Model\UpgradeModel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use SimpleXMLElement;

/**
 * The name-to-extension mapping the upgrade steps are built on.
 *
 * Both methods here are pure, and both feed adoptMyExtensions(), which UPDATEs #__extensions. Getting the
 * criteria wrong would either silently adopt nothing or, worse, adopt somebody else's row: `mod_foo` and
 * `amod_foo` are the same element with different client_ids, and a library's element is not its name.
 *
 * The steps which touch the filesystem and the database are covered end-to-end instead; see
 * tests/integration.
 */
#[CoversClass(UpgradeModel::class)]
class UpgradeModelTest extends TestCase
{
	private UpgradeModel $model;

	protected function setUp(): void
	{
		parent::setUp();

		$this->model = new UpgradeModel();
	}

	private function call(string $method, mixed ...$arguments): mixed
	{
		// No setAccessible(): private methods have been reflection-invokable since PHP 8.1, and the call is
		// deprecated as of 8.5.
		return (new ReflectionMethod($this->model, $method))->invoke($this->model, ...$arguments);
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, int|string>}>
	 */
	public static function provideExtensionNames(): array
	{
		return [
			'a package'              => ['pkg_onthos', ['type' => 'package', 'element' => 'pkg_onthos']],
			'a component'            => ['com_onthos', ['type' => 'component', 'element' => 'com_onthos']],
			'a plugin'               => ['plg_system_example', ['type' => 'plugin', 'folder' => 'system', 'element' => 'example']],
			'a plugin with an underscore in its element' => [
				'plg_system_my_plugin',
				['type' => 'plugin', 'folder' => 'system', 'element' => 'my_plugin'],
			],
			'a site module'          => ['mod_example', ['type' => 'module', 'element' => 'mod_example', 'client_id' => 0]],
			'an administrator module' => ['amod_example', ['type' => 'module', 'element' => 'mod_example', 'client_id' => 1]],
			'a file extension'       => ['file_example', ['type' => 'file', 'element' => 'file_example']],
			'a library'              => ['lib_example', ['type' => 'library', 'element' => 'example']],
			'something unrecognised' => ['nonsense', []],
			'an empty name'          => ['', []],
		];
	}

	#[DataProvider('provideExtensionNames')]
	public function testAnExtensionNameBecomesTheCriteriaWhichIdentifyIt(string $name, array $expected): void
	{
		$this->assertSame($expected, $this->call('extensionNameToCriteria', $name));
	}

	/**
	 * A site module and an administrator module of the same name differ only by client_id. Losing that
	 * distinction would have an upgrade step act on the wrong one.
	 */
	public function testSiteAndAdministratorModulesAreToldApart(): void
	{
		$site  = $this->call('extensionNameToCriteria', 'mod_login');
		$admin = $this->call('extensionNameToCriteria', 'amod_login');

		$this->assertSame($site['element'], $admin['element']);
		$this->assertSame(0, $site['client_id']);
		$this->assertSame(1, $admin['client_id']);
	}

	/**
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function providePackageManifestNodes(): array
	{
		return [
			'a component' => ['<file type="component" id="com_onthos">com_onthos.zip</file>', 'com_onthos'],
			'a plugin'    => ['<file type="plugin" id="example" group="system">x.zip</file>', 'plg_system_example'],
			'a library'   => ['<file type="library" id="example">x.zip</file>', 'lib_example'],
			'a site module'  => ['<file type="module" id="mod_example">x.zip</file>', 'mod_example'],
			'an admin module' => ['<file type="module" id="mod_example" client="administrator">x.zip</file>', 'amod_example'],
			'a file extension' => ['<file type="file" id="file_example">x.zip</file>', 'file_example'],
			'no id'       => ['<file type="component">x.zip</file>', null],
			'no type'     => ['<file id="com_onthos">x.zip</file>', null],
			'an unknown type' => ['<file type="nonsense" id="x">x.zip</file>', null],
		];
	}

	#[DataProvider('providePackageManifestNodes')]
	public function testAPackageManifestNodeBecomesAnExtensionName(string $xml, ?string $expected): void
	{
		$this->assertSame($expected, $this->call('xmlNodeToExtensionName', new SimpleXMLElement($xml)));
	}

	/**
	 * The two methods are each other's inverse for everything the package can contain, which is what makes
	 * adoptMyExtensions() able to go from a manifest to the rows it must update.
	 */
	public function testAManifestNodeRoundTripsToUsableCriteria(): void
	{
		$name = $this->call(
			'xmlNodeToExtensionName',
			new SimpleXMLElement('<file type="module" id="mod_example" client="administrator">x.zip</file>')
		);

		$this->assertSame(
			['type' => 'module', 'element' => 'mod_example', 'client_id' => 1],
			$this->call('extensionNameToCriteria', $name)
		);
	}

	/**
	 * Every step named in postflight() has to exist, or runIsolated() would swallow the resulting Error and
	 * the step would silently never run.
	 */
	public function testEveryStepNamedInPostflightExists(): void
	{
		$source = file_get_contents(ONTHOS_UNITTEST_REPO . '/component/backend/src/Model/UpgradeModel.php');

		preg_match_all("/^\t{5,6}'([a-zA-Z]+)',$/m", $source, $matches);

		$this->assertNotEmpty($matches[1], 'No steps were found; this test proves nothing.');

		foreach (array_unique($matches[1]) as $step)
		{
			$this->assertTrue(
				method_exists($this->model, $step),
				"postflight() names a step '$step' which UpgradeModel does not have."
			);
		}
	}
}
