<?php
namespace Heklaterriol\Component\Echfam\Administrator\View\Main;

defined('_JEXEC') or die;

use Heklaterriol\Component\Echfam\Administrator\Helper\Engine;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;

class HtmlView extends BaseHtmlView
{
    public const PER_PAGE = 100;

    public string $tab = 'results';
    public array $rows = [];
    public int $total = 0;
    public int $page = 1;
    public string $testEmail = '';
    public string $testName = '';
    public ?array $testResult = null;
    public string $sort = 'score';
    public string $dir = 'desc';
    public string $reason = '';
    public array $reasonCounts = [];

    public function display($tpl = null)
    {
        $app = Factory::getApplication();
        if (!$app->getIdentity()->authorise('core.manage', 'com_echfam')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        $input = $app->getInput();
        $tab = $input->getCmd('tab', 'results');
        $this->tab = \in_array($tab, ['results', 'safe', 'test', 'log'], true) ? $tab : 'results';
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        if (!Engine::acymInstalled()) {
            $app->enqueueMessage(Text::_('COM_ECHFAM_NO_ACYM'), 'warning');
        } elseif ($this->tab === 'results' || $this->tab === 'safe') {
            Engine::cleanup();
            $table = $this->tab === 'safe' ? '#__echfam_whitelist' : '#__echfam_results';
            // Nur diese Spalten sind sortierbar; die Eingabe gelangt nie direkt in die Abfrage.
            $columns = ['email' => 't.email', 'name' => 'u.name', 'active' => 'u.active', 'confirmed' => 'u.confirmed', 'registered' => 'u.creation_date']
                + ($this->tab === 'safe' ? ['marked' => 't.marked_at'] : ['score' => 't.score', 'reasons' => 't.reasons']);
            $default = $this->tab === 'safe' ? 'marked' : 'score';
            $sort = $input->getCmd('sort', $default);
            $this->sort = isset($columns[$sort]) ? $sort : $default;
            $this->dir = $input->getCmd('dir', isset($columns[$sort]) ? 'asc' : 'desc') === 'desc' ? 'desc' : 'asc';
            $order = $columns[$this->sort] . ' ' . strtoupper($this->dir) . ', t.user_id';
            $where = '';
            if ($this->tab === 'results') {
                foreach (Engine::REASONS as $code) {
                    $n = (int) $db->setQuery('SELECT COUNT(*) FROM #__echfam_results t WHERE ' . Engine::reasonWhere($code))->loadResult();
                    if ($n) {
                        $this->reasonCounts[$code] = $n;
                    }
                }
                $reason = $input->getCmd('reason', '');
                if (\in_array($reason, Engine::REASONS, true)) {
                    $this->reason = $reason;
                    $where = ' WHERE ' . Engine::reasonWhere($reason);
                }
            }
            $this->total = (int) $db->setQuery("SELECT COUNT(*) FROM $table t" . $where)->loadResult();
            $this->page = max(1, min((int) ceil($this->total / self::PER_PAGE) ?: 1, $input->getInt('page', 1)));
            $db->setQuery("SELECT t.*, u.name, u.active, u.confirmed, u.creation_date FROM $table t INNER JOIN #__acym_user u ON u.id = t.user_id" . $where . " ORDER BY $order", ($this->page - 1) * self::PER_PAGE, self::PER_PAGE);
            $this->rows = $db->loadObjectList();
        }
        if ($this->tab === 'log') {
            $this->rows = $db->setQuery('SELECT * FROM #__echfam_log ORDER BY id DESC', 0, 500)->loadObjectList();
        }
        if ($this->tab === 'test' && $input->getMethod() === 'POST') {
            $this->checkToken();
            $this->testEmail = trim($input->post->getString('email', ''));
            $this->testName = $input->post->getString('name', '');
            if ($this->testEmail !== '') {
                $this->testResult = Engine::evaluate($this->testEmail, $this->testName, false, false, 0);
            }
        }

        ToolbarHelper::title(Text::_('COM_ECHFAM'), 'envelope');
        if ($app->getIdentity()->authorise('core.options', 'com_echfam')) {
            ToolbarHelper::preferences('com_echfam');
        }

        $wa = $this->getDocument()->getWebAssetManager();
        $wa->registerAndUseScript('com_echfam.admin', 'com_echfam/admin.js', [], ['defer' => true], ['core']);
        $this->getDocument()->addScriptOptions('com_echfam', [
            'url' => Uri::base() . 'index.php?option=com_echfam&task=scan.step&format=json',
            'checked' => Text::_('COM_ECHFAM_CHECKED'),
            'error' => Text::_('COM_ECHFAM_ERROR'),
        ]);
        $wa->addInlineStyle($this->iconCss());

        parent::display($tpl);
    }

    private function checkToken(): void
    {
        if (!\Joomla\CMS\Session\Session::checkToken()) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }
    }

    /** Icon-Schrift von AcyMailing einbinden; ohne Schrift erscheinen normale Zeichen. */
    private function iconCss(): string
    {
        $font = '';
        foreach (['', '/*', '/*/*'] as $depth) {
            $found = glob(JPATH_ROOT . '/media/com_acym' . $depth . '/fonts/acymicon.woff2');
            if ($found) {
                $font = Uri::root() . ltrim(str_replace(JPATH_ROOT, '', $found[0]), '/');
                break;
            }
        }
        $css = $font ? '@font-face{font-family:"acymicon";src:url("' . $font . '") format("woff2")}' : '';
        return $css . '.echfam i[class^="acymicon-"]{font-family:' . ($font ? '"acymicon"' : 'inherit') . ';font-style:normal;font-size:18px}'
            . '.echfam .acymicon-check-circle::before{content:"' . ($font ? '\e206' : '\2714') . '"}'
            . '.echfam .acymicon-times-circle::before{content:"' . ($font ? '\ef08' : '\2716') . '"}'
            . '.echfam .acym__color__green{color:#00a32a}.echfam .acym__color__red{color:#d63638}';
    }
}
