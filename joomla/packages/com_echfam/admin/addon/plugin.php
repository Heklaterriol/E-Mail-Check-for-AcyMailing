<?php
/* Von AcyMailing aus seinem Ordner "dynamics" geladen; prüft neue Anmeldungen. */
defined('_JEXEC') or die;

if (!class_exists('Echfam_Acym_Base')) {
    foreach (['AcyMailing\Core\AcymPlugin', 'AcyMailing\Libraries\acymPlugin'] as $echfamBase) {
        if (class_exists($echfamBase)) {
            class_alias($echfamBase, 'Echfam_Acym_Base');
            break;
        }
    }
}

if (class_exists('Echfam_Acym_Base')) {
    class plgAcymEchfam extends Echfam_Acym_Base
    {
        public function __construct()
        {
            parent::__construct();
            $this->cms = 'all';
            $this->installed = true;
            $this->pluginDescription->name = 'E-Mail Check for AcyMailing';
            $this->pluginDescription->category = 'Subscribers';
            $this->pluginDescription->description = 'Checks new subscribers.';
        }

        public function onAcymBeforeUserCreate(&$user)
        {
            $engine = 'Heklaterriol\\Component\\Echfam\\Administrator\\Helper\\Engine';
            $app = \Joomla\CMS\Factory::getApplication();
            if (!class_exists($engine) || !$engine::param('check_acym', 0) || empty($user->email)
                || $app->getIdentity()?->authorise('core.manage', 'com_echfam')) {
                return true;
            }
            $message = $engine::checkRegistration((string) $user->email, (string) ($user->name ?? ''));
            if ($message === '') {
                return true;
            }
            if (function_exists('acym_setVar')) {
                acym_setVar('acychecker_error', $message);
            }
            return false;
        }
    }
}
