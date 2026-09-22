<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2024-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Onthos\IntegrationTest\Tests;

defined('_JEXEC') || die;

use Akeeba\Onthos\IntegrationTest\AbstractE2ETestCase;

/**
 * The `layout` request parameter must never make a page include a PHP file from outside the
 * template folders (fixed in 14983be: "[MEDIUM] The layout URL parameter could make a page include a
 * PHP file from outside the templates folder").
 *
 * `layout=template:layout` names a template whose html/ override folder Joomla searches. The
 * provisioner plants the same sentinel template twice: under administrator/templates/e2eoverride
 * (where a valid template name legitimately leads) and under tmp/e2e-traversal (reachable only by a
 * template name containing "../"). The positive control shows the override mechanism really does
 * include what it finds, so the traversal test's "not included" means something.
 */
class LayoutTraversalTest extends AbstractE2ETestCase
{
	public function testAValidTemplateNameLoadsThatTemplatesOverride(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2etoggle'), ['layout' => 'e2eoverride:default']));

		$this->assertBodyContains('E2E-SENTINEL-OVERRIDE', $response, 'The override mechanism did not include the planted override; the traversal test below proves nothing.');
	}

	public function testATemplateNameWithDotDotSlashCannotReachOutsideTheTemplatesFolder(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2etoggle'), ['layout' => '../../tmp/e2e-traversal:default']));

		$this->assertBodyNotContains('E2E-SENTINEL-TRAVERSAL', $response);
		$this->assertNoNewOnthosPhpErrors();
	}

	public function testALayoutNameWithDotDotSlashCannotReachOutsideTheViewFolder(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2etoggle'), ['layout' => '../../../../../tmp/e2e-traversal/html/com_onthos/item/default']));

		$this->assertBodyNotContains('E2E-SENTINEL-TRAVERSAL', $response);
	}
}
