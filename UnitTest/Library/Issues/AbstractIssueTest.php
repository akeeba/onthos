<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\AbstractIssue;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\ScriptedIssue;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\UncachedIssue;
use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;

/**
 * The contract every issue detector inherits.
 *
 * fix() is reached straight from the request (`item.fix` takes `action` from the POST data), so the
 * mapping from an action name to a method is the one thing standing between a request parameter and
 * an arbitrary method call: only `onFix<Action>` methods may be reached, and anything else must fail.
 */
#[CoversClass(AbstractIssue::class)]
class AbstractIssueTest extends TestCase
{
	protected function tearDown(): void
	{
		ScriptedIssue::$verdict = true;

		parent::tearDown();
	}

	public function testTheDefaultFixActionRunsOnFixDefault(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		$issue->fix();

		$this->assertSame(['default'], $issue->fixesRun);
	}

	public function testANamedFixActionRunsTheMatchingOnFixMethod(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		$issue->fix('adopt');
		$issue->fix('Adopt');

		$this->assertSame(['adopt', 'adopt'], $issue->fixesRun);
	}

	public function testAnUnknownFixActionIsRefusedWithA500(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		try
		{
			$issue->fix('nonexistent');

			$this->fail('An unknown fix action was accepted.');
		}
		catch (RuntimeException $e)
		{
			$this->assertSame(500, $e->getCode());
			$this->assertSame('COM_ONTHOS_ITEM_ERR_NO_SUCH_ACTION', $e->getMessage());
		}

		$this->assertSame([], $issue->fixesRun);
	}

	/**
	 * The action name is appended to "onFix", so it can only ever reach methods with that prefix. A
	 * request naming a real public method (doTest is protected here, getSlug is public) must not call it.
	 */
	public function testAFixActionCannotReachMethodsOutsideTheOnFixFamily(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		foreach (['getSlug', 'doTest', '__invoke', '../default'] as $action)
		{
			try
			{
				$issue->fix($action);

				$this->fail("The fix action '$action' was accepted.");
			}
			catch (RuntimeException $e)
			{
				$this->assertSame(500, $e->getCode());
			}
		}

		$this->assertSame(0, $issue->evaluations);
		$this->assertSame([], $issue->fixesRun);
	}

	public function testTheVerdictIsCachedByDefault(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		$this->assertTrue($issue());

		ScriptedIssue::$verdict = false;

		$this->assertTrue($issue(), 'A cached verdict changed.');
		$this->assertSame(1, $issue->evaluations);
	}

	public function testAnUncachedIssueIsReEvaluatedEveryTime(): void
	{
		$issue = new UncachedIssue(FakeExtension::make());

		$this->assertTrue($issue());

		ScriptedIssue::$verdict = false;

		$this->assertFalse($issue());
		$this->assertSame(2, $issue->evaluations);
	}

	public function testTheSlugIsTheLowercasedShortClassName(): void
	{
		$this->assertSame('scriptedissue', (new ScriptedIssue(FakeExtension::make()))->getSlug());
	}

	public function testLabelsAreLanguageKeysDerivedFromTheSlug(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		$this->assertSame('COM_ONTHOS_ISSUES_LBL_scriptedissue', $issue->getLabel());
		$this->assertSame('COM_ONTHOS_ISSUES_DESCRIPTION_scriptedissue', $issue->getDescription());
		$this->assertSame('COM_ONTHOS_ISSUES_ICON_scriptedissue', $issue->getIcon());
	}

	public function testTheDefaultsAreInfoSeverityAndNoFixAvailable(): void
	{
		$issue = new ScriptedIssue(FakeExtension::make());

		$this->assertSame(LogLevel::INFO, $issue->getSeverity());
		$this->assertSame('issues/nofixavailable', $issue->getDetailsTemplate());
	}
}
