<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Issues;

use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Psr\Log\LogLevel;

defined('_JEXEC') || die;

/**
 * No XML Manifest test.
 *
 * The XML manifest is missing
 *
 * @see  ExtensionInterface::isMissingLanguages()
 *
 * @since   1.0.0
 */
class NoXMLManifest extends AbstractIssue implements IssueInterface
{
	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function __construct(ExtensionInterface $extension)
	{
		parent::__construct($extension);

		$this->defaultSeverity = LogLevel::CRITICAL;
	}

	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function doTest(): bool
	{
		/**
		 * A Leftover extension — a row whose files are not on the site at all — has no manifest either, by
		 * definition. Reporting that as a separate CRITICAL issue tells the user nothing they are not already
		 * being told, and Leftover is the issue which describes the situation and offers the fix. Deferring
		 * to that class, rather than re-deriving "nothing is installed" here, keeps the two from drifting.
		 */
		if ((new Leftover($this->extension))->doTest())
		{
			return false;
		}

		/**
		 * Ask for the manifest itself, not for its path.
		 *
		 * getManifestPath() is NULL exactly when no manifest was found where Joomla! looks for one — which is
		 * the situation this issue exists to report. Treating that as "nothing to test here" made the issue
		 * unreportable, so an extension whose XML had been deleted was only ever flagged as Orphaned.
		 *
		 * getManifest() answers the question the user actually has: is there a manifest Joomla! can use? It
		 * is NULL when the file is missing, unreadable, not valid XML, or not an `<extension>` document. The
		 * advice is the same in every one of those cases, and it is what this issue's template says:
		 * reinstall the extension.
		 */
		return $this->extension->getManifest() === null;
	}

	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function getDetailsTemplate(): string
	{
		return 'issues/reinstall';
	}
}