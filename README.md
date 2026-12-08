# Onthos

Advanced extensions insight and management for Joomla!

## What does it do?

Onthos is an advanced, powerful extensions introspection and management tool for Joomla!. It is designed for power users, site maintainers, and extension developers. 

Onthos not only lists your installed extensions, but also detects problems in their installation, proposes solutions, and offers actions to resolve those issues. It can uninstall extensions that Joomla's own extensions manager won't let you, including a Forced Uninstall option which bypasses Joomla entirely and can even remove ghost extension database entries.

Onthos' primary use case is allowing power users and professional site maintainers to perform deep clean-up of leftover extensions which accumulate over time on your site. In the past, this kind of deep cleaning involved arcane knowledge of Joomla's internal workings, direct manipulation of the database, and even writing custom code. Not any more!

Onthos is very powerful, but with great power comes great responsibility. It is easy to go too far and break your site. We always recommend taking a backup of your site with our free-of-charge [Akeeba Backup CORE](https://extensions.joomla.org/extension/akeeba-backup/) extension before taking any actions on it with Onthos, and keep that backup safely somewhere _outside your site's server_.

Please note that Onthos is **strictly limited** to Super Users. This is a check hardwired in the code. It doesn't matter what you choose in the Permissions tab of the Options page. This is not a bug, it's a deliberate design choice.

## Building from source

You can build the installable package yourself. You need a Linux or macOS environment (WSL2 on Windows is fine), with PHP CLI 8.1+, [Composer](https://getcomposer.org), [Phing](https://www.phing.info), and the [sass](https://sass-lang.com/install/) CLI in your `$PATH`.

The build uses shared Phing infrastructure from [akeeba/buildfiles-public](https://github.com/akeeba/buildfiles-public), which must be checked out as a sibling directory **named `buildfiles`**:

```bash
git clone https://github.com/akeeba/buildfiles-public.git buildfiles
git clone https://github.com/akeeba/onthos.git onthos
cd buildfiles
composer install
cd onthos
composer install
phing git
```

The installable package is created in the `release` directory. Note that:

- `composer install` is required before building; the packager only assembles files already on disk and does not resolve dependencies.
- `phing git` recompiles the SCSS stylesheets, which is why the `sass` CLI is required even though the compiled CSS is included in the repository.
- The unit tests run with a plain `phpunit` (PHPUnit 11, installed globally). The Docker-based end-to-end suite under `tests/integration` is only available to Akeeba staff as it requires an internal version of `buildfiles` which contains the common code for these tests.
- Targets which upload releases or documentation to our servers only work with our internal buildfiles and credentials.
- 
## Copyright

Onthos - Advanced extensions insight and management for Joomla!

Copyright (C) 2024-2025  Akeeba Ltd

This program is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this program.  If not, see [http://www.gnu.org/licenses/](http://www.gnu.org/licenses/).

## What's in a name

Onthos is pronounced ON-thoss. The "th" sound is the same as in "theory". The stress is on the first syllable.

This is an Ancient Greek word (ὄνθος) which means animal dung, muck.

According to the legend, one of Hercules' feats was cleaning the dung from the stables of Augeas. The stables of Augeas were populated by immortal cattle which produced copious amounts of dung and had never been cleaned.

This component aims to clean the copious amounts of dung produced by a lifetime of updates, downgrades, and real-world complications which are hard to imagine and even harder to reproduce in the clean lab environment used by Joomla! core maintainers when writing the extensions manager shipped with Joomla! itself. A Herculean task, indeed.