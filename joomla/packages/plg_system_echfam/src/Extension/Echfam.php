<?php
namespace Heklaterriol\Plugin\System\Echfam\Extension;

defined('_JEXEC') or die;

use Heklaterriol\Component\Echfam\Administrator\Helper\Engine;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;

class Echfam extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return ['onAfterInitialise' => 'installAddon', 'onUserBeforeSave' => 'checkUser'];
    }

    /** Legt die Prüfung in AcyMailing ab, auch erneut nach einem AcyMailing-Update. */
    public function installAddon(): void
    {
        $base = JPATH_ADMINISTRATOR . '/components/com_acym';
        $source = JPATH_ADMINISTRATOR . '/components/com_echfam/addon/plugin.php';
        $target = $base . '/dynamics/echfam/plugin.php';
        if (!is_dir($base . '/dynamics') || !is_file($source) || (is_file($target) && filemtime($target) >= filemtime($source))) {
            return;
        }
        if (is_dir(\dirname($target)) || mkdir(\dirname($target), 0755)) {
            copy($source, $target);
        }
    }

    public function checkUser(Event $event): void
    {
        $data = method_exists($event, 'getData') ? $event->getData() : $event->getArgument(2);
        $isNew = method_exists($event, 'getIsNew') ? $event->getIsNew() : $event->getArgument(1);
        if (!$isNew || !$this->getApplication()->isClient('site') || !class_exists(Engine::class)
            || !Engine::param('check_joomla', 0) || empty($data['email'])) {
            return;
        }
        $message = Engine::checkRegistration((string) $data['email'], (string) ($data['name'] ?? ''));
        if ($message !== '') {
            // User::save() fängt die Ausnahme ab und zeigt den Text im Formular.
            throw new \InvalidArgumentException($message);
        }
    }
}
