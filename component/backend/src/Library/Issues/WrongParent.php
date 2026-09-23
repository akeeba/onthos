<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Component\Onthos\Administrator\Library\Issues;

use Akeeba\Component\Onthos\Administrator\Helper\AdoptionHelper;
use Akeeba\Component\Onthos\Administrator\Library\Extension\ExtensionInterface;
use Psr\Log\LogLevel;

defined('_JEXEC') || die;

/**
 * Wrong parent test.
 *
 * The extension is claimed by a package, but the extension claims to be owned by a different package.
 *
 * @since   1.0.0
 */
class WrongParent extends AbstractIssue implements IssueInterface
{
	use AdoptionTrait;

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
		/**
		 * Packages and core extensions are exempt by definition.
		 *
		 * Both halves of this used to be wrong. `type !== 'package'` let ONLY packages through, while
		 * AdoptionHelper::hasWrongPackageId() is only ever true for a package's CHILDREN — a package has no
		 * parent package to be wrong about. And `isCore() === null` can never be true, because isCore()
		 * returns a bool. Between them the issue could not fire at all: a plugin listed in one package's
		 * manifest whose `package_id` names another was reported with no issue whatsoever.
		 */
		if ($this->extension->type === 'package' || $this->extension->isCore())
		{
			return false;
		}

		return AdoptionHelper::hasWrongPackageId($this->extension->extension_id);
	}

	/**
	 * @inheritdoc
	 * @since  1.0.0
	 */
	public function getDetailsTemplate(): string
	{
		return 'issues/adopt';
	}
}