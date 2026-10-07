<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Issues;


use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;

defined('_JEXEC') || die;

/**
 * Manages the tests for discovered extension issues.
 *
 * @since   1.0.0
 */
final class IssueManager
{
	/**
	 * List of known issues affecting the extension managed by the Manager
	 *
	 * @var   array<IssueInterface>
	 * @since 1.0.0
	 */
	private array $issues = [];

	/**
	 * Class constructor.
	 *
	 * The $possibleIssuesToCheck array must contain the FQNs of classes implementing IssueInterface.
	 *
	 * @param   array               $possibleIssuesToCheck  Array of possible issues to check.
	 * @param   ExtensionInterface  $extension              An instance of ExtensionInterface.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	public function __construct(private array $possibleIssuesToCheck, private ExtensionInterface $extension)
	{
		$this->initialiseIssues();
	}

	/**
	 * Retrieves an array of all known issues which can affect a managed extension.
	 *
	 * @return  array  An array containing the FQNs of classes that represent known issues.
	 * @since   1.0.0
	 */
	public static function getAllKnownIssues(): array
	{
		return [
			NoXMLManifest::class,
			CoreForceDisabled::class,
			Leftover::class,
			PartiallyInstalled::class,
			MissingTables::class,
			MissingChildren::class,
			InvalidChildren::class,
			NonCoreProtected::class,
			WrongUpdateSite::class,
			DisabledUpdateSite::class,
			Orphaned::class,
			SchemaOutOfDate::class,
			WrongParent::class,
			NonCoreLocked::class,
			NoScript::class,
			MissingLanguage::class,
			MissingMedia::class,
			Discovered::class,
			ObsoleteCore::class,
		];
	}

	/**
	 * Factory method to create a new instance of the class with predefined known issues.
	 *
	 * @param   ExtensionInterface  $extension  An instance of ExtensionInterface.
	 *
	 * @return  self  Returns a new instance of the class populated with known issues, and the provided extension.
	 * @since   1.0.0
	 */
	public static function make(ExtensionInterface $extension): self
	{
		return new self(self::getAllKnownIssues(), $extension);
	}

	/**
	 * Retrieves the list of issues affecting the managed extension.
	 *
	 * @return  array<IssueInterface>  An array of issue classes the extension is affected by.
	 * @since   1.0.0
	 */
	public function getIssues(): array
	{
		return $this->issues;
	}

	/**
	 * Checks if the managed extension is affected by the specified issue.
	 *
	 * The issue to check can be one of the following:
	 * - The FQN of a class implementing IssueInterface.
	 * - The last namespace part of any issue classname known to this manager, regardless of capitalisation.
	 *
	 * @param   string  $issueSlug  The issue to check.
	 *
	 * @return  bool  True if the issue exists, false otherwise.
	 * @since   1.0.0
	 */
	public function hasIssue(string $issueSlug): bool
	{
		if (str_contains($issueSlug, '\\'))
		{
			$parts = explode('\\', $issueSlug);
			$issueSlug = array_pop($parts);
		}

		$issueSlug = strtolower($issueSlug);

		return array_reduce(
			$this->issues,
			function (bool $carry, IssueInterface $currentItem) use ($issueSlug)
			{
				if ($carry)
				{
					return true;
				}

				$parts = explode('\\', get_class($currentItem));

				return $issueSlug === strtolower(array_pop($parts));
			},
			false
		);
	}

	/**
	 * Get the issue object for an issue affecting the managed extension.
	 *
	 * @param   string  $issueSlug  The issue to retrieve. Must be the FQN of a class implementing IssueInterface.
	 *
	 * @return  IssueInterface|null  The issue object. NULL if not found / not affected.
	 * @since   1.0.0
	 */
	public function getIssue(string $issueSlug): ?IssueInterface
	{
		if (str_contains($issueSlug, '\\'))
		{
			$parts = explode('\\', $issueSlug);
			$issueSlug = array_pop($parts);
		}

		$issueSlug = strtolower($issueSlug);

		foreach ($this->issues as $currentItem)
		{
			$parts = explode('\\', get_class($currentItem));

			if ($issueSlug === strtolower(array_pop($parts)))
			{
				return $currentItem;
			}
		}

		return null;
	}

	/**
	 * Removes the given issues from the list of issues affecting the managed extension.
	 *
	 * Used by the "hide known core issues" filter to suppress the issues Onthos is known to report on
	 * pristine core extensions of the running Joomla version. Removing an issue which is not present is
	 * a no-op.
	 *
	 * @param   string[]  $issueSlugs  The slugs (or FQNs) of the issues to remove.
	 *
	 * @return  void
	 * @since   1.2.0
	 */
	public function removeIssues(array $issueSlugs): void
	{
		$issueSlugs = array_map(
			function (string $issueSlug): string
			{
				if (str_contains($issueSlug, '\\'))
				{
					$parts = explode('\\', $issueSlug);
					$issueSlug = array_pop($parts);
				}

				return strtolower($issueSlug);
			},
			$issueSlugs
		);

		$this->issues = array_filter(
			$this->issues,
			fn(IssueInterface $issue): bool => !\in_array($issue->getSlug(), $issueSlugs, true)
		);
	}

	/**
	 * Checks if the managed extension is affected by any of the possible issues to check.
	 *
	 * @return  void
	 * @since   1.0.0
	 */
	private function initialiseIssues(): void
	{
		$this->issues = [];

		foreach ($this->possibleIssuesToCheck as $possibleIssueToCheck)
		{
			/**
			 * is_subclass_of(), not class_implements().
			 *
			 * class_implements()'s second argument is `$autoload`, not an interface to look for: it returns
			 * ALL the interfaces the class implements, and any non-empty array is truthy. A class
			 * implementing any unrelated interface passed this filter, was instantiated and invoked as an
			 * issue, and then made hasIssue()'s IssueInterface-typed callback throw a TypeError.
			 */
			if (!class_exists($possibleIssueToCheck) || !is_subclass_of($possibleIssueToCheck, IssueInterface::class))
			{
				continue;
			}

			/** @var IssueInterface $issue */
			$issue = new $possibleIssueToCheck($this->extension);

			if ($issue())
			{
				$this->issues[] = $issue;
			}
		}

		// If we have both Leftover and Orphaned then we only keep Leftover.
		if ($this->hasIssue('leftover') && $this->hasIssue('orphaned'))
		{
			$this->issues = array_filter($this->issues, fn(IssueInterface $issue): bool => !$issue instanceof Orphaned);
		}
	}
}