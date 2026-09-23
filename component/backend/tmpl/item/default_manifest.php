<?php
/**
 * @package   onthos
 * @copyright Copyright (c) 2025-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * @var  \Akeeba\Component\Onthos\Administrator\View\Item\HtmlView $this
 */

defined('_JEXEC') || die;

use Akeeba\Component\Onthos\Administrator\View\Item\HtmlView;
use Joomla\CMS\Factory;
use Joomla\CMS\Filter\InputFilter;
use Joomla\CMS\Language\Text;

if (!$this->item?->getManifestPath())
{
	return;
}

$unknownText   = Text::_('COM_ONTHOS_ITEM_APP_UNKNOWN');
$manifest      = $this->item->getManifest();
$language      = Factory::getApplication()->getLanguage();

/**
 * Everything in this template comes out of another extension's XML manifest, which nothing filters on the way
 * in: Joomla!'s parseXMLInstallFile() does not, and Discover stores the manifest <name> verbatim. It is all
 * escaped on the way out.
 *
 * The single exception is a <description> which really is a language key, because extension descriptions
 * legitimately carry markup. It goes through a strict allow-list of formatting tags with NO attributes at
 * all, so there is no href, no event handler and no style left to abuse.
 */
$descriptionFilter = new InputFilter(
	['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'code', 'pre', 'small', 'span', 'h4', 'h5', 'h6'],
	[],
	0,
	0
);
?>
<div class="<?= $this->cardWrapperClass ?>">
	<h3 class="<?= $this->cardHeaderClass ?>">
		<?= Text::_('COM_ONTHOS_ITEM_HEAD_MANIFEST_DETAILS') ?>
	</h3>

	<div class="<?= $this->cardBodyClass ?>">
		<div class="container">
			<?php foreach (HtmlView::MANIFEST_METADATA_FIELDS as $field): ?>
				<?php
				$value = $manifest->$field;
				if (!$value instanceof SimpleXMLElement) continue;
				$value = trim((string) $value);
				if (empty($value)) continue;
				/**
				 * A value is a translation only when it genuinely IS a language key.
				 *
				 * Comparing Text::_()'s output against its input told us nothing. With Language Debug turned
				 * on — an everyday troubleshooting setting — Joomla! returns "??value??" for every UNKNOWN
				 * string, so any value at all looked "translated" and was printed as raw HTML.
				 */
				$hasTranslation = $language->hasKey($value);
				$translated     = $hasTranslation ? Text::_($value) : $value;
				$isRichText     = $hasTranslation && $field === 'description';
				?>
				<div class="row mb-2">
					<div class="col-6 col-md-5 col-lg-4 col-xl-3 fw-semibold">
						<?= Text::_('COM_ONTHOS_ITEM_MANIFEST_FIELD_' . strtoupper($field)) ?>
					</div>
					<div class="col-6 col-md-7 col-lg-8 col-xl-9">
						<?php if ($hasTranslation): ?>
							<?= $isRichText ? $descriptionFilter->clean($translated, 'html') : $this->escape($translated) ?>
							<br/>
							<span class="small text-muted my-1">
								(<code><?= $this->escape($value) ?></code>)
							</span>
						<?php elseif ($field === 'namespace'): ?>
							<span class="font-monospace"><?= $this->escape($value) ?></span>
							<?php
							$path = $manifest->$field->attributes()->path;
							if ($path instanceof SimpleXMLElement):
							?>
							<br />
							<span class="fw-semibold text-secondary">
										<?= Text::_('COM_ONTHOS_ITEM_MANIFEST_FIELD_NAMESPACE_PATH') ?>:
									</span>
							<code><?= $this->escape((string) $path) ?></code>
							<?php endif; ?>
						<?php else: ?>
							<?= $this->escape($value) ?>
						<?php endif ?>
					</div>
				</div>
			<?php endforeach ?>
		</div>
	</div>
</div>
