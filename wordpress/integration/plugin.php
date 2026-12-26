<?php
/* Wird nur von AcyMailing geladen, um neue Anmeldungen zu prüfen. */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('Echfam_Acym_Base')) {
    foreach (['AcyMailing\Core\AcymPlugin', 'AcyMailing\Libraries\acymPlugin'] as $echfam_base) {
        if (class_exists($echfam_base)) {
            class_alias($echfam_base, 'Echfam_Acym_Base');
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
            // Administratoren dürfen von Hand alles anlegen.
            if (current_user_can('manage_options') || empty($user->email)) {
                return true;
            }
            $message = Echfam_Plugin::check_registration($user->email, $user->name ?? '');
            if ($message === '') {
                return true;
            }
            // AcyMailing zeigt bei einer Ablehnung den Text aus dieser Variable an.
            if (function_exists('acym_setVar')) {
                acym_setVar('acychecker_error', $message);
            }
            return false;
        }
    }
}
