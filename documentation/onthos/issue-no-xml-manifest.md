# No XML Manifest

The extension's XML manifest file is missing. Joomla! cannot uninstall this extension cleanly.

## Why is it a problem?

Joomla! does not “magically” know which files, folders, and database tables an extension consists of. While there are a
few items which are mandatory, the rest are optional. Some of these items may not even have a standardised name.

For this reason, all Joomla! extensions have a
[manifest](https://manual.joomla.org/docs/building-extensions/install-update/installation/manifest/) file in the form of
an XML file – that's why it's commonly called the “XML Manifest” of the extension.

Joomla needs this manifest file to install, update, or uninstall the extension. If this file is missing, Joomla won't
know what to do.

## Suggested fix

You will need to reinstall the extension to make sure the missing files are installed back into your site.

It is recommended that you install the package which contains the extension _twice_ in a row, _without uninstalling it
before or in between_.
