# Introduction

## <a id="what-is-onthos"></a>What is Akeeba Onthos?

Onthos is an advanced, powerful extensions introspection and management tool for Joomla!. It is designed for power
users, site maintainers, and extension developers.

You can see all first and third party extensions installed on your Joomla! site, identify and correct issues, uninstall
any extension Joomla! fails to uninstall, and even remove leftover extension records for extensions whose files are long
gone.

In short, it makes it easy to clean up the mess left behind after years of maintaining the same real world site.

## Why not just use Joomla's Extensions Manager

Onthos is **NOT** meant to fully replace Joomla's Extensions Manager. It is a specialty tool for professionals and power
users who need to clean up their sites, or get more detailed information about their installed extensions.

Joomla's Extensions Manager is a great but, by necessity, conservative tool. Its target audience is the average, not
very technical user. It has a lot of protections built into it which prevent users from taking potentially dangerous
actions. It also provides a lot more optional protections third party developers can use in their extensions, if they so
choose. This is all great, but the messiness of real world sites mean you eventually end up with half installed
extensions, phantom extension records, broken update sites and so on and so forth.

Onthos is designed to fix these problems.

It provides very detailed information about your installed extensions such as the extensions included in a package (even
if some are not currently installed), the list of files and folders which make up the extension, the extension's tables,
and more.

Onthos is not content just listing extensions. It analyses them and figures out potential issues. Each issue is given an
explanation, a solution, and in most cases a button which lets you apply a solution to the detected problem. Long gone
are the days when you had to be a developer to understand what is going on with a “zombie” extension, or perform
database surgery to fix your site. Onthos will handle that for you from its user interface.

Onthos is your best friend if you want to uninstall an extension and Joomla won't let you; for example, when the
extension is so old its uninstallation causes PHP errors. It has four levels of uninstallation going from Joomla's
“uninstall in favourable conditions” to Onthos' Forced Uninstall which will uninstall that extension, with extreme
prejudice.

## With great power comes great responsibility

Onthos is very powerful, but with great power comes great responsibility. It is easy to go too far and break your site.
We always recommend taking a backup of your site with our Akeeba Backup software extension before taking any actions on
it with Onthos, and keep that backup safely somewhere outside your site's server. Even our free of charge [Akeeba Backup
CORE](https://extensions.joomla.org/extension/akeeba-backup/) software will do.

Kindly note that Onthos is strictly limited to Super Users. This is a check hardwired in the code. It doesn't matter
what you choose in the Permissions tab of the Options page. This is not a bug, it's a deliberate design choice.
