<?php
namespace Heklaterriol\Component\Echfam\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

/** Bewertung, Scan und Aktionen. Wird von Komponente und Plugins genutzt. */
class Engine
{
    private const TYPOS = [
        'gmial.com' => 'gmail.com', 'gmai.com' => 'gmail.com', 'gamil.com' => 'gmail.com', 'gnail.com' => 'gmail.com',
        'gmail.con' => 'gmail.com', 'gmail.co' => 'gmail.com', 'hotmial.com' => 'hotmail.com', 'hotmai.com' => 'hotmail.com',
        'hotmail.con' => 'hotmail.com', 'outlok.com' => 'outlook.com', 'yaho.com' => 'yahoo.com', 'gmx.ed' => 'gmx.de',
        'gmx.d' => 'gmx.de', 'web.ed' => 'web.de', 'bluewin.c' => 'bluewin.ch', 't-onlin.de' => 't-online.de',
    ];
    private const HARD = ['syntax', 'nomail', 'nullmx', 'link', 'disposable', 'blocked', 'nameword', 'namelen'];

    public const REASONS = ['syntax', 'nomail', 'nullmx', 'blocked', 'nameword', 'namelen', 'disposable', 'typo', 'bounce', 'link',
        'random', 'dots', 'consonants', 'vowels', 'digits', 'role', 'unconfirmed'];

    /** SQL-Bedingung für einen Grund aus der festen Liste REASONS. */
    public static function reasonWhere(string $reason): string
    {
        if (!\in_array($reason, self::REASONS, true)) {
            throw new \InvalidArgumentException('Unknown reason');
        }
        return 't.reasons LIKE ' . self::db()->quote('%["' . $reason . '",%');
    }

    /** IDs aller Ergebnisse, die zum Filter passen (über alle Seiten). */
    public static function matchingIds(string $reason): array
    {
        $where = $reason === '' ? '' : ' WHERE ' . self::reasonWhere($reason);
        return self::db()->setQuery('SELECT t.user_id FROM #__echfam_results t' . $where)->loadColumn();
    }

    private static function db(): DatabaseInterface
    {
        return Factory::getContainer()->get(DatabaseInterface::class);
    }

    public static function param(string $key, $default = '')
    {
        return ComponentHelper::getParams('com_echfam')->get($key, $default);
    }

    public static function acymInstalled(): bool
    {
        $db = self::db();
        return \in_array($db->getPrefix() . 'acym_user', $db->getTableList(), true);
    }

    private static function words(string $text): array
    {
        return array_filter(preg_split('/[\s,;]+/', $text) ?: []);
    }

    private static function canonical(string $entry): string
    {
        $entry = mb_strtolower(trim($entry), 'UTF-8');
        $at = strrpos($entry, '@');
        $local = $at === false ? '' : substr($entry, 0, $at);
        $domain = trim($at === false ? $entry : substr($entry, $at + 1), " \t.");
        if (preg_match('/[^\x00-\x7F]/', $domain) && \function_exists('idn_to_ascii')) {
            $domain = idn_to_ascii($domain) ?: $domain;
        }
        return $local === '' ? $domain : $local . '@' . $domain;
    }

    /** 1 = nimmt Mail an, 0 = kein MX-, A- oder AAAA-Eintrag, 2 = lehnt Mail ausdrücklich ab (Null MX). */
    private static function mailStatus(string $domain): int
    {
        // Gegenprobe: Löst der Resolver nicht einmal gmail.com auf, sind leere Antworten wertlos.
        static $works = null;
        $works ??= (bool) @dns_get_record('gmail.com.', DNS_MX);
        if (!$works) {
            return 1;
        }
        $db = self::db();
        $since = gmdate('Y-m-d H:i:s', time() - 86400);
        $query = $db->getQuery(true)->select('ok')->from('#__echfam_dns')->where('domain = :d AND checked > :s')
            ->bind(':d', $domain)->bind(':s', $since);
        $cached = $db->setQuery($query)->loadResult();
        if ($cached !== null) {
            return (int) $cached;
        }
        $mx = @dns_get_record($domain . '.', DNS_MX);
        if ($mx === false) {
            return 1;
        }
        if ($mx) {
            $ok = \count($mx) === 1 && \in_array($mx[0]['target'], ['', '.'], true) ? 2 : 1;
        } else {
            $a = @dns_get_record($domain . '.', DNS_A);
            $aaaa = @dns_get_record($domain . '.', DNS_AAAA);
            if ($a === false || $aaaa === false) {
                return 1;
            }
            $ok = $a || $aaaa ? 1 : 0;
        }
        if (\strlen($domain) <= 190) {
            $query = 'REPLACE INTO #__echfam_dns (domain, ok, checked) VALUES (' . $db->quote($domain) . ', ' . (int) $ok . ', ' . $db->quote(gmdate('Y-m-d H:i:s')) . ')';
            $db->setQuery($query)->execute();
        }
        return $ok;
    }

