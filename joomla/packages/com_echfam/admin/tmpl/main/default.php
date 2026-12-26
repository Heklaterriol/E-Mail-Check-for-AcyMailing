<?php
defined('_JEXEC') or die;

use Heklaterriol\Component\Echfam\Administrator\Helper\Engine;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

$e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$t = fn (string $key) => $e(Text::_('COM_ECHFAM_' . $key));
$icon = fn ($on) => '<i class="' . ($on ? 'acymicon-check-circle acym__color__green' : 'acymicon-times-circle acym__color__red') . '" role="img" aria-label="' . $e(Text::_($on ? 'JYES' : 'JNO')) . '" title="' . $e(Text::_($on ? 'JYES' : 'JNO')) . '"></i>';
$tabs = ['results' => 'SUSPICIOUS', 'safe' => 'SAFE', 'test' => 'TEST', 'log' => 'LOG'];
$date = fn ($d) => $d ? HTMLHelper::_('date', $d . ' UTC', Text::_('DATE_FORMAT_LC5')) : '';
$safe = $this->tab === 'safe';
$base = 'index.php?option=com_echfam&tab=' . $this->tab . ($this->reason ? '&reason=' . $this->reason : '');
$reasonLabel = fn (string $code) => trim(sprintf(Text::_('COM_ECHFAM_R_' . strtoupper($code)), '…'));
$head = function (string $key, string $label) use ($base, $t) {
    $active = $this->sort === $key;
    $next = $active && $this->dir === 'asc' ? 'desc' : 'asc';
    $arrow = $active ? ($this->dir === 'asc' ? ' ▲' : ' ▼') : '';
    echo '<th scope="col"' . ($active ? ' aria-sort="' . ($this->dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
        . '<a href="' . Route::_($base . '&sort=' . $key . '&dir=' . $next) . '">' . $t($label) . $arrow . '</a></th>';
};
$domainLink = function (string $email, array $reasons) use ($e, $t) {
    $url = Engine::domainUrl($email, $reasons);
    return $url === '' ? '' : ' <a href="' . $e($url) . '" target="_blank" rel="noopener noreferrer" title="' . $t('OPEN_DOMAIN') . ': ' . $e($url) . '">'
        . '<span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden">' . $t('OPEN_DOMAIN') . '</span></a>';
};
?>
<div class="echfam">
<ul class="nav nav-tabs mb-3">
<?php foreach ($tabs as $key => $label) : ?>
    <li class="nav-item"><a class="nav-link<?= $key === $this->tab ? ' active' : '' ?>" href="<?= Route::_('index.php?option=com_echfam&tab=' . $key) ?>"><?= $t($label) ?></a></li>
<?php endforeach; ?>
</ul>

<?php if ($this->tab === 'test') : ?>
    <form method="post" action="<?= Route::_('index.php?option=com_echfam&tab=test') ?>">
        <label class="d-block mb-2"><?= $t('EMAIL') ?><input class="form-control" type="text" name="email" required value="<?= $e($this->testEmail) ?>"></label>
        <label class="d-block mb-2"><?= $t('NAME') ?><input class="form-control" type="text" name="name" value="<?= $e($this->testName) ?>"></label>
        <button class="btn btn-primary"><?= $t('TEST_BUTTON') ?></button><?= HTMLHelper::_('form.token') ?>
    </form>
    <?php if ($this->testResult) : [$score, $reasons] = $this->testResult; ?>
        <p class="mt-3"><strong><?= $t('SCORE') ?>: <?= (int) $score ?></strong> – <?= $t($score >= (int) Engine::param('threshold', 40) ? 'LISTED' : 'NOT_LISTED') ?></p>
        <p><?= $e(Engine::formatReasons(json_encode($reasons))) ?><?= $domainLink($this->testEmail, $reasons) ?></p>
    <?php endif; ?>

<?php elseif ($this->tab === 'log') : ?>
    <table class="table table-striped"><thead><tr><th><?= $t('DATE') ?></th><th><?= $t('ACTION') ?></th><th><?= $t('EMAIL') ?></th><th><?= $t('REASONS') ?></th></tr></thead><tbody>
    <?php foreach ($this->rows as $r) : ?>
        <tr><td><?= $date($r->created) ?></td><td><?= $t('A_' . strtoupper($r->action)) ?></td><td><?= $e($r->email) ?></td><td><?= $e(Engine::formatReasons($r->reasons)) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>

<?php else : ?>
    <?php if (!$safe) : ?>
        <p><button type="button" class="btn btn-primary" id="echfam-scan"><?= $t('SCAN') ?></button> <span id="echfam-status" role="status"></span></p>
    <?php endif; ?>
    <?php if (!$safe && ($this->reasonCounts || $this->reason)) : ?>
        <form method="get" action="index.php" class="d-flex gap-2 align-items-center mb-3">
            <input type="hidden" name="option" value="com_echfam"><input type="hidden" name="tab" value="results">
            <input type="hidden" name="sort" value="<?= $e($this->sort) ?>"><input type="hidden" name="dir" value="<?= $e($this->dir) ?>">
            <label for="echfam-reason"><?= $t('FILTER') ?></label>
            <select name="reason" id="echfam-reason" class="form-select w-auto">
                <option value=""><?= $t('ALL_REASONS') ?></option>
                <?php foreach ($this->reasonCounts as $code => $n) : ?>
                    <option value="<?= $code ?>"<?= $code === $this->reason ? ' selected' : '' ?>><?= $e($reasonLabel($code)) ?> (<?= $n ?>)</option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-secondary"><?= $t('APPLY') ?></button>
        </form>
    <?php endif; ?>
    <p><?= $t('ENTRIES') ?>: <?= $this->total ?></p>
    <form method="post" id="echfam-list" data-total="<?= $this->total ?>" action="<?= Route::_('index.php?option=com_echfam&task=scan.act') ?>">
        <?php if (!$safe && $this->total) : ?>
            <p><label><input type="checkbox" name="allmatching" value="1" id="echfam-matching"> <?= $e(Text::sprintf('COM_ECHFAM_ALL_MATCHING', $this->total)) ?></label></p>
            <input type="hidden" name="reason" value="<?= $e($this->reason) ?>">
        <?php endif; ?>
        <table class="table table-striped"><thead><tr>
            <td><input type="checkbox" id="echfam-all" aria-label="<?= $t('SELECT_ALL') ?>"></td>
            <?php
            $head('email', 'EMAIL');
            $head('name', 'NAME');
            $head('active', 'ACTIVE');
            $head('confirmed', 'CONFIRMED');
            $head('registered', 'REGISTERED');
            if ($safe) {
                $head('marked', 'MARKED');
            } else {
                $head('score', 'SCORE');
                $head('reasons', 'REASONS');
            }
            ?>
        </tr></thead><tbody>
        <?php foreach ($this->rows as $r) : ?>
            <tr>
                <td><input type="checkbox" name="ids[]" value="<?= (int) $r->user_id ?>"></td>
                <td><a href="<?= Route::_('index.php?option=com_acym&ctrl=users&task=edit&userId=' . (int) $r->user_id) ?>" target="_blank" rel="noopener"><?= $e($r->email) ?></a></td>
                <td><?= $e($r->name) ?></td><td><?= $icon($r->active) ?></td><td><?= $icon($r->confirmed) ?></td><td><?= $date($r->creation_date) ?></td>
                <?php if ($safe) : ?><td><?= $date($r->marked_at) ?></td><?php else : ?><td><?= (int) $r->score ?></td><td><?= $e(Engine::formatReasons($r->reasons)) ?><?= $domainLink($r->email, json_decode($r->reasons, true) ?: []) ?></td><?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody></table>
        <?php if ($safe) : ?>
            <button class="btn btn-secondary" name="do" value="unmark"><?= $t('UNMARK') ?></button>
        <?php else : ?>
            <button class="btn btn-success" name="do" value="safe"><?= $t('MARK_SAFE') ?></button>
            <button class="btn btn-warning" name="do" value="deactivate" data-echfam-confirm="<?= $t('CONFIRM_DEACTIVATE') ?>"><?= $t('DEACTIVATE') ?></button>
            <button class="btn btn-danger" name="do" value="delete" data-echfam-confirm="<?= $t('CONFIRM_DELETE') ?>"><?= $t('DELETE') ?></button>
        <?php endif; ?>
        <input type="hidden" name="sort" value="<?= $e($this->sort) ?>"><input type="hidden" name="dir" value="<?= $e($this->dir) ?>">
        <?= HTMLHelper::_('form.token') ?>
    </form>
    <?php $pages = (int) ceil($this->total / $this::PER_PAGE); if ($pages > 1) : ?>
        <nav class="mt-3"><?php for ($i = 1; $i <= $pages; $i++) : ?>
            <a class="btn btn-sm <?= $i === $this->page ? 'btn-primary' : 'btn-light' ?>" href="<?= Route::_($base . '&sort=' . $this->sort . '&dir=' . $this->dir . '&page=' . $i) ?>"><?= $i ?></a>
        <?php endfor; ?></nav>
    <?php endif; ?>
<?php endif; ?>
</div>
