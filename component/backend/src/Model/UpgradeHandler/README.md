# Upgrade handlers

One-off migration steps, run by `UpgradeModel` on installation and upgrade.

Each file here declares one class in the
`Akeeba\Component\Onthos\Administrator\Model\UpgradeHandler` namespace, named exactly after the file.
It is constructed with `(UpgradeModel $model, DatabaseDriver $db)` and may implement any of:

* `onInstall(string $type, ?PackageAdapter $parent)`
* `onUpdate(string $type, ?PackageAdapter $parent)`
* `onUninstall(string $type, ?PackageAdapter $parent)`

A handler which throws is skipped; it can never abort an installation. A file whose name a host has
mangled with a numeric suffix (`Foo.01.php`) is never loaded.

There are no handlers yet. Routine clean-up of files Onthos no longer ships belongs in
`UpgradeModel::REMOVE_FROM_ALL_VERSIONS`, not here.