    private static function hasLink(string $name, string $email): bool
    {
        if ($email !== '') {
            $name = str_ireplace($email, ' ', $name);
        }
        if (preg_match('~https?://|www\.|\[url~i', $name)) {
            return true;
        }
        $endings = 'com|net|org|info|biz|ru|cn|su|de|ch|at|uk|fr|it|nl|pl|ua|in|br|us|eu|io|co|me|cc|tv|ly|to|ws|tk|xyz|top|shop|site|online|store|club|live|link|click|icu|pro|vip|app|fun|buzz';
        return (bool) preg_match('~(?<![\p{L}\p{N}-])(?:[\p{L}\p{N}-]{2,}\.)+(?:' . $endings . ')(?![\p{L}\p{N}-])|(?<![\p{L}\p{N}])t\.me/~iu', $name);
    }

    private static function inList(string $domain, array $list): bool
    {
        $parts = explode('.', $domain);
        while (\count($parts) > 1) {
            if (isset($list[implode('.', $parts)])) {
                return true;
            }
            array_shift($parts);
        }
        return false;
    }

    private static function disposable(): array
    {
        static $list = null;
        if ($list === null) {
            $lines = file(\dirname(__DIR__, 2) . '/data/disposable.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $list = array_flip($lines ?: []);
        }
        return $list + array_flip(array_map([self::class, 'canonical'], self::words((string) self::param('disposable'))));
    }

    /** @return array{0:int,1:array} Punktzahl und Gründe als [Code, Punkte, Zusatz] */
    public static function evaluate(string $email, string $name, bool $confirmed, bool $clicked, int $bounces): array
    {
        $email = self::canonical($email);
        $at = strrpos($email, '@');
        $local = $at === false ? '' : substr($email, 0, $at);
        $domain = $at === false ? '' : substr($email, $at + 1);
        $safe = array_map([self::class, 'canonical'], self::words((string) self::param('safe')));
        if (\in_array($email, $safe, true) || \in_array($domain, $safe, true)) {
            return [0, []];
        }
        $unconvertible = (bool) preg_match('/[^\x00-\x7F]/', $domain);
        $check = $unconvertible ? preg_replace('/[^\x00-\x7F]+/', 'x', $domain) : $domain;
        if (!filter_var($local . '@' . $check, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE)) {
            return [100, [['syntax', 0, '']]];
        }
        $mail = $unconvertible ? 1 : self::mailStatus($domain);
        if ($mail !== 1) {
            return [100, [[$mail === 0 ? 'nomail' : 'nullmx', 0, '']]];
        }
        $score = 0;
        $reasons = [];
        $add = function (int $points, string $code, string $arg = '') use (&$score, &$reasons) {
            $score += $points;
            $reasons[] = [$code, $points, $arg];
        };
        foreach (self::words((string) self::param('blocked')) as $entry) {
            $entry = self::canonical(ltrim($entry, '@'));
            if ($email === $entry || $domain === $entry || str_ends_with($domain, '.' . ltrim($entry, '.'))) {
                $add(100, 'blocked');
                break;
            }
        }
        foreach (array_filter(array_map('trim', preg_split('/[,\r\n]+/', (string) self::param('namewords')))) as $word) {
            if (mb_stripos($name, $word, 0, 'UTF-8') !== false) {
                $add(100, 'nameword', $word);
                break;
            }
        }
        $max = (int) self::param('namemax', 0);
        if ($max > 0 && mb_strlen($name, 'UTF-8') > $max) {
            $add(100, 'namelen');
        }
        if (self::inList($domain, self::disposable())) {
            $add(60, 'disposable');
        }
        if (isset(self::TYPOS[$domain])) {
            $add(50, 'typo', self::TYPOS[$domain]);
        }
        if ($bounces > 0) {
            $add(min(60, 30 * $bounces), 'bounce');
        }
        $link = self::hasLink(trim($name), $email);
        if ($link) {
            $add(60, 'link');
        }
        if ($clicked) {
            return [min(100, $score), $reasons];
        }
        $base = explode('+', $local)[0];
        $dots = substr_count($base, '.');
        if ($dots >= 4 || (\in_array($domain, ['gmail.com', 'googlemail.com'], true) && $dots >= 3)) {
            $add(40, 'dots');
        }
        $letters = preg_replace('/[^a-z]/', '', $base);
        if (preg_match('/[bcdfghjklmnpqrstvwxzX]{6,}/', str_replace(['tsch', 'sch', 'ch', 'ck', 'ph', 'th'], 'X', $base))) {
            $add(25, 'consonants');
        }
        if (\strlen($letters) >= 8 && preg_match_all('/[aeiouy]/', $letters) / \strlen($letters) < 0.15) {
            $add(20, 'vowels');
        }
        if (preg_match_all('/\d/', $base) >= 6) {
            $add(15, 'digits');
        }
        if (\in_array($base, ['info', 'admin', 'office', 'kontakt', 'contact', 'sales', 'webmaster', 'noreply', 'no-reply'], true)) {
            $add(10, 'role');
        }
        if (!$link && preg_match_all('/[a-z][A-Z]/', $name) >= 3) {
            $add(30, 'random');
        }
        if (!$confirmed) {
            $add(15, 'unconfirmed');
        }
        return [min(100, $score), $reasons];
    }

    public static function formatReasons(string $json): string
    {
        $out = [];
        foreach (json_decode($json, true) ?: [] as [$code, $points, $arg]) {
            $label = Text::_('COM_ECHFAM_R_' . strtoupper($code));
            $out[] = ($arg !== '' ? sprintf($label, $arg) : $label) . ($points ? ' (+' . $points . ')' : '');
        }
        return implode(', ', $out);
    }

    /** Adresse der Website zu einer nicht erreichbaren Domain, sonst leer. */
    public static function domainUrl(string $email, array $reasons): string
    {
        if (!\in_array('nomail', array_column($reasons, 0), true)) {
            return '';
        }
        $domain = self::canonical(substr((string) strrchr($email, '@'), 1));
        if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $domain)) {
            return '';
        }
        return 'https://' . (str_starts_with($domain, 'www.') ? '' : 'www.') . $domain;
    }

    /** Leerer Text = erlaubt. Blockiert nur klare Fälle. */
    public static function checkRegistration(string $email, string $name): string
    {
        Factory::getApplication()->getLanguage()->load('com_echfam', JPATH_ADMINISTRATOR . '/components/com_echfam');
        [, $reasons] = self::evaluate($email, $name, true, true, 0);
        $hits = array_values(array_filter($reasons, fn ($r) => \in_array($r[0], self::HARD, true)));
        if (!$hits) {
            return '';
        }
        self::log('blocked', $email, json_encode($hits));
        return Text::_(\in_array($hits[0][0], ['link', 'nameword', 'namelen'], true) ? 'COM_ECHFAM_BAD_NAME' : 'COM_ECHFAM_BAD_EMAIL');
    }

    public static function log(string $action, string $email, string $reasons = ''): void
    {
        $row = (object) [
            'created' => gmdate('Y-m-d H:i:s'), 'action' => $action, 'email' => $email, 'reasons' => $reasons,
            'user_id' => (int) (Factory::getApplication()->getIdentity()?->id ?? 0),
        ];
        self::db()->insertObject('#__echfam_log', $row);
    }

    public static function cleanup(): void
    {
        $db = self::db();
        $limit = gmdate('Y-m-d H:i:s', time() - max(1, (int) self::param('logdays', 90)) * 86400);
        $db->setQuery('DELETE FROM #__echfam_log WHERE created < ' . $db->quote($limit))->execute();
        if (!self::acymInstalled()) {
            return;
        }
        foreach (['results', 'whitelist'] as $t) {
            $db->setQuery("DELETE t FROM #__echfam_$t t LEFT JOIN #__acym_user u ON u.id = t.user_id WHERE u.id IS NULL OR BINARY u.email <> BINARY t.email")->execute();
        }
    }

    /** Prüft bis zu 100 Abonnenten nach der ID $last. */
    public static function scanStep(int $last): array
    {
        if (!self::acymInstalled()) {
            throw new \RuntimeException(Text::_('COM_ECHFAM_NO_ACYM'));
        }
        $db = self::db();
        if ($last === 0) {
            $db->setQuery('DELETE FROM #__echfam_results')->execute();
            self::cleanup();
        }
        $db->setQuery('SELECT id, email, name, confirmed FROM #__acym_user WHERE id > ' . $last . ' ORDER BY id', 0, 100);
        $batch = $db->loadObjectList();
        $tables = $db->getTableList();
        $stat = \in_array($db->getPrefix() . 'acym_user_stat', $tables, true);
        $click = \in_array($db->getPrefix() . 'acym_url_click', $tables, true);
        $threshold = (int) self::param('threshold', 40);
        $start = time();
        $done = 0;
        foreach ($batch as $user) {
            $last = (int) $user->id;
            $done++;
            $safe = $db->setQuery('SELECT email FROM #__echfam_whitelist WHERE user_id = ' . $last)->loadResult();
            if ($safe === null || strcasecmp($safe, $user->email) !== 0) {
                $clicked = $click && $db->setQuery('SELECT 1 FROM #__acym_url_click WHERE user_id = ' . $last, 0, 1)->loadResult();
                $bounces = $stat ? (int) $db->setQuery('SELECT SUM(bounce) FROM #__acym_user_stat WHERE user_id = ' . $last)->loadResult() : 0;
                [$score, $reasons] = self::evaluate((string) $user->email, (string) $user->name, (bool) $user->confirmed, (bool) $clicked, $bounces);
                if ($score >= $threshold) {
                    $db->setQuery('REPLACE INTO #__echfam_results (user_id, email, score, reasons) VALUES (' . $last . ', ' . $db->quote($user->email) . ', ' . (int) $score . ', ' . $db->quote(json_encode($reasons)) . ')')->execute();
                }
            }
            if (time() - $start > 15) {
                break;
            }
        }
        return ['last' => $last, 'done' => $done, 'finished' => !$batch || (\count($batch) < 100 && $done === \count($batch))];
    }

    private static function userClass(): object
    {
        foreach (['/Core/init.php', '/helpers/helper.php'] as $file) {
            $path = JPATH_ADMINISTRATOR . '/components/com_acym' . $file;
            if (is_file($path)) {
                include_once $path;
                break;
            }
        }
        if (!class_exists('AcyMailing\\Classes\\UserClass')) {
            throw new \RuntimeException(Text::_('COM_ECHFAM_NO_ACYM'));
        }
        return new \AcyMailing\Classes\UserClass();
    }

    /** @return array{0:int,1:int} bearbeitet, wegen Änderung übersprungen */
    public static function act(string $do, array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [0, 0];
        }
        $db = self::db();
        $in = implode(',', $ids);
        if ($do === 'unmark') {
            foreach ($db->setQuery("SELECT email FROM #__echfam_whitelist WHERE user_id IN ($in)")->loadColumn() as $email) {
                self::log('unmarked', $email);
            }
            $db->setQuery("DELETE FROM #__echfam_whitelist WHERE user_id IN ($in)")->execute();
            return [\count($ids), 0];
        }
        $rows = $db->setQuery("SELECT r.user_id, r.email, r.reasons FROM #__echfam_results r INNER JOIN #__acym_user u ON u.id = r.user_id AND BINARY u.email = BINARY r.email WHERE r.user_id IN ($in)")->loadObjectList();
        $valid = array_map(fn ($r) => (int) $r->user_id, $rows);
        $changed = \count($ids) - \count($valid);
        if (!$valid) {
            self::cleanup();
            return [0, $changed];
        }
        $in = implode(',', $valid);
        if ($do === 'safe') {
            $uid = (int) Factory::getApplication()->getIdentity()->id;
            foreach ($rows as $r) {
                $db->setQuery('REPLACE INTO #__echfam_whitelist (user_id, email, marked_by, marked_at) VALUES (' . (int) $r->user_id . ', ' . $db->quote($r->email) . ', ' . $uid . ', ' . $db->quote(gmdate('Y-m-d H:i:s')) . ')')->execute();
            }
        } elseif ($do === 'deactivate') {
            self::userClass()->deactivate($valid);
        } elseif ($do === 'delete') {
            // forceDelete: sonst filtert AcyMailing die IDs nach eigenen Rechten.
            self::userClass()->delete($valid, true);
            $left = $db->setQuery("SELECT id FROM #__acym_user WHERE id IN ($in)")->loadColumn();
            $rows = array_filter($rows, fn ($r) => !\in_array($r->user_id, $left));
            if ($left) {
                Factory::getApplication()->enqueueMessage(Text::sprintf('COM_ECHFAM_PARTIAL', \count($left)), 'warning');
            }
        } else {
            return [0, $changed];
        }
        $codes = ['safe' => 'safe', 'deactivate' => 'deactivated', 'delete' => 'deleted'];
        foreach ($rows as $r) {
            self::log($codes[$do], $r->email, $r->reasons);
            $db->setQuery('DELETE FROM #__echfam_results WHERE user_id = ' . (int) $r->user_id)->execute();
        }
        return [\count($rows), $changed];
    }
}
