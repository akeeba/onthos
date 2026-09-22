<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Extension\Mixin;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Extension\Mixin\TablesHandlingTrait;
use Akeeba\Onthos\UnitTest\Stubs\KnownBugTrait;
use PHPSQLParser\PHPSQLParser;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

/**
 * Which database tables belong to an extension, read from its SQL files.
 *
 * This list drives two things: the Missing Tables issue (a CRITICAL finding), and which tables a Forced
 * Uninstall DROPS. A wrong name is therefore either a false alarm or a table the user loses, so the
 * extraction must be exact.
 */
#[CoversTrait(TablesHandlingTrait::class)]
class TablesHandlingTraitTest extends TestCase
{
	use KnownBugTrait;

	private string $element;

	protected function setUp(): void
	{
		parent::setUp();

		if (!class_exists(PHPSQLParser::class))
		{
			$this->markTestSkipped('greenlion/php-sql-parser is not installed. Run `composer install` in the repository root.');
		}

		$this->element = 'com_e2e' . bin2hex(random_bytes(4));
	}

	protected function tearDown(): void
	{
		$base = JPATH_ADMINISTRATOR . '/components/' . $this->element;

		foreach (glob($base . '/sql/*') ?: [] as $file)
		{
			@unlink($file);
		}

		@rmdir($base . '/sql');
		@rmdir($base);

		parent::tearDown();
	}

	public function testCreateTableStatementsYieldTheirPrefixedTableNames(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile(
			$this->sqlFile(
				<<<SQL
				CREATE TABLE IF NOT EXISTS `#__e2e_items` (
				  `id` INT NOT NULL AUTO_INCREMENT,
				  PRIMARY KEY (`id`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

				CREATE TABLE `#__e2e_logs` (
				  `id` INT NOT NULL
				);
				SQL
			)
		);

		$this->assertSame(['#__e2e_items', '#__e2e_logs'], $harness->getTables());
	}

	public function testStatementsOtherThanCreateTableAreIgnored(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile(
			$this->sqlFile(
				<<<SQL
				INSERT INTO `#__e2e_items` (`id`) VALUES (1);
				ALTER TABLE `#__e2e_other` ADD COLUMN `foo` INT;
				DROP TABLE IF EXISTS `#__e2e_gone`;
				SQL
			)
		);

		$this->assertSame([], $harness->getTables());
	}

	public function testDoubleQuotedTableNamesAreUnquoted(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE "#__e2e_pg" ("id" INT);'));

		$this->assertSame(['#__e2e_pg'], $harness->getTables());
	}

	public function testAMissingSqlFileIsANoOp(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile(JPATH_ROOT . '/no/such/file.sql');

		$this->assertSame([], $harness->getTables());
	}

	/**
	 * The manifest's install SQL is read for the MySQL and PostgreSQL drivers alike, and a table declared
	 * by both is listed once.
	 */
	public function testTheManifestsInstallSqlFilesAreReadAndTheResultDeduplicated(): void
	{
		$this->sqlFile('CREATE TABLE `#__e2e_items` (`id` INT);', 'install.mysql.sql');
		$this->sqlFile('CREATE TABLE "#__e2e_items" ("id" INT);', 'install.postgresql.sql');
		$this->sqlFile('CREATE TABLE `#__e2e_ignored` (`id` INT);', 'install.sqlsrv.sql');

		$xml = new SimpleXMLElement(
			<<<XML
			<extension type="component">
				<install>
					<sql>
						<file driver="mysql" charset="utf8">sql/install.mysql.sql</file>
						<file driver="postgresql" charset="utf8">sql/install.postgresql.sql</file>
						<file driver="sqlsrv" charset="utf8">sql/install.sqlsrv.sql</file>
					</sql>
				</install>
			</extension>
			XML
		);

		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseManifest($xml);

		$this->assertSame(['#__e2e_items'], array_values($harness->getTables()));
	}

	/**
	 * `#` starts a comment in MySQL, and PHPSQLParser treats an UNQUOTED `#__table` name accordingly: for
	 * `CREATE TABLE #__e2e_bare (` it reports the table name as `#__e2e_bare (` (with a newline after the
	 * parenthesis), or `#__e2e_bare(id int)` when there is no space. populateTablesFromSQLFile() only trims
	 * quote characters, so that string is stored as the table name.
	 *
	 * Effect: every extension whose SQL does not backtick-quote its table names is reported with the
	 * CRITICAL Missing Tables issue (the mangled name never exists in the database), and a Forced
	 * Uninstall never drops its real tables.
	 */
	public function testAnUnquotedPrefixedTableNameIsExtractedExactly(): void
	{
		$this->knownBug(
			'TablesHandlingTrait::populateTablesFromSQLFile() takes PHPSQLParser\'s TABLE name verbatim; for an '
			. 'unquoted `#__name` PHPSQLParser returns "#__name (" or "#__name(…)", so non-quoting extensions get a '
			. 'false CRITICAL Missing Tables issue and their real tables are never dropped by Forced Uninstall.'
		);

		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile("CREATE TABLE #__e2e_bare (\n  id INT\n);"));

		$this->assertSame(['#__e2e_bare'], $harness->getTables());
	}

	private function sqlFile(string $sql, string $name = 'install.mysql.sql'): string
	{
		$dir = JPATH_ADMINISTRATOR . '/components/' . $this->element . '/sql';

		@mkdir($dir, 0777, true);
		file_put_contents($dir . '/' . $name, $sql);

		return $dir . '/' . $name;
	}
}
