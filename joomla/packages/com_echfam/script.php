<?php
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\Folder;

class Com_EchfamInstallerScript
{
    /** Entfernt die Erweiterung wieder aus AcyMailing. */
    public function uninstall(InstallerAdapter $adapter): bool
    {
        $dir = JPATH_ADMINISTRATOR . '/components/com_acym/dynamics/echfam';
        if (is_dir($dir)) {
            Folder::delete($dir);
        }
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        if (in_array($db->getPrefix() . 'acym_plugin', $db->getTableList(), true)) {
            $db->setQuery('DELETE FROM #__acym_plugin WHERE folder_name = ' . $db->quote('echfam'))->execute();
        }
        return true;
    }
}
