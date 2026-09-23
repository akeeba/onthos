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
 * Partially installed test.
 *
 * There are missing files or directories, but at least ONE of them is present.
 *
 * @since   1.0.0
 */
class PartiallyInstalled extends AbstractIssue implements IssueInterface
{
	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function __construct(ExtensionInterface $extension)
	{
		parent::__construct($extension);

		$this->defaultSeverity = LogLevel::ERROR;
	}


	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function doTest(): bool
	{
		if ($this->extension->isDiscovered())
		{
			return false;
		}

		$paths = array_merge($this->extension->getDirectories(), $this->extension->getFiles());

		if (empty($paths))
		{
			return false;
		}

		$present = 0;
		$missing = 0;

		foreach ($paths as $path)
		{
			if ($this->extension->fileReallyExists(JPATH_ROOT . '/' . $path))
			{
				$present++;

				continue;
			}

			$missing++;
		}

		/**
		 * Files and folders are counted together, on purpose.
		 *
		 * They used to be judged separately, and the test declared itself inapplicable when ALL the files, or
		 * ALL the folders, were missing. A plugin which declares one file, has lost that file and still has
		 * its folder therefore fell through every issue: not partially installed, because all of its files
		 * are gone; not Leftover either, because the folder is there. Nothing was reported about an extension
		 * which plainly has something wrong with it.
		 *
		 * What matters is the pair of counts: something of this extension is on the site, and something else
		 * that should be is not. Everything missing is a Leftover, which says so itself.
		 */
		return $present > 0 && $missing > 0;
	}

	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function getSeverity(): string
	{
		if ($this->extension->isCore())
		{
			return LogLevel::DEBUG;
		}

		return parent::getSeverity();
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