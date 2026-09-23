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
 * Everything Onthos prints about an extension comes out of that extension's XML manifest or out of
 * #__extensions, and NOTHING filters either on the way in: Joomla's parseXMLInstallFile() does not, and
 * Discover writes the manifest <name> into the database verbatim. So it all has to be escaped on the way
 * out. Security audit findings M5, M6 and M7.
 *
 * Every assertion comes in a pair: the raw payload must be absent AND the escaped form must be present.
 * Without the second half a test would also pass if the value never reached the page at all.
 */
class StoredXssTest extends AbstractE2ETestCase
{
	/**
	 * The <namespace> element's `path` attribute was the one value on this template printed raw, while the
	 * namespace next to it was escaped. Finding M5.
	 */
	public function testTheManifestNamespacePathIsEscaped(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2exss')));

		$this->assertBodyNotContains('<script>E2E-XSS-NSPATH</script>', $response);
		$this->assertBodyContains('&lt;script&gt;E2E-XSS-NSPATH&lt;/script&gt;', $response);
	}

	/**
	 * A manifest value which is NOT a language key is printed as text.
	 */
	public function testAPlainManifestValueIsEscaped(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2exss')));

		$this->assertBodyNotContains('<script>E2E-XSS-PLAIN</script>', $response);
		$this->assertBodyContains('&lt;script&gt;E2E-XSS-PLAIN&lt;/script&gt;', $response);
	}

	/**
	 * A manifest value which IS a language key gets translated, and the translation is another extension's
	 * string — equally untrusted. Only a <description> may carry markup; an <author> may not. Finding M6.
	 */
	public function testATranslatedManifestValueIsEscaped(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2exss')));

		$this->assertBodyNotContains('<script>E2E-XSS-TRANSLATED</script>', $response);
		$this->assertBodyContains('&lt;script&gt;E2E-XSS-TRANSLATED&lt;/script&gt;', $response);
	}

	/**
	 * A <description> may keep its formatting, because extension descriptions legitimately carry markup —
	 * but only through an allow-list which drops everything dangerous. Finding M6.
	 */
	public function testADescriptionKeepsItsFormattingButLosesItsScript(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('e2exss')));

		$this->assertBodyContains('<p>E2E-XSS-DESC-KEPT</p>', $response, 'The allow-list dropped ordinary formatting.');
		$this->assertBodyNotContains('<script>E2E-XSS-DESC</script>', $response);
	}

	/**
	 * A package child's name falls back to the raw #__extensions.name, which Discover wrote from the XML.
	 * The same template escapes the extension's own name two lines further up. Finding M7.
	 *
	 * Matched case-insensitively because getName() strtoupper()s the database name before handing it to
	 * Text::_(), so the payload arrives as <SCRIPT>. HTML tag names are case-insensitive, so that was every
	 * bit as executable.
	 */
	public function testAPackageChildNameIsEscaped(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('pkg_e2exss')));

		$this->assertDoesNotMatchRegularExpression(
			'#<script>E2E-XSS-CHILDNAME</script>#i',
			$response->body,
			'The package child name reached the page as live markup.'
		);
		$this->assertMatchesRegularExpression(
			'#&lt;script&gt;E2E-XSS-CHILDNAME&lt;/script&gt;#i',
			$response->body,
			'The package child name never reached the page at all; this test proves nothing.'
		);
	}

	/**
	 * An unknown <file type> in a package manifest used to reach the page through
	 * Text::_('COM_INSTALLER_TYPE_' . $type), which echoes an unknown key straight back. Such a node is not
	 * a sub-extension at all and is now dropped when the manifest is read. Finding M7.
	 */
	public function testAnUnknownPackageChildTypeNeverReachesThePage(): void
	{
		$response = $this->superUser()->get($this->itemUrl($this->fixtureId('pkg_e2exss')));

		$this->assertBodyNotContains('<script>E2E-XSS-TYPE</script>', $response);
		$this->assertBodyNotContains('E2E-XSS-TYPE', $response, 'The bogus type reached the page, escaped or not.');
	}

	public function testTheItemPagesRenderWithoutPhpErrors(): void
	{
		$this->superUser()->get($this->itemUrl($this->fixtureId('e2exss')));
		$this->superUser()->get($this->itemUrl($this->fixtureId('pkg_e2exss')));

		$this->assertNoNewOnthosPhpErrors();
	}
}
