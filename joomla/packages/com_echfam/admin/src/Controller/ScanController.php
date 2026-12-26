<?php
namespace Heklaterriol\Component\Echfam\Administrator\Controller;

defined('_JEXEC') or die;

use Heklaterriol\Component\Echfam\Administrator\Helper\Engine;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;

class ScanController extends BaseController
{
    private function allowed(): bool
    {
        return $this->app->getIdentity()->authorise('core.manage', 'com_echfam');
    }

    public function step(): void
    {
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8');
        $this->app->sendHeaders();
        try {
            if (!Session::checkToken() || !$this->allowed()) {
                throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'));
            }
            echo new JsonResponse(Engine::scanStep($this->input->post->getInt('last', 0)));
        } catch (\Throwable $e) {
            echo new JsonResponse($e);
        }
        $this->app->close();
    }

    public function act(): void
    {
        $this->checkToken();
        if (!$this->allowed()) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $do = $this->input->post->getCmd('do');
        $tab = $do === 'unmark' ? 'safe' : 'results';
        try {
            $ids = $this->input->post->get('ids', [], 'array');
            if ($do !== 'unmark' && $this->input->post->getInt('allmatching')) {
                // Ein unbekannter Filter bricht ab, statt versehentlich alles zu treffen.
                @set_time_limit(0);
                $ids = Engine::matchingIds($this->input->post->getCmd('reason', ''));
            }
            [$count, $changed] = Engine::act($do, $ids);
            $this->app->enqueueMessage(Text::sprintf('COM_ECHFAM_DONE', $count));
            if ($changed) {
                $this->app->enqueueMessage(Text::sprintf('COM_ECHFAM_CHANGED', $changed), 'warning');
            }
        } catch (\Throwable $e) {
            $this->app->enqueueMessage($e->getMessage(), 'error');
        }
        $this->setRedirect(Route::_('index.php?option=com_echfam&tab=' . $tab
            . '&reason=' . $this->input->post->getCmd('reason') . '&sort=' . $this->input->post->getCmd('sort') . '&dir=' . $this->input->post->getCmd('dir'), false));
    }
}
