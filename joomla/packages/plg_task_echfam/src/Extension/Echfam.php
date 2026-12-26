<?php
namespace Heklaterriol\Plugin\Task\Echfam\Extension;

defined('_JEXEC') or die;

use Heklaterriol\Component\Echfam\Administrator\Helper\Engine;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Mail\MailerFactoryInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Component\Scheduler\Administrator\Traits\TaskPluginTrait;
use Joomla\Database\DatabaseInterface;
use Joomla\Event\SubscriberInterface;

class Echfam extends CMSPlugin implements SubscriberInterface
{
    use TaskPluginTrait;

    protected const TASKS_MAP = ['echfam.scan' => ['langConstPrefix' => 'PLG_TASK_ECHFAM_SCAN', 'method' => 'scan']];

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return ['onTaskOptionsList' => 'advertiseRoutines', 'onExecuteTask' => 'standardRoutineHandler'];
    }

    /** Arbeitet höchstens 30 Sekunden und macht beim nächsten Lauf weiter. */
    private function scan(ExecuteTaskEvent $event): int
    {
        if (!class_exists(Engine::class)) {
            return Status::KNOCKOUT;
        }
        $this->getApplication()->getLanguage()->load('com_echfam', JPATH_ADMINISTRATOR . '/components/com_echfam');
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $last = (int) $db->setQuery("SELECT value FROM #__echfam_state WHERE name = 'last'")->loadResult();
        $start = time();
        try {
            do {
                $step = Engine::scanStep($last);
                $last = $step['last'];
            } while (!$step['finished'] && time() - $start < 30);
        } catch (\RuntimeException $e) {
            $this->logTask($e->getMessage(), 'error');
            return Status::KNOCKOUT;
        }
        $db->setQuery("REPLACE INTO #__echfam_state (name, value) VALUES ('last', " . ($step['finished'] ? 0 : (int) $last) . ')')->execute();
        if (!$step['finished']) {
            return Status::WILL_RESUME;
        }
        $total = (int) $db->setQuery('SELECT COUNT(*) FROM #__echfam_results')->loadResult();
        $to = (string) $this->getApplication()->get('mailfrom');
        if ($total && Engine::param('notify', 0) && $to !== '') {
            $mailer = Factory::getContainer()->get(MailerFactoryInterface::class)->createMailer();
            $mailer->addRecipient($to);
            $mailer->setSubject(Text::_('COM_ECHFAM'));
            // Bei Aufruf per CLI ist die Adresse nur richtig, wenn live_site gesetzt ist.
            $mailer->setBody(Text::sprintf('COM_ECHFAM_MAIL', $total) . "\n\n" . Uri::root() . 'administrator/index.php?option=com_echfam');
            $mailer->Send();
        }
        return Status::OK;
    }
}
