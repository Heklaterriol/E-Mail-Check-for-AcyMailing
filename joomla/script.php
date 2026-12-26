<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;

class Pkg_EchfamInstallerScript
{
    /** Aktiviert beide Plugins bei der Erstinstallation; die Prüfungen selbst bleiben aus. */
    public function postflight(string $type, InstallerAdapter $adapter): void
    {
        if ($type !== 'install' && $type !== 'discover_install') {
            return;
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery("UPDATE #__extensions SET enabled = 1 WHERE type = 'plugin' AND element = 'echfam'")->execute();
    }
}
