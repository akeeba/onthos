<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\UnitTest\Library\Issues;

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\Library\Issues\IssueManager;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\AbsentIssue;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\Leftover;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\Orphaned;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\PlainClass;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\ScriptedIssue;
use Akeeba\Onthos\UnitTest\Library\Issues\Doubles\UnrelatedInvokable;
use Akeeba\Onthos\UnitTest\Stubs\FakeExtension;
use Akeeba\Onthos\UnitTest\Stubs\KnownBugTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Runs the detectors against one extension and answers "is it affected by X?".
 *
 * The slug lookup matters beyond display: `item.fix` passes the `issue` request parameter straight to
 * hasIssue()/getIssue(), so a fix can only ever be applied for an issue the extension REALLY has.
 */
#[CoversClass(IssueManager::class)]
class IssueManagerTest extends TestCase
{
	use KnownBugTrait;

	public function testOnlyTheIssuesThatApplyAreKept(): void
	{
		$manager = new IssueManager([ScriptedIssue::class, AbsentIssue::class], FakeExtension::make());

		$this->assertCount(1, $manager->getIssues());
		$this->assertInstanceOf(ScriptedIssue::class, $manager->getIssues()[0]);
	}

	public function testAnIssueIsFoundByItsShortNameInAnyCase(): void
	{
		$manager = new IssueManager([ScriptedIssue::class], FakeExtension::make());

		foreach (['scriptedissue', 'ScriptedIssue', 'SCRIPTEDISSUE'] as $slug)
		{
			$this->assertTrue($manager->hasIssue($slug), $slug);
			$this->assertInstanceOf(ScriptedIssue::class, $manager->getIssue($slug), $slug);
		}
	}

	public function testAnIssueIsFoundByItsFullyQualifiedName(): void
	{
		$manager = new IssueManager([ScriptedIssue::class], FakeExtension::make());

		$this->assertTrue($manager->hasIssue(ScriptedIssue::class));
		$this->assertInstanceOf(ScriptedIssue::class, $manager->getIssue(ScriptedIssue::class));
	}

	public function testAnIssueThatDoesNotApplyIsNotFound(): void
	{
		$manager = new IssueManager([ScriptedIssue::class, AbsentIssue::class], FakeExtension::make());

		$this->assertFalse($manager->hasIssue('absentissue'));
		$this->assertNull($manager->getIssue('absentissue'));
	}

	public function testAnUnknownIssueIsNotFound(): void
	{
		$manager = new IssueManager([ScriptedIssue::class], FakeExtension::make());

		foreach (['', 'nosuchissue', 'scripted', 'scriptedissue2', 'Foo\\Bar'] as $slug)
		{
			$this->assertFalse($manager->hasIssue($slug), $slug);
			$this->assertNull($manager->getIssue($slug), $slug);
		}
	}

	/**
	 * Only the short name is compared, so a namespace in front of it is ignored rather than trusted.
	 */
	public function testAForeignNamespaceInFrontOfAKnownShortNameStillOnlyMatchesTheRealIssue(): void
	{
		$manager = new IssueManager([ScriptedIssue::class], FakeExtension::make());

		$this->assertSame($manager->getIssue('scriptedissue'), $manager->getIssue('Evil\\ScriptedIssue'));
	}

	public function testClassesThatDoNotExistAreIgnored(): void
	{
		$manager = new IssueManager(['Akeeba\\Nope\\NoSuchIssue', ScriptedIssue::class], FakeExtension::make());

		$this->assertCount(1, $manager->getIssues());
	}

	public function testClassesImplementingNoInterfaceAreIgnored(): void
	{
		$manager = new IssueManager([PlainClass::class, ScriptedIssue::class], FakeExtension::make());

		$this->assertCount(1, $manager->getIssues());
	}

	/**
	 * A class which implements some unrelated interface is not an issue. It used to pass the filter —
	 * class_implements()'s second parameter is the boolean $autoload, not an interface to look for — and
	 * was then instantiated, invoked and kept, after which hasIssue()'s IssueInterface-typed callback threw
	 * a TypeError.
	 */
	public function testClassesImplementingAnUnrelatedInterfaceAreIgnored(): void
	{
		$manager = new IssueManager([UnrelatedInvokable::class, ScriptedIssue::class], FakeExtension::make());

		$this->assertCount(1, $manager->getIssues());
		$this->assertTrue($manager->hasIssue('scriptedissue'));
	}

	/**
	 * Every file and folder missing makes an extension both a Leftover and (having no package) an Orphan.
	 * Only Leftover is useful: adopting a leftover into a package would be meaningless.
	 */
	public function testALeftoverIsNotAlsoReportedAsOrphaned(): void
	{
		$manager = new IssueManager([Leftover::class, Orphaned::class], FakeExtension::make());

		$this->assertTrue($manager->hasIssue('leftover'));
		$this->assertFalse($manager->hasIssue('orphaned'));
		$this->assertCount(1, $manager->getIssues());
	}

	public function testAnOrphanOnItsOwnIsReported(): void
	{
		$manager = new IssueManager([Orphaned::class], FakeExtension::make());

		$this->assertTrue($manager->hasIssue('orphaned'));
	}

	public function testRemoveIssuesCanLeaveTheExtensionWithNoIssues(): void
	{
		$manager = new IssueManager([ScriptedIssue::class, AbsentIssue::class], FakeExtension::make());

		$manager->removeIssues(['scriptedissue']);

		$this->assertFalse($manager->hasIssue('scriptedissue'));
		$this->assertCount(0, $manager->getIssues());
	}

	public function testRemoveIssuesAcceptsFQNsAndAnyCase(): void
	{
		$manager = new IssueManager([ScriptedIssue::class, AbsentIssue::class], FakeExtension::make());

		$manager->removeIssues([ScriptedIssue::class, 'ABSENTISSUE']);

		$this->assertCount(0, $manager->getIssues());

		// Removing again, or removing what was never there, is a no-op.
		$manager->removeIssues(['scriptedissue', 'nosuchissue']);
		$this->assertCount(0, $manager->getIssues());
	}

	public function testRemoveIssuesLeavesOtherIssuesInPlace(): void
	{
		$manager = new IssueManager([ScriptedIssue::class, AbsentIssue::class], FakeExtension::make());

		$manager->removeIssues(['absentissue']);

		$this->assertTrue($manager->hasIssue('scriptedissue'));
		$this->assertCount(1, $manager->getIssues());
	}

	/**
	 * The production list must contain real detectors only, each exactly once, so that a slug names
	 * exactly one of them.
	 */
	public function testTheKnownIssuesAreDistinctIssueClasses(): void
	{
		$all    = IssueManager::getAllKnownIssues();
		$shorts = array_map(static fn(string $c): string => strtolower(substr($c, strrpos($c, '\\') + 1)), $all);

		$this->assertSame(array_values(array_unique($shorts)), $shorts);

		foreach ($all as $class)
		{
			$this->assertTrue(class_exists($class), $class);
			$this->assertContains(
				\Akeeba\Component\Onthos\Administrator\Library\Issues\IssueInterface::class,
				class_implements($class),
				$class
			);
		}
	}
}
