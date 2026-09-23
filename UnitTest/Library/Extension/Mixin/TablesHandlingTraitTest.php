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
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile("CREATE TABLE #__e2e_bare (\n  id INT\n);"));

		$this->assertSame(['#__e2e_bare'], $harness->getTables());
	}

	public function testAnUnquotedPrefixedTableNameWithNoSpaceIsExtractedExactly(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE IF NOT EXISTS #__e2e_bare (id INT);'));

		$this->assertSame(['#__e2e_bare'], $harness->getTables());
	}

	/**
	 * The prefix is swapped for a marker before parsing, so anything which merely LOOKS like a prefixed name
	 * elsewhere in the statement — inside a string literal, say — must not become the table name.
	 */
	public function testAnUnquotedPrefixedTableNameIsExtractedAlongsideALiteralThatLooksLikeOne(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile(
			$this->sqlFile("CREATE TABLE #__e2e_bare (\n  id INT,\n  note VARCHAR(255) DEFAULT 'see #__e2e_other'\n);")
		);

		$this->assertSame(['#__e2e_bare'], $harness->getTables());
	}

	/**
	 * `#__` is a Joomla! convention, not a requirement, and MySQL's identifier rules are far wider than the
	 * convention. A quoted name is therefore taken verbatim, dashes and all.
	 */
	public function testAQuotedNameIsTakenVerbatimWhateverIsInIt(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE `#__e2e-with-dashes` (`id` INT);'));

		$this->assertSame(['#__e2e-with-dashes'], $harness->getTables());
	}

	public function testATableWithNoJoomlaPrefixAtAllIsStillTheExtensionsOwn(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE `e2e_no_prefix` (`id` INT);'));

		$this->assertSame(['e2e_no_prefix'], $harness->getTables());
	}

	/**
	 * Joomla's quoteName() splits a name on the dot, so `otherdb.victim` becomes `otherdb`.`victim` and a
	 * Forced Uninstall would DROP a table in a different database. No legitimate extension does this.
	 */
	public function testADatabaseQualifiedNameIsRefused(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile(
			$this->sqlFile(
				<<<SQL
				CREATE TABLE otherdb.victim (id INT);
				CREATE TABLE `otherdb`.`victim2` (`id` INT);
				CREATE TABLE `#__e2e_mine` (`id` INT);
				SQL
			)
		);

		$this->assertSame(['#__e2e_mine'], array_values($harness->getTables()));
	}

	/**
	 * `CREATE TABLE IF NOT EXISTS `#__users`` in a sloppy or hostile manifest would otherwise have Forced
	 * Uninstall drop the site's user accounts. Security audit finding H2.
	 */
	public function testCoreJoomlaTablesAreRefused(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile(
			$this->sqlFile(
				<<<SQL
				CREATE TABLE IF NOT EXISTS `#__users` (`id` INT);
				CREATE TABLE `#__extensions` (`extension_id` INT);
				CREATE TABLE `#__e2e_mine` (`id` INT);
				SQL
			)
		);

		$this->assertSame(['#__e2e_mine'], array_values($harness->getTables()));
	}

	/**
	 * The `#__` placeholder is not required, so a core table named with the site's REAL prefix has to be
	 * caught as well. The harness's prefix is `jos_`.
	 */
	public function testACoreTableNamedWithTheSitesRealPrefixIsRefused(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE `jos_users` (`id` INT);'));

		$this->assertSame([], $harness->getTables());
	}

	public function testACoreTableNamedWithAForeignPrefixIsNotDetected(): void
	{
		// Documented limitation: with the site prefix `abc_`, `jos_users` cannot be told apart from a real table.
		$harness = new TablesHandlingHarness('component', $this->element, prefix: 'abc_');
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE `jos_users` (`id` INT);'));

		$this->assertSame(['jos_users'], $harness->getTables());
	}

	/**
	 * com_admin reaches this code through the `file`/`com_admin` bodge and genuinely owns the core tables.
	 * The Missing Tables check for Joomla itself depends on seeing them.
	 */
	public function testACoreExtensionKeepsTheCoreTablesItOwns(): void
	{
		$harness = new TablesHandlingHarness('component', $this->element, isCore: true);
		$harness->parseSqlFile($this->sqlFile('CREATE TABLE IF NOT EXISTS `#__users` (`id` INT);'));

		$this->assertSame(['#__users'], $harness->getTables());
	}

	/**
	 * A manifest is free to say `<schemapath>../com_finder/sql</schemapath>`, and Forced Uninstall would then
	 * drop the tables it found in another component's folder.
	 */
	public function testAManifestSqlPathEscapingTheExtensionFolderIsRefused(): void
	{
		$victimDir = JPATH_ADMINISTRATOR . '/components/com_e2evictim/sql';

		@mkdir($victimDir, 0777, true);
		file_put_contents($victimDir . '/install.mysql.sql', 'CREATE TABLE `#__e2e_victim` (`id` INT);');

		$this->sqlFile('CREATE TABLE `#__e2e_mine` (`id` INT);', 'install.mysql.sql');

		$xml = new SimpleXMLElement(
			<<<XML
			<extension type="component">
				<install>
					<sql>
						<file driver="mysql" charset="utf8">sql/install.mysql.sql</file>
						<file driver="mysql" charset="utf8">../com_e2evictim/sql/install.mysql.sql</file>
					</sql>
				</install>
				<update>
					<schemas>
						<schemapath type="mysql">../com_e2evictim/sql</schemapath>
					</schemas>
				</update>
			</extension>
			XML
		);

		$harness = new TablesHandlingHarness('component', $this->element);
		$harness->parseManifest($xml);

		@unlink($victimDir . '/install.mysql.sql');
		@rmdir($victimDir);
		@rmdir(\dirname($victimDir));

		$this->assertSame(['#__e2e_mine'], array_values($harness->getTables()));
	}

	/**
	 * Known issue #16: the manifest's SQL paths were resolved under `administrator/components/<element>` for
	 * EVERY extension type, so a plugin or module declaring install SQL never had its tables found.
	 */
	public function testTheExtensionBasePathFollowsTheExtensionType(): void
	{
		$this->assertSame(
			JPATH_ADMINISTRATOR . '/components/com_foo',
			(new TablesHandlingHarness('component', 'com_foo'))->callGetExtensionBasePath()
		);
		$this->assertSame(
			JPATH_PLUGINS . '/system/foo',
			(new TablesHandlingHarness('plugin', 'foo', 'system'))->callGetExtensionBasePath()
		);
		$this->assertSame(
			JPATH_ADMINISTRATOR . '/modules/mod_foo',
			(new TablesHandlingHarness('module', 'mod_foo', client_id: 1))->callGetExtensionBasePath()
		);
		$this->assertSame(
			JPATH_SITE . '/modules/mod_foo',
			(new TablesHandlingHarness('module', 'mod_foo', client_id: 0))->callGetExtensionBasePath()
		);
		$this->assertNull((new TablesHandlingHarness('library', 'lib_foo'))->callGetExtensionBasePath());
	}

	private function sqlFile(string $sql, string $name = 'install.mysql.sql'): string
	{
		$dir = JPATH_ADMINISTRATOR . '/components/' . $this->element . '/sql';

		@mkdir($dir, 0777, true);
		file_put_contents($dir . '/' . $name, $sql);

		return $dir . '/' . $name;
	}
}
